<?php

namespace Ragnos\Database\SQLSRV;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\SQLSRV\Connection as BaseSQLSRVConnection;
use CodeIgniter\Database\TableName;
use Ragnos\Database\SqlsrvSql;
use stdClass;

/**
 * Conexión a Microsoft SQL Server para Ragnos: el driver SQLSRV de CodeIgniter 4
 * con lo que le falta para que el núcleo de Ragnos funcione igual que en los
 * otros motores. Se activa en el .env con:
 *
 *     database.default.DBDriver = Ragnos\Database\SQLSRV
 *
 * Mejoras sobre CodeIgniter\Database\SQLSRV\Connection:
 * - Opción `trustServerCertificate` para ODBC Driver 18 (cifra por omisión y
 *   rechaza certificados autofirmados si no se activa).
 * - Charset `utf8mb4` (heredado de MySQL en Config\Database) se normaliza a
 *   UTF-8 para que sqlsrv no caiga a SQLSRV_ENC_CHAR.
 * - Esquemas distintos de `dbo` en metadatos (`_listTables`, `_listColumns`,
 *   `_fieldData`, `_indexData`, `_foreignKeyData`).
 * - `_fieldData()` devuelve `primary_key`, `identity`, `scale` e `is_boolean`
 *   (para BIT), usados por el generador y el núcleo.
 * - Literales de texto Unicode (`N'...'`) en {@see escape()}.
 * - CTE con ORDER BY y sin prefijo de base y esquema ({@see execute()}).
 * - Decimales con cero a la izquierda (`FormatDecimals`).
 * - Caché de columna IDENTITY por tabla para que {@see Builder} maneje
 *   `IDENTITY_INSERT` y evite actualizar columnas IDENTITY.
 */
class Connection extends BaseSQLSRVConnection
{
    /**
     * Acepta certificados autofirmados cuando `encrypt = true` (ODBC Driver 18).
     */
    public bool $trustServerCertificate = false;

    /** @var array<string, string|null> tabla normalizada => columna IDENTITY (o null) */
    private array $identityColumnsCache = [];

    /** Filas del último lote ya recorrido (null si la última consulta no fue un lote) */
    private ?int $batchRows = null;

    public function __construct(array $params)
    {
        if (empty($params['schema'])) {
            $params['schema'] = 'dbo';
        }
        $charset = strtolower((string) ($params['charset'] ?? ''));
        if ($charset === '' || $charset === 'utf8mb4') {
            $params['charset'] = 'utf8';
        }

        parent::__construct($params);
    }

    /** Ragnos y CI4 preguntan por 'SQLSRV', aunque el driver sea esta clase. */
    public function getPlatform(): string
    {
        return 'SQLSRV';
    }

    /**
     * @return false|resource
     *
     * @throws DatabaseException
     */
    public function connect(bool $persistent = false)
    {
        $encChar = defined('SQLSRV_ENC_CHAR') ? SQLSRV_ENC_CHAR : 'char';
        $charset = in_array(strtolower($this->charset), ['utf-8', 'utf8', 'utf8mb4'], true) ? 'UTF-8' : $encChar;

        $connection = [
            'UID'                    => is_string($this->username) ? $this->username : '',
            'PWD'                    => is_string($this->password) ? $this->password : '',
            'Database'               => $this->database,
            'ConnectionPooling'      => $persistent ? 1 : 0,
            'CharacterSet'           => $charset,
            'Encrypt'                => $this->encrypt === true ? 1 : 0,
            'TrustServerCertificate' => $this->trustServerCertificate ? 1 : 0,
            'ReturnDatesAsStrings'   => 1,
            // Decimales con cero a la izquierda ("0.50", no ".50"), como los otros motores.
            'FormatDecimals'         => true,
        ];

        // Si usuario y contraseña están vacíos, se usa Autenticación de Windows.
        if ($connection['UID'] === '' && $connection['PWD'] === '') {
            unset($connection['UID'], $connection['PWD']);
        }

        if (! str_contains($this->hostname, ',') && $this->port !== '' && $this->port !== null) {
            $this->hostname .= ', ' . $this->port;
        }

        sqlsrv_configure('WarningsReturnAsErrors', 0);
        $this->connID = sqlsrv_connect($this->hostname, $connection);

        if ($this->connID !== false) {
            $query = $this->query('SELECT CASE WHEN (@@OPTIONS | 256) = @@OPTIONS THEN 1 ELSE 0 END AS qi');
            $query = $query->getResultObject();

            $this->_quoted_identifier = $query === [] ? false : (bool) $query[0]->qi;
            $this->escapeChar         = ($this->_quoted_identifier) ? '"' : ['[', ']'];

            return $this->connID;
        }

        throw new DatabaseException($this->getAllErrorMessages());
    }

