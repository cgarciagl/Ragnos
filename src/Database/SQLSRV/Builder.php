<?php

namespace Ragnos\Database\SQLSRV;

use CodeIgniter\Database\SQLSRV\Builder as BaseSQLSRVBuilder;

/**
 * Query Builder de SQL Server para Ragnos:
 * - Si un INSERT incluye una columna IDENTITY con valor explícito, activa
 *   `SET IDENTITY_INSERT ... ON` solo para esa sentencia y lo apaga después.
 *   Si la trae con valor NULL, la omite para que SQL Server genere el id.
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

    protected function _insertBatch(string $table, array $keys, array $values): string
    {
        $sql         = parent::_insertBatch($table, $keys, $values);
        $identityCol = $this->identityColumnFor($table);
        if ($identityCol === null) {
            return $sql;
        }

        foreach ($keys as $key) {
            $rawName = trim((string) $key, "\"[]` \t\n\r");
            if (strcasecmp($rawName, $identityCol) === 0) {
                $fullTableName = $this->fullTableName($table);

                return 'SET IDENTITY_INSERT ' . $fullTableName . " ON\n"
                    . $sql
                    . "\nSET IDENTITY_INSERT " . $fullTableName . ' OFF';
            }
        }

        return $sql;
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
            // Actualización sin columnas modificables (solo traía la clave IDENTITY):
            // generar un UPDATE sin efecto que respete el WHERE.
            $fullTableName = $this->fullTableName($table);
            $idQuoted      = $this->db->escapeIdentifiers($identityCol ?? 'id');

            return 'UPDATE ' . $fullTableName . ' SET ' . $idQuoted . ' = ' . $idQuoted . ' WHERE 1 = 0';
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

            return '"' . $this->db->getDatabase() . '"."' . $schema . '"."' . $tableName . '"';
        }

        return $table;
    }
}
