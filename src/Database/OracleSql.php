<?php

namespace Ragnos\Database;

use Ragnos\Database\OCI8\Connection;

/**
 * Traducción a Oracle del SQL escrito a mano (lo usa PortableSql cuando la
 * conexión es Ragnos\Database\OCI8):
 *
 * - `nombre` → "NOMBRE" o "nombreCamel", con la regla de nombres del driver.
 * - LIMIT n [OFFSET m] al final → OFFSET m ROWS FETCH NEXT n ROWS ONLY
 *   (Oracle 12c+; no existe LIMIT en Oracle).
 * - CONCAT(a, b, c...) → (a || b || c): el CONCAT de Oracle solo acepta dos
 *   partes. Igual que CONCAT de PostgreSQL/SQLite, un NULL cuenta como ''.
 * - CONCAT_WS(sep, a, b...) → las partes no nulas unidas con sep.
 *
 * No toca cadenas entre comillas simples ni identificadores ya citados.
 */
final class OracleSql
{
    public static function translate(string $sql): string
    {
        $sql = self::quoteBackticks($sql);
        $sql = self::concat($sql);
        [$masked, $literals] = self::maskLiterals($sql);
        $masked = self::fromDual(self::tableAliases(self::innerLimits($masked)));
        $sql    = self::limit(strtr($masked, $literals));

        // Oracle rechaza el ";" final por OCI (ORA-00933/ORA-00911).
        return rtrim(rtrim($sql), ';');
    }

    /**
     * Alias de tabla o de subconsulta sin AS (Oracle no lo acepta ahí):
     * "FROM orders AS o" → "FROM orders o"; ") AS x WHERE" → ") x WHERE".
     * Un alias de columna ("(SELECT ...) AS total,") no se toca.
     */
    public static function tableAliases(string $sql): string
    {
        $ident = '(?:"[^"]+"|[A-Za-z_][A-Za-z0-9_$#]*)';
        $sql   = preg_replace('/\b(FROM|JOIN)(\s+' . $ident . '(?:\.' . $ident . ')?)\s+AS\s+(' . $ident . ')/i', '$1$2 $3', $sql) ?? $sql;

        return preg_replace(
            '/\)\s+AS\s+(' . $ident . ')(?=\s*(?:\)|;|$|\b(?:WHERE|JOIN|LEFT|RIGHT|INNER|CROSS|FULL|NATURAL|ON|GROUP|ORDER|UNION|HAVING|FETCH|OFFSET)\b))/i',
            ') $1',
            $sql
        ) ?? $sql;
    }

    /**
     * Cambia cada cadena '...' por una marca (\x01N\x01) para que las
     * expresiones regulares no la toquen. Los "identificadores" quedan.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private static function maskLiterals(string $sql): array
    {
        $literals = [];
        $masked   = preg_replace_callback("/'(?:[^']|'')*'/", static function (array $m) use (&$literals): string {
            $key            = "\x01" . count($literals) . "\x01";
            $literals[$key] = $m[0];

            return $key;
        }, $sql);

        return [$masked ?? $sql, $literals];
    }

    /**
     * Oracle 19c exige FROM: "SELECT (subconsulta) AS a, ..." sin FROM al
     * nivel superior recibe FROM DUAL. Recibe el SQL con las cadenas ocultas.
     */
    public static function fromDual(string $sql): string
    {
        $body = preg_replace('/--[^\n]*/', '', $sql) ?? $sql;
        if (preg_match('/^\s*SELECT\b/i', $body) !== 1) {
            return $sql;
        }
        $depth  = 0;
        $length = strlen($body);
        for ($i = 0; $i < $length; $i++) {
            $char = $body[$i];
            if ($char === '"') {
                $end = strpos($body, '"', $i + 1);
                $i   = $end === false ? $length : $end;
                continue;
            }
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            } elseif ($depth === 0 && ($char === 'F' || $char === 'f') && preg_match('/\GFROM\b/i', $body, $m, 0, $i) === 1
                && ($i === 0 || !preg_match('/[\w$#]/', $body[$i - 1]))) {
                return $sql;
            }
        }
        $trimmed = rtrim($sql);
        $semi    = str_ends_with($trimmed, ';');