    /**
     * Ejecuta la consulta después de preparar sus CTE para SQL Server
     * ({@see SqlsrvSql::prepareCtes()}): quita el prefijo `"bd"."esquema".`
     * de los nombres de todas las CTE y permite ORDER BY dentro de ellas.
     */
    protected function execute(string $sql)
    {
        $this->batchRows = null;
        $result          = parent::execute(SqlsrvSql::prepareCtes($sql));

        return is_resource($result) && str_starts_with($sql, 'SET IDENTITY_INSERT ') ? $this->finishBatch($result) : $result;
    }

    /**
     * Recorre todos los resultados de un lote. Mientras quede alguno pendiente,
     * SQL Server no ha terminado el lote: la siguiente consulta lo cancela y se
     * pierde el INSERT sin ningún error.
     *
     * @param resource $result
     *
     * @return resource|false
     */
    private function finishBatch($result)
    {
        $rows = 0;
        do {
            $rows += max(0, (int) sqlsrv_rows_affected($result));
        } while ($next = sqlsrv_next_result($result));

        if ($next === false) {
            $message = $this->getAllErrorMessages();
            log_message('error', $message);
            if ($this->DBDebug) {
                throw new DatabaseException($message);
            }

            return false;
        }
        $this->batchRows = $rows;

        return $result;
    }

    public function affectedRows(): int
    {
        return $this->resultID !== false && $this->batchRows !== null ? $this->batchRows : parent::affectedRows();
    }

    /**
     * @internal Se conserva por compatibilidad; usa {@see SqlsrvSql::prepareCtes()}.
     */
    public static function stripCteQualification(string $sql): string
    {
        return SqlsrvSql::prepareCtes($sql);
    }

    /**
     * Cadenas como literales Unicode `N'...'`: sin el prefijo N, SQL Server
     * convierte el texto a la página de códigos de la base y guarda como "?"
     * lo que no cabe en ella (cirílico, chino, emoji...) aunque la columna sea
     * NVARCHAR.
     *
     * @param array|bool|float|int|object|string|null $str
     *
     * @return array|float|int|string
     */
    public function escape($str)
    {
        if (is_array($str)) {
            return array_map($this->escape(...), $str);
        }
        if ($str instanceof \Stringable && ! $str instanceof \CodeIgniter\Database\RawSql) {
            $str = (string) $str;
        }
        if (is_string($str)) {
            return "N'" . $this->escapeString($str) . "'";
        }

        return parent::escape($str);
    }

    /**
     * Además de % y _, escapa [ : en SQL Server `[...]` es un comodín de LIKE
     * (buscar "[a]" no debe encontrar "a").
     *
     * @param list<string>|string $str
     *
     * @return list<string>|string
     */
    public function escapeLikeString($str)
    {
        if (is_array($str)) {
            return array_map($this->escapeLikeString(...), $str);
        }

        return str_replace('[', $this->likeEscapeChar . '[', parent::escapeLikeString($str));
    }

