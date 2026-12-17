<?php

namespace Ragnos\Database;

/**
 * Traducción a Microsoft SQL Server (2017+) del SQL escrito a mano (lo usa
 * PortableSql cuando la conexión es Ragnos\Database\SQLSRV):
 *
 * - `nombre` → [nombre] (escapando ] como ]]).
 * - LIMIT n [OFFSET m] / LIMIT m, n (al final o cerrando subconsultas/CTE)
 *   → [ORDER BY (SELECT NULL)] OFFSET m ROWS FETCH NEXT n ROWS ONLY.
 *   SQL Server exige ORDER BY y OFFSET antes de FETCH NEXT, también dentro
 *   de una subconsulta.
 *
 * {@see self::prepareCtes()} (lo usa la conexión SQLSRV antes de ejecutar)
 * quita la calificación de los nombres de CTE y permite ORDER BY en ellas.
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

    /**
     * LIMIT n [OFFSET m] que cierra una subconsulta o un CTE: "LIMIT 12 )".
     * Si esa subconsulta no trae su propio ORDER BY, añade
     * `ORDER BY (SELECT NULL)`: SQL Server rechaza OFFSET sin ORDER BY.
     */
    private static function innerLimits(string $sql): string
    {
        $pattern = '/\s+LIMIT\s+(\d+)(?:\s*,\s*(\d+)|\s+OFFSET\s+(\d+))?(?=\s*\))/i';
        if (preg_match_all($pattern, $sql, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === 0) {
            return $sql;
        }

        // De atrás hacia adelante para que los desplazamientos sigan valiendo.
        foreach (array_reverse($matches) as $m) {
            [$text, $start] = $m[0];
            if (isset($m[2]) && $m[2][0] !== '' && $m[2][1] !== -1) {
                [$offset, $count] = [(int) $m[1][0], (int) $m[2][0]];
            } else {
                $offset = isset($m[3]) && $m[3][1] !== -1 ? (int) $m[3][0] : 0;
                $count  = (int) $m[1][0];
            }

            $open    = self::openingParenthesis($sql, $start);
            $inner   = substr($sql, $open + 1, $start - $open - 1);
            $orderBy = self::hasTopLevelOrderBy($inner) ? '' : ' ORDER BY (SELECT NULL)';

            $sql = substr($sql, 0, $start)
                . $orderBy . " OFFSET {$offset} ROWS FETCH NEXT {$count} ROWS ONLY"
                . substr($sql, $start + strlen($text));
        }

        return $sql;
    }

    /** Posición del "(" que abre el paréntesis que contiene la posición dada (-1 si no hay). */
    private static function openingParenthesis(string $sql, int $position): int
    {
        $depth = 0;
        for ($i = $position - 1; $i >= 0; $i--) {
            if ($sql[$i] === ')') {
                $depth++;
            } elseif ($sql[$i] === '(') {
                if ($depth === 0) {
                    return $i;
                }
                $depth--;
            }
        }

        return -1;
    }

    /**
     * Prepara las CTE (`WITH a AS (...), b AS (...) SELECT ...`) para SQL Server:
     *
     * - Quita el prefijo `"bd"."esquema".` (o `[bd].[esquema].`) de los
     *   nombres de CTE: el Builder de CI4 califica todas las tablas del FROM,
     *   pero SQL Server rechaza `"bd"."dbo"."mi_cte"` cuando `mi_cte` es una CTE.
     * - Si el cuerpo de una CTE termina con ORDER BY sin TOP ni OFFSET, añade
     *   `OFFSET 0 ROWS` (SQL Server rechaza ORDER BY dentro de una CTE sin
     *   ellos, error 1033). Así funciona la consulta base de un
     *   RQueryController que trae ORDER BY, como en los otros motores.
     *
     * El SQL debe empezar por WITH; si no, se devuelve igual.
     */
    public static function prepareCtes(string $sql): string
    {
        if (preg_match('/^\s*WITH\s+/i', $sql, $m) !== 1) {
            return $sql;
        }

        $length = strlen($sql);
        $pos    = strlen($m[0]);
        $names  = [];
        $bodies = [];

        while ($pos < $length) {
            if (preg_match('/\G(?:"([^"]+)"|\[((?:[^\]]|\]\])+)\]|([A-Za-z_#@][\w$#@]*))\s*/', $sql, $nm, 0, $pos) !== 1) {
                break;
            }
            $name = ($nm[1] ?? '') !== '' ? $nm[1] : ((($nm[2] ?? '') !== '') ? str_replace(']]', ']', $nm[2]) : ($nm[3] ?? ''));
            $pos += strlen($nm[0]);

            // Lista de columnas opcional: nombre (c1, c2) AS (...)
            if ($pos < $length && $sql[$pos] === '(') {
                $close = self::closingParenthesis($sql, $pos);
                if ($close === -1) {
                    break;
                }
                $pos = $close + 1;
                $pos += strspn($sql, " \t\r\n", $pos);
            }

            if (preg_match('/\GAS\s*\(/i', $sql, $am, 0, $pos) !== 1) {
                break;
            }
            $open  = $pos + strlen($am[0]) - 1;
            $close = self::closingParenthesis($sql, $open);
            if ($close === -1) {
                break;
            }

            $names[]  = $name;
            $bodies[] = [$open + 1, $close];
            $pos      = $close + 1;
            $pos += strspn($sql, " \t\r\n", $pos);

            if ($pos < $length && $sql[$pos] === ',') {
                $pos++;
                $pos += strspn($sql, " \t\r\n", $pos);

                continue;
            }

            break;
        }

        if ($names === []) {
            return $sql;
        }

        // Cuerpos con ORDER BY sin TOP ni OFFSET: + OFFSET 0 ROWS (de atrás hacia adelante).
        foreach (array_reverse($bodies) as [$from, $to]) {
            $body    = substr($sql, $from, $to - $from);
            $trimmed = rtrim($body, " \t\r\n;");
            if (self::needsOffsetForOrderBy($trimmed)) {
                $sql = substr($sql, 0, $from) . $trimmed . ' OFFSET 0 ROWS' . substr($sql, $to);
            }
        }

        foreach ($names as $cte) {
            $quoted = preg_quote($cte, '/');
            $sql    = preg_replace('/"[^"]+"\."[^"]+"\."' . $quoted . '"/i', '"' . $cte . '"', $sql) ?? $sql;
            $sql    = preg_replace(
                '/\[[^\]]+\]\.\[[^\]]+\]\.\[' . preg_quote(str_replace(']', ']]', $cte), '/') . '\]/i',
                '[' . str_replace(']', ']]', $cte) . ']',
                $sql
            ) ?? $sql;
        }

        return $sql;
    }

    /** ORDER BY al nivel superior sin TOP ni OFFSET/FOR XML/FOR JSON que lo permitan. */
    private static function needsOffsetForOrderBy(string $body): bool
    {
        [$masked] = self::maskLiterals($body);
        if (! self::hasTopLevelOrderBy($masked)) {
            return false;
        }
        $topLevel = self::topLevelText($masked);
        if (preg_match('/\bOFFSET\s+\S+\s+ROWS?\b/i', $topLevel) === 1
            || preg_match('/\bFOR\s+(?:XML|JSON)\b/i', $topLevel) === 1) {
            return false;
        }

        return preg_match('/^\s*SELECT\s+(?:ALL\s+|DISTINCT\s+)?TOP\b/i', $topLevel) !== 1;
    }

    /** El SQL sin lo que está entre paréntesis (solo el nivel superior). */
    private static function topLevelText(string $sql): string
    {
        $out   = '';
        $depth = 0;
        $len   = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $char = $sql[$i];
            if ($char === '(') {
                $depth++;
                $out .= ' ';
            } elseif ($char === ')') {
                $depth = max(0, $depth - 1);
                $out .= ' ';
            } elseif ($depth === 0) {
                $out .= $char;
            }
        }

        return $out;
    }

    /** Posición del ")" que cierra el "(" en $open, saltando cadenas e identificadores citados (-1 si no hay). */
    private static function closingParenthesis(string $sql, int $open): int
    {
        $depth  = 0;
        $length = strlen($sql);
        for ($i = $open; $i < $length; $i++) {
            $char = $sql[$i];
            if ($char === "'" || $char === '"' || $char === '[') {
                $closeChar = $char === '[' ? ']' : $char;
                $end       = $i + 1;
                while ($end < $length) {
                    if ($sql[$end] === $closeChar) {
                        if ($end + 1 < $length && $sql[$end + 1] === $closeChar) {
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
                    return $i;
                }
            }
        }

        return -1;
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
