<?php

declare(strict_types=1);

namespace Ragnos\Doctor;

use CodeIgniter\Database\ConnectionInterface;
use Throwable;

/**
 * Revisa que una instalación de Ragnos esté lista y explica cada problema en
 * lenguaje simple, con una sugerencia para resolverlo. Lo usa
 * `php spark ragnos:doctor`; cada revisión es un método público para poder
 * probarla por separado.
 *
 * Cada resultado es un DoctorResult con estado ok, warn o fail.
 */
final class Doctor
{
    public const MIN_PHP = '8.2.0';

    /** Extensión de PHP que necesita cada driver de CodeIgniter. */
    public const DRIVER_EXTENSIONS = [
        'MySQLi'                    => 'mysqli',
        'Postgre'                   => 'pgsql',
        'SQLite3'                   => 'sqlite3',
        'OCI8'                      => 'oci8',
        'Ragnos\\Database\\OCI8'    => 'oci8',
        'Firebird'                   => 'pdo_firebird',
        'Ragnos\\Database\\Firebird' => 'pdo_firebird',
        'SQLSRV'                     => 'sqlsrv',
        'Ragnos\\Database\\SQLSRV'   => 'sqlsrv',
    ];

    /** Versión mínima de Oracle Database (docs/plans/oracle.md, D1). */
    public const MIN_ORACLE = '19.0';

    /** Versión mínima de Firebird (docs/plans/firebird.md, D1). */
    public const MIN_FIREBIRD = '4.0';

    /** Versión mínima de SQL Server: 2017 = 14.0 (docs/plans/sqlserver.md, D1). */
    public const MIN_SQLSRV = '14.0';

    /** Tablas que crea ragnos_base.sql en los seis motores. */
    public const BASE_TABLES = ['gen_usuarios', 'gen_gruposdeusuarios', 'gen_audit_logs'];

    /** @var (callable(): ConnectionInterface)|null */
    private $connectionFactory;

    private ?ConnectionInterface $connection = null;
    private ?string $connectionError         = null;
    private bool $connectionTried            = false;
    private bool $sqliteFileMissing          = false;

    /**
     * @param string                                  $rootPath     Raíz del proyecto (donde va .env).
     * @param string                                  $writablePath Carpeta writable/.
     * @param string                                  $publicPath   Carpeta pública (public/ o la que uses).
     * @param array<string, mixed>|null               $dbConfig     Grupo de base de datos; null = config('Database')->default.
     * @param (callable(): ConnectionInterface)|null  $connectionFactory Conexión; null = db_connect().
     */
    public function __construct(
        private string $rootPath = ROOTPATH,
        private string $writablePath = WRITEPATH,
        private string $publicPath = FCPATH,
        private ?array $dbConfig = null,
        ?callable $connectionFactory = null,
        private string $phpVersion = PHP_VERSION,
    ) {
        $this->rootPath          = rtrim($this->rootPath, '/\\') . DIRECTORY_SEPARATOR;
        $this->writablePath      = rtrim($this->writablePath, '/\\') . DIRECTORY_SEPARATOR;
        $this->publicPath        = rtrim($this->publicPath, '/\\') . DIRECTORY_SEPARATOR;
        $this->connectionFactory = $connectionFactory;
    }

    /**
     * Ejecuta todas las revisiones en orden. Las que dependen de la conexión se
     * omiten (con un aviso) si no se pudo conectar.
     *
     * @return list<DoctorResult>
     */
    public function run(): array
    {
        $results = [
            $this->checkPhpVersion(),
            ...$this->checkExtensions(),
            $this->checkEnvFile(),
            $this->checkSingleDatabaseBlock(),
            $this->checkBaseUrl(),
            $this->checkEnvironment(),
            $this->checkHttps(),
            $this->checkExposedFiles(),
            $this->checkLoginThrottle(),
            ...$this->checkWritable(),
            ...$this->checkShield(),
            $this->checkChat(),
        ];

        if ($this->driver() === 'SQLite3') {
            $sqlite    = $this->checkSqliteFile();
            $results[] = $sqlite;
            // Sin el archivo no se intenta conectar: SQLite crearía un ragnos.db
            // vacío (el doctor no debe cambiar nada) y las revisiones siguientes
            // darían pistas engañosas, como "ejecuta php spark migrate".
            if ($sqlite->status === DoctorResult::FAIL && $this->sqliteFileMissing) {
                return array_values(array_filter($results));
            }
        }

        $results[] = $this->checkOracleDriver();
        $results[] = $this->checkFirebirdDriver();
        $results[] = $this->checkSqlsrvDriver();
        $results[] = $this->checkConnection();

        if ($this->connection() !== null) {
            $results[] = $this->checkOracleVersion();
            $results[] = $this->checkFirebirdVersion();
            $results[] = $this->checkSqlsrvVersion();
            $tables    = $this->checkBaseTables();
            $results[] = $tables;
            // Sin las tablas base, migraciones y contraseña de admin no aplican:
            // lo único que hay que hacer es cargar los scripts.
            if ($tables->status !== DoctorResult::FAIL) {
                $results[] = $this->checkPendingMigrations();
                $results[] = $this->checkShieldTables();
                // Con Shield, las cuentas de gen_usuarios no pueden entrar.
                $results[] = $this->usesShield() ? null : $this->checkDefaultAdminPassword();
            }
        }

        return array_values(array_filter($results));
    }

