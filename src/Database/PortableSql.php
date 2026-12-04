<?php

namespace Ragnos\Database;

use CodeIgniter\Database\BaseConnection;

/**
 * SQL escrito a mano que funciona en MySQL/MariaDB y en PostgreSQL.
 *
 * El desarrollador cita los identificadores con acentos graves, como en
 * MySQL (`customerNumber`). En MySQL el SQL se usa tal cual; en PostgreSQL
 * los acentos graves se cambian por comillas dobles ("customerNumber"),
 * que es como ese motor conserva las mayúsculas de un nombre.
 *
 * No toca el contenido de cadenas entre comillas simples ni de
 * identificadores ya citados con comillas dobles.
 */
final class PortableSql
{
    public static function translate(string $sql, ?BaseConnection $db = null): string
    {
        if (!str_contains($sql, '`')) {
            return $sql;
        }

        $db ??= db_connect();
        if ($db->getPlatform() !== 'Postgre') {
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
}