    /**
     * Separa "esquema.tabla" o "bd.esquema.tabla" en [esquema, tabla], usando
     * `$this->schema` cuando no se indica esquema.
     *
     * @return array{0: string, 1: string}
     */
    public function splitSchemaAndTable(string $table): array
    {
        $clean = trim($table);
        // Quitar alias si viene "tabla alias" o "tabla AS alias".
        if (preg_match('/^([^\s]+)\s+/u', $clean, $m) === 1) {
            $clean = $m[1];
        }
        $parts = array_map(
            static fn (string $p): string => trim($p, "\"[]` \t\n\r"),
            explode('.', $clean)
        );
        $tableName = array_pop($parts);
        $schema    = $parts !== [] ? array_pop($parts) : $this->schema;

        return [$schema !== '' ? $schema : 'dbo', $tableName];
    }

    /**
     * Nombre de la columna IDENTITY de una tabla (o null si no tiene).
     * Se cachea por tabla durante la vida de la conexión.
     */
    public function identityColumn(string $table): ?string
    {
        [$schema, $tableName] = $this->splitSchemaAndTable($table);
        $key                  = strtolower($schema . '.' . $tableName);

        if (array_key_exists($key, $this->identityColumnsCache)) {
            return $this->identityColumnsCache[$key];
        }

        $sql = 'SELECT c.name'
            . ' FROM sys.columns c'
            . ' INNER JOIN sys.tables t ON c.object_id = t.object_id'
            . ' INNER JOIN sys.schemas s ON t.schema_id = s.schema_id'
            . ' WHERE t.name = ' . $this->escape($tableName)
            . ' AND s.name = ' . $this->escape($schema)
            . ' AND c.is_identity = 1';

        $query = $this->query($sql);
        if ($query === false) {
            return $this->identityColumnsCache[$key] = null;
        }
        $row = $query->getRowObject();

        return $this->identityColumnsCache[$key] = $row !== null ? (string) $row->name : null;
    }

    /** Limpia la caché de columnas IDENTITY (útil tras DDL en pruebas). */
    public function resetIdentityCache(): void
    {
        $this->identityColumnsCache = [];
    }

    /**
     * CodeIgniter busca el nombre en listTables(), que solo trae las tablas de
     * `$this->schema` y sin esquema: "ventas.facturas" (o "dbo.clientes") nunca
     * aparecía. Con esquema se consulta el catálogo.
     */
    public function tableExists(string $tableName, bool $cached = true): bool
    {
        if (! $cached || ! str_contains($tableName, '.')) {
            return parent::tableExists($tableName, $cached);
        }

        // Mismo nombre (con DBPrefix) que usa getFieldData().
        [$schema, $name] = $this->splitSchemaAndTable($this->protectIdentifiers($tableName, true, false, false));

        $query = $this->query(
            'SELECT 1 AS x FROM [INFORMATION_SCHEMA].[TABLES]'
            . ' WHERE [TABLE_SCHEMA] = ' . $this->escape($schema)
            . ' AND [TABLE_NAME] = ' . $this->escape($name)
        );

        return $query !== false && $query->getResultArray() !== [];
    }

    protected function _listTables(bool $prefixLimit = false, ?string $tableName = null): string
    {
        $schema = $this->schema;
        if ($tableName !== null && str_contains($tableName, '.')) {
            [$schema, $tableName] = $this->splitSchemaAndTable($tableName);
        }

        $sql = 'SELECT [TABLE_NAME] AS "name"'
            . ' FROM [INFORMATION_SCHEMA].[TABLES]'
            . ' WHERE [TABLE_SCHEMA] = ' . $this->escape($schema);

        if ($tableName !== null) {
            return $sql . ' AND [TABLE_NAME] LIKE ' . $this->escape($tableName);
        }

        if ($prefixLimit && $this->DBPrefix !== '') {
            $sql .= " AND [TABLE_NAME] LIKE '" . $this->escapeLikeString($this->DBPrefix) . "%' "
                . sprintf($this->likeEscapeStr, $this->likeEscapeChar);
        }

        return $sql;
    }

