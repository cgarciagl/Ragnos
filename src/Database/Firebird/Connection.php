<?php

namespace Ragnos\Database\Firebird;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\TableName;
use PDO;
use PDOException;
use Ragnos\Database\OracleNames;
use stdClass;

/**
 * Conexión a Firebird (3.0 o superior) para Ragnos, sobre la extensión
 * pdo_firebird de PHP. CodeIgniter 4 no trae driver para Firebird. Se activa
 * en el .env con:
 *
 *     database.default.DBDriver = Ragnos\Database\Firebird
 *     database.default.hostname = localhost
 *     database.default.port     = 3050
 *     database.default.database = /ruta/en/el/servidor/ragnos.fdb   (o un alias)
 *
 * Regla de nombres: la misma que Oracle (ver docs/plans/oracle.md, D2, y
 * {@see OracleNames}). Firebird también guarda en MAYÚSCULAS los nombres
 * creados sin comillas:
 *
 * - Un nombre escrito todo en minúsculas en Ragnos (gen_usuarios) se cita
 *   como "GEN_USUARIOS".
 * - Cualquier otro nombre (customerNumber) se cita tal cual.
 * - En las filas, una clave toda en MAYÚSCULAS (TOTAL, USU_LOGIN) llega en
 *   minúsculas; las demás, tal cual.
 *
 * Transacciones: pdo_firebird (PHP 8.2/8.3) no respeta beginTransaction()
 * en modo autocommit (las escrituras se confirmaban igual y los SAVEPOINT
 * "no existían"). El driver apaga el autocommit de PDO y abre él mismo una
 * transacción corta para cada sentencia que corre fuera de una transacción
 * de CodeIgniter. Por eso los resultados se leen completos antes de
 * confirmar (ver ResultSet).
 *
 * Último id: el Builder agrega "RETURNING <clave>" a cada INSERT de una
 * tabla con clave primaria de una columna; sirve para IDENTITY y también
 * para el generador + trigger de las bases heredadas.
 */
class Connection extends BaseConnection
{
    public $DBDriver = 'Firebird';

    /** @var string */
    public $escapeChar = '"';

    /** @var string */
    public $likeEscapeStr = " ESCAPE '%s' ";

    /** @var string */
    public $likeEscapeChar = '!';

    /** Último id devuelto por un INSERT ... RETURNING. */
    protected int|string $lastInsertId = 0;

    /** Filas afectadas por la última sentencia. */
    protected int $lastAffectedRows = 0;

    /** @var array{code: int|string, message: string} */
    protected array $lastError = ['code' => 0, 'message' => ''];

    /**
     * Literales más largos que esto se envían como parámetros: Firebird
     * limita el tamaño de un literal de texto (32 KB) y el de la sentencia
     * (64 KB en 3.0).
     */
    public const LONG_LITERAL_BYTES = 30000;

    public function __construct(array $params)
    {
        $params += ['DSN' => '', 'database' => '', 'hostname' => '', 'port' => ''];
        foreach (['DSN', 'database', 'hostname'] as $key) {
            $params[$key] = (string) ($params[$key] ?? '');
        }
        $charset = strtoupper((string) ($params['charset'] ?? ''));
        if ($charset === '' || $charset === 'UTF-8' || str_starts_with($charset, 'UTF8')) {
            $params['charset'] = 'UTF8';
        }
        parent::__construct($params);
    }

    /** Ragnos pregunta por 'Firebird', aunque el driver sea esta clase. */
    public function getPlatform(): string
    {
        return 'Firebird';
    }

    // ------------------------------------------------------------------
    // Conexión
    // ------------------------------------------------------------------

    /** DSN de PDO: firebird:dbname=host/puerto:ruta;charset=UTF8;dialect=3 */
    public function buildDSN(): string
    {
        if ($this->DSN !== '' && str_starts_with(strtolower($this->DSN), 'firebird:')) {
            return $this->DSN;
        }

        $dbname = (string) $this->database;
        if ($this->hostname !== '') {
            $port   = (string) $this->port !== '' && (int) $this->port > 0 ? '/' . (int) $this->port : '';
            $dbname = $this->hostname . $port . ':' . $dbname;
        }

        return 'firebird:dbname=' . $dbname . ';charset=' . $this->charset . ';dialect=3';
    }

