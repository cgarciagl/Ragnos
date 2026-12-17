<?php

declare(strict_types=1);

namespace Tests\Ragnos\Regression;

use App\Controllers\Admin;
use App\Database\Migrations\AddTwoFactorColumns;
use CodeIgniter\Config\Services;
use Ragnos\Auth\Totp;
use Ragnos\Auth\TwoFactor;
use Ragnos\Mcp\McpHalt;
use Ragnos\Mcp\McpRuntime;
use Tests\Ragnos\RagnosTestCase;

/**
 * Con la verificación en dos pasos ya activa, la sesión sola no basta para
 * cambiar el secreto: hay que desactivarla antes (contraseña y código).
 */
final class TwoFactorReenrollTest extends RagnosTestCase
{
    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('gen_usuarios'));
        $this->db->query('CREATE TABLE gen_usuarios (' . self::autoIncrementPk('usu_id') . ', usu_login VARCHAR(50) NOT NULL, usu_pword VARCHAR(255) NOT NULL)');
        require_once APPPATH . 'Database/Migrations/2026-12-05-000000_AddTwoFactorColumns.php';
        (new AddTwoFactorColumns(\Config\Database::forge($this->db)))->up();
        $this->db->table('gen_usuarios')->insert(['usu_login' => 'ANA', 'usu_pword' => 'x']);
        $this->id = (int) $this->db->table('gen_usuarios')->get()->getRowArray()['usu_id'];

        $auth = $this->createMock(\Ragnos\Auth\Drivers\NativeAuthDriver::class);
        $auth->method('id')->willReturn($this->id);
        $auth->method('checkApiToken')->willReturn(true);
        $auth->method('checkLogin')->willReturn(true);
        Services::injectMock('Admin_aut', $auth);

        $request = Services::request();
        $request->setHeader('Accept', 'application/json');
        $request->setHeader('Authorization', 'Bearer prueba');
        McpRuntime::activate();
    }

    protected function tearDown(): void
    {
        McpRuntime::activate(false);
        \setInputOverride(null, null, true);
        session()->remove('tfa_setup');
        $request = Services::request();
        $request->removeHeader('Accept');
        $request->removeHeader('Authorization');
        Services::resetSingle('Admin_aut');
        $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('gen_usuarios'));
        parent::tearDown();
    }

    /** Lo que respondería la acción (returnAsJSON corta con McpHalt). */
    private function call(string $method): array
    {
        try {
            (new Admin())->{$method}();
        } catch (McpHalt $halt) {
            return (array) $halt->payload;
        }
        $this->fail("{$method} no respondió");
    }

    public function testSinVerificacionSePuedeIniciar(): void
    {
        $this->assertSame('ok', $this->call('tfa_iniciar')['result'] ?? null);
    }

    public function testConVerificacionActivaNoSeReemplazaElSecreto(): void
    {
        $secret = Totp::generateSecret();
        (new TwoFactor($this->db))->enable($this->id, $secret, Totp::code($secret, Totp::timeStep()));

        $this->assertSame('error', $this->call('tfa_iniciar')['result'] ?? null);

        // Aunque la sesión trajera un secreto de antes, confirmar tampoco lo cambia.
        $otro = Totp::generateSecret();
        session()->set('tfa_setup', $otro);
        helper('Ragnos\\Helpers\\ragnos_helper');
        \setInputOverride('codigo', Totp::code($otro, Totp::timeStep()));
        $this->assertSame('error', $this->call('tfa_confirmar')['result'] ?? null);

        $stored = $this->db->table('gen_usuarios')->get()->getRowArray();
        $this->assertSame($secret, $stored['usu_totp_secret']);
    }
}