    // ── PHP ───────────────────────────────────────────────────────────────

    public function checkPhpVersion(): DoctorResult
    {
        if (version_compare($this->phpVersion, self::MIN_PHP, '>=')) {
            return DoctorResult::ok('php', lang('Doctor.phpOk', [$this->phpVersion]));
        }

        return DoctorResult::fail('php', lang('Doctor.phpOld', [$this->phpVersion, self::MIN_PHP]), lang('Doctor.phpOldHint'));
    }

    /**
     * @param list<string>|null $loaded Extensiones cargadas (para pruebas); null = las reales.
     *
     * @return list<DoctorResult>
     */
    public function checkExtensions(?array $loaded = null): array
    {
        $loaded   = array_map('strtolower', $loaded ?? get_loaded_extensions());
        $required = ['intl', 'mbstring', 'json'];
        $driver   = $this->driver();
        if (isset(self::DRIVER_EXTENSIONS[$driver])) {
            $required[] = self::DRIVER_EXTENSIONS[$driver];
        }

        $missing = array_values(array_diff($required, $loaded));
        if ($missing === []) {
            return [DoctorResult::ok('extensions', lang('Doctor.extensionsOk', [implode(', ', $required)]))];
        }

        return [DoctorResult::fail(
            'extensions',
            lang('Doctor.extensionsMissing', [implode(', ', $missing)]),
            lang('Doctor.extensionsMissingHint', [php_ini_loaded_file() ?: 'php.ini'])
        )];
    }

    // ── .env ──────────────────────────────────────────────────────────────

    public function checkEnvFile(): DoctorResult
    {
        if (is_file($this->rootPath . '.env')) {
            return DoctorResult::ok('env', lang('Doctor.envOk'));
        }

        return DoctorResult::fail('env', lang('Doctor.envMissing'), lang('Doctor.envMissingHint'));
    }

    /**
     * Con dos bloques de base de datos activos, el PRIMERO gana en silencio (el
     * DotEnv de CodeIgniter no reemplaza una variable que ya tiene valor) y la
     * aplicación se conecta a otro motor del que crees: el error más común al
     * cambiar de MySQL a SQLite o PostgreSQL, porque el bloque de MySQL va
     * primero en .env.example.
     */
    public function checkSingleDatabaseBlock(): ?DoctorResult
    {
        $lines = $this->envLines();
        if ($lines === null) {
            return null;
        }

        $drivers = [];
        $first   = null;
        foreach ($lines as $number => $line) {
            if (preg_match('/^database\.default\.DBDriver\s*=\s*(\S+)/', $line, $m)) {
                $first ??= trim($m[1], "'\"");
                $drivers[] = trim($m[1], "'\"") . ' (' . lang('Doctor.line') . ' ' . ($number + 1) . ')';
            }
        }

        if (count($drivers) <= 1) {
            return DoctorResult::ok('env-db', lang('Doctor.envDbOk', [$this->driver()]));
        }

        return DoctorResult::fail('env-db', lang('Doctor.envDbMany', [implode(', ', $drivers), $first]), lang('Doctor.envDbManyHint'));
    }

    public function checkBaseUrl(?string $baseUrl = null): DoctorResult
    {
        $baseUrl ??= (string) config('App')->baseURL;

        if (! preg_match('#^https?://[^/]+#i', $baseUrl)) {
            return DoctorResult::fail('baseurl', lang('Doctor.baseUrlInvalid', [$baseUrl]), lang('Doctor.baseUrlHint'));
        }
        if (! str_ends_with($baseUrl, '/')) {
            return DoctorResult::warn('baseurl', lang('Doctor.baseUrlSlash', [$baseUrl]), lang('Doctor.baseUrlSlashHint', [$baseUrl . '/']));
        }

        return DoctorResult::ok('baseurl', lang('Doctor.baseUrlOk', [$baseUrl]));
    }

