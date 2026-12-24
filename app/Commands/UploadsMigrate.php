<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Models\Fields\RFileUploadField;

/**
 * Mueve a la carpeta privada (WRITEPATH/uploads) los archivos ya existentes de
 * un campo de archivo que acabas de marcar como privado ('private' => true).
 * Solo mueve los archivos realmente referenciados por la columna; es un paso
 * manual y consciente, no automático.
 *
 * Uso: php spark ragnos:uploads-migrate Tienda/Facturas cfdi [--dry-run]
 */
class UploadsMigrate extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:uploads-migrate';
    protected $description = 'Mueve archivos existentes de un campo a la carpeta privada / Moves a field\'s existing files to private storage.';
    protected $usage       = 'ragnos:uploads-migrate <Controlador> <campo> [--dry-run]';
    protected $arguments   = [
        'controlador' => 'Ruta del controlador bajo App\\Controllers, p. ej. Tienda/Facturas',
        'campo'       => 'Nombre del campo de archivo privado, p. ej. cfdi',
    ];
    protected $options = [
        '--dry-run' => 'Solo muestra lo que haría, sin mover nada / Preview only, moves nothing',
    ];

    public function run(array $params)
    {
        $controllerArg = $params[0] ?? CLI::prompt('Controlador (p. ej. Tienda/Facturas)');
        $fieldName     = $params[1] ?? CLI::prompt('Campo');
        $dryRun        = CLI::getOption('dry-run') !== null;

        $class = 'App\\Controllers\\' . str_replace('/', '\\', (string) $controllerArg);
        if (! class_exists($class)) {
            CLI::error("No existe el controlador {$class}.");

            return EXIT_ERROR;
        }

        $controller = new $class();
        $field      = $controller->modelo->ofieldlist[$fieldName] ?? null;
        if (! $field instanceof RFileUploadField) {
            CLI::error("El campo '{$fieldName}' no es un campo de archivo.");

            return EXIT_ERROR;
        }
        if (! $field->isPrivate()) {
            CLI::error("El campo '{$fieldName}' no está marcado como privado. Primero ponle 'private' => true.");

            return EXIT_ERROR;
        }

        $publicRoot  = FCPATH;
        $privateRoot = $field->storageRoot();
        $column      = $controller->modelo->realField($fieldName);

        $db     = db_connect();
        $values = $db->table($controller->modelo->table)
            ->select($column)
            ->where("{$column} IS NOT NULL")
            ->where("{$column} !=", '')
            ->distinct()
            ->get()
            ->getResultArray();

        $moved = 0;
        $missing = 0;
        $already = 0;
        foreach ($values as $row) {
            $rel = (string) $row[$column];
            // Ignora valores que ya son URLs o rutas raras: solo mueve rutas relativas.
            if ($rel === '' || str_contains($rel, '://') || str_contains($rel, "\0") || str_contains($rel, '..')) {
                continue;
            }
            $src = $publicRoot . $rel;
            $dst = rtrim($privateRoot, '/\\') . '/' . $rel;

            if (! is_file($src)) {
                if (is_file($dst)) {
                    $already++;
                } else {
                    $missing++;
                    CLI::write('  - No se encuentra: ' . $rel, 'yellow');
                }
                continue;
            }

            CLI::write(($dryRun ? '  [dry-run] ' : '  Moviendo: ') . $rel);
            if (! $dryRun) {
                $dstDir = dirname($dst);
                if (! is_dir($dstDir)) {
                    mkdir($dstDir, 0777, true);
                }
                if (! @rename($src, $dst)) {
                    CLI::error('  No se pudo mover: ' . $rel);

                    return EXIT_ERROR;
                }
            }
            $moved++;
        }

        CLI::newLine();
        CLI::write(sprintf(
            '%s %d archivo(s); %d ya estaban en privado; %d no encontrados.',
            $dryRun ? 'Se moverían' : 'Movidos',
            $moved,
            $already,
            $missing,
        ), 'green');

        return EXIT_SUCCESS;
    }
}
