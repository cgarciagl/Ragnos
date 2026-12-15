<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Database\SqlsrvInstaller;
use Throwable;

/**
 * Instalador de la base SQL Server: crea las tablas de Ragnos (y la demo con
 * --demo) en la base configurada en .env, sin sqlcmd.
 */
class SqlsrvInstall extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:sqlserver';
    protected $description = 'Crea las tablas de Ragnos en SQL Server (conexión del .env) desde sampledatabase/sqlserver/.';
    protected $usage       = 'ragnos:sqlserver [options]';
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
            if ($db->getPlatform() !== 'SQLSRV') {
                CLI::error('La conexión del .env no es de SQL Server / The .env connection is not SQL Server.');
                CLI::write('  database.default.DBDriver = Ragnos\\Database\\SQLSRV', 'yellow');

                return EXIT_ERROR;
            }
            $db->initialize();

            if (SqlsrvInstaller::hasRagnosTables($db) && ! $over) {
                $answer = CLI::prompt('La base ya tiene las tablas de Ragnos. ¿Reemplazarlas (se borran sus datos)? / Replace them (their data is deleted)?', ['n', 's', 'y']);
                if ($answer === 'n') {
                    CLI::write('Sin cambios / Nothing changed.', 'yellow');

                    return EXIT_ERROR;
                }
            }

            $scripts = (new SqlsrvInstaller(ROOTPATH . 'sampledatabase/sqlserver'))->install($db, $demo);
        } catch (Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        $target = trim(($db->hostname !== '' ? $db->hostname . ' / ' : '') . $db->database);
        CLI::write('Base SQL Server lista / SQL Server database ready: ' . CLI::color($target, 'green'));
        CLI::write('Scripts: ' . implode(', ', $scripts));
        CLI::newLine();
        CLI::write('Usuario / User: admin · Contraseña / Password: admin (¡cámbiala! / change it!)');

        return EXIT_SUCCESS;
    }
}