    /**
     * En modo desarrollo, un error muestra rutas, consultas y configuración a
     * quien esté mirando. Es normal en tu equipo; con una dirección pública es
     * un error.
     */
    public function checkEnvironment(?string $environment = null, ?string $baseUrl = null): DoctorResult
    {
        $environment ??= ENVIRONMENT;

        if ($environment === 'production') {
            return DoctorResult::ok('environment', lang('Doctor.envProduction'));
        }
        if ($this->isPublicUrl($baseUrl)) {
            return DoctorResult::fail('environment', lang('Doctor.envPublicNotProduction', [$environment, $this->baseUrl($baseUrl)]), lang('Doctor.envPublicNotProductionHint'));
        }

        return DoctorResult::warn('environment', lang('Doctor.envNotProduction', [$environment]), lang('Doctor.envNotProductionHint'));
    }

    /** Con una dirección pública: https, y la cookie de sesión solo por https. */
    public function checkHttps(?string $baseUrl = null, ?bool $secureCookie = null): ?DoctorResult
    {
        if (! $this->isPublicUrl($baseUrl)) {
            return null;
        }
        if (stripos($this->baseUrl($baseUrl), 'https://') !== 0) {
            return DoctorResult::warn('https', lang('Doctor.httpsMissing', [$this->baseUrl($baseUrl)]), lang('Doctor.httpsMissingHint'));
        }
        if (! ($secureCookie ?? (bool) config('Cookie')->secure)) {
            return DoctorResult::warn('https', lang('Doctor.cookieInsecure'), lang('Doctor.cookieInsecureHint'));
        }

        return DoctorResult::ok('https', lang('Doctor.httpsOk'));
    }

    /**
     * ¿El servidor web entrega archivos internos? Pasa cuando su carpeta raíz
     * es la del proyecto y no la pública: cualquiera descarga el .env con la
     * contraseña de la base de datos. Se comprueba como lo haría un extraño,
     * pidiendo los archivos por HTTP, porque depende del servidor web y no de
     * nada que PHP pueda leer.
     *
     * @param (callable(string): ?string)|null $fetch Inicio del contenido de una URL, '' si el
     *                                                servidor no lo entrega, null si no contesta.
     */
    public function checkExposedFiles(?string $baseUrl = null, ?callable $fetch = null, ?string $environment = null): ?DoctorResult
    {
        $url = $this->baseUrl($baseUrl);
        if (! preg_match('#^(https?://[^/]+)(/.*)?$#i', $url, $m)) {
            return null; // ya lo reporta checkBaseUrl()
        }
        $fetch ??= $this->fetch(...);
        $live    = $this->isLive($environment, $baseUrl);

        // La carpeta de app.baseURL y la que la contiene (http://sitio/app/public/ → http://sitio/app/).
        $path  = trim($m[2] ?? '', '/');
        $roots = [$m[1] . '/' . ($path === '' ? '' : $path . '/')];
        if ($path !== '') {
            $parent  = str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/')) . '/' : '';
            $roots[] = $m[1] . '/' . $parent;
        }

        $files = [
            '.env'          => '/^\s*(CI_ENVIRONMENT|app\.baseURL|database\.default\.\w+)\s*=/m',
            '.git/HEAD'     => '#^(ref: refs/|[0-9a-f]{40}\s*$)#',
            'composer.lock' => '/"content-hash"/',
        ];
        $database = (string) ($this->dbConfig()['database'] ?? '');
        if ($this->driver() === 'SQLite3' && preg_match('/^[\w.-]+$/', $database)) {
            $files['writable/' . $database] = '/^SQLite format 3/';
        }

        // El contenido, y no el código 200: muchas aplicaciones contestan 200 a cualquier dirección.
        $exposed = [];
        foreach ($roots as $root) {
            foreach ($files as $file => $pattern) {
                $body = $fetch($root . $file);
                if ($body === null) {
                    return $live
                        ? DoctorResult::warn('exposed', lang('Doctor.exposedUnknown', [$url]), lang('Doctor.exposedUnknownHint', [implode(', ', array_map(static fn ($r) => $r . '.env', $roots))]))
                        : null;
                }
                if (preg_match($pattern, $body)) {
                    $exposed[] = $root . $file;
                }
            }
        }

        if ($exposed === []) {
            return DoctorResult::ok('exposed', lang('Doctor.exposedOk'));
        }
        $message = lang('Doctor.exposed', [implode(', ', $exposed)]);
        $hint    = lang('Doctor.exposedHint', [basename($this->publicPath)]);

        return $live ? DoctorResult::fail('exposed', $message, $hint) : DoctorResult::warn('exposed', $message, $hint);
    }

