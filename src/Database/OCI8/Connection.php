<?php

namespace Ragnos\Database\OCI8;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\OCI8\Connection as BaseOCI8Connection;
use CodeIgniter\Database\TableName;
use stdClass;

/**
 * Conexión a Oracle para Ragnos: el driver OCI8 de CodeIgniter 4 con lo que
 * le falta para que el núcleo de Ragnos funcione igual que en los otros
 * motores. Se activa en el .env con:
 *
 *     database.default.DBDriver = Ragnos\Database\OCI8
 *
 * Regla de nombres (ver docs/plans/oracle.md, D2):
 *
 * - Un nombre escrito todo en minúsculas en Ragnos (gen_usuarios,
 *   spriden_pidm) es un nombre de Oracle sin comillas, que Oracle guarda en
 *   MAYÚSCULAS: se cita como "GEN_USUARIOS".
 * - Cualquier otro nombre (customerNumber) se cita tal cual: es un nombre
 *   que se creó con comillas.
 * - En las filas, una clave toda en MAYÚSCULAS (TOTAL, USU_LOGIN) se
 *   entrega en minúsculas; las demás, tal cual (ver Result).
 *
 * Además fija la sesión (fechas ISO, punto decimal), lee los metadatos con
 * esa misma regla y obtiene el último id de columnas IDENTITY.
 */
class Connection extends BaseOCI8Connection
{
    /**
     * Ajustes de sesión que se aplican al conectar: fechas como en los otros
     * motores (AAAA-MM-DD HH:MM:SS) y punto como separador decimal.
     *
     * @var array<string, string>
     */
    public array $sessionSettings = [
        'NLS_DATE_FORMAT'         => 'YYYY-MM-DD HH24:MI:SS',
        'NLS_TIMESTAMP_FORMAT'    => 'YYYY-MM-DD HH24:MI:SS',
        'NLS_TIMESTAMP_TZ_FORMAT' => 'YYYY-MM-DD HH24:MI:SS TZH:TZM',
        'NLS_NUMERIC_CHARACTERS'  => '.,',
    ];

    public function __construct(array $params)
    {
        // Easy Connect en 'hostname' (localhost:1521/FREEPDB1) o en 'DSN'.
        // Si viene 'database' y 'hostname' no trae servicio, CI4 arma
        // hostname:port/database.
        $params += ['DSN' => '', 'database' => '', 'port' => ''];
        foreach (['DSN', 'database', 'hostname'] as $key) {
            $params[$key] = (string) ($params[$key] ?? '');
        }
        if (($params['charset'] ?? '') === '' || strtolower((string) ($params['charset'] ?? '')) === 'utf8') {
            $params['charset'] = 'AL32UTF8';
        }
        parent::__construct($params);
    }

    /** Ragnos y CI4 preguntan por 'OCI8', aunque el driver sea esta clase. */
    public function getPlatform(): string
    {
        return 'OCI8';
    }

    public function connect(bool $persistent = false)
    {
        $conn = parent::connect($persistent);
        if ($conn === false) {
            return $conn;
        }

        $settings = [];
        foreach ($this->sessionSettings as $name => $value) {
            if (preg_match('/^NLS_[A-Z_]+$/', $name) === 1) {
                $settings[] = $name . " = '" . str_replace("'", "''", $value) . "'";
            }
        }
        if ($settings !== []) {
            $stmt = oci_parse($conn, 'ALTER SESSION SET ' . implode(' ', $settings));
            oci_execute($stmt);
            oci_free_statement($stmt);
        }

        return $conn;
    }

    /**
     * Oracle no acepta literales de más de 4000 bytes (ORA-01704), y CI4
     * escribe los valores dentro del SQL. Los textos largos (un CLOB de
     * notas, una descripción) se envían como variables enlazadas.
     */
    public const LONG_LITERAL_BYTES = 3900;