        return rtrim($trimmed, ';') . ' FROM DUAL' . ($semi ? ';' : '');
    }

    /** LIMIT n [OFFSET m] que cierra una subconsulta o un CTE: "LIMIT 12 )". */
    private static function innerLimits(string $sql): string
    {
        return preg_replace_callback(
            '/\s+LIMIT\s+(\d+)(?:\s+OFFSET\s+(\d+))?(?=\s*\))/i',
            static fn (array $m): string => (isset($m[2]) && (int) $m[2] > 0 ? " OFFSET {$m[2]} ROWS" : '') . " FETCH NEXT {$m[1]} ROWS ONLY",
            $sql
        ) ?? $sql;
    }

    /** Recorre el SQL: fuera de cadenas aplica $outside a cada tramo. */
    private static function mapOutsideStrings(string $sql, callable $outside): string
    {
        $out    = '';
        $buffer = '';
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            if ($char === "'" || $char === '"') {
                $end = $i + 1;
                while ($end < $length) {
                    if ($sql[$end] === $char) {
                        if ($end + 1 < $length && $sql[$end + 1] === $char) {
                            $end += 2;
                            continue;
                        }
                        break;
                    }
                    $end++;
                }
                $out .= $outside($buffer) . substr($sql, $i, $end - $i + 1);
                $buffer = '';
                $i      = $end;
                continue;
            }
            $buffer .= $char;
        }

        return $out . $outside($buffer);
    }

    public static function quoteBackticks(string $sql): string
    {
        if (!str_contains($sql, '`')) {
            return $sql;
        }

        return self::mapOutsideStrings($sql, static fn (string $part): string => preg_replace_callback(
            '/`([^`]*)`/',
            static function (array $m): string {
                Connection::rememberUpperName($m[1]);

                return '"' . str_replace('"', '""', Connection::storedName($m[1])) . '"';
            },
            $part
        ) ?? $part);
    }

    /** LIMIT n / LIMIT n OFFSET m / LIMIT m, n al final de la consulta. */
    public static function limit(string $sql): string
    {
        $pattern = '/\s+LIMIT\s+(\d+)(?:\s*,\s*(\d+)|\s+OFFSET\s+(\d+))?\s*;?\s*$/i';
        if (preg_match($pattern, $sql, $m) !== 1) {
            return $sql;
        }
        if (isset($m[2]) && $m[2] !== '') {
            [$offset, $count] = [(int) $m[1], (int) $m[2]];
        } else {
            [$offset, $count] = [(int) ($m[3] ?? 0), (int) $m[1]];
        }
        $base = substr($sql, 0, -strlen($m[0]));

        return $base . ($offset > 0 ? " OFFSET {$offset} ROWS" : '') . " FETCH NEXT {$count} ROWS ONLY";
    }

    /** CONCAT() de 3+ partes y CONCAT_WS(), fuera de cadenas. */
    public static function concat(string $sql): string
    {
        if (stripos($sql, 'CONCAT') === false) {
            return $sql;
        }

        $out    = '';
        $offset = 0;
        while (preg_match('/\bCONCAT(_WS)?\s*\(/i', $sql, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $m[0][1];
            if (self::insideQuotes($sql, $start)) {
                $out .= substr($sql, $offset, $start + strlen($m[0][0]) - $offset);
                $offset = $start + strlen($m[0][0]);
                continue;
            }
            $open = $start + strlen($m[0][0]) - 1;
            $args = self::splitArgs($sql, $open, $close);
            if ($args === null) {
                break;
            }
            $args = array_map(static fn (string $a): string => self::concat(trim($a)), $args);
            $isWs = !empty($m[1][0]);

            if (!$isWs && count($args) <= 2) {
                $replacement = 'CONCAT(' . implode(', ', $args) . ')';
            } elseif (!$isWs) {
                $replacement = '(' . implode(' || ', $args) . ')';
            } else {
                $sep   = array_shift($args);
                $parts = array_map(static fn (string $a): string => "CASE WHEN ({$a}) IS NOT NULL THEN {$sep} || ({$a}) END", $args);
                $replacement = $parts === [] ? "''" : 'SUBSTR(' . implode(' || ', $parts) . ', NVL(LENGTH(' . $sep . '), 0) + 1)';
            }
            $out .= substr($sql, $offset, $start - $offset) . $replacement;
            $offset = $close + 1;
        }

        return $out . substr($sql, $offset);
    }

    private static function insideQuotes(string $sql, int $position): bool
    {
        $quote = null;
        for ($i = 0; $i < $position; $i++) {
            $char = $sql[$i];
            if ($quote === null && ($char === "'" || $char === '"')) {
                $quote = $char;
            } elseif ($quote === $char) {
                if ($i + 1 < $position && $sql[$i + 1] === $char) {
                    $i++;
                    continue;
                }
                $quote = null;
            }
        }

        return $quote !== null;
    }

    /**
     * Argumentos de la llamada cuyo "(" está en $open, respetando paréntesis
     * y cadenas. $close recibe la posición del ")" que la cierra.
     *
     * @return list<string>|null
     */
    private static function splitArgs(string $sql, int $open, ?int &$close): ?array
    {
        $depth  = 0;
        $args   = [];
        $start  = $open + 1;
        $length = strlen($sql);
        for ($i = $open; $i < $length; $i++) {
            $char = $sql[$i];
            if ($char === "'" || $char === '"') {
                $end = $i + 1;
                while ($end < $length) {
                    if ($sql[$end] === $char) {
                        if ($end + 1 < $length && $sql[$end + 1] === $char) {
                            $end += 2;
                            continue;
                        }
                        break;
                    }
                    $end++;
                }
                $i = $end;
                continue;
            }
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    $args[] = substr($sql, $start, $i - $start);
                    $close  = $i;

                    return $args;
                }
            } elseif ($char === ',' && $depth === 1) {
                $args[] = substr($sql, $start, $i - $start);
                $start  = $i + 1;
            }
        }

        return null;
    }
}