    /**
     * Chat con IA integrado: solo se revisa si está encendido. Además de lo que
     * falte para funcionar, avisa de lo que conviene decidir a propósito.
     */
    public function checkChat(?\Ragnos\Chat\ChatConfig $config = null, ?array $entries = null): ?DoctorResult
    {
        $config ??= new \Ragnos\Chat\ChatConfig();
        if (!$config->enabled()) {
            return null;
        }
        $entries ??= \Ragnos\Chat\ChatAccess::registered();
        $problems = $config->problems($entries);
        if ($problems !== []) {
            return DoctorResult::fail('chat', lang('Doctor.chatIncomplete'), implode(' ', array_map(static fn (string $p): string => lang("Chat.problem_{$p}"), $problems)));
        }
        $unknown = \Ragnos\Chat\ChatAccess::unknownHiddenFields($config, $entries);
        if ($unknown !== []) {
            return DoctorResult::fail('chat', lang('Doctor.chatUnknownHidden', [implode(', ', $unknown)]), lang('Doctor.chatUnknownHiddenHint'));
        }
        if ($config->monthlyTokens() === 0 && !$config->isLocal()) {
            return DoctorResult::warn('chat', lang('Doctor.chatNoCap'), lang('Doctor.chatNoCapHint'));
        }

        return DoctorResult::ok('chat', lang($config->isLocal() ? 'Doctor.chatLocal' : 'Doctor.chatExternal', [$config->model(), (string) parse_url($config->baseUrl(), PHP_URL_HOST), count($config->datasets($entries))]));
    }

    /** El freno a los intentos de contraseña cuenta en la caché: sin caché no hay freno. */
    public function checkLoginThrottle(?string $cacheHandler = null, ?string $driver = null): ?DoctorResult
    {
        if ($this->usesShield($driver)) {
            return null; // el login es el de Shield
        }
        if (($cacheHandler ?? (string) config('Cache')->handler) === 'dummy') {
            return DoctorResult::warn('login', lang('Doctor.loginNoCache'), lang('Doctor.loginNoCacheHint'));
        }
        if ((int) (config('RagnosConfig')->loginMaxFailures ?? 1) <= 0) {
            return DoctorResult::warn('login', lang('Doctor.loginNoLimit'), lang('Doctor.loginNoLimitHint'));
        }

        return DoctorResult::ok('login', lang('Doctor.loginOk'));
    }

    // ── CodeIgniter Shield (authDriver = 'shield') ────────────────────────

    /**
     * Lo que Ragnos necesita de Shield. Sin el paquete, la aplicación vuelve
     * en silencio a la autenticación nativa: entrarían las cuentas de
     * gen_usuarios, incluida la de ejemplo.
     *
     * @param string|null $driver    authDriver (para pruebas); null = el configurado
     * @param bool|null   $installed ¿está el paquete? (para pruebas)
     * @param string|null $csrf      Security::$csrfProtection (para pruebas)
     * @param bool|null   $routes    ¿están las rutas de Shield? (para pruebas)
     * @param bool|null   $registration Auth::$allowRegistration (para pruebas)
     * @param string|null $environment  CI_ENVIRONMENT (para pruebas); null = ENVIRONMENT
     * @param bool|null   $intended     RagnosConfig::$shieldPublicRegistration (para pruebas)
     *
     * @return list<DoctorResult>
     */
    public function checkShield(?string $driver = null, ?bool $installed = null, ?string $csrf = null, ?bool $routes = null, ?bool $registration = null, ?string $environment = null, ?bool $intended = null): array
    {
        $driver ??= (string) (config('RagnosConfig')->authDriver ?? 'native');
        if ($driver !== 'shield') {
            return [];
        }
        if (! ($installed ?? class_exists(\CodeIgniter\Shield\Auth::class))) {
            return [DoctorResult::fail('shield', lang('Doctor.shieldMissing'), lang('Doctor.shieldMissingHint'))];
        }

        $results = [];
        if (($csrf ?? (string) config('Security')->csrfProtection) !== 'session') {
            $results[] = DoctorResult::fail('shield', lang('Doctor.shieldCsrf'), lang('Doctor.shieldCsrfHint'));
        }
        if (! ($routes ?? $this->hasShieldRoutes())) {
            $results[] = DoctorResult::fail('shield', lang('Doctor.shieldRoutes'), lang('Doctor.shieldRoutesHint'));
        }
        // Con el registro abierto (valor de fábrica de Shield), cualquiera se crea una
        // cuenta y entra a los módulos que solo piden checkLogin(). En producción es
        // un error: en un servidor público, un extraño puede capturar datos. Si se
        // abrió a propósito (RagnosConfig::$shieldPublicRegistration), queda en aviso.
        if ($registration ?? (bool) (config('Auth')->allowRegistration ?? false)) {
            if ($intended ?? (bool) (config('RagnosConfig')->shieldPublicRegistration ?? false)) {
                $results[] = DoctorResult::warn('shield', lang('Doctor.shieldRegistrationIntended'), lang('Doctor.shieldRegistrationIntendedHint'));
            } else {
                $results[] = ($environment ?? ENVIRONMENT) === 'production'
                    ? DoctorResult::fail('shield', lang('Doctor.shieldRegistration'), lang('Doctor.shieldRegistrationHint'))
                    : DoctorResult::warn('shield', lang('Doctor.shieldRegistration'), lang('Doctor.shieldRegistrationHint'));
            }
        }

        return $results === [] ? [DoctorResult::ok('shield', lang('Doctor.shieldOk'))] : $results;
    }

