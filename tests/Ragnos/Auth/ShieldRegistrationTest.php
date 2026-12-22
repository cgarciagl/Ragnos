<?php

declare(strict_types=1);

namespace Tests\Ragnos\Auth;

use PHPUnit\Framework\TestCase;
use Ragnos\Auth\ShieldRegistration;

/**
 * ragnos:shield deja cerrado el registro público de Shield en app/Config/Auth.php.
 */
final class ShieldRegistrationTest extends TestCase
{
    private const AUTH = <<<'PHP'
        <?php

        namespace Config;

        use CodeIgniter\Shield\Config\Auth as ShieldAuth;

        class Auth extends ShieldAuth
        {
            /**
             * --------------------------------------------------------------------
             * Allow User Registration
             * --------------------------------------------------------------------
             * When enabled (default) any unregistered user may apply for a new
             * account. If you disable registration you may need to ensure your
             * controllers and views know not to offer registration.
             */
            public bool $allowRegistration = true;

            public bool $allowMagicLinkLogins = true;
        }
        PHP;

    public function testCierraElRegistroAbierto(): void
    {
        [$content, $status] = ShieldRegistration::close(self::AUTH);

        $this->assertSame(ShieldRegistration::CLOSED, $status);
        $this->assertStringContainsString('    public bool $allowRegistration = false;', $content);
        // Solo cambia esa línea
        $this->assertStringContainsString('public bool $allowMagicLinkLogins = true;', $content);
        $this->assertSame(str_replace('$allowRegistration = true;', '$allowRegistration = false;', self::AUTH), $content);
    }

    public function testNoTocaUnRegistroYaCerrado(): void
    {
        $closed = str_replace('$allowRegistration = true;', '$allowRegistration = false;', self::AUTH);

        $this->assertSame([$closed, ShieldRegistration::ALREADY], ShieldRegistration::close($closed));
    }

    public function testAvisaSiNoEncuentraLaPropiedad(): void
    {
        $this->assertSame(['<?php class Auth {}', ShieldRegistration::NOT_FOUND], ShieldRegistration::close('<?php class Auth {}'));
    }

    public function testCierraElArchivo(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'auth');
        file_put_contents($file, self::AUTH);

        try {
            $this->assertSame(ShieldRegistration::CLOSED, ShieldRegistration::closeFile($file));
            $this->assertStringContainsString('$allowRegistration = false;', (string) file_get_contents($file));
            $this->assertSame(ShieldRegistration::ALREADY, ShieldRegistration::closeFile($file));
        } finally {
            unlink($file);
        }

        $this->assertSame(ShieldRegistration::NOT_FOUND, ShieldRegistration::closeFile($file));
    }
}
