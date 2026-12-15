<?php

namespace Ragnos\Database;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Crea las tablas de Ragnos (y la demo con $withDemo) en SQL Server a partir
 * de los scripts de sampledatabase/sqlserver/, con la conexión de la
 * aplicación: no hace falta sqlcmd.
 *
 * Divide el script por separadores `GO` en línea propia (fuera de cadenas).
 */
final class SqlsrvInstaller
{
    public const BASE_SCRIPT = 'ragnos_base.sql';
    public const DEMO_SCRIPT = 'demo_classicmodels.sql';

    public function __construct(private readonly string $scriptsDir)
    {
    }

    /** ¿Ya existen las tablas de Ragnos en la base de la conexión? */
    public static function hasRagnosTables(BaseConnection $db): bool
    {
        return $db->tableExists('gen_usuarios', false);
    }

    /**
     * Ejecuta los scripts. Devuelve los que se aplicaron.
     *
     * @return list<string>
     */
    public function install(BaseConnection $db, bool $withDemo = false): array
    {
        if ($db->getPlatform() !== 'SQLSRV') {
            throw new RuntimeException('La conexión no es de SQL Server. En el .env: database.default.DBDriver = Ragnos\\Database\\SQLSRV');
        }

        $scripts = [self::BASE_SCRIPT];
        if ($withDemo) {
            $scripts[] = self::DEMO_SCRIPT;
        }

        foreach ($scripts as $script) {
            $path = rtrim($this->scriptsDir, '/\\') . DIRECTORY_SEPARATOR . $script;
            $sql  = @file_get_contents($path);
            if ($sql === false) {
                throw new RuntimeException("No se encontró el script / Script not found: {$path}");
            }
            foreach (self::batches($sql) as $n => $batch) {
                try {
                    $ok    = $db->query($batch) !== false;
                    $error = $ok ? '' : (string) ($db->error()['message'] ?? '');
                } catch (\Throwable $e) {
                    [$ok, $error] = [false, $e->getMessage()];
                }
                if (! $ok) {
                    $start = mb_substr(preg_replace('/\s+/', ' ', $batch) ?? '', 0, 120);
                    throw new RuntimeException("{$script}, bloque " . ($n + 1) . " ({$start}…): {$error}");
                }
            }
        }

        return $scripts;
    }

    /**
     * Divide un script de T-SQL por líneas `GO` (fuera de cadenas '...').
     *
     * @return list<string>
     */
    public static function batches(string $script): array
    {
        $script   = str_replace(["\r\n", "\r"], "\n", $script);
        $batches  = [];
        $buffer   = '';
        $inString = false;

        foreach (explode("\n", $script) as $line) {
            $trimmed = trim($line);

            if (! $inString && $buffer === '' && ($trimmed === '' || str_starts_with($trimmed, '--'))) {
                continue;
            }

            if (! $inString && preg_match('/^GO(?:\s+\d+)?\s*(?:--.*)?$/i', $trimmed) === 1) {
                $clean = trim($buffer);
                if ($clean !== '') {
                    $batches[] = $clean;
                }
                $buffer = '';
                continue;
            }

            $buffer  .= $line . "\n";
            $inString = self::endsInsideString($buffer);
        }

        $remaining = trim($buffer);
        if ($remaining !== '') {
            $batches[] = $remaining;
        }

        return $batches;
    }

    private static function endsInsideString(string $sql): bool
    {
        return substr_count(preg_replace("/''/", '', $sql) ?? $sql, "'") % 2 === 1;
    }
}