    /** Tablas de Shield (y de Settings, donde se guardan los permisos por dataset). */
    public function checkShieldTables(?string $driver = null): ?DoctorResult
    {
        if (! $this->usesShield($driver)) {
            return null;
        }

        $tables   = array_values((array) (config('Auth')->tables ?? []));
        $tables[] = 'settings';
        $missing  = array_values(array_filter($tables, fn ($table) => ! $this->connection()->tableExists((string) $table, false)));

        return $missing === []
            ? null
            : DoctorResult::fail('shield', lang('Doctor.shieldTables', [implode(', ', $missing)]), lang('Doctor.shieldTablesHint'));
    }

    private function usesShield(?string $driver = null): bool
    {
        return $driver !== null ? $driver === 'shield' : \Ragnos\Auth\Drivers\ShieldAuthDriver::isActive();
    }

    private function hasShieldRoutes(): bool
    {
        try {
            service('routes')->loadRoutes();

            return (bool) route_to('login');
        } catch (Throwable) {
            return false;
        }
    }

    // ── Carpetas ──────────────────────────────────────────────────────────

    /** @return list<DoctorResult> */
    public function checkWritable(): array
    {
        $dirs = [
            $this->writablePath,
            $this->writablePath . 'cache',
            $this->writablePath . 'logs',
            $this->writablePath . 'session',
            $this->writablePath . 'uploads',
        ];

        $bad = [];
        foreach ($dirs as $dir) {
            if (! is_dir($dir) || ! is_writable($dir)) {
                $bad[] = $this->relative($dir);
            }
        }

        $results = [];
        $results[] = $bad === []
            ? DoctorResult::ok('writable', lang('Doctor.writableOk'))
            : DoctorResult::fail('writable', lang('Doctor.writableBad', [implode(', ', $bad)]), lang('Doctor.writableHint'));

        // Destino por defecto de fileupload / imageupload (relativo a la carpeta pública).
        $uploads = $this->publicPath . 'assets' . DIRECTORY_SEPARATOR . 'uploads';
        $parent  = is_dir($uploads) ? $uploads : $this->publicPath . 'assets';
        if (is_dir($parent) && ! is_writable($parent)) {
            $results[] = DoctorResult::warn('uploads', lang('Doctor.uploadsBad', [$this->relative($parent)]), lang('Doctor.uploadsHint'));
        }

        // La carpeta privada de subidas (WRITEPATH/uploads) nunca debe quedar
        // dentro de la raíz pública: si lo estuviera, el servidor web la
        // serviría directamente y los campos 'private' dejarían de ser privados.
        $privateUploads = realpath($this->writablePath . 'uploads');
        $public         = realpath($this->publicPath);
        if ($privateUploads !== false && $public !== false
            && ($privateUploads === $public || str_starts_with($privateUploads, $public . DIRECTORY_SEPARATOR))) {
            $results[] = DoctorResult::fail(
                'private_uploads',
                lang('Doctor.privateUploadsExposed', [$this->relative($privateUploads)]),
                lang('Doctor.privateUploadsExposedHint'),
            );
        }

        return $results;
    }

    public function checkSqliteFile(): DoctorResult
    {
        $database = (string) ($this->dbConfig()['database'] ?? '');
        if ($database === '' || $database === ':memory:') {
            return DoctorResult::ok('sqlite', lang('Doctor.sqliteMemory'));
        }

        $path = str_contains($database, DIRECTORY_SEPARATOR) || str_contains($database, '/')
            ? $database
            : $this->writablePath . $database;

        $this->sqliteFileMissing = ! is_file($path);
        if ($this->sqliteFileMissing) {
            return DoctorResult::fail('sqlite', lang('Doctor.sqliteMissing', [$this->relative($path)]), lang('Doctor.sqliteMissingHint'));
        }
        // SQLite escribe archivos -journal / -wal junto a la base: la carpeta también debe ser escribible.
        if (! is_writable($path) || ! is_writable(dirname($path))) {
            return DoctorResult::fail('sqlite', lang('Doctor.sqliteReadonly', [$this->relative($path)]), lang('Doctor.sqliteReadonlyHint'));
        }

        return DoctorResult::ok('sqlite', lang('Doctor.sqliteOk', [$this->relative($path)]));
    }

    // ── Base de datos ─────────────────────────────────────────────────────