    protected function _listColumns($table = ''): string
    {
        if ($table instanceof TableName) {
            $rawTable = $table->getActualTableName();
        } else {
            $rawTable = $this->DBPrefix . (string) $table;
        }
        [$schema, $tableName] = $this->splitSchemaAndTable($rawTable);

        return 'SELECT [COLUMN_NAME]'
            . ' FROM [INFORMATION_SCHEMA].[COLUMNS]'
            . ' WHERE [TABLE_NAME] = ' . $this->escape($tableName)
            . ' AND [TABLE_SCHEMA] = ' . $this->escape($schema)
            . ' ORDER BY [ORDINAL_POSITION]';
    }

    /**
     * @throws DatabaseException
     */
    protected function _fieldData(string $table): array
    {
        [$schema, $tableName] = $this->splitSchemaAndTable($table);

        $sql = "SELECT
                c.name AS COLUMN_NAME,
                t.name AS DATA_TYPE,
                c.max_length AS MAX_LENGTH,
                c.precision AS NUMERIC_PRECISION,
                c.scale AS NUMERIC_SCALE,
                c.is_nullable AS IS_NULLABLE,
                c.is_identity AS IS_IDENTITY,
                dc.definition AS COLUMN_DEFAULT,
                CASE WHEN ic.column_id IS NOT NULL THEN 1 ELSE 0 END AS IS_PRIMARY_KEY
            FROM sys.columns c
            INNER JOIN sys.types t ON c.user_type_id = t.user_type_id
            INNER JOIN sys.objects o ON c.object_id = o.object_id AND o.type IN ('U', 'V')
            INNER JOIN sys.schemas s ON o.schema_id = s.schema_id
            LEFT JOIN sys.default_constraints dc ON c.default_object_id = dc.object_id
            LEFT JOIN sys.indexes i ON i.object_id = o.object_id AND i.is_primary_key = 1
            LEFT JOIN sys.index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id AND ic.column_id = c.column_id
            WHERE o.name = " . $this->escape($tableName)
            . ' AND s.name = ' . $this->escape($schema)
            . ' ORDER BY c.column_id';

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetFieldData'));
        }

        $query  = $query->getResultObject();
        $retVal = [];

        foreach ($query as $row) {
            $field       = new stdClass();
            $dataType    = strtolower((string) $row->DATA_TYPE);
            $field->name = (string) $row->COLUMN_NAME;
            $field->type = (string) $row->DATA_TYPE;

            $rawMax = (int) $row->MAX_LENGTH;
            if (in_array($dataType, ['nvarchar', 'nchar'], true)) {
                $field->max_length = $rawMax === -1 ? 'max' : (int) ($rawMax / 2);
            } elseif (in_array($dataType, ['varchar', 'char', 'varbinary', 'binary'], true)) {
                $field->max_length = $rawMax === -1 ? 'max' : $rawMax;
            } elseif (in_array($dataType, ['text', 'ntext', 'image', 'xml'], true)) {
                $field->max_length = 'max';
            } else {
                $field->max_length = (int) $row->NUMERIC_PRECISION;
            }

            $field->scale       = (int) $row->NUMERIC_SCALE;
            $field->nullable    = (bool) $row->IS_NULLABLE;
            $field->default     = $this->normalizeSqlsrvDefault($row->COLUMN_DEFAULT);
            $field->primary_key = (int) $row->IS_PRIMARY_KEY;
            $field->identity    = (bool) $row->IS_IDENTITY;
            if ($dataType === 'bit') {
                $field->is_boolean = true;
            }

            $retVal[] = $field;
        }

