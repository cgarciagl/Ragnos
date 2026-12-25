<?php

namespace Ragnos\Database\Firebird;

use PDO;
use PDOStatement;

/**
 * Resultado de una sentencia de Firebird ya leído completo.
 *
 * El driver confirma la transacción corta de cada sentencia en cuanto la
 * ejecuta (ver Connection), así que las filas se leen antes y se guardan
 * aquí. Los BOOLEAN llegan como 1/0, igual que en MySQL y SQLite.
 */
final class ResultSet
{
    /** @var list<array{name: string, pdo_type: int, len: int, precision: int}> */
    public array $columns = [];

    /** @var list<list<mixed>> */
    public array $rows = [];

    public int $affectedRows = 0;

    public int $position = 0;

    /** Bytes que PDO conserva del nombre de una columna. */
    public const NAME_BYTES = 31;

    /**
     * @param string                          $sql        para recuperar los nombres recortados
     * @param (\Closure(string): ?string)|null $columnName nombre completo de una columna de tabla, dado su principio
     */
    public static function fromStatement(PDOStatement $stmt, string $sql = '', ?\Closure $columnName = null): self
    {
        $set   = new self();
        $count = $stmt->columnCount();
        for ($i = 0; $i < $count; $i++) {
            $meta           = $stmt->getColumnMeta($i) ?: [];
            $set->columns[] = [
                'name'      => (string) ($meta['name'] ?? ('COLUMN' . $i)),
                'pdo_type'  => (int) ($meta['pdo_type'] ?? PDO::PARAM_STR),
                'len'       => (int) ($meta['len'] ?? 0),
                'precision' => (int) ($meta['precision'] ?? 0),
            ];
        }

        foreach (self::fullNames(array_column($set->columns, 'name'), $sql, $columnName) as $i => $name) {
            $set->columns[$i]['name'] = $name;
        }

        if ($count > 0) {
            foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
                foreach ($row as $j => $value) {
                    if (is_bool($value)) {
                        $row[$j] = $value ? 1 : 0;
                    }
                }
                $set->rows[] = $row;
            }
        }

        $set->affectedRows = $stmt->rowCount();
        $stmt->closeCursor();

        return $set;
    }

    /**
     * Firebird 4 admite nombres de 63 caracteres, pero PDO los entrega en un
     * espacio de 31 bytes: "nombreCompleto_salesRepEmployeeNumber" llegaba
     * como "nombreCompleto_salesRepEmployee" (a veces con basura detrás) y la
     * grilla mostraba vacío el texto de la relación. El nombre completo está
     * escrito en la consulta o, con SELECT *, en la tabla.
     *
     * @param list<string>                    $names
     * @param (\Closure(string): ?string)|null $columnName
     *
     * @return list<string>
     */
    public static function fullNames(array $names, string $sql, ?\Closure $columnName = null): array
    {
        $written = null;
        $used    = [];
        foreach ($names as $i => $name) {
            if (strlen($name) < self::NAME_BYTES) {
                continue;
            }
            $start = substr($name, 0, self::NAME_BYTES);
            $written ??= self::longNames($sql);
            // Dos nombres con el mismo principio: en el orden en que se escribieron.
            $matches = array_values(array_filter($written, static fn (string $long): bool => str_starts_with($long, $start)));
            if ($matches !== []) {
                $turn      = $used[$start] ?? 0;
                $names[$i] = $matches[min($turn, count($matches) - 1)];
                $used[$start] = $turn + 1;
                continue;
            }
            $names[$i] = ($columnName !== null ? $columnName($start) : null) ?? $start;
        }

        return $names;
    }

    /** @return list<string> nombres de más de NAME_BYTES escritos en la consulta, sin repetir */
    private static function longNames(string $sql): array
    {
        $sql = (string) preg_replace("/'(?:[^']|'')*'/", "''", $sql);
        preg_match_all('/"((?:[^"]|"")+)"|\b[A-Za-z][\w$]*/', $sql, $found, PREG_SET_ORDER);
        $names = [];
        foreach ($found as $m) {
            $name = isset($m[1]) ? str_replace('""', '"', $m[1]) : strtoupper($m[0]);
            if (strlen($name) > self::NAME_BYTES) {
                $names[$name] = true;
            }
        }

        return array_map('strval', array_keys($names));
    }
}
