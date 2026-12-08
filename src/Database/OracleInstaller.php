<?php

namespace Ragnos\Database;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Crea las tablas de Ragnos (y la demo con $withDemo) en Oracle a partir de
 * los scripts de sampledatabase/oracle/, con la conexión de la aplicación:
 * no hace falta SQL*Plus ni SQLcl.
 *
 * Los scripts siguen el formato de SQL*Plus: cada sentencia termina en ";"
 * y cada bloque PL/SQL (BEGIN ... END;) en una línea con "/" sola.
 */
final class OracleInstaller
{
    public const BASE_SCRIPT = 'ragnos_base.sql';
    public const DEMO_SCRIPT = 'demo_classicmodels.sql';

    public function __construct(private readonly string $scriptsDir)
    {
    }

    /** ¿Ya existen las tablas de Ragnos en el esquema de la conexión? */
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
        if ($db->getPlatform() !== 'OCI8') {
            throw new RuntimeException('La conexión no es de Oracle. En el .env: database.default.DBDriver = Ragnos\\Database\\OCI8');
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
            foreach (self::statements($sql) as $n => $statement) {
                try {
                    $ok    = $db->query($statement) !== false;
                    $error = $ok ? '' : (string) ($db->error()['message'] ?? '');
                } catch (\Throwable $e) {
                    [$ok, $error] = [false, $e->getMessage()];
                }
                if (!$ok) {
                    $start = mb_substr(preg_replace('/\s+/', ' ', $statement) ?? '', 0, 120);
                    throw new RuntimeException("{$script}, sentencia " . ($n + 1) . " ({$start}…): {$error}");
                }
            }
        }

        return $scripts;
    }

    /**
     * Divide un script con formato de SQL*Plus en sentencias sueltas, sin el
     * ";" final (Oracle lo rechaza por OCI) salvo en los bloques PL/SQL.
     *
     * @return list<string>
     */
    public static function statements(string $script): array
    {
        $script     = str_replace(["\r\n", "\r"], "\n", $script);
        $statements = [];
        $buffer     = '';
        $plsql      = false;
        $inString   = false;

        foreach (explode("\n", $script) as $line) {
            $trimmed = trim($line);

            if (!$inString && $buffer === '' && ($trimmed === '' || str_starts_with($trimmed, '--'))) {
                continue;
            }
            // Órdenes de SQL*Plus (SET DEFINE OFF, PROMPT...): no son SQL.
            if ($buffer === '' && preg_match('/^(SET|PROMPT|SPOOL|WHENEVER|EXIT|REM)\b/i', $trimmed) === 1 && !str_ends_with($trimmed, ';')) {
                continue;
            }

            if ($plsql) {
                if ($trimmed === '/') {
                    $statements[] = rtrim($buffer);
                    $buffer       = '';
                    $plsql        = false;
                    continue;
                }
                $buffer .= $line . "\n";
                continue;
            }

            if ($buffer === '' && preg_match('/^(BEGIN|DECLARE|CREATE\s+(OR\s+REPLACE\s+)?(TRIGGER|PROCEDURE|FUNCTION|PACKAGE|TYPE))\b/i', $trimmed) === 1) {
                $plsql  = true;
                $buffer = $line . "\n";
                continue;
            }

            if ($trimmed === '/' && $buffer === '') {
                continue;
            }

            $buffer .= $line . "\n";
            $inString = self::endsInsideString($buffer);
            if (!$inString && str_ends_with(self::withoutTrailingComment($trimmed), ';')) {
                $statement = rtrim(self::withoutTrailingComment(rtrim($buffer)));
                $statements[] = rtrim(substr($statement, 0, -1));
                $buffer       = '';
            }
        }

        if (trim($buffer) !== '') {
            $statements[] = rtrim(rtrim(trim($buffer)), ';/');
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
