<?php

namespace Tests\Ragnos\Doctor;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Doctor\Doctor;
use Ragnos\Doctor\DoctorResult;

/**
 * Revisiones de `php spark ragnos:doctor`. Cada prueba arma un proyecto
 * falso en una carpeta temporal; las revisiones de base de datos usan una
 * conexión SQLite en memoria propia (no tocan la base de la suite).
 */
final class DoctorTest extends CIUnitTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        service('language')->setLocale('es');
        $this->root = sys_get_temp_dir() . '/ragnos-doctor-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/writable', 0777, true);
        mkdir($this->root . '/public/assets/uploads', 0777, true);
        foreach (['cache', 'logs', 'session', 'uploads'] as $dir) {
            mkdir($this->root . '/writable/' . $dir);
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    /** @param array<string, mixed> $db */
    private function doctor(array $db = ['DBDriver' => 'MySQLi'], ?callable $connection = null, string $php = '8.3.0'): Doctor
    {
        return new Doctor($this->root, $this->root . '/writable', $this->root . '/public', $db, $connection, $php);
    }

    private function memoryDb(): BaseConnection
    {
        $db = db_connect(['DBDriver' => 'SQLite3', 'database' => ':memory:', 'DBPrefix' => '', 'DBDebug' => true], false);
        $db->initialize();

        return $db;
    }

    public function testPhpVersion(): void
    {
        $this->assertSame(DoctorResult::OK, $this->doctor()->checkPhpVersion()->status);

        $old = $this->doctor(php: '8.1.27')->checkPhpVersion();
        $this->assertSame(DoctorResult::FAIL, $old->status);
        $this->assertStringContainsString('8.1.27', $old->message);
        $this->assertNotNull($old->hint);
    }

    public function testExtensionsIncludeTheDriverOne(): void
    {
        $ok = $this->doctor(['DBDriver' => 'Postgre'])->checkExtensions(['intl', 'mbstring', 'json', 'pgsql']);
        $this->assertSame(DoctorResult::OK, $ok[0]->status);

        $missing = $this->doctor(['DBDriver' => 'Postgre'])->checkExtensions(['intl', 'mbstring', 'json', 'pdo_pgsql']);
        $this->assertSame(DoctorResult::FAIL, $missing[0]->status);
        $this->assertStringContainsString('pgsql', $missing[0]->message);
        $this->assertStringNotContainsString('intl', $missing[0]->message);
    }

    public function testOracleNeedsOci8AndTheRagnosDriver(): void
    {
        $ragnos = $this->doctor(['DBDriver' => 'Ragnos\\Database\\OCI8']);
        $this->assertSame(DoctorResult::FAIL, $ragnos->checkExtensions(['intl', 'mbstring', 'json'])[0]->status);
        $this->assertSame(DoctorResult::OK, $ragnos->checkExtensions(['intl', 'mbstring', 'json', 'oci8'])[0]->status);
        $this->assertNull($ragnos->checkOracleDriver());

        // El OCI8 de CodeIgniter a secas no basta.
        $plain = $this->doctor(['DBDriver' => 'OCI8']);
        $this->assertSame(DoctorResult::FAIL, $plain->checkOracleDriver()->status);
        $this->assertStringContainsString('Ragnos\\Database\\OCI8', (string) $plain->checkOracleDriver()->hint);
    }

    public function testEnvFile(): void
    {
        $this->assertSame(DoctorResult::FAIL, $this->doctor()->checkEnvFile()->status);
        $this->assertNull($this->doctor()->checkSingleDatabaseBlock());

        file_put_contents($this->root . '/.env', "CI_ENVIRONMENT = development\n");
        $this->assertSame(DoctorResult::OK, $this->doctor()->checkEnvFile()->status);
    }

    public function testTwoActiveDatabaseBlocksFail(): void
    {
        file_put_contents($this->root . '/.env', implode("\n", [
            'database.default.DBDriver = MySQLi',
            '# database.default.DBDriver = Postgre',
            '  database.default.DBDriver = SQLite3',
        ]));

        $result = $this->doctor()->checkSingleDatabaseBlock();
        $this->assertSame(DoctorResult::FAIL, $result->status);
        $this->assertStringContainsString('MySQLi (línea 1)', $result->message);
        $this->assertStringContainsString('SQLite3 (línea 3)', $result->message);
        $this->assertStringNotContainsString('Postgre', $result->message);
        // El DotEnv de CodeIgniter no reemplaza una variable ya definida: gana la primera.
        $this->assertStringContainsString('Solo cuenta el primero, así que la aplicación usa MySQLi', $result->message);

        file_put_contents($this->root . '/.env', "# database.default.DBDriver = MySQLi\ndatabase.default.DBDriver = SQLite3\n");
        $this->assertSame(DoctorResult::OK, $this->doctor()->checkSingleDatabaseBlock()->status);
    }

    public function testBaseUrl(): void
    {
        $doctor = $this->doctor();
        $this->assertSame(DoctorResult::OK, $doctor->checkBaseUrl('http://localhost:8080/')->status);
        $this->assertSame(DoctorResult::WARN, $doctor->checkBaseUrl('http://localhost/app/public')->status);
        $this->assertStringContainsString('http://localhost/app/public/', $doctor->checkBaseUrl('http://localhost/app/public')->hint);
        $this->assertSame(DoctorResult::FAIL, $doctor->checkBaseUrl('localhost/app/')->status);
        $this->assertSame(DoctorResult::FAIL, $doctor->checkBaseUrl('')->status);
    }

    public function testEnvironment(): void
    {
        $this->assertSame(DoctorResult::OK, $this->doctor()->checkEnvironment('production')->status);
        $this->assertSame(DoctorResult::WARN, $this->doctor()->checkEnvironment('development')->status);
    }

    public function testUnaDireccionPublicaNoAdmiteDescuidos(): void
    {
        $doctor = $this->doctor();
        foreach (['http://localhost/app/public/', 'http://mi-app.test/', 'http://192.168.1.20/', 'http://127.0.0.1:8080/', 'http://[::1]/', 'http://servidor/'] as $local) {
            $this->assertSame(DoctorResult::WARN, $doctor->checkEnvironment('development', $local)->status, $local);
            $this->assertNull($doctor->checkHttps($local, false), $local);
        }
        foreach (['https://crm.miempresa.com/', 'http://8.8.8.8/app/'] as $public) {
            $this->assertSame(DoctorResult::FAIL, $doctor->checkEnvironment('development', $public)->status, $public);
            $this->assertSame(DoctorResult::OK, $doctor->checkEnvironment('production', $public)->status, $public);
        }

        $this->assertSame(DoctorResult::WARN, $doctor->checkHttps('http://crm.miempresa.com/', true)->status);
        $this->assertStringContainsString('cookie.secure', (string) $doctor->checkHttps('https://crm.miempresa.com/', false)->hint);
        $this->assertSame(DoctorResult::OK, $doctor->checkHttps('https://crm.miempresa.com/', true)->status);
    }

    public function testArchivosInternosALaVista(): void
    {
        $doctor = $this->doctor(['DBDriver' => 'SQLite3', 'database' => 'ragnos.db']);
        $asked  = [];
        $server = static function (array $files) use (&$asked): callable {
            return static function (string $url) use ($files, &$asked): string {
                $asked[] = $url;

                return $files[$url] ?? '';
            };
        };

        $safe = $doctor->checkExposedFiles('https://a.com/crm/public/', $server([]), 'production');
        $this->assertSame(DoctorResult::OK, $safe->status);
        $this->assertContains('https://a.com/crm/.env', $asked);
        $this->assertContains('https://a.com/crm/writable/ragnos.db', $asked);

        $open = $server(['https://a.com/crm/.env' => "# nota\nCI_ENVIRONMENT = production\n", 'https://a.com/crm/writable/ragnos.db' => "SQLite format 3\0"]);
        $bad  = $doctor->checkExposedFiles('https://a.com/crm/public/', $open, 'production');
        $this->assertSame(DoctorResult::FAIL, $bad->status);
        $this->assertStringContainsString('https://a.com/crm/.env', $bad->message);
        $this->assertStringContainsString('ragnos.db', $bad->message);

        // En tu equipo es un aviso.
        $local = $server(['http://localhost/crm/.env' => 'database.default.password = x']);
        $this->assertSame(DoctorResult::WARN, $doctor->checkExposedFiles('http://localhost/crm/public/', $local, 'development')->status);

        // Una página que contesta 200 a todo no es el archivo.
        $this->assertSame(DoctorResult::OK, $doctor->checkExposedFiles('https://a.com/', static fn () => '<html>Entrar</html>', 'production')->status);

        // Sin respuesta: se dice en producción; en desarrollo el servidor puede estar apagado.
        $this->assertSame(DoctorResult::WARN, $doctor->checkExposedFiles('https://a.com/', static fn () => null, 'production')->status);
        $this->assertNull($doctor->checkExposedFiles('http://localhost:8080/', static fn () => null, 'development'));
    }

    public function testFrenoDelLogin(): void
    {
        $this->assertSame(DoctorResult::OK, $this->doctor()->checkLoginThrottle('file', 'native')->status);
        $this->assertSame(DoctorResult::WARN, $this->doctor()->checkLoginThrottle('dummy', 'native')->status);
        $this->assertNull($this->doctor()->checkLoginThrottle('dummy', 'shield'));
    }

    public function testChat(): void
    {
        $entries = [['id' => 'ventas', 'path' => '/ventas', 'class' => 'X']];
        $check   = fn (array $values): ?DoctorResult => $this->doctor()->checkChat(new \Ragnos\Chat\ChatConfig($values), $entries);
        $ready   = ['chatEnabled' => true, 'chatModel' => 'm', 'chatApiKey' => 'secreta', 'chatDatasets' => ['ventas']];

        $this->assertNull($check([]), 'Apagado: no hay nada que revisar');
        $incomplete = $check(['chatEnabled' => true]);
        $this->assertSame(DoctorResult::FAIL, $incomplete->status);
        $this->assertStringContainsString('ragnos.chatApiKey', $incomplete->hint);
        $this->assertSame(DoctorResult::OK, $check($ready)->status);
        $this->assertStringNotContainsString('secreta', $check($ready)->message);
        $this->assertSame(DoctorResult::WARN, $check(['chatMonthlyTokens' => 0] + $ready)->status);
        $this->assertSame(DoctorResult::OK, $check(['chatMonthlyTokens' => 0, 'chatApiKey' => '', 'chatProvider' => 'openai', 'chatBaseUrl' => 'http://localhost:11434/v1'] + $ready)->status);
    }

    public function testWritableFolders(): void
    {
        $this->assertSame(DoctorResult::OK, $this->doctor()->checkWritable()[0]->status);

        rmdir($this->root . '/writable/session');
        $result = $this->doctor()->checkWritable()[0];
        $this->assertSame(DoctorResult::FAIL, $result->status);
        $this->assertStringContainsString('writable/session', $result->message);
    }

    public function testSqliteFile(): void
    {
        $doctor = $this->doctor(['DBDriver' => 'SQLite3', 'database' => 'ragnos.db']);
        $missing = $doctor->checkSqliteFile();
        $this->assertSame(DoctorResult::FAIL, $missing->status);
        $this->assertStringContainsString('ragnos:sqlite', $missing->hint);

        touch($this->root . '/writable/ragnos.db');
        $this->assertSame(DoctorResult::OK, $doctor->checkSqliteFile()->status);
        $this->assertSame(DoctorResult::OK, $this->doctor(['DBDriver' => 'SQLite3', 'database' => ':memory:'])->checkSqliteFile()->status);
    }

    public function testMissingSqliteFileStopsBeforeConnecting(): void
    {
        $connected = false;
        $doctor    = $this->doctor(['DBDriver' => 'SQLite3', 'database' => 'ragnos.db'], function () use (&$connected) {
            $connected = true;

            return $this->memoryDb();
        });

        $checks = array_map(static fn (DoctorResult $r) => $r->check, $doctor->run());
        $this->assertContains('sqlite', $checks);
        $this->assertNotContains('connection', $checks);
        $this->assertNotContains('migrations', $checks);
        // Conectar crearía un ragnos.db vacío; el doctor no cambia nada.
        $this->assertFalse($connected);
        $this->assertFileDoesNotExist($this->root . '/writable/ragnos.db');
    }

    public function testMissingBaseTablesSkipMigrationsAndAdminChecks(): void
    {
        $db     = $this->memoryDb();
        $doctor = $this->doctor(['DBDriver' => 'SQLite3', 'database' => ':memory:'], static fn () => $db);

        $checks = array_map(static fn (DoctorResult $r) => $r->check, $doctor->run());
        $this->assertContains('tables', $checks);
        $this->assertNotContains('migrations', $checks);
        $this->assertNotContains('admin', $checks);
    }

    public function testConnectionFailureGivesEngineHint(): void
    {
        $doctor = $this->doctor(['DBDriver' => 'Postgre'], static function () {
            throw new \RuntimeException("Unable to connect.\n  Connection refused");
        });

        $result = $doctor->checkConnection();
        $this->assertSame(DoctorResult::FAIL, $result->status);
        $this->assertStringContainsString('Unable to connect. Connection refused', $result->message);
        $this->assertStringContainsString('PostgreSQL', $result->hint);

        // Sin conexión, run() no intenta las revisiones que la necesitan.
        $checks = array_map(static fn (DoctorResult $r) => $r->check, $doctor->run());
        $this->assertContains('connection', $checks);
        $this->assertNotContains('tables', $checks);
    }

    public function testBaseTablesMigrationsAndDefaultAdmin(): void
    {
        $db     = $this->memoryDb();
        $doctor = $this->doctor(['DBDriver' => 'SQLite3', 'database' => ':memory:'], static fn () => $db);

        $this->assertSame(DoctorResult::OK, $doctor->checkConnection()->status);
        $missing = $doctor->checkBaseTables();
        $this->assertSame(DoctorResult::FAIL, $missing->status);
        $this->assertStringContainsString('gen_usuarios', $missing->message);

        $db->query('CREATE TABLE gen_gruposdeusuarios (gru_id INTEGER PRIMARY KEY, gru_nombre TEXT)');
        $db->query("CREATE TABLE gen_usuarios (usu_id INTEGER PRIMARY KEY, usu_login TEXT, usu_pword TEXT, usu_activo TEXT DEFAULT 'S')");
        $db->query('CREATE TABLE gen_audit_logs (id INTEGER PRIMARY KEY)');
        $this->assertSame(DoctorResult::OK, $doctor->checkBaseTables()->status);

        // Base anterior a 2.0 sin migraciones registradas: faltan las columnas de dos pasos.
        $old = $doctor->checkPendingMigrations();
        $this->assertSame(DoctorResult::WARN, $old->status);
        $this->assertStringContainsString('migrate', $old->hint);

        // Base recién instalada desde los scripts: sin tabla de migraciones, y el doctor no la crea.
        $db->query('ALTER TABLE gen_usuarios ADD COLUMN usu_totp_secret VARCHAR(64) NULL');
        $noPerms = $doctor->checkPendingMigrations();
        $this->assertSame(DoctorResult::WARN, $noPerms->status, 'Falta gen_permisos');
        $this->assertStringContainsString('gen_permisos', $noPerms->message);
        $db->query('CREATE TABLE gen_permisos (per_id INTEGER PRIMARY KEY)');
        $noFilters = $doctor->checkPendingMigrations();
        $this->assertSame(DoctorResult::WARN, $noFilters->status, 'Falta gen_filtros');
        $this->assertStringContainsString('gen_filtros', $noFilters->message);
        $db->query('CREATE TABLE gen_filtros (fil_id INTEGER PRIMARY KEY)');
        $this->assertStringContainsString('gen_chat_log', $doctor->checkPendingMigrations()->message);
        $db->query('CREATE TABLE gen_chat_log (cha_id INTEGER PRIMARY KEY)');
        $this->assertSame(DoctorResult::OK, $doctor->checkPendingMigrations()->status);
        $this->assertFalse($db->tableExists('migrations', false));

        $db->table('gen_usuarios')->insert(['usu_login' => 'ADMIN', 'usu_pword' => password_hash('admin', PASSWORD_DEFAULT), 'usu_activo' => 'S']);
        $this->assertSame(DoctorResult::WARN, $doctor->checkDefaultAdminPassword('development', 'http://localhost/')->status);
        $this->assertSame(DoctorResult::FAIL, $doctor->checkDefaultAdminPassword('production', 'http://localhost/')->status);
        $this->assertSame(DoctorResult::FAIL, $doctor->checkDefaultAdminPassword('development', 'https://crm.miempresa.com/')->status);

        $db->table('gen_usuarios')->update(['usu_pword' => password_hash('otra-clave-larga', PASSWORD_DEFAULT)]);
        $this->assertSame(DoctorResult::OK, $doctor->checkDefaultAdminPassword()->status);

        // Hash md5 anterior (mayúsculas) con la clave de ejemplo
        $db->table('gen_usuarios')->update(['usu_pword' => md5('ADMIN')]);
        $this->assertSame(DoctorResult::WARN, $doctor->checkDefaultAdminPassword()->status);
    }

    /**
     * Un respaldo de la 1.1 restaurado encima de una base 2.0 deja la tabla
     * migrations (que no venía en el respaldo) sin las columnas nuevas.
     */
    public function testMigrationRecordedButMissingFromSchema(): void
    {
        $db     = $this->memoryDb();
        $doctor = $this->doctor(['DBDriver' => 'SQLite3', 'database' => ':memory:'], static fn () => $db);

        $db->query('CREATE TABLE gen_usuarios (usu_id INTEGER PRIMARY KEY, usu_login TEXT, usu_pword TEXT)');
        $db->query('CREATE TABLE gen_permisos (per_id INTEGER PRIMARY KEY)');
        $db->query('CREATE TABLE gen_filtros (fil_id INTEGER PRIMARY KEY)');
        $db->query('CREATE TABLE gen_chat_log (cha_id INTEGER PRIMARY KEY)');
        $db->query('CREATE TABLE migrations (id INTEGER PRIMARY KEY, version TEXT, class TEXT, "group" TEXT, namespace TEXT, time INTEGER, batch INTEGER)');
        $record = static fn (string $version) => $db->table('migrations')->insert([
            'version' => $version, 'class' => 'X', 'group' => 'default', 'namespace' => 'App', 'time' => 1, 'batch' => 1,
        ]);

        // Sin aplicar todavía: es una migración pendiente, no una perdida.
        $record('2026-11-02-000000');
        $this->assertSame(DoctorResult::WARN, $doctor->checkPendingMigrations()->status);

        foreach (['2026-12-05-000000', '2026-12-06-000000', '2026-12-06-100000'] as $version) {
            $record($version);
        }
        $lost = $doctor->checkPendingMigrations();
        $this->assertSame(DoctorResult::FAIL, $lost->status);
        $this->assertStringContainsString('2026-12-05-000000', $lost->message);
        $this->assertStringContainsString("version IN ('2026-12-05-000000')", $lost->hint);

        $db->query('ALTER TABLE gen_usuarios ADD COLUMN usu_totp_secret VARCHAR(64) NULL');
        // La de ejemplo de CodeIgniter para pruebas (_support) queda pendiente: solo importa que ya no falle.
        $this->assertNotSame(DoctorResult::FAIL, $doctor->checkPendingMigrations()->status);
    }

    public function testShield(): void
    {
        $doctor = $this->doctor();
        $this->assertSame([], $doctor->checkShield('native'));

        $status = static fn (array $results): array => array_map(static fn (DoctorResult $r) => $r->status, $results);

        $missing = $doctor->checkShield('shield', false);
        $this->assertSame([DoctorResult::FAIL], $status($missing));
        $this->assertStringContainsString('codeigniter4/shield', $missing[0]->message);

        $this->assertSame([DoctorResult::OK], $status($doctor->checkShield('shield', true, 'session', true, false)));
        $this->assertSame([DoctorResult::FAIL], $status($doctor->checkShield('shield', true, 'cookie', true, false)));
        $this->assertSame([DoctorResult::FAIL], $status($doctor->checkShield('shield', true, 'session', false, false)));
        // Registro abierto: aviso mientras se desarrolla, error en producción
        $this->assertSame([DoctorResult::WARN], $status($doctor->checkShield('shield', true, 'session', true, true, 'development')));
        $this->assertSame([DoctorResult::FAIL], $status($doctor->checkShield('shield', true, 'session', true, true, 'production')));
        $this->assertSame([DoctorResult::OK], $status($doctor->checkShield('shield', true, 'session', true, false, 'production')));
        // Abierto a propósito ($shieldPublicRegistration): aviso también en producción
        $intended = $doctor->checkShield('shield', true, 'session', true, true, 'production', true);
        $this->assertSame([DoctorResult::WARN], $status($intended));
        $this->assertStringContainsString('shieldPublicRegistration', $intended[0]->message);
        $this->assertSame([DoctorResult::FAIL], $status($doctor->checkShield('shield', true, 'session', true, true, 'production', false)));
    }

    public function testMessagesInEnglish(): void
    {
        service('language')->setLocale('en');
        $this->assertStringContainsString('too old', $this->doctor(php: '8.1.0')->checkPhpVersion()->message);
        service('language')->setLocale('es');
    }
}
