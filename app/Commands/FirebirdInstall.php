<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Database\FirebirdInstaller;
use Throwable;

/**
 * Instalador de la base Firebird: crea las tablas de Ragnos (y la demo con
 * --demo) en la base configurada en .env, sin isql.
 */
class FirebirdInstall extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:firebird';
    protected $description = 'Crea las tablas de Ragnos en Firebird (conexión del .env) desde sampledatabase/firebird/.';
    protected $usage       = 'ragnos:firebird [options]';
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
            if ($db->getPlatform() !== 'Firebird') {
                CLI::error('La conexión del .env no es de Firebird / The .env connection is not Firebird.');
                CLI::write('  database.default.DBDriver = Ragnos\\Database\\Firebird', 'yellow');

                return EXIT_ERROR;
            }
            $db->initialize();

            if (FirebirdInstaller::hasRagnosTables($db) && !$over) {
                $answer = CLI::prompt('La base ya tiene las tablas de Ragnos. ¿Reemplazarlas (se borran sus datos)? / Replace them (their data is deleted)?', ['n', 's', 'y']);
                if ($answer === 'n') {
                    CLI::write('Sin cambios / Nothing changed.', 'yellow');

                    return EXIT_ERROR;
                }
            }

            $scripts = (new FirebirdInstaller(ROOTPATH . 'sampledatabase/firebird'))->install($db, $demo);
        } catch (Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        $target = $db->DSN ?: trim(($db->hostname !== '' ? $db->hostname . ($db->port ? '/' . $db->port : '') . ':' : '') . $db->database);
        CLI::write('Base Firebird lista / Firebird database ready: ' . CLI::color($target, 'green'));
        CLI::write('Scripts: ' . implode(', ', $scripts));
        CLI::newLine();
        CLI::write('Usuario / User: admin · Contraseña / Password: admin (¡cámbiala! / change it!)');

        return EXIT_SUCCESS;
    }
}