    protected function execute(string $sql)
    {
        if ($this->resetStmtId !== true || strlen($sql) <= self::LONG_LITERAL_BYTES) {
            return parent::execute($sql);
        }

        [$sql, $longValues] = self::extractLongLiterals($sql);
        if ($longValues === []) {
            return parent::execute($sql);
        }

        try {
            $this->stmtId = oci_parse($this->connID, $sql);
            $lobs         = [];
            foreach ($longValues as $name => $value) {
                $lob = oci_new_descriptor($this->connID, OCI_D_LOB);
                $lob->writeTemporary($value, OCI_TEMP_CLOB);
                oci_bind_by_name($this->stmtId, $name, $lob, -1, OCI_B_CLOB);
                $lobs[] = $lob;
            }

            $result = oci_execute($this->stmtId, $this->commitMode) ? $this->stmtId : false;
            foreach ($lobs as $lob) {
                $lob->free();
            }
            $insertTableName = $this->parseInsertTableName($sql);
            if ($result && $insertTableName !== '') {
                $this->lastInsertedTableName = $insertTableName;
            }

            return $result;
        } catch (\ErrorException $e) {
            log_message('error', $e->getMessage());
            if ($this->DBDebug) {
                throw new DatabaseException($e->getMessage(), $e->getCode(), $e);
            }
        }

        return false;
    }

    /**
     * Cambia cada literal '...' de más de LONG_LITERAL_BYTES por una variable
     * :ragnos_lobN.
     *
     * @return array{0: string, 1: array<string, string>} [SQL, nombre => valor]
     */
    public static function extractLongLiterals(string $sql): array
    {
        $out    = '';
        $values = [];
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            if ($char === '"') {
                $end = strpos($sql, '"', $i + 1);
                $end = $end === false ? $length - 1 : $end;
                $out .= substr($sql, $i, $end - $i + 1);
                $i = $end;
                continue;
            }
            if ($char !== "'") {
                $out .= $char;
                continue;
            }
            $end = $i + 1;
            while ($end < $length) {
                if ($sql[$end] === "'") {
                    if ($end + 1 < $length && $sql[$end + 1] === "'") {
                        $end += 2;
                        continue;
                    }
                    break;
                }
                $end++;
            }
            $literal = substr($sql, $i, $end - $i + 1);
            if (strlen($literal) > self::LONG_LITERAL_BYTES) {
                $name          = ':ragnos_lob' . count($values);
                $values[$name] = str_replace("''", "'", substr($literal, 1, -1));
                $out .= $name;
            } else {
                $out .= $literal;
            }
            $i = $end;
        }

