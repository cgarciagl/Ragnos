<?php

namespace Ragnos\Database;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Query;
use CodeIgniter\Events\Events;

/**
 * Consultas pesadas de SQLite en una sola pasada.
 *
 * SQLite3::query() de PHP ejecuta la consulta hasta su primera fila, la
 * reinicia y, al leer, la ejecuta otra vez desde el principio. En una consulta
 * que ordena o cuenta un millón de filas, todo ese trabajo ocurre antes de la
 * primera fila: tarda el doble. SQLite3::querySingle() no la reinicia, pero
 * devuelve una sola fila; por eso las llaves viajan juntas en una lista JSON.
 *
 * Los dos métodos devuelven null si no es SQLite o si no se pudo: el llamador
 * usa entonces la consulta normal, que da el mismo resultado o el error de
 * siempre.
 */
final class SqliteOnce
{
    /**
     * Una columna de la consulta, en su orden.
     *
     * @return list<string|int|float|null>|null
     */
    public static function column(BaseConnection $db, string $sql, string $column): ?array
    {
        $json = self::value($db, 'SELECT json_group_array(' . $db->escapeIdentifiers($column) . ") FROM ({$sql})");
        $list = is_string($json) ? json_decode($json, true) : null;

        return is_array($list) ? $list : null;
    }

    /**
     * El primer valor de la primera fila.
     *
     * @param array<string, mixed> $binds los del Query Builder (getBinds())
     */
    public static function value(BaseConnection $db, string $sql, array $binds = []): string|int|float|null
    {
        if ($db->getPlatform() !== 'SQLite3') {
            return null;
        }
        $db->initialize();
        $conn = $db->connID;
        if (!$conn instanceof \SQLite3) {
            return null;
        }

        $query = new Query($db);
        $query->setQuery($sql, $binds === [] ? null : $binds, false);
        $start = microtime(true);
        try {
            $value = @$conn->querySingle($query->getQuery());
        } catch (\Throwable) {
            return null; // SQLite sin funciones JSON, por ejemplo
        }
        $query->setDuration($start, microtime(true));
        Events::trigger('DBQuery', $query);

        return $value === false ? null : $value;
    }
}