        return $retVal;
    }

    /**
     * Normaliza valores DEFAULT de SQL Server: quita paréntesis envolventes
     * (`((0))` → `0`, `('activo')` → `activo`, `(N'activo')` → `activo`).
     */
    private function normalizeSqlsrvDefault(?string $default): ?string
    {
        if ($default === null) {
            return null;
        }

        $default = trim($default);
        while (preg_match('/^\((.*)\)$/s', $default, $matches)) {
            $default = trim($matches[1]);
        }

        if (strcasecmp($default, 'NULL') === 0) {
            return null;
        }

        if (preg_match("/^N?'(.*)'$/s", $default, $matches)) {
            return str_replace("''", "'", $matches[1]);
        }

        return $default;
    }

    /**
     * @throws DatabaseException
     */
    protected function _indexData(string $table): array
    {
        [$schema, $tableName] = $this->splitSchemaAndTable($table);
        $sql                  = 'EXEC sp_helpindex ' . $this->escape($schema . '.' . $tableName);

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetIndexData'));
        }
        $rows   = $query->getResultObject();
        $retVal = [];

        foreach ($rows as $row) {
            $obj         = new stdClass();
            $obj->name   = $row->index_name;
            $_fields     = explode(',', trim($row->index_keys));
            $obj->fields = array_map(trim(...), $_fields);

            if (str_contains($row->index_description, 'primary key located on')) {
                $obj->type = 'PRIMARY';
            } else {
                $obj->type = (str_contains($row->index_description, 'nonclustered, unique')) ? 'UNIQUE' : 'INDEX';
            }

            $retVal[$obj->name] = $obj;
        }

        return $retVal;
    }

    /**
     * @throws DatabaseException
     */
    protected function _foreignKeyData(string $table): array
    {
        [$schema, $tableName] = $this->splitSchemaAndTable($table);

        // Una tabla referida fuera del esquema de la conexión se devuelve como
        // "esquema.tabla", aunque comparta esquema con la tabla que la refiere:
        // sin él, "ventas.clientes" se confundiría con "dbo.clientes".
        $sql = 'SELECT
                f.name AS constraint_name,
                OBJECT_NAME(f.parent_object_id) AS table_name,
                COL_NAME(fc.parent_object_id, fc.parent_column_id) AS column_name,
                CASE WHEN OBJECT_SCHEMA_NAME(f.referenced_object_id) = ' . $this->escape($this->schema) . '
                    THEN OBJECT_NAME(f.referenced_object_id)
                    ELSE OBJECT_SCHEMA_NAME(f.referenced_object_id) + N\'.\' + OBJECT_NAME(f.referenced_object_id)
                END AS foreign_table_name,
                COL_NAME(fc.referenced_object_id, fc.referenced_column_id) AS foreign_column_name,
                rc.delete_rule,
                rc.update_rule,
                rc.match_option
            FROM sys.foreign_keys AS f
            INNER JOIN sys.foreign_key_columns AS fc ON f.object_id = fc.constraint_object_id
            INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
                ON rc.CONSTRAINT_NAME = f.name AND rc.CONSTRAINT_SCHEMA = OBJECT_SCHEMA_NAME(f.parent_object_id)
            WHERE OBJECT_NAME(f.parent_object_id) = ' . $this->escape($tableName)
            . ' AND OBJECT_SCHEMA_NAME(f.parent_object_id) = ' . $this->escape($schema);

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetForeignKeyData'));
        }

        $query   = $query->getResultObject();
        $indexes = [];

        foreach ($query as $row) {
            $indexes[$row->constraint_name]['constraint_name']       = $row->constraint_name;
            $indexes[$row->constraint_name]['table_name']            = $row->table_name;
            $indexes[$row->constraint_name]['column_name'][]         = $row->column_name;
            $indexes[$row->constraint_name]['foreign_table_name']    = $row->foreign_table_name;
            $indexes[$row->constraint_name]['foreign_column_name'][] = $row->foreign_column_name;
            $indexes[$row->constraint_name]['on_delete']             = $row->delete_rule;
            $indexes[$row->constraint_name]['on_update']             = $row->update_rule;
            $indexes[$row->constraint_name]['match']                 = $row->match_option;
        }

        return $this->foreignKeyDataToObjects($indexes);
    }
}
