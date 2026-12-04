<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Database\SqliteInstaller;
use Throwable;

/**
 * Instalador de la base SQLite: crea writable/ragnos.db con las tablas de
 * Ragnos (y la demo con --demo) sin servidor ni cliente de base de datos.
 */
class SqliteInstall extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:sqlite';
    protected $description = 'Crea la base SQLite de Ragnos (writable/ragnos.db) desde sampledatabase/sqlite/.';
    protected $usage       = 'ragnos:sqlite [options]';
    protected $options     = [
        '--demo'  => 'Incluye la demo Classicmodels / Include the Classicmodels demo',
        '--file'  => 'Archivo destino (por omisión, el del .env si usa SQLite3, si no writable/ragnos.db)',
        '--force' => 'Reemplaza el archivo si ya existe / Replace the file if it exists',
    ];

    public function run(array $params)
    {
        $file = $this->targetFile();
        $demo = CLI::getOption('demo') !== null || in_array('--demo', $params, true);
        $over = CLI::getOption('force') !== null;

        if (is_file($file) && !$over) {
            $answer = CLI::prompt("Ya existe {$file}. ¿Reemplazarlo? / Replace it?", ['n', 's', 'y']);
            if ($answer === 'n') {
                CLI::write('Sin cambios / Nothing changed.', 'yellow');

                return EXIT_ERROR;
            }
            $over = true;
        }

        try {
            $scripts = (new SqliteInstaller(ROOTPATH . 'sampledatabase/sqlite'))->install($file, $demo, $over);
        } catch (Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        CLI::write('Base SQLite lista / SQLite database ready: ' . CLI::color($file, 'green'));
        CLI::write('Scripts: ' . implode(', ', $scripts));
        CLI::newLine();
        CLI::write('En tu .env / In your .env:', 'yellow');
        CLI::write('  database.default.DBDriver = SQLite3');
        CLI::write('  database.default.database = ' . $this->envValue($file));
        CLI::write('  database.default.foreignKeys = true');
        CLI::write('  database.default.busyTimeout = 5000');
        CLI::newLine();
        CLI::write('Usuario / User: admin · Contraseña / Password: admin (¡cámbiala! / change it!)');

        return EXIT_SUCCESS;
    }

    private function targetFile(): string
    {
        $option = CLI::getOption('file');
        if (is_string($option) && $option !== '') {
            return SqliteInstaller::resolvePath($option, WRITEPATH);
        }

        $config = config('Database')->default ?? [];
        if (($config['DBDriver'] ?? '') === 'SQLite3' && !empty($config['database']) && $config['database'] !== ':memory:') {
            return SqliteInstaller::resolvePath($config['database'], WRITEPATH);
        }

        return WRITEPATH . 'ragnos.db';
    }

    /** Valor para el .env: solo el nombre si el archivo está en writable/. */
    private function envValue(string $file): string
    {
        $writable = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR;

        return str_starts_with($file, $writable) && !str_contains(substr($file, strlen($writable)), DIRECTORY_SEPARATOR)
            ? basename($file)
            : $file;
    }
}
