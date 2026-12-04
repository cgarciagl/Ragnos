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

        if (version_compare(\SQLite3::version()['versionString'], self::SQLITE_CONCAT_VERSION, '>=')) {
            return;
        }

        self::registerConcat($conn);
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
