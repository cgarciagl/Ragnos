<?php

declare(strict_types=1);

namespace Tests\Ragnos\Auth;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Ragnos\Auth\Drivers\ShieldAuthDriver;
use Tests\Ragnos\RagnosTestCase;

/**
 * Cuenta de Shield en las pantallas de Ragnos: inicio de sesión, cuentas
 * suspendidas con la sesión abierta, "Mi perfil" y cambio de contraseña.
 * Shield no está instalado en la suite: auth() es un doble, y por eso cada
 * prueba corre en su propio proceso.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ShieldAccountTest extends RagnosTestCase
{
    public static ?object $auth = null;

    private object $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mockSession();

        $this->user = new class () {
            public int $id          = 1;
            public string $username = 'ana';
            public string $email    = 'ana@example.com';
            public ?string $password = null;
            public bool $banned     = false;
            public bool $activated  = true;
            public ?string $message = null;

            public function isBanned(): bool
            {
                return $this->banned;
            }

            public function getBanMessage(): ?string
            {
                return $this->message;
            }

            public function isActivated(): bool
            {
                return $this->activated;
            }

            public function getGroups(): array
            {
                return ['capturista'];
            }

            public function getPasswordHash(): string
            {
                return password_hash('actual-123', PASSWORD_BCRYPT, ['cost' => 4]);
            }
        };

        self::$auth = new class ($this->user) {
            public bool $logged  = true;
            public bool $pending = false;
            public array $saved  = [];

            public function __construct(private object $user)
            {
            }

            public function loggedIn(): bool
            {
                return $this->logged;
            }

            public function user(): ?object
            {
                return $this->logged ? $this->user : null;
            }

            public function logout(): void
            {
                $this->logged = false;
            }

            public function getAuthenticator(): self
            {
                return $this;
            }

            public function isPending(): bool
            {
                return $this->pending;
            }

            public function getProvider(): self
            {
                return $this;
            }

            public function save(object $user): bool
            {
                $this->saved[] = $user->password;

                return true;
            }
        };

        if (! function_exists('auth')) {
            eval('function auth(?string $alias = null) { return \\' . self::class . '::$auth; }');
        }

        \Config\Services::injectMock('passwords', new class () {
            public function verify(string $password, string $hash): bool
            {
                return password_verify($password, $hash);
            }

            public function check(string $password, object $user): object
            {
                return new class ($password !== 'comun-12345') {
                    public function __construct(private bool $ok)
                    {
                    }

                    public function isOK(): bool
                    {
                        return $this->ok;
                    }

                    public function reason(): string
                    {
                        return 'Contraseña muy común';
                    }
                };
            }
        });
    }

    public function testUnaSesionAbiertaDejaDeValerSiLaCuentaSeSuspende(): void
    {
        $driver = new ShieldAuthDriver();
        $this->assertTrue($driver->checkLogin());

        $this->user->banned  = true;
        $this->user->message = 'Cuenta suspendida';

        $this->assertFalse($driver->checkLogin());
        $this->assertFalse(self::$auth->logged, 'La sesión de Shield se cierra');
        $this->assertSame('Cuenta suspendida', session()->getFlashdata('error'));
    }

    public function testUnaCuentaSinActivarNoEntra(): void
    {
        $this->user->activated = false;

        $this->assertFalse((new ShieldAuthDriver())->checkLogin());
    }

    public function testLoginUrlLlevaAShieldYConservaLaPaginaPedida(): void
    {
        self::$auth->logged = false;
        session()->set('bef_uri', site_url('escuela/alumnos'));

        $url = (new ShieldAuthDriver())->loginUrl();

        $this->assertSame(site_url('login'), $url);
        $this->assertSame(site_url('escuela/alumnos'), session()->getTempdata('beforeLoginUrl'));
        $this->assertNull(session()->get('bef_uri'));
    }

    public function testLoginUrlNoVuelveAUnaDireccionDeDatos(): void
    {
        self::$auth->logged = false;
        session()->set('bef_uri', site_url('escuela/alumnos/getAjaxGridData'));

        (new ShieldAuthDriver())->loginUrl();

        $this->assertNull(session()->getTempdata('beforeLoginUrl'));
    }

    public function testLoginUrlConElSegundoPasoPendiente(): void
    {
        self::$auth->logged  = false;
        self::$auth->pending = true;
        service('routes')->get('auth/a/show', 'ActionController::show', ['as' => 'auth-action-show']);

        $this->assertSame(site_url('auth/a/show'), (new ShieldAuthDriver())->loginUrl());
    }

    public function testLoginUrlConSesionIniciadaVaAlInicio(): void
    {
        $this->assertSame(site_url('admin'), (new ShieldAuthDriver())->loginUrl());
    }

    public function testElPerfilEsElDeShield(): void
    {
        $perfil = (new ShieldAuthDriver())->profile();

        $this->assertSame(1, $perfil['usu_id']);
        $this->assertSame('ana', $perfil['usu_login']);
        $this->assertSame('S', $perfil['usu_activo']);
        $this->assertSame('capturista', $perfil['gru_nombre']);
    }

    public function testCambiarLaContrasenaUsaLasReglasDeShield(): void
    {
        $driver = new ShieldAuthDriver();

        $this->assertArrayHasKey('actual', $driver->changePassword('otra', 'nueva-segura-1'));
        $this->assertSame(['password' => 'Contraseña muy común'], $driver->changePassword('actual-123', 'comun-12345'));
        $this->assertSame([], self::$auth->saved);

        $this->assertSame([], $driver->changePassword('actual-123', 'nueva-segura-1'));
        $this->assertSame(['nueva-segura-1'], self::$auth->saved);
    }
}
