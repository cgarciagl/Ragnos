<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Auth\ShieldRegistration;
use Throwable;

/**
 * Configura CodeIgniter Shield para Ragnos: corre shield:setup y deja el
 * registro público cerrado ($allowRegistration = false en app/Config/Auth.php).
 */
class ShieldInstall extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:shield';
    protected $description = 'Configura CodeIgniter Shield (shield:setup) con el registro público cerrado / Sets up Shield with public registration closed.';
    protected $usage       = 'ragnos:shield';

    public function run(array $params)
    {
        if (!class_exists(\CodeIgniter\Shield\Auth::class)) {
            CLI::error('Falta CodeIgniter Shield / Shield is missing: composer require codeigniter4/shield');

            return EXIT_ERROR;
        }

        // Publica Auth.php, AuthGroups.php y AuthToken.php, agrega las rutas,
        // pone csrfProtection = 'session' y ofrece correr las migraciones.
        $this->call('shield:setup');

        $file = APPPATH . 'Config/Auth.php';
        try {
            $status = ShieldRegistration::closeFile($file);
        } catch (Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        CLI::newLine();
        if ($status === ShieldRegistration::NOT_FOUND) {
            CLI::error("No encontré \$allowRegistration en {$file}. Ciérralo a mano / Close it by hand: public bool \$allowRegistration = false;");

            return EXIT_ERROR;
        }

        CLI::write(
            $status === ShieldRegistration::CLOSED
                ? 'Registro público cerrado / Public registration closed: $allowRegistration = false'
                : 'El registro público ya estaba cerrado / Public registration was already closed',
            'green'
        );
        CLI::write('Las cuentas las crea un administrador. Para abrir el registro, cámbialo a true en app/Config/Auth.php y pon $shieldPublicRegistration = true en app/Config/RagnosConfig.php.');
        CLI::write('Accounts are created by an administrator. To open registration, set it to true in app/Config/Auth.php and $shieldPublicRegistration = true in app/Config/RagnosConfig.php.');
        CLI::newLine();
        CLI::write('Siguientes pasos / Next steps:', 'yellow');
        CLI::write('  1. app/Config/AuthGroups.php: agrega tus grupos / add your groups (administrador, capturista...)');
        CLI::write('  2. .env: ragnos.authDriver = shield');
        CLI::write('  3. php spark shield:user create -n ana -e ana@empresa.com -g administrador');
        CLI::write('  4. php spark ragnos:doctor');

        return EXIT_SUCCESS;
    }
}
