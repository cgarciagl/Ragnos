<?php

namespace Ragnos\Database\Firebird;

use CodeIgniter\Database\BaseBuilder;

/**
 * Query Builder para Firebird 3.0+.
 *
 * - LIMIT → OFFSET n ROWS FETCH NEXT m ROWS ONLY; en UPDATE/DELETE, ROWS m.
 * - INSERT ... RETURNING <clave> cuando la tabla tiene clave primaria de
 *   una columna, para que insertID() funcione con IDENTITY y con generador
 *   + trigger.
 * - '1'/'0' → TRUE/FALSE en columnas BOOLEAN (Firebird no convierte '1').
 * - insertBatch con EXECUTE BLOCK (Firebird no acepta VALUES (...), (...)).
 * - replace() con UPDATE OR INSERT; truncate() con DELETE.
 */
class Builder extends BaseBuilder
{
    protected $randomKeyword = ['RAND()', 'RAND()'];

    protected $escapeChar = '"';

    /** @var Connection */
    protected $db;

    protected function _limit(string $sql, bool $offsetIgnore = false): string
    {
        if ($offsetIgnore) {
            // UPDATE ... ROWS n / DELETE ... ROWS n
            return $sql . ' ROWS ' . (int) $this->QBLimit;
        }

        $offset = (int) $this->QBOffset;

        return $sql . ($offset > 0 ? ' OFFSET ' . $offset . ' ROWS' : '') . ' FETCH NEXT ' . (int) $this->QBLimit . ' ROWS ONLY';
    }

    /** Nombre de Firebird de una tabla ya citada ("GEN_USUARIOS" → GEN_USUARIOS). */
    private static function plainName(string $quoted): string
    {
        $quoted = trim($quoted);
        if (str_starts_with($quoted, '"') && str_ends_with($quoted, '"')) {
            return str_replace('""', '"', substr($quoted, 1, -1));
        }

        return Connection::storedName($quoted);
    }

    /** Tabla en la forma que entienden los metadatos del driver ("GEN_USUARIOS" citada). */
    private static function metadataTable(string $table): string
    {
        return '"' . str_replace('"', '""', self::plainName($table)) . '"';
    }

    /**
     * '1'/'0' (y 1/0, 'true'/'false') → TRUE/FALSE en las columnas BOOLEAN.
     *
     * @param array<string, mixed> $values columna citada => valor ya escapado
     *
     * @return array<string, mixed>
     */
    private function booleanValues(string $table, array $values): array
    {
        $booleans = $this->db->booleanColumns(self::metadataTable($table));
        if ($booleans === []) {
            return $values;
        }

        foreach ($values as $column => $value) {
            if (!isset($booleans[self::plainName((string) $column)])) {
                continue;
            }
            $bindKey = null;
            $raw     = $value;
            if (is_string($value) && preg_match('/^:([^:]+):$/', $value, $m) === 1 && isset($this->binds[$m[1]])) {
                $bindKey = $m[1];
                $raw     = $this->binds[$bindKey][0];
            }
            if (!is_scalar($raw)) {
                continue;
            }
            if (is_bool($raw)) {
                $boolLiteral = $raw ? 'TRUE' : 'FALSE';
            } else {
                $text = strtolower(trim((string) $raw, " '"));
                if (in_array($text, ['1', 'true', 't', 's', 'y', 'yes', 'si', 'on'], true)) {
                    $boolLiteral = 'TRUE';
                } elseif (in_array($text, ['0', 'false', 'f', 'n', 'no', 'off', ''], true) && strtoupper(trim((string) $raw)) !== 'NULL') {
                    $boolLiteral = 'FALSE';
                } else {
                    continue;
                }
            }
            if ($bindKey !== null) {
                $this->binds[$bindKey] = [$boolLiteral, false];
            } else {
                $values[$column] = $boolLiteral;
            }
        }

        return $values;
    }

    protected function _insert(string $table, array $keys, array $unescapedKeys): string
    {
        $values = $this->booleanValues($table, array_combine($keys, $unescapedKeys) ?: []);
        $sql    = 'INSERT INTO ' . $table . ' (' . implode(', ', $keys) . ') VALUES (' . implode(', ', $values) . ')';

        $pk = $this->db->singlePrimaryKey(self::metadataTable($table));

        return $pk === null ? $sql : $sql . ' RETURNING "' . str_replace('"', '""', $pk) . '"';
    }

    protected function _update(string $table, array $values): string
    {
        $values = $this->booleanValues($table, $values);
        $valStr = [];
        foreach ($values as $key => $val) {
            $valStr[] = $key . ' = ' . $val;
        }

        return 'UPDATE ' . $table . ' SET ' . implode(', ', $valStr)
            . $this->compileWhereHaving('QBWhere')
            . $this->compileOrderBy()
            . ($this->QBLimit ? $this->_limit(' ', true) : '');
    }

    protected function _delete(string $table): string
    {
        return 'DELETE FROM ' . $table . $this->compileWhereHaving('QBWhere');
    }

    protected function _truncate(string $table): string
    {
        return 'DELETE FROM ' . $table;
    }

    protected function _replace(string $table, array $keys, array $values): string
    {
        $values = $this->booleanValues($table, array_combine($keys, $values) ?: []);

        return 'UPDATE OR INSERT INTO ' . $table . ' (' . implode(', ', $keys) . ') VALUES (' . implode(', ', $values) . ')';
    }

    protected function _insertBatch(string $table, array $keys, array $values): string
    {
        $booleans = $this->db->booleanColumns(self::metadataTable($table));
        if ($booleans !== []) {
            foreach ($values as $i => $row) {
                $mapped = $this->booleanValues($table, array_combine($keys, $row) ?: []);
                $values[$i] = array_values($mapped);
            }
        }

        $statements = [];
        foreach ($this->formatValues($values) as $row) {
            $statements[] = 'INSERT INTO ' . $table . ' (' . implode(', ', $keys) . ') VALUES ' . $row . ';';
        }

        return "EXECUTE BLOCK AS BEGIN\n" . implode("\n", $statements) . "\nEND";
    }
}
