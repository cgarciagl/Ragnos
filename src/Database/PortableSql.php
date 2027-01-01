<?php

namespace Ragnos\Database;

use CodeIgniter\Database\BaseConnection;

/**
 * SQL escrito a mano que funciona en MySQL/MariaDB, PostgreSQL y SQLite.
 *
 * El desarrollador cita los identificadores con acentos graves, como en
 * MySQL (`customerNumber`). En MySQL el SQL se usa tal cual; en PostgreSQL
 * los acentos graves se cambian por comillas dobles ("customerNumber"),
 * que es como ese motor conserva las mayúsculas de un nombre.
 *
 * SQLite acepta los acentos graves tal cual. Lo que le falta en versiones
 * anteriores a 3.44 es CONCAT() y CONCAT_WS(), muy usadas en la opción
 * 'query' de los campos: Ragnos las agrega a la conexión (ver
 * prepareSqlite()).
 *
 * En Oracle (ver OracleSql) los acentos graves siguen la regla de nombres
 * del driver Ragnos\Database\OCI8 (`gen_usuarios` → "GEN_USUARIOS",
 * `customerNumber` → "customerNumber"), LIMIT pasa a FETCH FIRST y
 * CONCAT()/CONCAT_WS() de varias partes pasan a ||.
 *
 * No toca el contenido de cadenas entre comillas simples ni de
 * identificadores ya citados con comillas dobles.
 */
final class PortableSql
{
    /** Primera versión de SQLite con CONCAT() y CONCAT_WS() propias. */
    private const SQLITE_CONCAT_VERSION = '3.44.0';

    /** @var \WeakMap<object, true>|null conexiones SQLite ya preparadas */
    private static ?\WeakMap $prepared = null;

    public static function translate(string $sql, ?BaseConnection $db = null): string
    {
        $db ??= db_connect();
        $platform = $db->getPlatform();

        if ($platform === 'SQLite3') {
            self::prepareSqlite($db);

            return $sql;
        }

        if ($platform === 'OCI8') {
            return OracleSql::translate($sql);
        }

        if ($platform === 'Firebird') {
            return FirebirdSql::translate($sql);
        }

        if ($platform === 'SQLSRV') {
            return SqlsrvSql::translate($sql);
        }

        if ($platform !== 'Postgre' || !str_contains($sql, '`')) {
            return $sql;
        }

        $out    = '';
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($char === "'" || $char === '"') {
                // Copiar la cadena o el identificador completo ('' y "" son escapes).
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
                $out .= '"' . str_replace('"', '""', substr($sql, $i + 1, $end - $i - 1)) . '"';
                $i = $end;
                continue;
            }

            $out .= $char;
        }