    /**
     * Oracle con el OCI8 de CodeIgniter a secas: conecta, pero Ragnos no
     * encuentra sus tablas (mayúsculas), las fechas llegan como 08-DEC-26 y
     * los textos largos fallan. Hace falta el driver de Ragnos.
     */
    public function checkOracleDriver(): ?DoctorResult
    {
        if ($this->driver() !== 'OCI8') {
            return null;
        }

        return DoctorResult::fail('oracle', lang('Doctor.oracleDriver'), lang('Doctor.oracleDriverHint'));
    }

    public function checkOracleVersion(): ?DoctorResult
    {
        $db = $this->connection();
        if ($db === null || $db->getPlatform() !== 'OCI8') {
            return null;
        }
        $version = (string) $db->getVersion();
        if ($version !== '' && version_compare($version, self::MIN_ORACLE, '<')) {
            return DoctorResult::warn('oracle', lang('Doctor.oracleOld', [$version, self::MIN_ORACLE]), lang('Doctor.oracleOldHint'));
        }

        return DoctorResult::ok('oracle', lang('Doctor.oracleOk', [$version ?: '?']));
    }

    public function checkFirebirdDriver(): ?DoctorResult
    {
        if ($this->driver() !== 'Firebird') {
            return null;
        }

        return DoctorResult::fail('firebird', lang('Doctor.firebirdDriver'), lang('Doctor.firebirdDriverHint'));
    }

    public function checkFirebirdVersion(): ?DoctorResult
    {
        $db = $this->connection();
        if ($db === null || $db->getPlatform() !== 'Firebird') {
            return null;
        }
        $version = (string) $db->getVersion();
        if ($version !== '' && version_compare($version, self::MIN_FIREBIRD, '<')) {
            return DoctorResult::warn('firebird', lang('Doctor.firebirdOld', [$version, self::MIN_FIREBIRD]), lang('Doctor.firebirdOldHint'));
        }

        return DoctorResult::ok('firebird', lang('Doctor.firebirdOk', [$version ?: '?']));
    }

    public function checkSqlsrvDriver(): ?DoctorResult
    {
        if ($this->driver() !== 'SQLSRV') {
            return null;
        }

        return DoctorResult::fail('sqlsrv', lang('Doctor.sqlsrvDriver'), lang('Doctor.sqlsrvDriverHint'));
    }

    public function checkSqlsrvVersion(): ?DoctorResult
    {
        $db = $this->connection();
        if ($db === null || $db->getPlatform() !== 'SQLSRV') {
            return null;
        }
        $version = (string) $db->getVersion();
        if ($version !== '' && version_compare($version, self::MIN_SQLSRV, '<')) {
            return DoctorResult::warn('sqlsrv', lang('Doctor.sqlsrvOld', [$version, self::MIN_SQLSRV]), lang('Doctor.sqlsrvOldHint'));
        }

        return DoctorResult::ok('sqlsrv', lang('Doctor.sqlsrvOk', [$version ?: '?']));
    }

    public function checkConnection(): DoctorResult
    {
        if ($this->connection() !== null) {
            $config = $this->dbConfig();
            $target = (string) ($config['database'] ?? '');
            if (in_array($this->driver(), ['OCI8', 'Ragnos\\Database\\OCI8'], true)) {
                $target = trim(($config['username'] ?? '') . ' @ ' . (($config['DSN'] ?? '') ?: ($config['hostname'] ?? '')));
            } elseif (in_array($this->driver(), ['Firebird', 'Ragnos\\Database\\Firebird'], true)) {
                $host   = (string) ($config['hostname'] ?? '');
                $port   = (string) ($config['port'] ?? '');
                $target = (string) (($config['DSN'] ?? '') ?: (($host !== '' ? $host . ($port !== '' ? '/' . $port : '') . ':' : '') . $target));
            }

            return DoctorResult::ok('connection', lang('Doctor.connectionOk', [$this->driver(), $target]));
        }

        $hint = match ($this->driver()) {
            'Postgre'                                => lang('Doctor.connectionHintPostgre'),
            'SQLite3'                                => lang('Doctor.connectionHintSqlite'),
            'OCI8', 'Ragnos\\Database\\OCI8'         => lang('Doctor.connectionHintOracle'),
            'Firebird', 'Ragnos\\Database\\Firebird' => lang('Doctor.connectionHintFirebird'),
            'SQLSRV', 'Ragnos\\Database\\SQLSRV'     => lang('Doctor.connectionHintSqlsrv'),
            default                                  => lang('Doctor.connectionHintMysql'),
        };

        return DoctorResult::fail('connection', lang('Doctor.connectionFail', [$this->connectionError ?? '?']), $hint);
    }

    public function checkBaseTables(): DoctorResult
    {
        $db      = $this->connection();
        $missing = [];
        foreach (self::BASE_TABLES as $table) {
            if (! $db->tableExists($table, false)) {
                $missing[] = $table;
            }
        }

        if ($missing === []) {
            return DoctorResult::ok('tables', lang('Doctor.tablesOk'));
        }

        return DoctorResult::fail('tables', lang('Doctor.tablesMissing', [implode(', ', $missing)]), lang('Doctor.tablesMissingHint'));
    }

