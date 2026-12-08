<?php

namespace Ragnos\Database\OCI8;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\OCI8\Connection as BaseOCI8Connection;
use CodeIgniter\Database\TableName;
use Ragnos\Database\OracleNames;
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
 *   entrega en minúsculas; las demás, tal cual (ver Result). Si la
 *   aplicación escribió ese nombre en MAYÚSCULAS (MSRP, SPRIDEN_PIDM),
 *   la clave se entrega en MAYÚSCULAS.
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

    /** Nombre tal como lo guarda Oracle (ver {@see OracleNames}). */
    public static function storedName(string $name): string
    {
        return OracleNames::stored($name);
    }

    /** @see OracleNames::rememberUpper() */
    public static function rememberUpperName(string $name): void
    {
        OracleNames::rememberUpper($name);
    }

    /** @internal Para las pruebas. */
    public static function forgetUpperNames(): void
    {
        OracleNames::forgetUpper();
    }

    /** Nombre tal como lo ve Ragnos (ver {@see OracleNames}). */
    public static function ragnosName(string $name): string
    {
        return OracleNames::ragnos($name);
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

    /** @see OracleNames::foldQuoted() */
    public static function foldQuoted(string $sql): string
    {
        return OracleNames::foldQuoted($sql);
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

        if (str_contains($tableName, '.')) {
            // Tabla de otro esquema ("saturn.spriden"): tabla o vista visible para el usuario.
            [$owner, $name] = $this->ownerAndTable($tableName);
            $rows           = $this->dictionary(
                'SELECT 1 AS X FROM ALL_TABLES WHERE OWNER = :o AND TABLE_NAME = :t
                 UNION ALL SELECT 1 FROM ALL_VIEWS WHERE OWNER = :o2 AND VIEW_NAME = :t2',
                [':o' => $owner, ':t' => $name, ':o2' => $owner, ':t2' => $name]
            );

            return $rows !== [];
        }

        return in_array(self::ragnosName(self::storedName($this->DBPrefix . $tableName)), $this->listTables() ?: [], true);
    }

    /**
     * Tabla de un INSERT, con su dueño si lo lleva ("SATURN"."SPRIDEN" →
     * SATURN.SPRIDEN), para que insertID() lea el DEFAULT de la tabla correcta.
     */
    public function parseInsertTableName(string $sql): string
    {
        $sql = (string) preg_replace(['/\/\*(.|\n)*?\*\//m', '/--.+/'], '', $sql);
        if (!str_starts_with(strtoupper(ltrim($sql)), 'INSERT')) {
            return '';
        }
        if (preg_match('/(?is)\binto\s+("(?:[^"]|"")+"|[\w$#]+)(?:\s*\.\s*("(?:[^"]|"")+"|[\w$#]+))?/', $sql, $m) !== 1) {
            return '';
        }
        $part = static fn (string $p): string => str_starts_with($p, '"') ? str_replace('""', '"', substr($p, 1, -1)) : strtoupper($p);
        $name = $part($m[1]);

        return isset($m[2]) && $m[2] !== '' ? $name . '.' . $part($m[2]) : $name;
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

    /**
     * Consulta al diccionario con variables enlazadas. Oracle analiza una
     * consulta nueva al diccionario en cerca de un segundo; con el nombre de
     * la tabla como literal, cada tabla era una consulta nueva y cada
     * formulario tardaba segundos. Con :variables se analiza una sola vez.
     *
     * @param array<string, string> $binds
     *
     * @return list<array<string, mixed>>
     */
    private function dictionary(string $sql, array $binds): array
    {
        if ($this->connID === false) {
            $this->initialize();
        }
        $stmt = oci_parse($this->connID, $sql);
        if ($stmt === false) {
            throw new DatabaseException('Oracle: ' . (oci_error($this->connID)['message'] ?? 'parse error'));
        }
        foreach (array_keys($binds) as $name) {
            oci_bind_by_name($stmt, $name, $binds[$name]);
        }
        if (!@oci_execute($stmt, OCI_DEFAULT)) {
            $error = oci_error($stmt);
            oci_free_statement($stmt);
            throw new DatabaseException('Oracle: ' . ($error['message'] ?? 'execute error'));
        }
        oci_fetch_all($stmt, $rows, 0, -1, OCI_FETCHSTATEMENT_BY_ROW | OCI_ASSOC | OCI_RETURN_NULLS);
        oci_free_statement($stmt);

        return $rows;
    }

    /** ¿La tabla es del usuario de la conexión? Las vistas USER_* son más rápidas que ALL_*. */
    private function ownsSchema(string $owner): bool
    {
        return $owner === strtoupper((string) $this->username);
    }

    protected function _fieldData(string $table): array
    {
        [$owner, $tableName] = $this->ownerAndTable($table);
        $own   = $this->ownsSchema($owner);
        $binds = $own ? [':t' => $tableName] : [':o' => $owner, ':t' => $tableName];

        try {
            $columns = $this->dictionary(
                'SELECT COLUMN_NAME, DATA_TYPE, CHAR_LENGTH, DATA_PRECISION, DATA_SCALE, DATA_LENGTH,
                        DATA_DEFAULT, NULLABLE, IDENTITY_COLUMN
                 FROM ' . ($own ? 'USER_TAB_COLUMNS WHERE TABLE_NAME = :t' : 'ALL_TAB_COLUMNS WHERE OWNER = :o AND TABLE_NAME = :t') . '
                 ORDER BY COLUMN_ID',
                $binds
            );
            $primary = array_column($this->constraintColumns($owner, $tableName, "'P'"), 'COLUMN_NAME');
        } catch (\Throwable $e) {
            throw new DatabaseException(lang('Database.failGetFieldData') . ' ' . $e->getMessage());
        }

        $retval = [];
        foreach ($columns as $row) {
            $field       = new stdClass();
            $field->name = self::ragnosName((string) $row['COLUMN_NAME']);
            $field->type = (string) $row['DATA_TYPE'];

            $length            = (int) $row['CHAR_LENGTH'] > 0 ? $row['CHAR_LENGTH'] : $row['DATA_PRECISION'];
            $field->max_length = $length ?? $row['DATA_LENGTH'];
            $field->scale      = $row['DATA_SCALE'];
            $field->nullable   = $row['NULLABLE'] === 'Y';
            $field->default    = $row['DATA_DEFAULT'] === null ? null : rtrim((string) $row['DATA_DEFAULT']);
            $field->identity   = $row['IDENTITY_COLUMN'] === 'YES';
            $field->primary_key = in_array($row['COLUMN_NAME'], $primary, true) ? 1 : 0;
            $retval[]          = $field;
        }

        return $retval;
    }

    /**
     * Columnas de las restricciones de la tabla de los tipos dados ('P', 'U', 'R').
     *
     * @return list<array<string, mixed>>
     */
    private function constraintColumns(string $owner, string $tableName, string $types): array
    {
        $own = $this->ownsSchema($owner);

        return $this->dictionary(
            'SELECT C.CONSTRAINT_NAME, C.CONSTRAINT_TYPE, C.INDEX_NAME, C.R_OWNER, C.R_CONSTRAINT_NAME, C.DELETE_RULE,
                    CC.COLUMN_NAME, CC.POSITION
             FROM ' . ($own ? 'USER_CONSTRAINTS C JOIN USER_CONS_COLUMNS CC ON CC.CONSTRAINT_NAME = C.CONSTRAINT_NAME' : 'ALL_CONSTRAINTS C JOIN ALL_CONS_COLUMNS CC ON CC.OWNER = C.OWNER AND CC.CONSTRAINT_NAME = C.CONSTRAINT_NAME') . '
             WHERE C.TABLE_NAME = :t AND C.CONSTRAINT_TYPE IN (' . $types . ')' . ($own ? '' : ' AND C.OWNER = :o') . '
             ORDER BY C.CONSTRAINT_TYPE, C.CONSTRAINT_NAME, CC.POSITION',
            $own ? [':t' => $tableName] : [':o' => $owner, ':t' => $tableName]
        );
    }

    protected function _indexData(string $table): array
    {
        [$owner, $tableName] = $this->ownerAndTable($table);
        $own = $this->ownsSchema($owner);

        try {
            $columns = $this->dictionary(
                'SELECT INDEX_NAME, COLUMN_NAME FROM ' . ($own ? 'USER_IND_COLUMNS WHERE TABLE_NAME = :t' : 'ALL_IND_COLUMNS WHERE TABLE_OWNER = :o AND TABLE_NAME = :t') . '
                 ORDER BY INDEX_NAME, COLUMN_POSITION',
                $own ? [':t' => $tableName] : [':o' => $owner, ':t' => $tableName]
            );
            $types = [];
            foreach ($this->constraintColumns($owner, $tableName, "'P', 'U'") as $row) {
                $types[(string) ($row['INDEX_NAME'] ?? $row['CONSTRAINT_NAME'])] = $row['CONSTRAINT_TYPE'] === 'P' ? 'PRIMARY' : 'UNIQUE';
            }
        } catch (\Throwable $e) {
            throw new DatabaseException(lang('Database.failGetIndexData') . ' ' . $e->getMessage());
        }

        $retVal = [];
        foreach ($columns as $row) {
            $name = (string) $row['INDEX_NAME'];
            if (!isset($retVal[$name])) {
                $retVal[$name]         = new stdClass();
                $retVal[$name]->name   = $name;
                $retVal[$name]->fields = [];
                $retVal[$name]->type   = $types[$name] ?? 'INDEX';
            }
            $retVal[$name]->fields[] = self::ragnosName((string) $row['COLUMN_NAME']);
        }
        // Primero la clave primaria, como en los otros drivers.
        uasort($retVal, static fn ($a, $b): int => ($b->type === 'PRIMARY') <=> ($a->type === 'PRIMARY'));

        return $retVal;
    }

    protected function _foreignKeyData(string $table): array
    {
        [$owner, $tableName] = $this->ownerAndTable($table);

        try {
            $rows = $this->dictionary(
                'SELECT acc.CONSTRAINT_NAME, acc.COLUMN_NAME, ccu.TABLE_NAME AS FOREIGN_TABLE_NAME,
                        accu.COLUMN_NAME AS FOREIGN_COLUMN_NAME, ac.DELETE_RULE
                 FROM ALL_CONSTRAINTS ac
                 JOIN ALL_CONS_COLUMNS acc ON acc.OWNER = ac.OWNER AND acc.CONSTRAINT_NAME = ac.CONSTRAINT_NAME
                 JOIN ALL_CONSTRAINTS ccu ON ccu.OWNER = ac.R_OWNER AND ccu.CONSTRAINT_NAME = ac.R_CONSTRAINT_NAME
                 JOIN ALL_CONS_COLUMNS accu ON accu.OWNER = ccu.OWNER AND accu.CONSTRAINT_NAME = ccu.CONSTRAINT_NAME
                     AND accu.POSITION = acc.POSITION
                 WHERE ac.CONSTRAINT_TYPE = \'R\' AND ac.OWNER = :o AND ac.TABLE_NAME = :t
                 ORDER BY acc.CONSTRAINT_NAME, acc.POSITION',
                [':o' => $owner, ':t' => $tableName]
            );
        } catch (\Throwable $e) {
            throw new DatabaseException(lang('Database.failGetForeignKeyData') . ' ' . $e->getMessage());
        }

        $indexes = [];
        foreach ($rows as $row) {
            $name = (string) $row['CONSTRAINT_NAME'];
            $indexes[$name]['constraint_name']       = $name;
            $indexes[$name]['table_name']            = self::ragnosName($tableName);
            $indexes[$name]['column_name'][]         = self::ragnosName((string) $row['COLUMN_NAME']);
            $indexes[$name]['foreign_table_name']    = self::ragnosName((string) $row['FOREIGN_TABLE_NAME']);
            $indexes[$name]['foreign_column_name'][] = self::ragnosName((string) $row['FOREIGN_COLUMN_NAME']);
            $indexes[$name]['on_delete']             = $row['DELETE_RULE'];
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