        return $out;
    }

    /** Año (entero) de una columna de fecha, en el motor en uso. */
    public static function year(string $column, ?BaseConnection $db = null): string
    {
        return match (($db ?? db_connect())->getPlatform()) {
            'Postgre'          => "CAST(EXTRACT(YEAR FROM {$column}) AS INTEGER)",
            'SQLite3'          => "CAST(strftime('%Y', {$column}) AS INTEGER)",
            'OCI8', 'Firebird' => "EXTRACT(YEAR FROM {$column})",
            default            => "YEAR({$column})",
        };
    }

    /** Mes (1-12) de una columna de fecha, en el motor en uso. */
    public static function month(string $column, ?BaseConnection $db = null): string
    {
        return match (($db ?? db_connect())->getPlatform()) {
            'Postgre'          => "CAST(EXTRACT(MONTH FROM {$column}) AS INTEGER)",
            'SQLite3'          => "CAST(strftime('%m', {$column}) AS INTEGER)",
            'OCI8', 'Firebird' => "EXTRACT(MONTH FROM {$column})",
            default            => "MONTH({$column})",
        };
    }

    /** Texto 'AAAA-MM' de una columna de fecha (ordena bien como texto). */
    public static function yearMonth(string $column, ?BaseConnection $db = null): string
    {
        return match (($db ?? db_connect())->getPlatform()) {
            'Postgre', 'OCI8' => "TO_CHAR({$column}, 'YYYY-MM')",
            'Firebird'        => "SUBSTRING(CAST({$column} AS VARCHAR(10)) FROM 1 FOR 7)",
            'SQLSRV'          => "FORMAT({$column}, 'yyyy-MM')",
            'SQLite3'         => "strftime('%Y-%m', {$column})",
            default           => "DATE_FORMAT({$column}, '%Y-%m')",
        };
    }

    /**
     * Agrega CONCAT() y CONCAT_WS() a una conexión SQLite anterior a 3.44,
     * con el comportamiento de las nativas de SQLite (y de PostgreSQL): los
     * NULL se ignoran. Una sola vez por conexión.
     */
    public static function prepareSqlite(BaseConnection $db): void
    {
        $db->initialize();
        $conn = $db->connID;
        if (!$conn instanceof \SQLite3) {
            return;
        }

        self::$prepared ??= new \WeakMap();
        if (isset(self::$prepared[$conn])) {
            return;
        }
        self::$prepared[$conn] = true;

        self::registerFold($conn);

        if (version_compare(\SQLite3::version()['versionString'], self::SQLITE_CONCAT_VERSION, '>=')) {
            return;
        }

        self::registerConcat($conn);
    }

    /** Acentos y eñe que la búsqueda trata como su letra base (como las collations _ci de MySQL). */
    public const FOLD_FROM = 'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ';
    public const FOLD_TO   = 'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao';

    /**
     * Texto en minúsculas y sin acentos, para buscar como MySQL ("jose"
     * encuentra "José", "NUÑEZ" encuentra "Núñez"). Los comodines % y _ y
     * el carácter de escape no cambian.
     */
    public static function fold(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        static $map = null;
        $map ??= array_combine(mb_str_split(self::FOLD_FROM), mb_str_split(self::FOLD_TO));

        return strtr(mb_strtolower($text, 'UTF-8'), $map);
    }

    /**
     * Expresión SQL que aplica fold() en el motor: en SQLite, la función
     * RAGNOS_FOLD (registrada por prepareSqlite(); el LIKE y lower() de
     * SQLite solo ignoran mayúsculas en ASCII); en PostgreSQL, lower() más
     * translate(), sin extensiones; en MySQL, la expresión tal cual (su
     * collation ya ignora mayúsculas y acentos).
     */
    public static function foldExpression(string $expression, BaseConnection $db): string
    {
        return match ($db->getPlatform()) {
            'SQLite3'  => "RAGNOS_FOLD(({$expression}))",
            'Postgre'  => "TRANSLATE(LOWER(CAST(({$expression}) AS TEXT)), '" . self::FOLD_FROM . "', '" . self::FOLD_TO . "')",
            'OCI8'     => "TRANSLATE(LOWER(({$expression})), '" . self::FOLD_FROM . "', '" . self::FOLD_TO . "')",
            'Firebird' => "CAST(({$expression}) AS BLOB SUB_TYPE TEXT CHARACTER SET UTF8) COLLATE UNICODE_CI_AI",
            'SQLSRV'   => "CAST(({$expression}) AS NVARCHAR(MAX)) COLLATE Latin1_General_CI_AI",
            default    => $expression,
        };
    }

    /**
     * Condición "la expresión es igual al texto", como la resuelve MySQL: sin
     * distinguir mayúsculas ni acentos ni contar los espacios del final. En
     * SQLite hay que llamar antes a prepareSqlite().
     */
    public static function foldEquals(string $expression, string $text, BaseConnection $db): string
    {
        $text   = rtrim($text);
        $folded = $db->escape((string) self::fold($text));

        return match ($db->getPlatform()) {
            // RAGNOS_FOLD solo donde hay letras que NOCASE no conoce (ver foldContains()).
            'SQLite3'  => "(RTRIM({$expression}) = {$folded} COLLATE NOCASE OR (({$expression}) GLOB '*[^ -~]*' AND RAGNOS_FOLD(RTRIM({$expression})) = {$folded}))",
            'Postgre'  => self::foldExpression("RTRIM(CAST(({$expression}) AS TEXT))", $db) . " = {$folded}",
            'OCI8'     => self::foldExpression("RTRIM({$expression})", $db) . " = {$folded}",
            'Firebird' => self::foldExpression("TRIM(TRAILING FROM {$expression})", $db) . " = {$folded}",
            'SQLSRV'   => "({$expression}) COLLATE Latin1_General_CI_AI = " . $db->escape($text),
            default    => "{$expression} = " . $db->escape($text),
        };
    }

    /**
     * Condición "la expresión contiene el texto", sin distinguir mayúsculas ni
     * acentos, en los motores cuyo LIKE sí los distingue. En SQLite hay que
     * llamar antes a prepareSqlite().
     */
    public static function foldContains(string $expression, string $text, BaseConnection $db): string
    {
        if ($db->getPlatform() === 'Firebird') {
            return FirebirdSql::contains($expression, $text, static fn (string $value): string => (string) $db->escapeString($value));
        }
        $folded = (string) self::fold($text);
        if ($db->getPlatform() === 'SQLite3' && preg_match('/\bselect\b/i', $expression) !== 1) {
            // RAGNOS_FOLD es una función de PHP: llamarla por cada valor de una
            // tabla grande es casi todo el tiempo de la búsqueda. El LIKE de
            // SQLite ya ignora mayúsculas en ASCII, así que solo hace falta en
            // los valores con otras letras, y en ninguno si se buscan cifras.
            // Un decimal se escribe distinto en SQLite (100.0) y en PHP (100).
            // Con una subconsulta no: repetirla costaría más.
            $other      = preg_match('/\p{L}/u', $folded) === 1 ? " OR ({$expression}) GLOB '*[^ -~]*'" : '';
            $expression = "CASE WHEN typeof({$expression}) = 'real'{$other} THEN RAGNOS_FOLD({$expression}) ELSE ({$expression}) END";

            return "({$expression}) LIKE '%" . $db->escapeLikeString($folded) . "%'" . sprintf($db->likeEscapeStr, $db->likeEscapeChar);
        }
        $fast = self::fastContains($expression, $folded, $db);
        if ($fast !== null) {
            return $fast;
        }
        // En SQL Server el patrón va como literal Unicode (N'...').
        $prefix = $db->getPlatform() === 'SQLSRV' ? 'N' : '';

        return self::foldExpression($expression, $db) . " LIKE {$prefix}'%" . $db->escapeLikeString($folded) . "%'"
            . sprintf($db->likeEscapeStr, $db->likeEscapeChar);
    }

    /**
     * La misma condición de foldContains() en PostgreSQL, Oracle y SQL Server,
     * sin quitar los acentos de cada valor de la tabla, que es casi todo el
     * tiempo de una búsqueda:
     *
     * - Cifras y signos no tienen mayúsculas ni acentos: basta un LIKE directo.
     * - PostgreSQL y Oracle: primero LIKE sobre LOWER(), con "_" en el lugar de
     *   las letras que pueden llevar acento ("garcía" → "g_r___"). Solo los
     *   valores que pasan ese filtro usan TRANSLATE(). En PostgreSQL la
     *   comparación con TRANSLATE() siempre queda, unida con AND, para que un
     *   índice pg_trgm sobre esa expresión sirva (ver avanzado/postgresql.md).
     * - SQL Server: comparar con una collation binaria ([gG][aA]...) cuesta
     *   mucho menos que con una _CI_AI, que solo hace falta en los valores con
     *   algún carácter fuera de ASCII.
     *
     * Null si no hay atajo: con una subconsulta, repetirla costaría más.
     */
    private static function fastContains(string $expression, string $folded, BaseConnection $db): ?string
    {
        $platform = $db->getPlatform();
        if (!in_array($platform, ['Postgre', 'OCI8', 'SQLSRV'], true) || $folded === '') {
            return null;
        }
        $escape  = sprintf($db->likeEscapeStr, $db->likeEscapeChar);
        $pattern = (string) $db->escapeLikeString($folded);
        $binary  = "CAST(({$expression}) AS NVARCHAR(MAX)) COLLATE Latin1_General_100_BIN2";
        $value   = $platform === 'Postgre' ? "CAST(({$expression}) AS TEXT)" : "({$expression})";

        if (preg_match('/[^ -@\[-`{-~]/', $folded) !== 1) {
            return match ($platform) {
                'SQLSRV'  => "{$binary} LIKE N'%{$pattern}%'{$escape}",
                'Postgre' => "({$value} LIKE '%{$pattern}%'{$escape} AND " . self::foldExpression($expression, $db) . " LIKE '%{$pattern}%'{$escape})",
                default   => "{$value} LIKE '%{$pattern}%'{$escape}",
            };
        }
        if (preg_match('/\bselect\b/i', $expression) === 1) {
            return null;
        }

        if ($platform === 'SQLSRV') {
            if (preg_match('/[^ -~]/', $folded) === 1) {
                return null;
            }
            $letters = preg_replace_callback('/[a-z]/', static fn (array $m): string => '[' . $m[0] . strtoupper($m[0]) . ']', $pattern);

            return "({$binary} LIKE N'%{$letters}%'{$escape} OR ({$binary} LIKE N'%[^ -~]%' AND "
                . self::foldExpression($expression, $db) . " LIKE N'%{$pattern}%'{$escape}))";
        }

        $mask = strtr($pattern, array_fill_keys(array_unique(str_split(self::FOLD_TO)), '_'));
        if (trim($mask, '_') === '') {
            return null; // "año" → "___": el filtro no descartaría casi nada
        }

        $exact = "(LOWER({$value}) LIKE '%{$mask}%'{$escape} AND " . self::foldExpression($expression, $db) . " LIKE '%{$pattern}%'{$escape})";

        return $platform === 'Postgre' ? $exact : "(LOWER({$value}) LIKE '%{$pattern}%'{$escape} OR {$exact})";
    }

    /** @internal */
    public static function registerFold(\SQLite3 $conn): void
    {
        $flags = defined('SQLITE3_DETERMINISTIC') ? SQLITE3_DETERMINISTIC : 0;
        $conn->createFunction('RAGNOS_FOLD', static fn ($v) => $v === null ? null : self::fold((string) $v), 1, $flags);
    }

    /** @internal Público para poder probarlo en cualquier versión de SQLite. */
    public static function registerConcat(\SQLite3 $conn): void
    {
        $flags = defined('SQLITE3_DETERMINISTIC') ? SQLITE3_DETERMINISTIC : 0;

        $conn->createFunction('CONCAT', static fn (...$parts): string => implode('', array_map(
            static fn ($v): string => (string) $v,
            array_filter($parts, static fn ($v): bool => $v !== null)
        )), -1, $flags);

        $conn->createFunction('CONCAT_WS', static function ($separator, ...$parts): ?string {
            if ($separator === null) {
                return null;
            }

            return implode((string) $separator, array_map(
                static fn ($v): string => (string) $v,
                array_filter($parts, static fn ($v): bool => $v !== null)
            ));
        }, -1, $flags);
    }
}
