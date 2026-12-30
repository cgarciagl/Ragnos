<?php

declare(strict_types=1);

namespace Tests\Ragnos\Auth;

use App\Controllers\Admin;
use App\Libraries\Passwords;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\Mock\MockCache;
use Ragnos\Auth\LoginThrottle;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

/** Freno a los intentos masivos de contraseña en el login nativo. */
final class LoginThrottleTest extends RagnosTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->mockSession();
        $this->mockCache(); // resetRequest() repuso la caché de archivos
        $this->dropTables();
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        Services::reset(true);
        \CodeIgniter\Config\Factories::reset('config');
        parent::tearDown();
    }

    private function dropTables(): void
    {
        foreach (['gen_usuarios', 'gen_gruposdeusuarios'] as $table) {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($table));
        }
    }

    private function fail5(LoginThrottle $throttle, string $login, string $ip): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($throttle->attempt($login, $ip), "Intento {$i}");
        }
    }

    public function testBloqueaPorUsuarioYDireccion(): void
    {
        $throttle = new LoginThrottle(new MockCache());
        $this->fail5($throttle, 'ana', '10.0.0.1');

        $this->assertFalse($throttle->attempt('ana', '10.0.0.1'));
        $this->assertFalse($throttle->attempt(' ANA ', '10.0.0.1'), 'Sin distinguir mayúsculas ni espacios');
        $this->assertGreaterThan(890, $throttle->retryAfter());
        $this->assertSame(15, $throttle->retryMinutes());

        // La dueña de la cuenta entra desde otra red, y otro usuario desde la misma.
        $this->assertTrue($throttle->attempt('ana', '10.0.0.2'));
        $this->assertTrue($throttle->attempt('beto', '10.0.0.1'));
    }

    public function testEntrarBienReiniciaLaCuenta(): void
    {
        $throttle = new LoginThrottle(new MockCache());
        for ($i = 0; $i < 4; $i++) {
            $throttle->attempt('ana', '10.0.0.1');
        }
        $this->assertTrue($throttle->attempt('ana', '10.0.0.1'));
        $throttle->succeeded('ana', '10.0.0.1');
        $this->fail5($throttle, 'ana', '10.0.0.1');
    }

    public function testUnaContrasenaEnMuchasCuentas(): void
    {
        config('RagnosConfig')->loginMaxFailuresPerIp = 8;
        $throttle = new LoginThrottle(new MockCache());
        for ($i = 0; $i < 7; $i++) {
            $this->assertTrue($throttle->attempt("usuario{$i}", '10.0.0.1'));
        }
        // Entrar con una cuenta propia no reinicia el contador de la dirección.
        $this->assertTrue($throttle->attempt('propia', '10.0.0.1'));
        $throttle->succeeded('propia', '10.0.0.1');
        $this->assertTrue($throttle->attempt('usuario8', '10.0.0.1'));
        $this->assertFalse($throttle->attempt('usuario9', '10.0.0.1'));
        $this->assertTrue($throttle->attempt('usuario9', '10.0.0.2'));
    }

    public function testAtaqueRepartidoContraUnaCuenta(): void
    {
        config('RagnosConfig')->loginMaxFailuresPerAccount = 8;
        $throttle = new LoginThrottle(new MockCache());
        for ($i = 0; $i < 8; $i++) {
            $this->assertTrue($throttle->attempt('ana', "10.0.0.{$i}"));
        }
        $this->assertFalse($throttle->attempt('ana', '10.0.1.1'));
        $this->assertTrue($throttle->attempt('beto', '10.0.1.1'));
    }

    public function testIpv6CuentaLaRedCompleta(): void
    {
        $throttle = new LoginThrottle(new MockCache());
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($throttle->attempt('ana', "2001:db8:1:2::{$i}"));
        }
        $this->assertFalse($throttle->attempt('ana', '2001:db8:1:2:ffff::9'));
        $this->assertTrue($throttle->attempt('ana', '2001:db8:1:3::1'));
        // IPv4 dentro de IPv6: direcciones distintas, clientes distintos.
        $this->fail5($throttle, 'beto', '::ffff:10.0.0.1');
        $this->assertTrue($throttle->attempt('beto', '::ffff:10.0.0.2'));
        $this->assertFalse($throttle->attempt('beto', '10.0.0.1'));
    }

    public function testElBloqueoTerminaYCeroLoDesactiva(): void
    {
        config('RagnosConfig')->loginLockSeconds = 2; // con 1, un cambio de segundo lo vencía antes de tiempo
        $throttle = new LoginThrottle(new MockCache());
        $this->fail5($throttle, 'ana', '10.0.0.1');
        $this->assertFalse($throttle->attempt('ana', '10.0.0.1'));
        usleep(2_100_000);
        $this->assertTrue($throttle->attempt('ana', '10.0.0.1'));

        config('RagnosConfig')->loginMaxFailures = 0;
        for ($i = 0; $i < 20; $i++) {
            $this->assertTrue($throttle->attempt('beto', '10.0.0.9'));
        }
    }

    private function apiLogin(string $usuario, string $pword): \CodeIgniter\HTTP\ResponseInterface
    {
        Services::resetSingle('validation');
        Services::resetSingle('response');
        $data    = ['usuario' => $usuario, 'pword' => $pword];
        $request = Services::request();
        $request->setHeader('Accept', 'application/json');
        $request = $request->withMethod('POST');
        $request->setGlobal('post', $data);
        $request->setGlobal('request', $data);
        Services::injectMock('request', $request);
        $admin = new Admin();
        $admin->initController($request, Services::response(), Services::logger());

        return $admin->login();
    }

    public function testLoginDeLaApi(): void
    {
        $this->db->query('CREATE TABLE gen_gruposdeusuarios (' . self::autoIncrementPk('gru_id') . ', gru_nombre VARCHAR(50))');
        $this->db->query('CREATE TABLE gen_usuarios (' . self::autoIncrementPk('usu_id') . ', usu_login VARCHAR(50) NOT NULL, usu_nombre VARCHAR(50), usu_pword VARCHAR(255) NOT NULL, usu_grupo INTEGER, usu_activo CHAR(1), usu_token VARCHAR(100))');
        $this->db->table('gen_gruposdeusuarios')->insert(['gru_nombre' => 'Ventas']);
        $this->db->table('gen_usuarios')->insert(['usu_login' => 'ANA', 'usu_nombre' => 'Ana', 'usu_pword' => Passwords::hash('secreta123'), 'usu_grupo' => 1, 'usu_activo' => 'S']);

        $this->assertSame(200, $this->apiLogin('ana', 'secreta123')->getStatusCode());

        // El mismo recorrido con una cuenta que existe y una que no: nada las distingue.
        foreach (['ana', 'nadie'] as $usuario) {
            for ($i = 0; $i < 5; $i++) {
                $response = $this->apiLogin($usuario, 'mala');
                $this->assertSame(400, $response->getStatusCode());
                $this->assertSame(lang('Admin.login_invalid'), json_decode((string) $response->getBody(), true)['errors']['pword']);
            }
            $response = $this->apiLogin($usuario, 'secreta123');
            $this->assertSame(429, $response->getStatusCode(), 'Bloqueada aun con la contraseña correcta');
            $this->assertGreaterThan(890, (int) $response->getHeaderLine('Retry-After'));
            $this->assertStringContainsString('15', json_decode((string) $response->getBody(), true)['errors']['pword']);
        }
    }
}