    public function checkPendingMigrations(): DoctorResult
    {
        $db = $this->connection();

        // Base recién instalada desde los scripts SQL: aún no hay tabla de
        // migraciones, pero los scripts ya traen lo que hace cada migración.
        // Solo importa si la columna de contraseñas sigue siendo angosta.
        // (Se revisa antes de usar el MigrationRunner porque getHistory() crea la
        // tabla si no existe, y el doctor no debe cambiar nada.)
        // Cada migración deja algo comprobable en el esquema: con la tabla vacía
        // se revisa eso en lugar del historial (los scripts no registran migraciones).
        if (! $db->tableExists('migrations', false) || $db->table('migrations')->countAllResults() === 0) {
            $missing = $this->missingSchema($db);
            if ($missing !== []) {
                return DoctorResult::warn('migrations', lang('Doctor.' . reset($missing)), lang('Doctor.migrationsHint'));
            }

            return DoctorResult::ok('migrations', lang('Doctor.migrationsFresh'));
        }

        try {
            $runner  = service('migrations', null, $db, false);
            $runner->setNamespace(null);
            $applied = array_map(static fn ($row) => (string) $row->version, $runner->getHistory());
            $pending = [];
            foreach ($runner->findMigrations() as $migration) {
                if (! in_array((string) $migration->version, $applied, true)) {
                    $pending[] = $migration->name;
                }
            }
        } catch (Throwable $e) {
            return DoctorResult::warn('migrations', lang('Doctor.migrationsUnknown', [$e->getMessage()]), lang('Doctor.migrationsHint'));
        }

        // Una migración anotada como hecha cuyo cambio no está: pasa al restaurar un
        // respaldo encima de una base más nueva sin recrearla. Las tablas vuelven
        // a su versión anterior y `migrations`, que no venía en el respaldo, se
        // queda; `php spark migrate` no vuelve a ejecutarla.
        $lost = array_intersect_key($this->missingSchema($db), array_flip($applied));
        if ($lost !== []) {
            return DoctorResult::fail(
                'migrations',
                lang('Doctor.migrationsLost', [implode(', ', array_keys($lost)), lang('Doctor.' . reset($lost))]),
                lang('Doctor.migrationsLostHint', ["'" . implode("', '", array_keys($lost)) . "'"]),
            );
        }

        if ($pending === []) {
            return DoctorResult::ok('migrations', lang('Doctor.migrationsOk'));
        }

        return DoctorResult::warn('migrations', lang('Doctor.migrationsPending', [implode(', ', $pending)]), lang('Doctor.migrationsHint'));
    }

    /**
     * Migraciones de Ragnos cuyo cambio no está en la base: versión de la
     * migración => clave del mensaje que lo explica.
     *
     * @return array<string, string>
     */
    private function missingSchema(ConnectionInterface $db): array
    {
        return array_filter([
            '2026-11-02-000000' => $this->passwordColumnIsWide($db) ? null : 'migrationsNarrow',
            '2026-12-05-000000' => $this->hasTwoFactorColumns($db) ? null : 'migrationsNoTwoFactor',
            '2026-12-06-000000' => $db->tableExists('gen_permisos', false) ? null : 'migrationsNoPermissions',
            '2026-12-06-100000' => $db->tableExists('gen_filtros', false) ? null : 'migrationsNoFilters',
            '2026-12-25-000000' => $db->tableExists('gen_chat_log', false) ? null : 'migrationsNoChat',
        ]);
    }

    /** Columnas de AddTwoFactorColumns (verificación en dos pasos, Ragnos 2.0). */
    private function hasTwoFactorColumns(ConnectionInterface $db): bool
    {
        try {
            // getFieldData() y no fieldExists(): este último guarda en caché la lista.
            foreach ($db->getFieldData('gen_usuarios') as $field) {
                if ($field->name === 'usu_totp_secret') {
                    return true;
                }
            }

            return false;
        } catch (Throwable) {
            return false;
        }
    }

    /** Misma regla que App\Libraries\Passwords::storageSupportsModernHashes(). */
    private function passwordColumnIsWide(ConnectionInterface $db): bool
    {
        if ($db->getPlatform() === 'SQLite3') {
            return true; // SQLite no aplica la longitud de VARCHAR
        }

        try {
            foreach ($db->getFieldData('gen_usuarios') as $field) {
                if ($field->name === 'usu_pword') {
                    $length = $field->max_length ?? 0;
                    // NVARCHAR(MAX)/VARCHAR(MAX) de SQL Server: 'max' o -1.
                    if (is_string($length) && strcasecmp($length, 'max') === 0 || (int) $length === -1) {
                        return true;
                    }

                    return (int) $length >= 255;
                }
            }
        } catch (Throwable) {
        }

        return false;
    }