    public function connect(bool $persistent = false)
    {
        if (!extension_loaded('pdo_firebird')) {
            throw new DatabaseException('Firebird: falta la extensión pdo_firebird de PHP.');
        }

        try {
            $pdo = $this->open($persistent);
            if ($persistent && !$this->isAlive($pdo)) {
                // La conexión guardada era de antes de un reinicio de Firebird.
                $pdo = $this->open(false);
            }
            $this->bindLegacyTypes($pdo);

            return $pdo;
        } catch (PDOException $e) {
            $message = str_replace([(string) $this->password], '****', $e->getMessage());

            throw new DatabaseException('Firebird: ' . $message, (int) $e->getCode(), $e);
        }
    }

    private function open(bool $persistent): PDO
    {
        return new PDO($this->buildDSN(), $this->username, $this->password, [
            PDO::ATTR_ERRMODE           => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_AUTOCOMMIT        => false,
            PDO::ATTR_PERSISTENT        => $persistent,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
    }

    /** ¿Responde una conexión persistente? De paso cierra lo que haya quedado abierto. */
    private function isAlive(PDO $pdo): bool
    {
        try {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->beginTransaction();
            $pdo->query('SELECT 1 FROM RDB$DATABASE')->fetchAll();
            $pdo->commit();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Firebird 4+ promueve SUM(DECIMAL) a INT128 y tiene DECFLOAT y tipos con
     * zona horaria que libfbclient 3 / pdo_firebird rechazan con -204 ("Data
     * type unknown"). LEGACY los entrega como texto exacto. Dura lo que dure la
     * conexión: una persistente que ya lo tiene no lo repite.
     */
    private function bindLegacyTypes(PDO $pdo): void
    {
        try {
            $pdo->beginTransaction();
            $done = $pdo->query("SELECT RDB\$GET_CONTEXT('USER_SESSION', 'RAGNOS_BIND') FROM RDB\$DATABASE")->fetchColumn();
            if ($done !== '1') {
                $pdo->exec('SET BIND OF INT128 TO LEGACY');
                $pdo->exec('SET BIND OF DECFLOAT TO LEGACY');
                $pdo->exec('SET BIND OF TIME WITH TIME ZONE TO LEGACY');
                $pdo->exec('SET BIND OF TIMESTAMP WITH TIME ZONE TO LEGACY');
                $pdo->query("SELECT RDB\$SET_CONTEXT('USER_SESSION', 'RAGNOS_BIND', '1') FROM RDB\$DATABASE")->fetchAll();
            }
            $pdo->commit();
        } catch (\Throwable) {
            if ($pdo->inTransaction()) {
                try {
                    $pdo->rollBack();
                } catch (\Throwable) {
                }
            }
        }
    }

    public function reconnect()
    {
        $this->close();
        $this->initialize();
    }

    protected function _close()
    {
        if ($this->connID instanceof PDO && $this->connID->inTransaction()) {
            try {
                $this->connID->rollBack();
            } catch (\Throwable) {
            }
        }
        $this->connID = false;
    }

    public function setDatabase(string $databaseName): bool
    {
        return false;
    }

    public function getVersion(): string
    {
        if (isset($this->dataCache['version'])) {
            return $this->dataCache['version'];
        }

        $rows = $this->dictionary("SELECT RDB\$GET_CONTEXT('SYSTEM', 'ENGINE_VERSION') AS V FROM RDB\$DATABASE");

        return $this->dataCache['version'] = (string) ($rows[0]['V'] ?? '');
    }

    // ------------------------------------------------------------------
    // Ejecución
    // ------------------------------------------------------------------

    protected function execute(string $sql)
    {
        $this->lastAffectedRows = 0;
        $this->lastError        = ['code' => 0, 'message' => ''];

        $pdo = $this->connID;
        if (!$pdo instanceof PDO) {
            return false;
        }

        $own = !$pdo->inTransaction();

        try {
            if ($own) {
                $pdo->beginTransaction();
            }

            $result = $this->run($pdo, $sql);

            if ($own) {
                $pdo->commit();
            }

            if (preg_match('/^\s*(CREATE|RECREATE|ALTER|DROP)\b/i', $sql) === 1) {
                $this->resetDataCache();
            }

            return $result;
        } catch (PDOException $e) {
            if ($own && $pdo->inTransaction()) {
                try {
                    $pdo->rollBack();
                } catch (\Throwable) {
                }
            }
            $this->lastError = ['code' => $e->errorInfo[1] ?? $e->getCode(), 'message' => self::cleanMessage($e->getMessage())];
            log_message('error', $this->lastError['message']);
            if ($this->DBDebug) {
                throw new DatabaseException($this->lastError['message'], (int) $this->lastError['code'], $e);
            }
        }

        return false;
    }

    /** Ejecuta y lee todo el resultado (ver la nota de transacciones). */
    private function run(PDO $pdo, string $sql): ResultSet
    {
        $binds = [];
        if (strlen($sql) > self::LONG_LITERAL_BYTES) {
            [$sql, $binds] = self::extractLongLiterals($sql);
        }

        if ($binds === []) {
            $stmt = $pdo->query($sql);
        } else {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($binds);
        }

        $set = ResultSet::fromStatement($stmt, $sql, $this->fullColumnName(...));
        $this->lastAffectedRows = $set->affectedRows;

        if ($set->columns !== [] && preg_match('/^\s*(INSERT|UPDATE\s+OR\s+INSERT)\b/i', $sql) === 1 && isset($set->rows[0][0])) {
            $this->lastInsertId = $set->rows[0][0];
        }

        return $set;
    }

    /**
     * Cambia cada literal '...' de más de LONG_LITERAL_BYTES por un "?".
     *
     * @return array{0: string, 1: list<string>} [SQL, valores]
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
                $values[] = str_replace("''", "'", substr($literal, 1, -1));
                $out .= '?';
            } else {
                $out .= $literal;
            }
            $i = $end;
        }

        return [$out, $values];
    }

    /** Quita el prefijo de PDO y los espacios de relleno del mensaje. */
    public static function cleanMessage(string $message): string
    {
        $message = (string) preg_replace('/^SQLSTATE\[\w+\]:\s*General error:\s*/', '', $message);

        return trim((string) preg_replace('/\s+/', ' ', $message));
    }

    public function isWriteType($sql): bool
    {
        // En Firebird, lo que empieza con WITH siempre es una lectura. CodeIgniter
        // tomaba por escritura el «CHARACTER SET UTF8» de las búsquedas, y buscar
        // en un RQueryController fallaba.
        if (preg_match('/^\s*WITH\s/i', (string) $sql) === 1) {
            return false;
        }

        if (parent::isWriteType($sql)) {
            return true;
        }

        return (bool) preg_match('/^\s*(INSERT\s+INTO|UPDATE\s+OR\s+INSERT|EXECUTE\s+BLOCK|RECREATE)\b/is', (string) $sql);
    }

    public function affectedRows(): int
    {
        return $this->lastAffectedRows;
    }

    public function error(): array
    {
        return $this->lastError;
    }

    /** Último id de un INSERT ... RETURNING (0 si no hubo). */
    public function insertID()
    {
        return is_numeric($this->lastInsertId) ? (int) $this->lastInsertId : $this->lastInsertId;
    }

    // ------------------------------------------------------------------
    // Transacciones
    // ------------------------------------------------------------------

    protected function _transBegin(): bool
    {
        $pdo = $this->connID;
        if (!$pdo instanceof PDO) {
            return false;
        }
        if ($pdo->inTransaction()) {
            return true;
        }

        return $pdo->beginTransaction();
    }

    protected function _transCommit(): bool
    {
        $pdo = $this->connID;

        return $pdo instanceof PDO && (!$pdo->inTransaction() || $pdo->commit());
    }

    protected function _transRollback(): bool
    {
        $pdo = $this->connID;

        return $pdo instanceof PDO && (!$pdo->inTransaction() || $pdo->rollBack());
    }

    // ------------------------------------------------------------------
    // Escapes y nombres
    // ------------------------------------------------------------------

    protected function _escapeString(string $str): string
    {
        return str_replace("'", "''", remove_invisible_characters($str, false));
    }

    /** Nombre tal como lo guarda Firebird (ver {@see OracleNames}). */
    public static function storedName(string $name): string
    {
        return OracleNames::stored($name);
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

        return OracleNames::foldQuoted($escaped);
    }

    protected function _disableForeignKeyChecks()
    {
        return '';
    }

    protected function _enableForeignKeyChecks()
    {
        return '';
    }

    public function disableForeignKeyChecks()
    {
        return true;
    }

    public function enableForeignKeyChecks()
    {
        return true;
    }

    // ------------------------------------------------------------------
    // Metadatos
    // ------------------------------------------------------------------

    /**
     * Consulta a las tablas de sistema RDB$ con parámetros, en una
     * transacción propia si no hay una abierta.
     *
     * @param list<mixed> $binds
     *
     * @return list<array<string, mixed>>
     */
    public function dictionary(string $sql, array $binds = []): array
    {
        if (!$this->connID instanceof PDO) {
            $this->initialize();
        }
        $pdo = $this->connID;
        $own = !$pdo->inTransaction();

        try {
            if ($own) {
                $pdo->beginTransaction();
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($binds);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            if ($own) {
                $pdo->commit();
            }
        } catch (PDOException $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw new DatabaseException('Firebird: ' . self::cleanMessage($e->getMessage()), 0, $e);
        }

        foreach ($rows as &$row) {
            foreach ($row as $key => $value) {
                if (is_string($value)) {
                    $row[$key] = rtrim($value);
                }
            }
        }

        return $rows;
    }

    /**
     * Nombre completo de la columna que empieza así, o null si no hay una sola
     * (ver ResultSet::fullNames()).
     *
     * @internal
     */
    public function fullColumnName(string $start): ?string
    {
        if (!mb_check_encoding($start, 'UTF-8')) {
            return null;
        }
        $key = 'fb_long_' . $start;
        if (!array_key_exists($key, $this->dataCache)) {
            try {
                $rows = $this->dictionary(
                    'SELECT DISTINCT RDB$FIELD_NAME AS N FROM RDB$RELATION_FIELDS WHERE RDB$FIELD_NAME STARTING WITH CAST(? AS VARCHAR(63))',
                    [$start]
                );
            } catch (DatabaseException) {
                return null;
            }
            $this->dataCache[$key] = count($rows) === 1 ? (string) $rows[0]['N'] : null;
        }

        return $this->dataCache[$key];
    }

    /** Nombre de tabla en la forma de Firebird ("GEN_USUARIOS", "Clientes"). */
    private function storedTable(string $table): string
    {
        $table = trim($table);
        if (str_starts_with($table, '"') && str_ends_with($table, '"')) {
            return str_replace('""', '"', substr($table, 1, -1));
        }

        return self::storedName($this->DBPrefix . $table);
    }

    protected function _listTables(bool $prefixLimit = false, ?string $tableName = null): string
    {
        $sql = 'SELECT TRIM(RDB$RELATION_NAME) AS "table_name" FROM RDB$RELATIONS WHERE COALESCE(RDB$SYSTEM_FLAG, 0) = 0';

        if ($tableName !== null) {
            return $sql . ' AND RDB$RELATION_NAME = ' . $this->escape(self::storedName($tableName));
        }

        if ($prefixLimit && $this->DBPrefix !== '') {
            return $sql . " AND RDB\$RELATION_NAME LIKE '" . $this->escapeLikeString(self::storedName($this->DBPrefix)) . "%' "
                . sprintf($this->likeEscapeStr, $this->likeEscapeChar);
        }

        return $sql . ' ORDER BY 1';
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
        $name = $this->storedTable($tableName);
        if ($cached && isset($this->dataCache['firebird_tables'][$name])) {
            return true;
        }
        $rows = $this->dictionary('SELECT 1 AS X FROM RDB$RELATIONS WHERE RDB$RELATION_NAME = ?', [$name]);
        // Solo se recuerda que sí existe; un CREATE o un DROP borran la memoria.
        if ($rows !== []) {
            $this->dataCache['firebird_tables'][$name] = true;
        }

        return $rows !== [];
    }

    protected function _listColumns($table = ''): string
    {
        $name = $table instanceof TableName ? $table->getActualTableName() : (string) $table;

        return 'SELECT TRIM(RDB$FIELD_NAME) AS "column_name" FROM RDB$RELATION_FIELDS WHERE RDB$RELATION_NAME = '
            . $this->escape($this->storedTable($name)) . ' ORDER BY RDB$FIELD_POSITION';
    }

    public function getFieldNames($tableName)
    {
        $names = parent::getFieldNames($tableName);

        return is_array($names) ? array_map(static fn ($n): string => self::ragnosName((string) $n), $names) : $names;
    }

    /** Nombre del tipo de Firebird a partir de RDB$FIELDS. */
    public static function typeName(array $row): string
    {
        $type    = (int) $row['FIELD_TYPE'];
        $subType = (int) ($row['FIELD_SUB_TYPE'] ?? 0);
        $scale   = (int) ($row['FIELD_SCALE'] ?? 0);

        if (in_array($type, [7, 8, 16, 26], true) && ($subType === 1 || $subType === 2 || $scale < 0)) {
            return $subType === 2 ? 'DECIMAL' : 'NUMERIC';
        }

        return match ($type) {
            7       => 'SMALLINT',
            8       => 'INTEGER',
            10      => 'FLOAT',
            12      => 'DATE',
            13      => 'TIME',
            14      => 'CHAR',
            16      => 'BIGINT',
            23      => 'BOOLEAN',
            24, 25  => 'DECFLOAT',
            26      => 'INT128',
            27      => 'DOUBLE PRECISION',
            28      => 'TIME WITH TIME ZONE',
            29      => 'TIMESTAMP WITH TIME ZONE',
            35      => 'TIMESTAMP',
            37      => 'VARCHAR',
            261     => $subType === 1 ? 'BLOB SUB_TYPE TEXT' : 'BLOB',
            default => 'UNKNOWN',
        };
    }

    /**
     * Columnas de la tabla con su tipo, nulabilidad, valor por omisión,
     * IDENTITY y la clave primaria.
     *
     * @return list<array<string, mixed>>
     */
    private function columnRows(string $table): array
    {
        return $this->dictionary(
            'SELECT RF.RDB$FIELD_NAME AS NAME, F.RDB$FIELD_TYPE AS FIELD_TYPE, F.RDB$FIELD_SUB_TYPE AS FIELD_SUB_TYPE,
                    F.RDB$FIELD_SCALE AS FIELD_SCALE, F.RDB$FIELD_PRECISION AS FIELD_PRECISION,
                    F.RDB$FIELD_LENGTH AS FIELD_LENGTH, F.RDB$CHARACTER_LENGTH AS CHARLEN,
                    COALESCE(RF.RDB$NULL_FLAG, F.RDB$NULL_FLAG, 0) AS NOT_NULL,
                    CAST(COALESCE(RF.RDB$DEFAULT_SOURCE, F.RDB$DEFAULT_SOURCE) AS VARCHAR(1000)) AS DEFAULT_SOURCE,
                    RF.RDB$IDENTITY_TYPE AS IDENTITY_TYPE
             FROM RDB$RELATION_FIELDS RF
             JOIN RDB$FIELDS F ON F.RDB$FIELD_NAME = RF.RDB$FIELD_SOURCE
             WHERE RF.RDB$RELATION_NAME = ?
             ORDER BY RF.RDB$FIELD_POSITION',
            [$this->storedTable($table)]
        );
    }

    /**
     * Columnas de las restricciones de la tabla de un tipo ('PRIMARY KEY',
     * 'UNIQUE', 'FOREIGN KEY'), en orden.
     *
     * @return list<array<string, mixed>>
     */
    private function constraintColumns(string $table, string $type): array
    {
        return $this->dictionary(
            'SELECT RC.RDB$CONSTRAINT_NAME AS CONSTRAINT_NAME, RC.RDB$INDEX_NAME AS INDEX_NAME, S.RDB$FIELD_NAME AS COLUMN_NAME
             FROM RDB$RELATION_CONSTRAINTS RC
             JOIN RDB$INDEX_SEGMENTS S ON S.RDB$INDEX_NAME = RC.RDB$INDEX_NAME
             WHERE RC.RDB$RELATION_NAME = ? AND RC.RDB$CONSTRAINT_TYPE = ?
             ORDER BY RC.RDB$CONSTRAINT_NAME, S.RDB$FIELD_POSITION',
            [$this->storedTable($table), $type]
        );
    }

    /**
     * Columnas que llena un trigger BEFORE INSERT con un generador (GEN_ID o
     * NEXT VALUE FOR): el autonumérico de las bases heredadas.
     *
     * @return array<string, true> nombre de Firebird => true
     */
    private function triggerFilledColumns(string $table, array $columns): array
    {
        try {
            $triggers = $this->dictionary(
                'SELECT CAST(RDB$TRIGGER_SOURCE AS VARCHAR(8000)) AS SRC FROM RDB$TRIGGERS
                 WHERE RDB$RELATION_NAME = ? AND RDB$TRIGGER_TYPE IN (1, 17, 25, 113) AND COALESCE(RDB$TRIGGER_INACTIVE, 0) = 0',
                [$this->storedTable($table)]
            );
        } catch (\Throwable) {
            return [];
        }

        $filled = [];
        foreach ($triggers as $trigger) {
            $source = (string) ($trigger['SRC'] ?? '');
            if (preg_match('/\b(GEN_ID|NEXT\s+VALUE\s+FOR)\b/i', $source) !== 1) {
                continue;
            }
            foreach ($columns as $column) {
                $quoted = preg_quote($column, '/');
                if (preg_match('/\bNEW\s*\.\s*("' . $quoted . '"|' . $quoted . ')\s*=/i', $source) === 1) {
                    $filled[$column] = true;
                }
            }
        }

        return $filled;
    }

    /**
     * Columnas SMALLINT con restricción CHECK (col IN (0, 1)) o (1, 0):
     * convención de interruptores en Firebird (como NUMBER(1) en Oracle).
     *
     * @param list<string> $smallintColumns nombres en forma de Firebird
     *
     * @return array<string, true>
     */
    private function checkBooleanColumns(string $table, array $smallintColumns): array
    {
        if ($smallintColumns === []) {
            return [];
        }

        try {
            $checks = $this->dictionary(
                "SELECT CAST(T.RDB\$TRIGGER_SOURCE AS VARCHAR(2000)) AS SRC
                 FROM RDB\$RELATION_CONSTRAINTS RC
                 JOIN RDB\$CHECK_CONSTRAINTS CC ON CC.RDB\$CONSTRAINT_NAME = RC.RDB\$CONSTRAINT_NAME
                 JOIN RDB\$TRIGGERS T ON T.RDB\$TRIGGER_NAME = CC.RDB\$TRIGGER_NAME
                 WHERE RC.RDB\$RELATION_NAME = ? AND RC.RDB\$CONSTRAINT_TYPE = 'CHECK'",
                [$this->storedTable($table)]
            );
        } catch (\Throwable) {
            return [];
        }

        $booleans = [];
        foreach ($checks as $check) {
            $source = (string) ($check['SRC'] ?? '');
            foreach ($smallintColumns as $column) {
                $quoted = preg_quote($column, '/');
                if (preg_match('/\b("' . $quoted . '"|' . $quoted . ')\s+IN\s*\(\s*(?:0\s*,\s*1|1\s*,\s*0)\s*\)/i', $source) === 1) {
                    $booleans[$column] = true;
                }
            }
        }

        return $booleans;
    }

    protected function _fieldData(string $table): array
    {
        try {
            $columns   = $this->columnRows($table);
            $primary   = array_column($this->constraintColumns($table, 'PRIMARY KEY'), 'COLUMN_NAME');
            $byTrigger = $primary === [] ? [] : $this->triggerFilledColumns($table, $primary);
            $smallints = [];
            foreach ($columns as $row) {
                if (self::typeName($row) === 'SMALLINT') {
                    $smallints[] = (string) $row['NAME'];
                }
            }
            $checkBooleans = $this->checkBooleanColumns($table, $smallints);
        } catch (\Throwable $e) {
            throw new DatabaseException(lang('Database.failGetFieldData') . ' ' . $e->getMessage());
        }

        $retval = [];
        foreach ($columns as $row) {
            $name        = (string) $row['NAME'];
            $field       = new stdClass();
            $field->name = self::ragnosName($name);
            $field->type = self::typeName($row);

            $scale = (int) $row['FIELD_SCALE'];
            if (in_array($field->type, ['NUMERIC', 'DECIMAL'], true)) {
                $field->max_length = (int) $row['FIELD_PRECISION'];
                $field->scale      = -$scale;
            } elseif (in_array($field->type, ['CHAR', 'VARCHAR'], true)) {
                $field->max_length = (int) ($row['CHARLEN'] ?? 0) ?: (int) $row['FIELD_LENGTH'];
                $field->scale      = null;
            } else {
                $field->max_length = (int) $row['FIELD_LENGTH'];
                $field->scale      = null;
            }

            $default = $row['DEFAULT_SOURCE'];
            if ($default !== null) {
                $default = trim((string) preg_replace('/^\s*DEFAULT\s+/i', '', (string) $default));
                if (preg_match("/^'(.*)'$/s", $default, $m) === 1) {
                    $default = str_replace("''", "'", $m[1]);
                }
            }

            $field->nullable    = (int) $row['NOT_NULL'] === 0;
            $field->default     = $default;
            $field->identity    = $row['IDENTITY_TYPE'] !== null || isset($byTrigger[$name]);
            $field->is_boolean  = isset($checkBooleans[$name]);
            $field->primary_key = in_array($name, $primary, true) ? 1 : 0;
            $retval[]           = $field;
        }

        return $retval;
    }

    protected function _indexData(string $table): array
    {
        try {
            $rows = $this->dictionary(
                'SELECT I.RDB$INDEX_NAME AS INDEX_NAME, S.RDB$FIELD_NAME AS COLUMN_NAME, I.RDB$UNIQUE_FLAG AS IS_UNIQUE,
                        RC.RDB$CONSTRAINT_TYPE AS CONSTRAINT_TYPE
                 FROM RDB$INDICES I
                 JOIN RDB$INDEX_SEGMENTS S ON S.RDB$INDEX_NAME = I.RDB$INDEX_NAME
                 LEFT JOIN RDB$RELATION_CONSTRAINTS RC ON RC.RDB$INDEX_NAME = I.RDB$INDEX_NAME
                 WHERE I.RDB$RELATION_NAME = ? AND I.RDB$EXPRESSION_BLR IS NULL
                 ORDER BY I.RDB$INDEX_NAME, S.RDB$FIELD_POSITION',
                [$this->storedTable($table)]
            );
        } catch (\Throwable $e) {
            throw new DatabaseException(lang('Database.failGetIndexData') . ' ' . $e->getMessage());
        }

        $retVal = [];
        foreach ($rows as $row) {
            $name = (string) $row['INDEX_NAME'];
            if (!isset($retVal[$name])) {
                $type = match ((string) $row['CONSTRAINT_TYPE']) {
                    'PRIMARY KEY' => 'PRIMARY',
                    'UNIQUE'      => 'UNIQUE',
                    default       => (int) $row['IS_UNIQUE'] === 1 ? 'UNIQUE' : 'INDEX',
                };
                $retVal[$name]         = new stdClass();
                $retVal[$name]->name   = $name;
                $retVal[$name]->fields = [];
                $retVal[$name]->type   = $type;
            }
            $retVal[$name]->fields[] = self::ragnosName((string) $row['COLUMN_NAME']);
        }
        uasort($retVal, static fn ($a, $b): int => ($b->type === 'PRIMARY') <=> ($a->type === 'PRIMARY'));

        return $retVal;
    }

    /**
     * ¿Hay un índice activo que recorra la tabla en el orden de la columna (o
     * de LOWER(columna), si $lower)? En Firebird cada índice sirve para un solo
     * sentido.
     */
    public function hasOrderIndex(string $table, string $column, bool $lower, bool $descending): bool
    {
        $stored = self::storedName($column);
        $rows   = $this->dictionary(
            'SELECT CAST(I.RDB$EXPRESSION_SOURCE AS VARCHAR(500)) AS SRC, S.RDB$FIELD_NAME AS COLUMN_NAME
             FROM RDB$INDICES I
             LEFT JOIN RDB$INDEX_SEGMENTS S ON S.RDB$INDEX_NAME = I.RDB$INDEX_NAME
             WHERE I.RDB$RELATION_NAME = ? AND COALESCE(I.RDB$INDEX_INACTIVE, 0) = 0
               AND COALESCE(I.RDB$INDEX_TYPE, 0) = ? AND COALESCE(I.RDB$SEGMENT_COUNT, 0) <= 1',
            [$this->storedTable($table), $descending ? 1 : 0]
        );
        foreach ($rows as $row) {
            if (!$lower) {
                if ($row['COLUMN_NAME'] === $stored) {
                    return true;
                }
                continue;
            }
            if (preg_match('/^[\s(]*LOWER\s*\(\s*(?:"([^"]+)"|(\w+))[\s)]*$/i', (string) $row['SRC'], $m) === 1
                && ($m[1] !== '' ? $m[1] : strtoupper($m[2])) === $stored) {
                return true;
            }
        }

        return false;
    }

    protected function _foreignKeyData(string $table): array
    {
        try {
            $rows = $this->dictionary(
                'SELECT RC.RDB$CONSTRAINT_NAME AS CONSTRAINT_NAME, S.RDB$FIELD_NAME AS COLUMN_NAME,
                        RCP.RDB$RELATION_NAME AS FOREIGN_TABLE_NAME, SP.RDB$FIELD_NAME AS FOREIGN_COLUMN_NAME,
                        REF.RDB$DELETE_RULE AS DELETE_RULE, REF.RDB$UPDATE_RULE AS UPDATE_RULE
                 FROM RDB$RELATION_CONSTRAINTS RC
                 JOIN RDB$REF_CONSTRAINTS REF ON REF.RDB$CONSTRAINT_NAME = RC.RDB$CONSTRAINT_NAME
                 JOIN RDB$RELATION_CONSTRAINTS RCP ON RCP.RDB$CONSTRAINT_NAME = REF.RDB$CONST_NAME_UQ
                 JOIN RDB$INDEX_SEGMENTS S ON S.RDB$INDEX_NAME = RC.RDB$INDEX_NAME
                 JOIN RDB$INDEX_SEGMENTS SP ON SP.RDB$INDEX_NAME = RCP.RDB$INDEX_NAME AND SP.RDB$FIELD_POSITION = S.RDB$FIELD_POSITION
                 WHERE RC.RDB$RELATION_NAME = ? AND RC.RDB$CONSTRAINT_TYPE = ?
                 ORDER BY RC.RDB$CONSTRAINT_NAME, S.RDB$FIELD_POSITION',
                [$this->storedTable($table), 'FOREIGN KEY']
            );
        } catch (\Throwable $e) {
            throw new DatabaseException(lang('Database.failGetForeignKeyData') . ' ' . $e->getMessage());
        }

        $indexes = [];
        foreach ($rows as $row) {
            $name = (string) $row['CONSTRAINT_NAME'];
            $indexes[$name]['constraint_name']       = $name;
            $indexes[$name]['table_name']            = self::ragnosName($this->storedTable($table));
            $indexes[$name]['column_name'][]         = self::ragnosName((string) $row['COLUMN_NAME']);
            $indexes[$name]['foreign_table_name']    = self::ragnosName((string) $row['FOREIGN_TABLE_NAME']);
            $indexes[$name]['foreign_column_name'][] = self::ragnosName((string) $row['FOREIGN_COLUMN_NAME']);
            $indexes[$name]['on_delete']             = $row['DELETE_RULE'];
            $indexes[$name]['on_update']             = $row['UPDATE_RULE'];
            $indexes[$name]['match']                 = null;
        }

        return $this->foreignKeyDataToObjects($indexes);
    }

    /**
     * Columna de la clave primaria cuando es una sola (para RETURNING), o la
     * columna IDENTITY cuando la clave primaria es compuesta (p. ej. payments,
     * orderdetails), en la forma de Firebird; null si no hay ninguna.
     */
    public function singlePrimaryKey(string $table): ?string
    {
        $key = 'fb_pk_' . $table;
        if (array_key_exists($key, $this->dataCache)) {
            return $this->dataCache[$key];
        }

        try {
            $columns = array_column($this->constraintColumns($table, 'PRIMARY KEY'), 'COLUMN_NAME');
        } catch (\Throwable) {
            $columns = [];
        }

        if (count($columns) === 1) {
            return $this->dataCache[$key] = (string) $columns[0];
        }

        try {
            $ident = $this->dictionary(
                'SELECT RDB$FIELD_NAME AS NAME FROM RDB$RELATION_FIELDS WHERE RDB$RELATION_NAME = ? AND RDB$IDENTITY_TYPE IS NOT NULL ORDER BY RDB$FIELD_POSITION',
                [$this->storedTable($table)]
            );
            if ($ident !== []) {
                return $this->dataCache[$key] = (string) $ident[0]['NAME'];
            }
        } catch (\Throwable) {
        }

        return $this->dataCache[$key] = null;
    }

    /**
     * Columnas BOOLEAN de la tabla (forma de Firebird). El Builder convierte
     * '1'/'0' en TRUE/FALSE al escribirlas: Firebird no acepta '1' en una
     * columna BOOLEAN.
     *
     * @return array<string, true>
     */
    public function booleanColumns(string $table): array
    {
        $key = 'fb_bool_' . $table;
        if (isset($this->dataCache[$key])) {
            return $this->dataCache[$key];
        }

        $columns = [];
        try {
            foreach ($this->columnRows($table) as $row) {
                if ((int) $row['FIELD_TYPE'] === 23) {
                    $columns[(string) $row['NAME']] = true;
                }
            }
        } catch (\Throwable) {
        }

        return $this->dataCache[$key] = $columns;
    }

    /** Olvida los metadatos guardados (después de cambiar el esquema). */
    public function forgetMetadata(): void
    {
        foreach (array_keys($this->dataCache) as $key) {
            if (str_starts_with((string) $key, 'fb_')) {
                unset($this->dataCache[$key]);
            }
        }
    }
}
