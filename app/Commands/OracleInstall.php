<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Database\OracleInstaller;
use Throwable;

/**
 * Instalador de la base Oracle: crea las tablas de Ragnos (y la demo con
 * --demo) en el esquema de la conexión del .env, sin SQL*Plus.
 */
class OracleInstall extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:oracle';
    protected $description = 'Crea las tablas de Ragnos en Oracle (conexión del .env) desde sampledatabase/oracle/.';
    protected $usage       = 'ragnos:oracle [options]';
    protected $options     = [
        '--demo'  => 'Incluye la demo Classicmodels / Include the Classicmodels demo',
        '--force' => 'Reemplaza las tablas si ya existen / Replace the tables if they exist',
    ];

    public function run(array $params)
    {
        $demo = CLI::getOption('demo') !== null || in_array('--demo', $params, true);
        $over = CLI::getOption('force') !== null || in_array('--force', $params, true);

        try {
            $db = db_connect();
            if ($db->getPlatform() !== 'OCI8') {
                CLI::error('La conexión del .env no es de Oracle / The .env connection is not Oracle.');
                CLI::write('  database.default.DBDriver = Ragnos\\Database\\OCI8', 'yellow');

                return EXIT_ERROR;
            }
            $db->initialize();

            if (OracleInstaller::hasRagnosTables($db) && !$over) {
                $answer = CLI::prompt('El esquema ya tiene las tablas de Ragnos. ¿Reemplazarlas (se borran sus datos)? / Replace them (their data is deleted)?', ['n', 's', 'y']);
                if ($answer === 'n') {
                    CLI::write('Sin cambios / Nothing changed.', 'yellow');

                    return EXIT_ERROR;
                }
            }

            $scripts = (new OracleInstaller(ROOTPATH . 'sampledatabase/oracle'))->install($db, $demo);
        } catch (Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        CLI::write('Base Oracle lista / Oracle database ready: ' . CLI::color((string) $db->username . ' @ ' . ($db->DSN ?: $db->hostname), 'green'));
        CLI::write('Scripts: ' . implode(', ', $scripts));
        CLI::newLine();
        CLI::write('Siguiente paso / Next step: php spark migrate', 'yellow');
        CLI::write('Usuario / User: admin · Contraseña / Password: admin (¡cámbiala! / change it!)');

        return EXIT_SUCCESS;
    }
}
