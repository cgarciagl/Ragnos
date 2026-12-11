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

    public static function fromStatement(PDOStatement $stmt): self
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
}
