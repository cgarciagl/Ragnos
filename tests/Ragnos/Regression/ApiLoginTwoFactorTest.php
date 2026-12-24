<?php

declare(strict_types=1);

namespace Tests\Ragnos\Regression;

use App\Controllers\Admin;
use App\Database\Migrations\AddTwoFactorColumns;
use App\Libraries\Passwords;
use CodeIgniter\Config\Services;
use Ragnos\Auth\Totp;
use Ragnos\Auth\TwoFactor;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

/**
 * Login por la API de un usuario cuyo grupo exige la verificación en dos
 * pasos: sin activarla no recibe token (en la web, solo puede ir a su perfil).
 */
final class ApiLoginTwoFactorTest extends RagnosTestCase
{
    use RequestSimulator;

    private array $requiredBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->mockSession();
        $this->mockCache(); // los intentos de contraseña se cuentan en la caché
        $this->dropTables();
        $this->db->query('CREATE TABLE gen_gruposdeusuarios (' . self::autoIncrementPk('gru_id') . ', gru_nombre VARCHAR(50))');
        $this->db->query('CREATE TABLE gen_usuarios (' . self::autoIncrementPk('usu_id') . ', usu_login VARCHAR(50) NOT NULL, usu_nombre VARCHAR(50), usu_pword VARCHAR(255) NOT NULL, usu_grupo INTEGER, usu_activo CHAR(1), usu_token VARCHAR(100))');
        require_once APPPATH . 'Database/Migrations/2026-12-05-000000_AddTwoFactorColumns.php';
        (new AddTwoFactorColumns(\Config\Database::forge($this->db)))->up();
        $this->db->table('gen_gruposdeusuarios')->insertBatch([['gru_nombre' => 'Administrador'], ['gru_nombre' => 'Ventas']]);
        $this->db->table('gen_usuarios')->insertBatch([
            ['usu_login' => 'JEFA', 'usu_nombre' => 'Jefa', 'usu_pword' => Passwords::hash('secreta123'), 'usu_grupo' => 1, 'usu_activo' => 'S'],
            ['usu_login' => 'VENDE', 'usu_nombre' => 'Vende', 'usu_pword' => Passwords::hash('secreta123'), 'usu_grupo' => 2, 'usu_activo' => 'S'],
        ]);

        $config                          = config('RagnosConfig');
        $this->requiredBefore            = (array) $config->twoFactorRequiredGroups;
        $config->twoFactorRequiredGroups = ['Administrador'];
    }

    protected function tearDown(): void
    {
        config('RagnosConfig')->twoFactorRequiredGroups = $this->requiredBefore;
        $this->dropTables();
        Services::reset(true);
        parent::tearDown();
    }

    private function dropTables(): void
    {
        foreach (['gen_usuarios', 'gen_gruposdeusuarios'] as $table) {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($table));
        }
    }

    private function apiLogin(array $data): array
    {
        $request = Services::request();
        $request->setHeader('Accept', 'application/json');
        $request = $request->withMethod('POST');
        $request->setGlobal('post', $data);
        $request->setGlobal('request', $data);
        Services::injectMock('request', $request);

        $admin = new Admin();
        $admin->initController($request, Services::response(), Services::logger());
        $response = $admin->login();

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    public function testGrupoObligatorioSinActivarNoRecibeToken(): void
    {
        [$status, $body] = $this->apiLogin(['usuario' => 'jefa', 'pword' => 'secreta123']);

        $this->assertSame(400, $status);
        $this->assertSame(lang('Admin.tfa_api_enroll_required'), $body['errors']['pword'] ?? null);
    }

    public function testGrupoObligatorioConLaVerificacionActivaEntraConCodigo(): void
    {
        $secret = Totp::generateSecret();
        $step   = Totp::timeStep();
        (new TwoFactor($this->db))->enable(1, $secret, Totp::code($secret, $step - 1));

        [$status, $body] = $this->apiLogin(['usuario' => 'jefa', 'pword' => 'secreta123', 'codigo' => Totp::code($secret, $step)]);

        $this->assertSame(200, $status);
        $this->assertNotEmpty($body['token'] ?? null);
    }

    public function testOtroGrupoEntraSinVerificacion(): void
    {
        [$status, $body] = $this->apiLogin(['usuario' => 'vende', 'pword' => 'secreta123']);

        $this->assertSame(200, $status);
        $this->assertNotEmpty($body['token'] ?? null);
    }
}
