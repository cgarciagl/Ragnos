<?php

namespace Tests\Ragnos;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Database\Connection;
use CodeIgniter\Config\Services;

/**
 * Base test case for Ragnos module tests
 * Provides common setup, database, and helper methods
 */
class RagnosTestCase extends CIUnitTestCase
{
    private static ?array $originalTestsConfig = null;

    protected function setUp(): void
    {
        parent::setUp();

        // SQLite en memoria, o PostgreSQL si RAGNOS_TEST_DB=postgre
        $this->db = $this->initializeDatabase();

        // Set default locale
        Services::request()->setLocale('es');
    }

    /**
     * Campos para un POST que debe pasar la protección CSRF en una prueba
     * con FeatureTestTrait: pone la cookie del token y devuelve el campo
     * que la acompaña. Uso: $this->call('post', $uri, $datos + $this->csrfFields()).
     */
    protected function csrfFields(): array
    {
        $config = config(\Config\Security::class);
        $hash   = bin2hex(random_bytes(16));

        $_COOKIE[$config->cookieName] = $hash;
        service('superglobals')->setCookie($config->cookieName, $hash);
        Services::resetSingle('security');

        return [$config->tokenName => $hash];
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // Close database connection
        if ($this->db) {
            $this->db->close();
        }

        // Restore original database configuration
        if (self::$originalTestsConfig !== null) {
            $config = config('Database');
            $config->tests = self::$originalTestsConfig;
        }

        \Config\Database::reset();
    }

