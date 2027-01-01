<?php

declare(strict_types=1);

namespace Tests\Ragnos\Regression;

use App\Commands\AuditRedact;
use App\Controllers\Admin;
use App\Libraries\Passwords;
use CodeIgniter\Config\Services;
use Ragnos\Audit\AuditExplorer;
use Ragnos\Auth\ApiToken;
use Ragnos\Auth\Drivers\NativeAuthDriver;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\CrudTestSetup;

/**
 * Lo que queda guardado no sirve para entrar: del token de la API solo la
 * huella (y caduca), y la bitácora sin contraseñas, tokens ni secretos.
 */
final class StoredSecretsTest extends RagnosTestCase
{
    use CrudTestSetup;

    private int $lifetimeBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lifetimeBefore = config('RagnosConfig')->apiTokenLifetime;
        $this->initCrudTest('cuentas_prueba', [
            'nombre'    => ['type' => 'TEXT'],
            'clave'     => ['type' => 'TEXT', 'null' => true],
            'usu_token' => ['type' => 'TEXT', 'null' => true],
        ], ['nombre', 'clave'], enableAudit: true);
        $this->mockSession(); // initCrudTest() reinicia los servicios
        $this->mockCache();
        $this->controller->onBeforeInsert = static function (&$data): void {};

        $this->dropUserTables();
        $this->db->query('CREATE TABLE gen_gruposdeusuarios (' . self::autoIncrementPk('gru_id') . ', gru_nombre VARCHAR(50))');
        $this->db->query('CREATE TABLE gen_usuarios (' . self::autoIncrementPk('usu_id') . ', usu_login VARCHAR(50) NOT NULL, usu_nombre VARCHAR(50), usu_pword VARCHAR(255) NOT NULL, usu_grupo INTEGER, usu_activo CHAR(1), usu_token VARCHAR(100))');
        $this->db->table('gen_gruposdeusuarios')->insert(['gru_nombre' => 'Ventas']);
        $this->db->table('gen_usuarios')->insert(['usu_login' => 'ANA', 'usu_nombre' => 'Ana', 'usu_pword' => Passwords::hash('secreta123'), 'usu_grupo' => 1, 'usu_activo' => 'S']);
    }

    protected function tearDown(): void
    {
        config('RagnosConfig')->apiTokenLifetime = $this->lifetimeBefore;
        $this->dropUserTables();
        $this->dropTestTable('gen_audit_logs');
        $this->cleanupCrudTest();
        Services::reset(true);
        parent::tearDown();
    }

    private function dropUserTables(): void
    {
        foreach (['gen_usuarios', 'gen_gruposdeusuarios'] as $table) {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($table));
        }
    }

    private function storedToken(): string
    {
        return (string) $this->db->table('gen_usuarios')->where('usu_id', 1)->get()->getRow()->usu_token;
    }

    /** @return array<string, mixed> */
    private function lastChanges(): array
    {
        $row = $this->db->table('gen_audit_logs')->orderBy('id', 'DESC')->get()->getFirstRow('array');

        return json_decode((string) $row['changes'], true);
    }

    public function testTheApiLoginStoresOnlyTheFingerprint(): void
    {
        $data    = ['usuario' => 'ana', 'pword' => 'secreta123'];
        $request = Services::request();
        $request->setHeader('Accept', 'application/json');
        $request = $request->withMethod('POST');
        $request->setGlobal('post', $data);
        $request->setGlobal('request', $data);
        Services::injectMock('request', $request);
        $admin = new Admin();
        $admin->initController($request, Services::response(), Services::logger());
        $body = json_decode((string) $admin->login()->getBody(), true);

        $stored = $this->storedToken();
        $this->assertSame(ApiToken::fingerprint($body['token']), $stored);
        $this->assertNull(session()->get('usu_token'));
        $this->assertEqualsWithDelta(time() + 2592000, strtotime($body['expires_at']), 5);

        $this->assertTrue((new NativeAuthDriver())->checkApiToken($body['token']));
        // Lo que se lee en la tabla no sirve para entrar.
        $this->assertFalse((new NativeAuthDriver())->checkApiToken($stored));
    }

    public function testTheTokenExpires(): void
    {
        $token = ApiToken::generate(time() - 3600);
        $this->db->table('gen_usuarios')->where('usu_id', 1)->update(['usu_token' => ApiToken::fingerprint($token)]);
        $config = config('RagnosConfig');

        $config->apiTokenLifetime = 7200;
        $this->assertTrue((new NativeAuthDriver())->checkApiToken($token));
        $config->apiTokenLifetime = 3600;
        $this->assertFalse((new NativeAuthDriver())->checkApiToken($token));
        $config->apiTokenLifetime = 0;
        $this->assertTrue((new NativeAuthDriver())->checkApiToken($token));
        $this->assertNull(ApiToken::expiresAt($token));

        // Cambiar la fecha del token lo invalida: la huella lo cubre entero.
        $config->apiTokenLifetime = 3600;
        $fresh                    = explode('.', $token)[0] . '.' . dechex(time());
        $this->assertFalse(ApiToken::isExpired($fresh));
        $this->assertFalse((new NativeAuthDriver())->checkApiToken($fresh));
    }

    public function testTokensFromBeforeTheUpgradeAreRejected(): void
    {
        $old = bin2hex(random_bytes(32));
        $this->db->table('gen_usuarios')->where('usu_id', 1)->update(['usu_token' => $old]);

        foreach ([2592000, 0] as $lifetime) {
            config('RagnosConfig')->apiTokenLifetime = $lifetime;
            $this->assertFalse((new NativeAuthDriver())->checkApiToken($old));
        }
    }

    public function testTheAuditLogNeverStoresSecrets(): void
    {
        $this->model->ofieldlist = [];
        $this->model->addFieldFromArray('nombre', ['label' => 'Nombre']);
        // "clave" no se reconoce por el nombre, sino por el tipo del campo.
        $this->model->addFieldFromArray('clave', ['label' => 'Clave', 'type' => 'password']);

        $this->setPost(['nombre' => 'Ana', 'clave' => 'hash-1']);
        $this->model->processFormInput();
        $id = $this->model->insertedId;
        $this->assertNotNull($id);
        $this->assertSame(['nombre' => 'Ana', 'clave' => AuditExplorer::MASK], $this->lastChanges()['new']);
        $this->assertSame('hash-1', $this->db->table('cuentas_prueba')->get()->getRow()->clave);

        $this->setPost(['id' => (string) $id, 'Ragnos_value_ant_id' => (string) $id, 'nombre' => 'Ana', 'Ragnos_value_ant_nombre' => 'Ana', 'clave' => 'hash-2', 'Ragnos_value_ant_clave' => '']);
        $this->model->processFormInput();
        // El valor anterior de un campo password ya llega vacío.
        $this->assertSame(['clave' => ['old' => '', 'new' => AuditExplorer::MASK]], $this->lastChanges());

        // La baja guarda la fila completa, con columnas que el dataset no declara.
        $this->db->table('cuentas_prueba')->where('id', $id)->update(['usu_token' => 'huella']);
        $this->assertTrue((bool) $this->model->performDelete($id));
        $deleted = $this->lastChanges()['deleted_data'];
        $this->assertSame('Ana', $deleted['nombre']);
        $this->assertSame(AuditExplorer::MASK, $deleted['clave']);
        $this->assertSame(AuditExplorer::MASK, $deleted['usu_token']);
    }

    public function testRedactKeepsEmptyValuesAndOrdinaryFields(): void
    {
        $this->assertSame(
            ['deleted_data' => ['usu_token' => null, 'usu_pword' => AuditExplorer::MASK, 'secretaria_id' => 4]],
            AuditExplorer::redact('DELETE', ['deleted_data' => ['usu_token' => null, 'usu_pword' => 'h', 'secretaria_id' => 4]]),
        );
        $this->assertSame(['bulk_action' => 'marcar'], AuditExplorer::redact('UPDATE', ['bulk_action' => 'marcar']));
    }

    public function testPasswordFieldsWrittenInPortugueseAreSecret(): void
    {
        foreach (['senha', 'usu_senha', 'SenhaHash', 'segredo_2fa'] as $field) {
            $this->assertTrue(AuditExplorer::isSensitive($field), $field);
        }
        foreach (['resenha', 'desenha_id', 'secretaria_id'] as $field) {
            $this->assertFalse(AuditExplorer::isSensitive($field), $field);
        }
    }

    public function testTheCommandCleansWhatWasAlreadyStored(): void
    {
        $rows = [
            ['DELETE', ['deleted_data' => ['usu_nombre' => 'José', 'usu_pword' => 'hash', 'usu_token' => 'abc', 'pin' => '1234']]],
            ['UPDATE', ['usu_pword' => ['old' => 'h1', 'new' => 'h2'], 'saldo' => ['old' => '1.50', 'new' => '2.00']]],
            ['INSERT', ['new' => ['nombre' => 'sin secretos']]],
        ];
        foreach ($rows as [$action, $changes]) {
            $this->db->table('gen_audit_logs')->insert(['user_id' => 1, 'table_name' => 'gen_usuarios', 'record_id' => 2, 'action' => $action, 'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE)]);
        }
        $all     = fn (): array => array_column($this->db->table('gen_audit_logs')->orderBy('id')->get()->getResultArray(), 'changes');
        $before  = $all();
        $command = new AuditRedact(Services::logger(), Services::commands());

        ob_start();
        $command->run(['dry-run' => null]);
        $this->assertSame($before, $all());
        $command->run(['fields' => 'pin']);
        ob_end_clean();

        $after = $all();
        $mask  = AuditExplorer::MASK;
        $this->assertSame(['deleted_data' => ['usu_nombre' => 'José', 'usu_pword' => $mask, 'usu_token' => $mask, 'pin' => $mask]], json_decode($after[0], true));
        $this->assertSame(['usu_pword' => ['old' => $mask, 'new' => $mask], 'saldo' => ['old' => '1.50', 'new' => '2.00']], json_decode($after[1], true));
        $this->assertSame($before[2], $after[2]);
    }

    public function testTheNewUserFormProposesNoPassword(): void
    {
        $source = (string) file_get_contents(APPPATH . 'Controllers/Usuarios.php');
        $this->assertDoesNotMatchRegularExpression("/'usu_pword',\\s*\\[[^\\]]*'default'/", $source);
    }
}