        return [$out, $values];
    }

    // ------------------------------------------------------------------
    // Nombres
    // ------------------------------------------------------------------

    /**
     * Nombre tal como lo guarda Oracle: "gen_usuarios" → "GEN_USUARIOS";
     * "customerNumber" → "customerNumber".
     */
    public static function storedName(string $name): string
    {
        return preg_match('/^[a-z_][a-z0-9_$#]*$/', $name) === 1 ? strtoupper($name) : $name;
    }

    /**
     * Nombre tal como lo ve Ragnos: "GEN_USUARIOS" → "gen_usuarios";
     * "customerNumber" → "customerNumber".
     */
    public static function ragnosName(string $name): string
    {
        return preg_match('/^[A-Z_][A-Z0-9_$#]*$/', $name) === 1 ? strtolower($name) : $name;
    }

    public function escapeIdentifier($item): string
    {
        if (is_string($item) && $item !== '') {
            $item = self::storedName($item);
        }

        return parent::escapeIdentifier($item);
    }

    public function escapeIdentifiers($item)
    {
        $escaped = parent::escapeIdentifiers($item);
        if (!is_string($escaped) || !str_contains($escaped, '"')) {
            return $escaped;
        }

        return self::foldQuoted($escaped);
    }

    /**
     * Pasa a la forma de Oracle cada identificador entre comillas dobles de
     * un texto ya citado ("gen_usuarios"."usu_id" → "GEN_USUARIOS"."USU_ID").
     */
    public static function foldQuoted(string $sql): string
    {
        return preg_replace_callback(
            '/"((?:[^"]|"")+)"/',
            static fn (array $m): string => '"' . str_replace('"', '""', self::storedName(str_replace('""', '"', $m[1]))) . '"',
            $sql
        ) ?? $sql;
    }

    // ------------------------------------------------------------------
    // Metadatos
    // ------------------------------------------------------------------

    /** @return array{0: string, 1: string} [dueño, tabla] en la forma de Oracle */
    private function ownerAndTable(string $table): array
    {
        $table = trim($table, '"');
        $owner = $this->username;
        if (str_contains($table, '.')) {
            [$owner, $table] = explode('.', $table, 2);
            $owner           = trim($owner, '"');
            $table           = trim($table, '"');
        }

        return [strtoupper((string) $owner), self::storedName($this->DBPrefix . $table)];
    }

    protected function _listTables(bool $prefixLimit = false, ?string $tableName = null): string
    {
        $sql = 'SELECT TABLE_NAME AS "table_name" FROM USER_TABLES';

        if ($tableName !== null) {
            return $sql . ' WHERE TABLE_NAME = ' . $this->escape(self::storedName($tableName));
        }

        if ($prefixLimit && $this->DBPrefix !== '') {
            return $sql . ' WHERE TABLE_NAME LIKE \'' . $this->escapeLikeString(self::storedName($this->DBPrefix)) . "%' "
                . sprintf($this->likeEscapeStr, $this->likeEscapeChar);
        }

        return $sql;
    }

    public function listTables(bool $constrainByPrefix = false)
    {
        $tables = parent::listTables($constrainByPrefix);
        if (!is_array($tables)) {
            return $tables;
        }

        return $this->dataCache['table_names'] = array_values(array_map(static fn ($t): string => self::ragnosName((string) $t), $tables));
    }

    public function tableExists(string $tableName, bool $cached = true): bool
    {
        if (!$cached) {
            $query = $this->query($this->_listTables(false, $this->DBPrefix . $tableName));

            return $query !== false && $query->getResultArray() !== [];
        }

        return in_array(self::ragnosName(self::storedName($this->DBPrefix . $tableName)), $this->listTables() ?: [], true);
    }

    protected function _listColumns($table = ''): string
    {
        $name = $table instanceof TableName ? $table->getActualTableName() : (string) $table;
        [$owner, $tableName] = $this->ownerAndTable($name);

        return 'SELECT COLUMN_NAME AS "column_name" FROM ALL_TAB_COLUMNS WHERE OWNER = '
            . $this->escape($owner) . ' AND TABLE_NAME = ' . $this->escape($tableName) . ' ORDER BY COLUMN_ID';
    }

    public function getFieldNames($tableName)
    {
        $names = parent::getFieldNames($tableName);

        return is_array($names) ? array_map(static fn ($n): string => self::ragnosName((string) $n), $names) : $names;
    }

    protected function _fieldData(string $table): array
    {
        [$owner, $tableName] = $this->ownerAndTable($table);

        $sql = 'SELECT COLUMN_NAME AS "name", DATA_TYPE AS "type", CHAR_LENGTH AS "char_length",
                DATA_PRECISION AS "precision", DATA_SCALE AS "scale", DATA_LENGTH AS "data_length",
                DATA_DEFAULT AS "default", NULLABLE AS "nullable", IDENTITY_COLUMN AS "identity",
                CASE WHEN EXISTS (
                    SELECT 1 FROM ALL_CONSTRAINTS C
                    JOIN ALL_CONS_COLUMNS CC ON CC.OWNER = C.OWNER AND CC.CONSTRAINT_NAME = C.CONSTRAINT_NAME
                    WHERE C.CONSTRAINT_TYPE = \'P\' AND C.OWNER = T.OWNER AND C.TABLE_NAME = T.TABLE_NAME
                        AND CC.COLUMN_NAME = T.COLUMN_NAME
                ) THEN 1 ELSE 0 END AS "primary_key"
            FROM ALL_TAB_COLUMNS T
            WHERE OWNER = ' . $this->escape($owner) . ' AND TABLE_NAME = ' . $this->escape($tableName) . '
            ORDER BY COLUMN_ID';

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetFieldData'));
        }

        $retval = [];
        foreach ($query->getResultObject() as $row) {
            $field       = new stdClass();
            $field->name = self::ragnosName((string) $row->name);
            $field->type = (string) $row->type;

            $length            = (int) $row->char_length > 0 ? $row->char_length : $row->precision;
            $field->max_length = $length ?? $row->data_length;
            $field->scale      = $row->scale;
            $field->nullable   = $row->nullable === 'Y';
            $field->default    = $row->default === null ? null : rtrim((string) $row->default);
            $field->identity   = $row->identity === 'YES';
            $field->primary_key = (int) $row->primary_key;
            $retval[]          = $field;
        }

        return $retval;
    }

    protected function _indexData(string $table): array
    {
        [$owner, $tableName] = $this->ownerAndTable($table);

        $sql = 'SELECT AIC.INDEX_NAME AS "index_name", UC.CONSTRAINT_TYPE AS "constraint_type", AIC.COLUMN_NAME AS "column_name"
            FROM ALL_IND_COLUMNS AIC
            LEFT JOIN ALL_CONSTRAINTS UC ON AIC.INDEX_NAME = UC.INDEX_NAME AND AIC.TABLE_NAME = UC.TABLE_NAME AND AIC.TABLE_OWNER = UC.OWNER
            WHERE AIC.TABLE_NAME = ' . $this->escape($tableName) . ' AND AIC.TABLE_OWNER = ' . $this->escape($owner) . '
            ORDER BY UC.CONSTRAINT_TYPE, AIC.INDEX_NAME, AIC.COLUMN_POSITION';

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetIndexData'));
        }

        $types  = ['P' => 'PRIMARY', 'U' => 'UNIQUE'];
        $retVal = [];
        foreach ($query->getResultObject() as $row) {
            $name = (string) $row->index_name;
            if (!isset($retVal[$name])) {
                $retVal[$name]         = new stdClass();
                $retVal[$name]->name   = $name;
                $retVal[$name]->fields = [];
                $retVal[$name]->type   = $types[$row->constraint_type ?? ''] ?? 'INDEX';
            }
            $retVal[$name]->fields[] = self::ragnosName((string) $row->column_name);
        }

        return $retVal;
    }

    protected function _foreignKeyData(string $table): array
    {
        [$owner, $tableName] = $this->ownerAndTable($table);

        $sql = 'SELECT acc.constraint_name AS "constraint_name", acc.table_name AS "table_name",
                acc.column_name AS "column_name", ccu.table_name AS "foreign_table_name",
                accu.column_name AS "foreign_column_name", ac.delete_rule AS "delete_rule"
            FROM all_cons_columns acc
            JOIN all_constraints ac ON acc.owner = ac.owner AND acc.constraint_name = ac.constraint_name
            JOIN all_constraints ccu ON ac.r_owner = ccu.owner AND ac.r_constraint_name = ccu.constraint_name
            JOIN all_cons_columns accu ON accu.owner = ccu.owner AND accu.constraint_name = ccu.constraint_name
                AND accu.position = acc.position AND accu.table_name = ccu.table_name
            WHERE ac.constraint_type = \'R\' AND acc.owner = ' . $this->escape($owner) . '
                AND acc.table_name = ' . $this->escape($tableName) . '
            ORDER BY acc.constraint_name, acc.position';

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetForeignKeyData'));
        }

        $indexes = [];
        foreach ($query->getResultObject() as $row) {
            $name = (string) $row->constraint_name;
            $indexes[$name]['constraint_name']       = $name;
            $indexes[$name]['table_name']            = self::ragnosName((string) $row->table_name);
            $indexes[$name]['column_name'][]         = self::ragnosName((string) $row->column_name);
            $indexes[$name]['foreign_table_name']    = self::ragnosName((string) $row->foreign_table_name);
            $indexes[$name]['foreign_column_name'][] = self::ragnosName((string) $row->foreign_column_name);
            $indexes[$name]['on_delete']             = $row->delete_rule;
            $indexes[$name]['on_update']             = null;
            $indexes[$name]['match']                 = null;
        }

        return $this->foreignKeyDataToObjects($indexes);
    }

    /**
     * Último id generado por una columna IDENTITY (o con DEFAULT secuencia)
     * de la tabla del último INSERT, en esta sesión. 0 si no hay o si el id
     * lo asigna un trigger.
     */
    public function insertID(): int
    {
        $table = (string) $this->lastInsertedTableName;
        if ($table === '') {
            return 0;
        }

        $default = null;
        foreach ($this->_fieldData($table) as $field) {
            if ($field->default !== null && stripos($field->default, 'nextval') !== false) {
                $default = $field->default;
                break;
            }
        }
        if ($default === null) {
            return 0;
        }

        // Oracle guarda el DEFAULT como "DUEÑO"."SECUENCIA"."NEXTVAL" (o como se escribió).
        $currval = (string) preg_replace('/"?nextval"?\s*$/i', 'CURRVAL', trim($default));
        if (preg_match('/^[\w$#".]+\.CURRVAL$/', $currval) !== 1) {
            return 0;
        }

        try {
            $row = $this->query('SELECT ' . $currval . ' AS "id" FROM DUAL');
            $row = $row === false ? null : $row->getRow();
        } catch (\Throwable) {
            return 0;
        }

        return (int) ($row->id ?? 0);
    }
}
