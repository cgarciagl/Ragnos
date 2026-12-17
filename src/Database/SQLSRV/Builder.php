<?php

namespace Ragnos\Database\SQLSRV;

use CodeIgniter\Database\SQLSRV\Builder as BaseSQLSRVBuilder;

/**
 * Query Builder de SQL Server para Ragnos:
 * - Si un INSERT incluye una columna IDENTITY con valor explícito, activa
 *   `SET IDENTITY_INSERT ... ON` solo para esa sentencia y lo apaga después.
 *   Si la trae con valor NULL, la omite para que SQL Server genere el id.
 *   En lotes separa las filas con id explícito de las que traen NULL.
 * - Si un UPDATE incluye la columna IDENTITY en el SET, la quita (SQL Server
 *   rechaza modificar columnas IDENTITY incluso con el mismo valor).
 *
 * @extends BaseSQLSRVBuilder
 */
class Builder extends BaseSQLSRVBuilder
{
    protected function _insert(string $table, array $keys, array $unescapedKeys): string
    {
        $identityCol  = $this->identityColumnFor($table);
        $explicitId   = false;
        $filteredKeys = [];
        $filteredVals = [];

        foreach ($keys as $idx => $key) {
            $rawName = trim((string) $key, "\"[]` \t\n\r");
            if ($identityCol !== null && strcasecmp($rawName, $identityCol) === 0) {
                $val = $unescapedKeys[$idx] ?? 'NULL';
                if (strcasecmp(trim((string) $val), 'NULL') === 0) {
                    // Omitir NULL en columna IDENTITY para que el motor genere el id.
                    continue;
                }
                $explicitId = true;
            }
            $filteredKeys[] = $key;
            $filteredVals[] = $unescapedKeys[$idx];
        }

        if ($filteredKeys === []) {
            $fullTableName = $this->fullTableName($table);

            return 'INSERT INTO ' . $fullTableName . ' DEFAULT VALUES';
        }

        $prevPermission      = $this->keyPermission;
        $this->keyPermission = $this->keyPermission || $explicitId;
        try {
            return parent::_insert($table, $filteredKeys, $filteredVals);
        } finally {
            $this->keyPermission = $prevPermission;
        }
    }

    /**
     * Inserción por lotes con columna IDENTITY:
     * - filas con valor explícito → entre `SET IDENTITY_INSERT ... ON/OFF`;
     * - filas con NULL → sin la columna, para que SQL Server genere el id
     *   (rechaza NULL explícito en una IDENTITY, error 339).
     */
    protected function _insertBatch(string $table, array $keys, array $values): string
    {
        $identityCol = $this->identityColumnFor($table);
        $identityIdx = null;
        if ($identityCol !== null && ! isset($this->QBOptions['setQueryAsData'])) {
            foreach (array_values($keys) as $idx => $key) {
                if (strcasecmp(trim((string) $key, "\"[]` \t\n\r"), $identityCol) === 0) {
                    $identityIdx = $idx;
                    break;
                }
            }
        }
        if ($identityIdx === null) {
            return parent::_insertBatch($table, $keys, $values);
        }

        $fullTableName = $this->fullTableName($table);
        $keys          = array_values($keys);
        $explicitRows  = [];
        $generatedRows = [];
        foreach ($values as $row) {
            $row = array_values($row);
            if (strcasecmp(trim((string) ($row[$identityIdx] ?? 'NULL')), 'NULL') === 0) {
                unset($row[$identityIdx]);
                $generatedRows[] = array_values($row);
            } else {
                $explicitRows[] = $row;
            }
        }

        $statements = [];
        if ($explicitRows !== []) {
            $statements[] = 'SET IDENTITY_INSERT ' . $fullTableName . " ON\n"
                . 'INSERT INTO ' . $fullTableName . ' (' . implode(', ', $keys) . ")\n"
                . 'VALUES ' . implode(', ', $this->formatValues($explicitRows))
                . "\nSET IDENTITY_INSERT " . $fullTableName . ' OFF';
        }
        if ($generatedRows !== []) {
            $otherKeys = $keys;
            unset($otherKeys[$identityIdx]);
            $otherKeys = array_values($otherKeys);
            if ($otherKeys === []) {
                foreach ($generatedRows as $_) {
                    $statements[] = 'INSERT INTO ' . $fullTableName . ' DEFAULT VALUES';
                }
            } else {
                $statements[] = 'INSERT INTO ' . $fullTableName . ' (' . implode(', ', $otherKeys) . ")\n"
                    . 'VALUES ' . implode(', ', $this->formatValues($generatedRows));
            }
        }

        return implode("\n", $statements);
    }

    protected function _update(string $table, array $values): string
    {
        $identityCol = $this->identityColumnFor($table);
        if ($identityCol !== null) {
            foreach (array_keys($values) as $key) {
                $rawName = trim((string) $key, "\"[]` \t\n\r");
                if (strcasecmp($rawName, $identityCol) === 0) {
                    unset($values[$key]);
                }
            }
        }

        if ($values === []) {
            // Solo traía la clave IDENTITY: no hay nada que actualizar. SQL
            // Server rechaza al compilar incluso `SET id = id WHERE 1 = 0`
            // (error 8102), así que se envía una sentencia que no toca filas.
            return 'SELECT 0 AS ragnos_noop WHERE 1 = 0';
        }

        return parent::_update($table, $values);
    }

    private function identityColumnFor(string $table): ?string
    {
        if (! $this->db instanceof Connection) {
            return null;
        }

        return $this->db->identityColumn($table);
    }

    private function fullTableName(string $table): string
    {
        if ($this->db instanceof Connection) {
            [$schema, $tableName] = $this->db->splitSchemaAndTable($table);

            $parts = [$this->db->getDatabase(), $schema, $tableName];
            if ($this->db->escapeChar === '"') {
                return implode('.', array_map(static fn (string $p): string => '"' . str_replace('"', '""', $p) . '"', $parts));
            }

            return implode('.', array_map(static fn (string $p): string => '[' . str_replace(']', ']]', $p) . ']', $parts));
        }

        return $table;
    }
}
