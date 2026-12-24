<?php

declare(strict_types=1);

namespace Tests\Ragnos\Regression;

use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\Exceptions\RedirectException;
use Ragnos\Auth\Drivers\NativeAuthDriver;
use Ragnos\Controllers\BaseController;
use Ragnos\Controllers\RProcessController;
use Tests\Ragnos\RagnosTestCase;

/**
 * Tres guardas de la sesión: cambiar la contraseña cierra las demás sesiones,
 * quien debe activar la verificación en dos pasos solo llega a su perfil, y un
 * proceso no se lanza desde otro sitio.
 */
final class SessionGuardsTest extends RagnosTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->mockSession();
        $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('gen_usuarios'));
        $this->db->query('CREATE TABLE gen_usuarios (' . self::autoIncrementPk('usu_id') . ', usu_login VARCHAR(50), usu_pword VARCHAR(255), usu_activo CHAR(1), usu_token VARCHAR(100))');
        $this->db->table('gen_usuarios')->insert(['usu_login' => 'ANA', 'usu_pword' => 'hash-1', 'usu_activo' => 'S']);
    }

    protected function tearDown(): void
    {
        session()->remove(['usu_id', 'tfa_enroll', NativeAuthDriver::SESSION_SEAL]);
        $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('gen_usuarios'));
        Services::reset(true);
        parent::tearDown();
    }

    public function testChangingThePasswordClosesOtherSessions(): void
    {
        session()->set(['usu_id' => 1, NativeAuthDriver::SESSION_SEAL => NativeAuthDriver::passwordSeal('hash-1')]);
        $this->assertTrue((new NativeAuthDriver())->checkLogin());

        $this->db->table('gen_usuarios')->where('usu_id', 1)->update(['usu_pword' => 'hash-2']);
        $this->assertFalse((new NativeAuthDriver())->checkLogin());

        // Sesión abierta antes de actualizar Ragnos: no trae huella y sigue.
        session()->remove(NativeAuthDriver::SESSION_SEAL);
        $this->assertTrue((new NativeAuthDriver())->checkLogin());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function enrollmentPaths(): iterable
    {
        yield 'perfil' => ['admin/perfil', true];
        yield 'mayúsculas' => ['Admin/Perfil', true];
        yield 'activar' => ['admin/tfa_iniciar', true];
        yield 'salir' => ['admin/logout', true];
        yield 'dataset con el texto al final' => ['tienda/clientes/index/admin/perfil', false];
        yield 'prefijo parecido' => ['admin/perfiles', false];
        yield 'inicio' => ['admin/index', false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('enrollmentPaths')]
    public function testPendingEnrollmentOnlyReachesTheProfile(string $path, bool $allowed): void
    {
        session()->set('tfa_enroll', true);
        $request = new \CodeIgniter\HTTP\IncomingRequest(config('App'), new \CodeIgniter\HTTP\SiteURI(config('App'), $path), null, new \CodeIgniter\HTTP\UserAgent());
        Services::injectMock('request', $request);

        $controller = new class extends BaseController {
            public function check(): void
            {
                $this->requireTwoFactorEnrollment();
            }
        };

        try {
            $controller->check();
            $passed = true;
        } catch (RedirectException) {
            $passed = false;
        }
        $this->assertSame($allowed, $passed);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function processOrigins(): iterable
    {
        yield 'propio' => ['start', 'same-origin', true];
        yield 'sin cabecera' => ['start', '', true];
        yield 'escrito a mano' => ['start', 'none', true];
        yield 'otro sitio' => ['start', 'cross-site', false];
        yield 'otro subdominio' => ['START', 'same-site', false];
        yield 'la página del proceso' => ['showProgress', 'cross-site', true];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('processOrigins')]
    public function testAProcessCannotBeStartedFromAnotherSite(string $method, string $origin, bool $allowed): void
    {
        $controller = new class extends RProcessController {};
        $router     = $this->createMock(\CodeIgniter\Router\Router::class);
        $router->method('controllerName')->willReturn($controller::class);
        $router->method('methodName')->willReturn($method);
        Services::injectMock('router', $router);
        $request = Services::incomingrequest(null, false);
        if ($origin !== '') {
            $request->setHeader('Sec-Fetch-Site', $origin);
        }
        Services::injectMock('request', $request);

        try {
            $controller->initController($request, Services::response(), Services::logger());
            $passed = true;
        } catch (RedirectException) {
            $passed = false;
        }
        $this->assertSame($allowed, $passed);
    }
}
