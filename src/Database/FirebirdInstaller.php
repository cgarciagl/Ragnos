<?php

namespace Ragnos\Database;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Crea las tablas de Ragnos (y la demo con $withDemo) en Firebird a partir de
 * los scripts de sampledatabase/firebird/, con la conexión de la aplicación:
 * no hace falta isql.
 *
 * Soporta scripts con el formato de isql: sentencias terminadas en ";",
 * bloques EXECUTE BLOCK / CREATE TRIGGER delimitados con SET TERM <sep> ; y
 * líneas COMMIT (el driver ya confirma cada sentencia en su propia transacción).
 */
final class FirebirdInstaller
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
        if ($db->getPlatform() !== 'Firebird') {
            throw new RuntimeException('La conexión no es de Firebird. En el .env: database.default.DBDriver = Ragnos\\Database\\Firebird');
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
            $inBatch = false;
            foreach (self::statements($sql) as $n => $statement) {
                $trimmed = trim($statement);
                if (preg_match('/^COMMIT(\s+WORK)?$/i', $trimmed) === 1) {
                    if ($inBatch) {
                        $db->transCommit();
                        $inBatch = false;
                    }
                    continue;
                }
                $isInsert = preg_match('/^INSERT\s+INTO\b/i', $trimmed) === 1;
                if ($isInsert && !$inBatch) {
                    $db->transBegin();
                    $inBatch = true;
                } elseif (!$isInsert && $inBatch) {
                    $db->transCommit();
                    $inBatch = false;
                }
                try {
                    $ok    = $db->query($statement) !== false;
                    $error = $ok ? '' : (string) ($db->error()['message'] ?? '');
                } catch (\Throwable $e) {
                    [$ok, $error] = [false, $e->getMessage()];
                }
                if (!$ok) {
                    if ($inBatch) {
                        $db->transRollback();
                    }
                    $start = mb_substr(preg_replace('/\s+/', ' ', $statement) ?? '', 0, 120);
                    throw new RuntimeException("{$script}, sentencia " . ($n + 1) . " ({$start}…): {$error}");
                }
            }
            if ($inBatch) {
                $db->transCommit();
            }
        }

        return $scripts;
    }

    /**
     * Divide un script con formato de isql (incluyendo SET TERM) en sentencias
     * sueltas sin el delimitador final.
     *
     * @return list<string>
     */
    public static function statements(string $script): array
    {
        $script     = str_replace(["\r\n", "\r"], "\n", $script);
        $statements = [];
        $buffer     = '';
        $term       = ';';
        $inString   = false;

        foreach (explode("\n", $script) as $line) {
            $trimmed = trim($line);

            if (!$inString && $buffer === '' && ($trimmed === '' || str_starts_with($trimmed, '--'))) {
                continue;
            }

            // Directiva de isql: SET TERM ^ ;  o  SET TERM ; ^
            if (!$inString && $buffer === '' && preg_match('/^SET\s+TERM\s+(\S+)\s+' . preg_quote($term, '/') . '\s*$/i', $trimmed, $m) === 1) {
                $term = $m[1];
                continue;
            }

            $buffer  .= $line . "\n";
            $inString = self::endsInsideString($buffer);

            if (!$inString) {
                $clean = rtrim(self::withoutTrailingComment(rtrim($buffer)));
                if (str_ends_with($clean, $term)) {
                    $stmt = rtrim(substr($clean, 0, -strlen($term)));
                    if ($stmt !== '') {
                        $statements[] = $stmt;
                    }
                    $buffer = '';
                }
            }
        }

        $remaining = rtrim(trim($buffer));
        if ($remaining !== '') {
            if (str_ends_with($remaining, $term)) {
                $remaining = rtrim(substr($remaining, 0, -strlen($term)));
            }
            if ($remaining !== '') {
                $statements[] = $remaining;
            }
        }

        return array_values(array_filter($statements, static fn (string $s): bool => trim($s) !== ''));
    }

    private static function endsInsideString(string $sql): bool
    {
        return substr_count(preg_replace("/''/", '', $sql) ?? $sql, "'") % 2 === 1;
    }

    /** Quita un comentario "-- ..." al final de la línea (fuera de cadenas). */
    private static function withoutTrailingComment(string $line): string
    {
        $inString = false;
        $length   = strlen($line);
        for ($i = 0; $i < $length - 1; $i++) {
            if ($line[$i] === "'") {
                $inString = !$inString;
            } elseif (!$inString && $line[$i] === '-' && $line[$i + 1] === '-') {
                return rtrim(substr($line, 0, $i));
            }
        }

        return $line;
    }
}
