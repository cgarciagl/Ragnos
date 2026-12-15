<?php

namespace Ragnos\Database;

/**
 * Traducción a Microsoft SQL Server (2017+) del SQL escrito a mano (lo usa
 * PortableSql cuando la conexión es Ragnos\Database\SQLSRV):
 *
 * - `nombre` → [nombre] (escapando ] como ]]).
 * - LIMIT n [OFFSET m] / LIMIT m, n (al final o cerrando subconsultas/CTE)
 *   → [ORDER BY (SELECT NULL)] OFFSET m ROWS FETCH NEXT n ROWS ONLY.
 *   SQL Server exige ORDER BY y OFFSET antes de FETCH NEXT.
 *
 * SQL Server 2017+ ya trae CONCAT() y CONCAT_WS() nativas, así que no hace
 * falta reescribirlas. No toca cadenas entre comillas simples ni
 * identificadores ya citados con comillas dobles.
 */
final class SqlsrvSql
{
    public static function translate(string $sql): string
    {
        $sql                 = self::quoteBackticks($sql);
        [$masked, $literals] = self::maskLiterals($sql);
        $masked              = self::innerLimits($masked);
        $sql                 = self::limit(strtr($masked, $literals));

        return $sql;
    }

    /** Cambia `ident` por [ident] fuera de cadenas '...' e "identificadores". */
    public static function quoteBackticks(string $sql): string
    {
        if (! str_contains($sql, '`')) {
            return $sql;
        }

        $out    = '';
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
                $out .= substr($sql, $i, $end - $i + 1);
                $i = $end;
                continue;
            }

            if ($char === '`') {
                $end = strpos($sql, '`', $i + 1);
                if ($end === false) {
                    $out .= substr($sql, $i);
                    break;
                }
                $ident = substr($sql, $i + 1, $end - $i - 1);
                $out  .= '[' . str_replace(']', ']]', $ident) . ']';
                $i     = $end;
                continue;
            }

            $out .= $char;
        }

        return $out;
    }

    /**
     * LIMIT n / LIMIT n OFFSET m / LIMIT m, n al final de la consulta.
     * Si no hay ORDER BY al nivel superior antes del LIMIT, añade
     * `ORDER BY (SELECT NULL)` (SQL Server exige ORDER BY para OFFSET/FETCH).
     */
    public static function limit(string $sql): string
    {
        $pattern = '/\s+LIMIT\s+(\d+)(?:\s*,\s*(\d+)|\s+OFFSET\s+(\d+))?\s*(;)?\s*$/i';
        if (preg_match($pattern, $sql, $m) !== 1) {
            return $sql;
        }
        if (isset($m[2]) && $m[2] !== '') {
            [$offset, $count] = [(int) $m[1], (int) $m[2]];
        } else {
            [$offset, $count] = [(int) ($m[3] ?? 0), (int) $m[1]];
        }
        $semi = $m[4] ?? '';
        $base = substr($sql, 0, -strlen($m[0]));

        $orderBy = self::hasTopLevelOrderBy($base) ? '' : ' ORDER BY (SELECT NULL)';

        return $base . $orderBy . " OFFSET {$offset} ROWS FETCH NEXT {$count} ROWS ONLY" . $semi;
    }

    /** LIMIT n [OFFSET m] que cierra una subconsulta o un CTE: "LIMIT 12 )". */
    private static function innerLimits(string $sql): string
    {
        return preg_replace_callback(
            '/\s+LIMIT\s+(\d+)(?:\s*,\s*(\d+)|\s+OFFSET\s+(\d+))?(?=\s*\))/i',
            static function (array $m): string {
                if (isset($m[2]) && $m[2] !== '') {
                    [$offset, $count] = [(int) $m[1], (int) $m[2]];
                } else {
                    [$offset, $count] = [(int) ($m[3] ?? 0), (int) $m[1]];
                }

                return " OFFSET {$offset} ROWS FETCH NEXT {$count} ROWS ONLY";
            },
            $sql
        ) ?? $sql;
    }

    /**
     * Comprueba si el SQL (ya con cadenas ocultas o normal) tiene ORDER BY
     * fuera de paréntesis (nivel superior).
     */
    private static function hasTopLevelOrderBy(string $sql): bool
    {
        $depth  = 0;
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
                $i = $end;
                continue;
            }
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            } elseif ($depth === 0 && ($char === 'O' || $char === 'o')
                && preg_match('/\GORDER\s+BY\b/i', $sql, $m, 0, $i) === 1
                && ($i === 0 || ! preg_match('/[\w$#]/', $sql[$i - 1]))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cambia cada cadena '...' por una marca (\x01N\x01) para que las
     * expresiones regulares no la toquen.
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
}