    /**
     * Initialize the test database: in-memory SQLite by default, or
     * PostgreSQL when RAGNOS_TEST_DB=postgre.
     *
     * En ENVIRONMENT=='testing', Config\Database::__construct() asigna
     * defaultGroup='tests'. Por eso reconfiguramos el grupo 'tests'
     * (no 'default') y limpiamos el DBPrefix='db_' para evitar discrepancia
     * entre tablas creadas en el test y nombres usados por los Modelos.
     */
    protected function initializeDatabase()
    {
        $config = config('Database');

        if (self::$originalTestsConfig === null) {
            self::$originalTestsConfig = $config->tests;
        }

        $config->tests['DBDebug']  = false;
        $config->tests['DBPrefix'] = '';

        if (self::isPostgresRun()) {
            // RAGNOS_TEST_DB=postgre: la suite corre contra un servidor
            // PostgreSQL real (ver docs/plans/postgresql.md, tarea 1.8).
            $config->tests['DBDriver'] = 'Postgre';
            $config->tests['hostname'] = getenv('RAGNOS_PG_HOST') ?: '127.0.0.1';
            $config->tests['port']     = (int) (getenv('RAGNOS_PG_PORT') ?: 5432);
            $config->tests['database'] = getenv('RAGNOS_PG_DATABASE') ?: 'ragnos_tests';
            $config->tests['username'] = getenv('RAGNOS_PG_USER') ?: 'ragnos';
            $config->tests['password'] = getenv('RAGNOS_PG_PASSWORD') ?: 'ragnos';
            $config->tests['charset']  = 'utf8';
            $config->tests['schema']   = 'public';
        } elseif (self::isMysqlRun()) {
            // RAGNOS_TEST_DB=mysql: MySQL/MariaDB real, para comprobar que
            // los cambios de portabilidad no rompen el motor original.
            $config->tests['DBDriver'] = 'MySQLi';
            $config->tests['hostname'] = getenv('RAGNOS_MYSQL_HOST') ?: '127.0.0.1';
            $config->tests['port']     = (int) (getenv('RAGNOS_MYSQL_PORT') ?: 3306);
            $config->tests['database'] = getenv('RAGNOS_MYSQL_DATABASE') ?: 'ragnos_tests';
            $config->tests['username'] = getenv('RAGNOS_MYSQL_USER') ?: 'root';
            $config->tests['password'] = getenv('RAGNOS_MYSQL_PASSWORD') ?: 'root';
            $config->tests['charset']  = 'utf8mb4';
            $config->tests['DBCollat'] = 'utf8mb4_general_ci';
        } elseif (self::isOracleRun()) {
            // RAGNOS_TEST_DB=oracle: Oracle real (ver docs/plans/oracle.md).
            // La conexión de pruebas traduce el DDL de las pruebas a Oracle.
            $config->tests['DBDriver'] = 'Tests\\Ragnos\\Support\\OracleTest';
            $config->tests['hostname'] = getenv('RAGNOS_ORACLE_HOST') ?: '127.0.0.1';
            $config->tests['port']     = (int) (getenv('RAGNOS_ORACLE_PORT') ?: 1521);
            $config->tests['database'] = getenv('RAGNOS_ORACLE_SERVICE') ?: 'FREEPDB1';
            $config->tests['username'] = getenv('RAGNOS_ORACLE_USER') ?: 'ragnos';
            $config->tests['password'] = getenv('RAGNOS_ORACLE_PASSWORD') ?: 'ragnos';
            $config->tests['charset']  = 'AL32UTF8';
        } elseif (self::isFirebirdRun()) {
            // RAGNOS_TEST_DB=firebird: Firebird real (ver docs/plans/firebird.md).
            // La conexión de pruebas traduce el DDL de las pruebas a Firebird.
            $config->tests['DBDriver'] = 'Tests\\Ragnos\\Support\\FirebirdTest';
            $config->tests['hostname'] = getenv('RAGNOS_FIREBIRD_HOST') ?: '127.0.0.1';
            $config->tests['port']     = (int) (getenv('RAGNOS_FIREBIRD_PORT') ?: 3050);
            $config->tests['database'] = getenv('RAGNOS_FIREBIRD_DATABASE') ?: '/var/lib/firebird/data/ragnos_tests.fdb';
            $config->tests['username'] = getenv('RAGNOS_FIREBIRD_USER') ?: 'ragnos';
            $config->tests['password'] = getenv('RAGNOS_FIREBIRD_PASSWORD') ?: 'ragnos';
            $config->tests['charset']  = 'UTF8';
        } elseif (self::isSqlsrvRun()) {
            // RAGNOS_TEST_DB=sqlsrv: SQL Server real (ver docs/plans/sqlserver.md).
            $config->tests['DBDriver'] = 'Tests\\Ragnos\\Support\\SqlsrvTest';
            $config->tests['hostname'] = getenv('RAGNOS_SQLSRV_HOST') ?: '127.0.0.1';
            $config->tests['port']     = (int) (getenv('RAGNOS_SQLSRV_PORT') ?: 1433);
            $config->tests['database'] = getenv('RAGNOS_SQLSRV_DATABASE') ?: 'ragnos_tests';
            $config->tests['username'] = getenv('RAGNOS_SQLSRV_USER') ?: 'sa';
            $config->tests['password'] = getenv('RAGNOS_SQLSRV_PASSWORD') ?: '';
            $config->tests['charset']  = 'utf8';
        } else {
            $config->tests['DBDriver'] = 'SQLite3';
            $config->tests['database'] = ':memory:';
        }

        // Resetear conexiones previas para que connect() use la nueva config
        \Config\Database::reset();

        // Connect sin grupo => usa defaultGroup (que en testing es 'tests')
        $db = \Config\Database::connect();

        if (self::isPostgresRun()) {
            // Cada prueba empieza con un esquema vacío, igual que con
            // SQLite en memoria.
            $db->query('DROP SCHEMA IF EXISTS public CASCADE');
            $db->query('CREATE SCHEMA public');
        } elseif (self::isMysqlRun()) {
            // Base vacía en cada prueba: se borran todas sus tablas.
            $db->query('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($db->listTables() as $table) {
                $db->query('DROP TABLE ' . $db->escapeIdentifiers($table));
            }
            $db->query('SET FOREIGN_KEY_CHECKS = 1');
        } elseif (self::isOracleRun()) {
            // Esquema vacío en cada prueba: tablas (con sus IDENTITY) y secuencias.
            $db->query("BEGIN
                FOR t IN (SELECT table_name FROM user_tables) LOOP
                    EXECUTE IMMEDIATE 'DROP TABLE \"' || t.table_name || '\" CASCADE CONSTRAINTS PURGE';
                END LOOP;
                FOR s IN (SELECT sequence_name FROM user_sequences WHERE sequence_name NOT LIKE 'ISEQ$$%') LOOP
                    EXECUTE IMMEDIATE 'DROP SEQUENCE \"' || s.sequence_name || '\"';
                END LOOP;
            END;");
        } elseif (self::isSqlsrvRun()) {
            $db->wipe();
        } elseif (self::isFirebirdRun()) {
            // Base vacía en cada prueba: llaves foráneas, vistas, tablas y generadores.
            $db->wipe();
        }

        return $db;
    }

    /**
     * true cuando la suite corre contra PostgreSQL (RAGNOS_TEST_DB=postgre).
     */
    protected static function isPostgresRun(): bool
    {
        return strtolower((string) getenv('RAGNOS_TEST_DB')) === 'postgre';
    }

    /**
     * true cuando la suite corre contra Oracle (RAGNOS_TEST_DB=oracle).
     */
    protected static function isOracleRun(): bool
    {
        return strtolower((string) getenv('RAGNOS_TEST_DB')) === 'oracle';
    }

    /**
     * true cuando la suite corre contra Firebird (RAGNOS_TEST_DB=firebird).
     */
    protected static function isFirebirdRun(): bool
    {
        return strtolower((string) getenv('RAGNOS_TEST_DB')) === 'firebird';
    }

    /**
     * true cuando la suite corre contra SQL Server (RAGNOS_TEST_DB=sqlsrv).
     */
    protected static function isSqlsrvRun(): bool
    {
        return strtolower((string) getenv('RAGNOS_TEST_DB')) === 'sqlsrv';
    }

    /**
     * true cuando la suite corre contra MySQL/MariaDB (RAGNOS_TEST_DB=mysql).
     */
    protected static function isMysqlRun(): bool
    {
        return strtolower((string) getenv('RAGNOS_TEST_DB')) === 'mysql';
    }

    /**
     * Definición de una clave primaria autonumérica para el motor en uso.
     */
    protected static function autoIncrementPk(string $quotedName = 'id'): string
    {
        return match (true) {
            self::isPostgresRun() => "{$quotedName} SERIAL PRIMARY KEY",
            self::isMysqlRun()    => "{$quotedName} INT AUTO_INCREMENT PRIMARY KEY",
            self::isOracleRun()   => "{$quotedName} NUMBER(10) GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY",
            self::isFirebirdRun() => "{$quotedName} INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY",
            self::isSqlsrvRun()   => "{$quotedName} INT IDENTITY(1,1) PRIMARY KEY",
            default               => "{$quotedName} INTEGER PRIMARY KEY AUTOINCREMENT",
        };
    }

    /**
     * Traduce un tipo de columna escrito para SQLite al motor en uso.
     */
    protected function columnType(string $type): string
    {
        if (! self::isPostgresRun()) {
            return $type;
        }

        return match (strtoupper($type)) {
            'DATETIME' => 'TIMESTAMP',
            'REAL'     => 'DOUBLE PRECISION',
            default    => $type,
        };
    }

    /**
     * Create a test table with common schema
     */
    protected function createTestTable(
        string $tableName,
        array $columns = [],
        bool $timestamps = false,
        bool $softDeletes = false
    ): void {
        // Check if table already exists
        if ($this->tableExists($tableName)) {
            $this->db->query('DROP TABLE ' . $this->db->escapeIdentifiers($tableName));
        }

        // Default columns for SQLite
        $defaultColumns = [
            self::autoIncrementPk(),
        ];

        // Build column definitions
        $columnDefs = $defaultColumns;

        // Add custom columns
        foreach ($columns as $name => $config) {
            $colDef = $this->db->escapeIdentifiers($name) . ' ' . $this->columnType($config['type']);

            // Oracle y Firebird exigen DEFAULT antes de NOT NULL; los demás lo aceptan.
            if (isset($config['default'])) {
                $colDef .= " DEFAULT {$config['default']}";
            }

            // Add constraints (without size for strings in SQLite)
            if (($config['null'] ?? false)) {
                $colDef .= " NULL";
            } else {
                $colDef .= " NOT NULL";
            }

            $columnDefs[] = $colDef;
        }

        // Add timestamp fields
        if ($timestamps) {
            $columnDefs[] = 'created_at ' . $this->columnType('DATETIME') . ' NULL';
            $columnDefs[] = 'updated_at ' . $this->columnType('DATETIME') . ' NULL';
        }

        // Add soft delete field
        if ($softDeletes) {
            $columnDefs[] = 'deleted_at ' . $this->columnType('DATETIME') . ' NULL';
        }

        // Create table using raw SQL
        $sql = 'CREATE TABLE ' . $this->db->escapeIdentifiers($tableName) . ' (' . implode(', ', $columnDefs) . ')';
        $this->db->query($sql);
    }

    /**
     * Check if table exists
     */
    protected function tableExists(string $tableName): bool
    {
        return $this->db->tableExists($tableName, false);
    }

    /**
     * Drop test table
     */
    protected function dropTestTable(string $tableName): void
    {
        $this->db->query("DROP TABLE IF EXISTS {$tableName}");
    }

    /**
     * Insert test data into table
     */
    protected function insertTestData(string $tableName, array $data): int
    {
        return $this->db->table($tableName)->insert($data);
    }

    /**
     * Insert multiple test records
     */
    protected function insertMultiple(string $tableName, array $dataArray): void
    {
        foreach ($dataArray as $data) {
            $this->db->table($tableName)->insert($data);
        }
    }

    /**
     * Get a test model instance
     */
    protected function getTestModel(string $modelClass)
    {
        $model = new $modelClass();
        $model->setConnection($this->db);
        return $model;
    }

    /**
     * Assert table has expected column
     */
    protected function assertTableHasColumn(string $tableName, string $columnName): void
    {
        $fields      = $this->db->getFieldData($tableName);
        $columnNames = array_column($fields, 'name');

        $this->assertContains($columnName, $columnNames, "Table '{$tableName}' should have column '{$columnName}'");
    }

    /**
     * Assert table record count
     */
    protected function assertTableCount(string $tableName, int $expectedCount, ?string $whereClause = null): void
    {
        $builder = $this->db->table($tableName);

        if ($whereClause) {
            $builder->where($whereClause);
        }

        $count = $builder->countAllResults();
        $this->assertEquals($expectedCount, $count, "Table '{$tableName}' should have {$expectedCount} records");
    }

    /**
     * Get single record from table
     */
    protected function getTableRecord(string $tableName, array $where = [])
    {
        $builder = $this->db->table($tableName);

        foreach ($where as $field => $value) {
            $builder->where($field, $value);
        }

        return $builder->limit(1)->get()->getRowArray();
    }
}

