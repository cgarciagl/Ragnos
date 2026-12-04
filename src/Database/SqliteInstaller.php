<?php

namespace Ragnos\Database;

use RuntimeException;
use SQLite3;

/**
 * Crea una base SQLite de Ragnos a partir de los scripts de
 * sampledatabase/sqlite/, solo con la extensión sqlite3 de PHP (no hace
 * falta el cliente sqlite3, que casi nadie tiene en Windows).
 */
final class SqliteInstaller
{
    public const BASE_SCRIPT = 'ragnos_base.sql';
    public const DEMO_SCRIPT = 'demo_classicmodels.sql';

    public function __construct(private readonly string $scriptsDir)
    {
    }

    /**
     * Ruta del archivo tal como la resuelve el driver SQLite3 de CodeIgniter:
     * un nombre sin carpeta (ragnos.db) queda dentro de writable/.
     */
    public static function resolvePath(string $database, string $writePath): string
    {
        if ($database === ':memory:' || str_contains($database, DIRECTORY_SEPARATOR) || str_contains($database, '/')) {
            return $database;
        }

        return rtrim($writePath, '/\\') . DIRECTORY_SEPARATOR . $database;
    }

    /**
     * Crea (o recrea con $overwrite) el archivo con las tablas de Ragnos y,
     * si se pide, la demo Classicmodels. Devuelve los scripts aplicados.
     *
     * @return list<string>
     */
    public function install(string $file, bool $withDemo = false, bool $overwrite = false): array
    {
        if (!class_exists(SQLite3::class)) {
            throw new RuntimeException('Falta la extensión sqlite3 de PHP / The sqlite3 PHP extension is missing.');
        }

        if ($file !== ':memory:' && is_file($file)) {
            if (!$overwrite) {
                throw new RuntimeException("Ya existe / Already exists: {$file}");
            }
            foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                if (is_file($file . $suffix)) {
                    unlink($file . $suffix);
                }
            }
        }

        $dir = dirname($file);
        if ($file !== ':memory:' && !is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("No se pudo crear la carpeta / Could not create folder: {$dir}");
        }

        $scripts = [self::BASE_SCRIPT];
        if ($withDemo) {
            $scripts[] = self::DEMO_SCRIPT;
        }

        $db = new SQLite3($file);
        $db->enableExceptions(true);
        try {
            foreach ($scripts as $script) {
                $path = rtrim($this->scriptsDir, '/\\') . DIRECTORY_SEPARATOR . $script;
                $sql  = @file_get_contents($path);
                if ($sql === false) {
                    throw new RuntimeException("No se encontró el script / Script not found: {$path}");
                }
                $db->exec($sql);
            }
        } finally {
            $db->close();
        }

        return $scripts;
    }
}