    /** La base de ejemplo trae ADMIN / admin: en un servidor real es una puerta abierta. */
    public function checkDefaultAdminPassword(?string $environment = null, ?string $baseUrl = null): ?DoctorResult
    {
        try {
            $db  = $this->connection();
            $row = $db->table('gen_usuarios')
                ->select('usu_pword')
                ->where('UPPER(usu_login) = ' . $db->escape('ADMIN'), null, false)
                ->where('usu_activo', 'S')
                ->get()->getFirstRow('array');
        } catch (Throwable) {
            return null;
        }

        if ($row !== null && self::isPassword('admin', (string) $row['usu_pword'])) {
            return $this->isLive($environment, $baseUrl)
                ? DoctorResult::fail('admin', lang('Doctor.adminDefault'), lang('Doctor.adminDefaultHint'))
                : DoctorResult::warn('admin', lang('Doctor.adminDefault'), lang('Doctor.adminDefaultHint'));
        }

        return DoctorResult::ok('admin', lang('Doctor.adminOk'));
    }

    // ── Apoyo ─────────────────────────────────────────────────────────────

    private function baseUrl(?string $baseUrl = null): string
    {
        return $baseUrl ?? (string) config('App')->baseURL;
    }

    /** ¿Lo usa gente de verdad? Producción, o una dirección pública aunque el .env diga otra cosa. */
    private function isLive(?string $environment = null, ?string $baseUrl = null): bool
    {
        return ($environment ?? ENVIRONMENT) === 'production' || $this->isPublicUrl($baseUrl);
    }

    /** ¿app.baseURL es una dirección de internet, y no la de tu equipo o tu red local? */
    private function isPublicUrl(?string $baseUrl = null): bool
    {
        $host = strtolower(trim((string) parse_url($this->baseUrl($baseUrl), PHP_URL_HOST), '[].'));
        if ($host === '') {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($host, '.')
            && ! preg_match('/\.(test|local|localhost|localdomain|lan|home|internal|example|invalid)$|(^|\.)example\.(com|net|org)$/', $host);
    }

    /** Primeros 8 KB de una URL; '' si no responde 200; null si no se pudo conectar. */
    private function fetch(string $url): ?string
    {
        $context = stream_context_create(['http' => ['timeout' => 3, 'follow_location' => 0, 'ignore_errors' => true, 'header' => 'Connection: close']]);
        $stream  = @fopen($url, 'r', false, $context);
        if ($stream === false) {
            return null;
        }
        $status = (string) (stream_get_meta_data($stream)['wrapper_data'][0] ?? '');
        $body   = (string) @stream_get_contents($stream, 8192);
        fclose($stream);

        return preg_match('#^HTTP/\S+ 200\b#', $status) ? $body : '';
    }

    /** Igual que App\Libraries\Passwords::verify(): bcrypt/argon o el md5 anterior en mayúsculas. */
    private static function isPassword(string $plain, string $stored): bool
    {
        if (preg_match('/^[a-f0-9]{32}$/i', $stored)) {
            return hash_equals(strtolower($stored), md5(strtoupper($plain)));
        }

        return password_verify($plain, $stored);
    }

    /** @return array<string, mixed> */
    private function dbConfig(): array
    {
        return $this->dbConfig ??= config('Database')->default;
    }

    public function driver(): string
    {
        return (string) ($this->dbConfig()['DBDriver'] ?? '');
    }

    private function connection(): ?ConnectionInterface
    {
        if (! $this->connectionTried) {
            $this->connectionTried = true;
            try {
                $db = $this->connectionFactory !== null
                    ? ($this->connectionFactory)()
                    : db_connect($this->dbConfig(), false);
                $db->initialize();
                $this->connection = $db;
            } catch (Throwable $e) {
                $this->connectionError = trim((string) preg_replace('/\s+/', ' ', $e->getMessage()));
            }
        }

        return $this->connection;
    }

    /** @return array<int, string>|null Líneas activas del .env (sin comentarios), indexadas por número de línea - 1. */
    private function envLines(): ?array
    {
        $file = $this->rootPath . '.env';
        if (! is_file($file)) {
            return null;
        }

        $lines = [];
        foreach ((array) file($file, FILE_IGNORE_NEW_LINES) as $i => $line) {
            $line = trim((string) $line);
            if ($line !== '' && ! str_starts_with($line, '#')) {
                $lines[$i] = $line;
            }
        }

        return $lines;
    }

    private function relative(string $path): string
    {
        $root = rtrim($this->rootPath, '/\\') . DIRECTORY_SEPARATOR;

        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }
}
