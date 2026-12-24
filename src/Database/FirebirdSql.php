<?php

namespace Ragnos\Database;

/**
 * Traducción a Firebird (4.0+) del SQL escrito a mano (lo usa PortableSql
 * cuando la conexión es Ragnos\Database\Firebird):
 *
 * - `nombre` → "NOMBRE" o "nombreCamel", con la regla de nombres de
 *   {@see OracleNames}.
 * - LIMIT n [OFFSET m] / LIMIT m, n (al final o cerrando subconsultas/CTE)
 *   → OFFSET m ROWS FETCH NEXT n ROWS ONLY.
 * - CONCAT(a, b, ...) → (COALESCE(a, '') || COALESCE(b, '') ...): Firebird no
 *   tiene CONCAT() y || devuelve NULL si alguna parte es NULL.
 * - CONCAT_WS(sep, a, b, ...) → partes no nulas unidas con sep mediante
 *   SUBSTRING(... FROM CHAR_LENGTH(sep) + 1).
 * - SELECT sin FROM al nivel superior → FROM RDB$DATABASE.
 *
 * No toca cadenas entre comillas simples ni identificadores ya citados.
 */
final class FirebirdSql
{
    public static function translate(string $sql): string
    {
        $sql                 = OracleSql::quoteBackticks($sql);
        $sql                 = self::concat($sql);
        [$masked, $literals] = self::maskLiterals($sql);
        $masked              = self::fromRdbDatabase(self::innerLimits($masked));
        $sql                 = OracleSql::limit(strtr($masked, $literals));

        // Firebird rechaza el ";" final a través de PDO.
        return rtrim(rtrim($sql), ';');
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
     * Firebird exige FROM: "SELECT (subconsulta) AS a, ..." sin FROM al nivel
     * superior recibe FROM RDB$DATABASE. Recibe el SQL con las cadenas ocultas.
     */
    public static function fromRdbDatabase(string $sql): string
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

        return rtrim($trimmed, ';') . ' FROM RDB$DATABASE' . ($semi ? ';' : '');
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

    /** CONCAT() y CONCAT_WS(), fuera de cadenas. */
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

            if (!$isWs) {
                $parts       = array_map(static fn (string $a): string => "COALESCE({$a}, '')", $args);
                $replacement = $parts === [] ? "''" : '(' . implode(' || ', $parts) . ')';
            } else {
                $sep   = array_shift($args);
                $parts = array_map(
                    static fn (string $a): string => "CASE WHEN ({$a}) IS NOT NULL THEN ({$sep}) || ({$a}) ELSE '' END",
                    $args
                );
                $replacement = $parts === []
                    ? "CASE WHEN ({$sep}) IS NULL THEN NULL ELSE '' END"
                    : 'CASE WHEN (' . $sep . ') IS NULL THEN NULL ELSE SUBSTRING((' . implode(' || ', $parts) . ') FROM CHAR_LENGTH(' . $sep . ') + 1) END';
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

    /** Más largo que esto, la búsqueda usa la collation: el patrón crece con cada letra. */
    private const MAX_PATTERN_LETTERS = 100;

    /**
     * "La expresión contiene el texto", sin distinguir mayúsculas ni acentos.
     *
     * Con la collation UNICODE_CI_AI, Firebird convierte el texto de cada fila
     * antes de compararlo: buscar en 100 000 clientes ocupaba un núcleo segundo
     * y medio. SIMILAR TO recorre el texto tal cual con una lista de las
     * variantes de cada letra ([eEéÉèÈ...]) y tarda alrededor de la décima parte.
     *
     * @param \Closure(string): string $escape escapa una cadena para ponerla entre comillas simples
     */
    public static function contains(string $expression, string $text, \Closure $escape): string
    {
        if (mb_strlen($text) > self::MAX_PATTERN_LETTERS) {
            $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], PortableSql::fold($text));

            return "CAST(({$expression}) AS BLOB SUB_TYPE TEXT CHARACTER SET UTF8) COLLATE UNICODE_CI_AI LIKE '%" . $escape($like) . "%' ESCAPE '!'";
        }

        // Un número, una fecha o una columna WIN1252 no se pueden comparar con un
        // patrón con acentos ("Cannot transliterate"): unirlos con '' los pasa a UTF8.
        $expression = "'' || ({$expression})";

        return "({$expression}) SIMILAR TO '" . $escape(self::containsPattern($text)) . "' ESCAPE '!'";
    }

    /** Patrón de SIMILAR TO para {@see contains()}, con "!" como carácter de escape. */
    public static function containsPattern(string $text): string
    {
        $pattern = '%';
        foreach (mb_str_split(self::withoutMarks($text)) as $char) {
            if (preg_match('/^\p{L}$/u', $char) === 1) {
                $lower    = mb_strtolower($char, 'UTF-8');
                $variants = array_filter([$lower, mb_strtoupper($char, 'UTF-8')], static fn (string $c): bool => mb_strlen($c) === 1);
                $variants = array_unique([...$variants, $char, ...(self::letterVariants()[$lower] ?? [])]);
                // Tras la letra puede venir el acento como carácter aparte (texto de macOS).
                $pattern .= '[' . implode('', $variants) . "][\u{300}-\u{36F}]*";
                continue;
            }
            $pattern .= preg_match('/^[!%_\[\]()|^\-+*?{}]$/', $char) === 1 ? '!' . $char : $char;
        }

        return $pattern . '%';
    }

    /** "Muñoz" => "Munoz": cada letra sin sus acentos. */
    private static function withoutMarks(string $text): string
    {
        if (!class_exists(\Normalizer::class)) {
            return PortableSql::fold($text);
        }
        $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);

        return $decomposed === false ? $text : (string) preg_replace('/[\x{300}-\x{36F}]/u', '', $decomposed);
    }

    /** @return array<string, list<string>> letra minúscula sin acento => sus variantes con acento */
    private static function letterVariants(): array
    {
        static $variants = null;
        if ($variants !== null) {
            return $variants;
        }
        $variants = [];
        // Latín, griego y cirílico con acentos.
        foreach ([[0xC0, 0x24F], [0x386, 0x3CE], [0x400, 0x4FF], [0x1E00, 0x1EFF]] as [$from, $to]) {
            for ($code = $from; $code <= $to; $code++) {
                $letter = mb_chr($code, 'UTF-8');
                $plain  = self::withoutMarks($letter);
                if ($plain !== $letter && mb_strlen($plain) === 1) {
                    $variants[mb_strtolower($plain, 'UTF-8')][] = $letter;
                }
            }
        }

        return $variants;
    }
}
