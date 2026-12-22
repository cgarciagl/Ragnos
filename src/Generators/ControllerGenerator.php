<?php

namespace Ragnos\Generators;

use InvalidArgumentException;

/**
 * Builds Ragnos controller metadata and source code without side effects.
 */
final class ControllerGenerator
{
    /**
     * Nombre de tipo con el vocabulario de MySQL, para que el mapeo sirva igual
     * con PostgreSQL: getFieldData() de una tabla devuelve "character varying",
     * "timestamp without time zone", etc., y el de un resultado da el OID en
     * type y el nombre corto (int4, varchar, bool...) en type_name.
     *
     * En SQLite getFieldData() de una tabla devuelve el tipo tal como se
     * declaró, con longitud ("VARCHAR(50)", "DECIMAL(10,2)"): se quita la
     * longitud (ver declaredLength()). El de un resultado da la clase de
     * almacenamiento del valor: integer, float, text, blob.
     */
    public function normalizeType(object $field): string
    {
        if (!empty($field->is_boolean)) {
            return 'boolean';
        }

        $type = strtolower(trim((string) ($field->type_name ?? $field->type ?? 'varchar')));
        if (preg_match('/^([a-z][a-z ]*?)\s*\(\s*\d+\s*(?:,\s*\d+\s*)?\)$/', $type, $m)) {
            $type = $m[1];
        }

        if ($type === 'number' || $type === 'integer') {
            // Oracle: NUMBER(1) es un interruptor, NUMBER(p) o NUMBER(p,0) un
            // entero, NUMBER(p,s) y NUMBER a secas un decimal.
            $scale = $field->scale ?? null;
            if ($type === 'integer' || ($scale !== null && $scale !== '' && (int) $scale === 0)) {
                return (int) ($field->max_length ?? 0) === 1 ? 'tinyint' : 'int';
            }

            return 'decimal';
        }

        return match (true) {
            // SQL Server.
            in_array($type, ['nvarchar', 'varchar'], true) && ($field->max_length ?? null) === 'max' => 'text',
            $type === 'nvarchar'                                                => 'varchar',
            $type === 'ntext'                                                   => 'text',
            $type === 'bit'                                                     => 'boolean',
            in_array($type, ['datetime2', 'smalldatetime', 'datetimeoffset'], true) => 'datetime',
            in_array($type, ['money', 'smallmoney'], true)                      => 'decimal',
            $type === 'uniqueidentifier'                                        => 'varchar',
            // Oracle.
            in_array($type, ['varchar2', 'nvarchar2'], true)                    => 'varchar',
            $type === 'nchar'                                                   => 'char',
            in_array($type, ['clob', 'nclob'], true)                            => 'text',
            in_array($type, ['binary_double', 'binary_float'], true)            => 'double',
            // Firebird.
            $type === 'blob sub_type text'                                      => 'text',
            $type === 'decfloat'                                                => 'decimal',
            $type === 'int128'                                                  => 'bigint',
            // Nombres de tipo de un resultado de MySQLi (getFieldData() de una consulta).
            $type === 'long'                                                    => 'int',
            $type === 'longlong'                                                => 'bigint',
            $type === 'short'                                                   => 'smallint',
            $type === 'int24'                                                   => 'mediumint',
            $type === 'tiny'                                                    => 'tinyint',
            $type === 'newdecimal'                                              => 'decimal',
            in_array($type, ['var_string', 'string'], true)                     => 'varchar',
            $type === 'blob'                                                    => 'text',
            in_array($type, ['int2', 'smallserial'], true)                      => 'smallint',
            in_array($type, ['int4', 'serial'], true)                           => 'int',
            in_array($type, ['int8', 'bigserial'], true)                        => 'bigint',
            in_array($type, ['character varying'], true)                        => 'varchar',
            in_array($type, ['character', 'bpchar'], true)                      => 'char',
            in_array($type, ['double precision', 'float8', 'float4', 'real'], true) => 'double',
            str_starts_with($type, 'timestamp')                                 => 'timestamp',
            str_starts_with($type, 'time')                                      => 'time',
            in_array($type, ['bool', 'boolean'], true)                          => 'boolean',
            default                                                             => $type,
        };
    }

    /**
     * En MySQL/MariaDB getFieldData() da el tipo "enum" sin sus valores, y el
     * dropdown salía sin 'options' ni in_list. Se toma el tipo completo
     * (enum('a','b')) de information_schema para esas columnas.
     *
     * @param list<object> $fields
     *
     * @return list<object>
     */
    public function withEnumTypes($db, string $table, array $fields): array
    {
        if (! str_contains(strtolower((string) $db->DBDriver), 'mysql')) {
            return $fields;
        }
        $hasEnum = array_filter($fields, static fn ($f) => strtolower((string) ($f->type ?? '')) === 'enum') !== [];
        if (! $hasEnum) {
            return $fields;
        }
        $rows = $db->query(
            'SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND DATA_TYPE = ?',
            [$db->DBPrefix . $table, 'enum']
        )->getResultArray();
        $types = array_column($rows, 'COLUMN_TYPE', 'COLUMN_NAME');
        foreach ($fields as $field) {
            if (isset($types[$field->name])) {
                $field->type = $types[$field->name];
            }
        }

        return $fields;
    }

    /**
     * Longitud declarada en el tipo ("VARCHAR(50)" → 50), para SQLite, cuyo
     * getFieldData() no llena max_length.
     */
    private function declaredLength(object $field): int
    {
        $max = (int) ($field->max_length ?? 0);
        if ($max > 0) {
            return $max;
        }

        return preg_match('/\(\s*(\d+)\s*\)$/', (string) ($field->type ?? ''), $m) ? (int) $m[1] : 0;
    }

    /**
     * ¿Existe la tabla? En PostgreSQL acepta "esquema.tabla" y encuentra las de
     * public aunque la conexión use otro esquema, igual que las consultas;
     * tableExists() de CodeIgniter solo conoce las del esquema de la conexión.
     */
    public function tableExists(\CodeIgniter\Database\ConnectionInterface $db, string $table, bool $cached = true): bool
    {
        return $db->getPlatform() === 'Postgre'
            ? $this->postgresSchema($db, $table) !== null
            : $db->tableExists($table, $cached);
    }

    /**
     * getFieldData() de la tabla. En PostgreSQL se pide siempre con su esquema:
     * sin él, CodeIgniter junta las columnas de todas las tablas que se llamen
     * igual (public.clientes y ventas.clientes).
     *
     * @return list<object>
     */
    public function fieldData(\CodeIgniter\Database\ConnectionInterface $db, string $table): array
    {
        if ($db->getPlatform() === 'Postgre' && ! str_contains($table, '.')) {
            $schema = $this->postgresSchema($db, $table);
            $table  = $schema !== null ? $schema . '.' . $table : $table;
        }

        return $db->getFieldData($table);
    }

    /** Esquema de una tabla o vista de PostgreSQL, o null si no existe. */
    private function postgresSchema(\CodeIgniter\Database\ConnectionInterface $db, string $table): ?string
    {
        $row = $db->query(
            'SELECT n.nspname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace'
            . " WHERE c.oid = to_regclass(?) AND c.relkind IN ('r', 'p', 'v', 'f')",
            [$this->postgresName($db, $table)]
        )->getRowArray();

        return $row['nspname'] ?? null;
    }

    /** Nombre entre comillas para regclass, con DBPrefix como en getFieldData(). */
    private function postgresName(\CodeIgniter\Database\ConnectionInterface $db, string $table): string
    {
        return $db->escapeIdentifiers($db->protectIdentifiers($table, true, false, false));
    }

    /**
     * Clave primaria de una tabla para ragnos:make, igual en MySQL,
     * PostgreSQL y SQLite.
     *
     * Ragnos trabaja con una clave de una sola columna. Con una clave
     * compuesta (p. ej. payments en classicmodels: customerNumber +
     * checkNumber) se usa una columna única de una sola columna si la hay
     * (idPayment) y, si no, la primera de la clave, con un aviso. Antes se
     * tomaba la última columna y las demás desaparecían del formulario.
     *
     * @param list<object> $fields getFieldData() de la tabla
     * @return array{name: string, autoIncrement: bool|null, warning: string|null, pkColumns: list<string>}
     */
    public function detectPrimaryKey(\CodeIgniter\Database\ConnectionInterface $db, string $table, array $fields): array
    {
        $platform  = $db->getPlatform();
        $pkColumns = [];
        foreach ($fields as $field) {
            if (!empty($field->primary_key)) {
                $pkColumns[] = $field->name;
            }
        }
        if ($pkColumns === [] && $platform === 'Postgre') {
            // getIndexData() de CodeIgniter solo reconoce la PK de PostgreSQL si
            // el índice se llama "pk...", así que se consulta el catálogo.
            $rows = $db->query(
                'SELECT a.attname FROM pg_index i'
                . ' JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey)'
                . ' WHERE i.indrelid = CAST(? AS regclass) AND i.indisprimary'
                . ' ORDER BY array_position(i.indkey, a.attnum)',
                [$this->postgresName($db, $table)]
            )->getResultArray();
            $pkColumns = array_column($rows, 'attname');
        }

        $warning = null;
        if ($pkColumns === []) {
            $name    = 'id';
            $warning = Msg::t('pkMissing');
        } elseif (count($pkColumns) === 1) {
            $name = $pkColumns[0];
        } else {
            $name = $this->singleColumnUniqueKey($db, $table) ?? $pkColumns[0];
            $warning = Msg::t('pkComposite', implode(', ', $pkColumns), $name);
        }

        return [
            'name'          => $name,
            'autoIncrement' => $this->isAutoIncrement($db, $table, $name, $fields),
            'warning'       => $warning,
            'pkColumns'     => $pkColumns,
        ];
    }

    private function singleColumnUniqueKey(\CodeIgniter\Database\ConnectionInterface $db, string $table): ?string
    {
        try {
            if ($db->getPlatform() === 'Postgre') {
                // getIndexData() de CodeIgniter solo mira el esquema public.
                $row = $db->query(
                    'SELECT a.attname FROM pg_index i'
                    . ' JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = i.indkey[0]'
                    . ' WHERE i.indrelid = CAST(? AS regclass) AND i.indisunique AND i.indnkeyatts = 1'
                    . ' AND i.indpred IS NULL AND i.indexprs IS NULL'
                    . ' ORDER BY i.indexrelid LIMIT 1',
                    [$this->postgresName($db, $table)]
                )->getRowArray();

                return $row['attname'] ?? null;
            }

            foreach ($db->getIndexData($table) as $index) {
                $type = strtoupper((string) ($index->type ?? ''));
                if (in_array($type, ['UNIQUE', 'PRIMARY'], true) && count((array) ($index->fields ?? [])) === 1) {
                    return trim((string) array_values((array) $index->fields)[0], '"`');
                }
            }
        } catch (\Throwable) {
            // Sin índices legibles se usa la primera columna de la clave.
        }

        return null;
    }

    /**
     * ¿La columna se numera sola? null si no se puede saber.
     */
    private function isAutoIncrement(\CodeIgniter\Database\ConnectionInterface $db, string $table, string $column, array $fields): ?bool
    {
        try {
            switch ($db->getPlatform()) {
                case 'MySQLi':
                    $row = $db->query('SHOW COLUMNS FROM ' . $db->escapeIdentifiers($table) . ' LIKE ' . $db->escape($column))->getRowArray();
                    return $row !== null && str_contains(strtolower((string) ($row['Extra'] ?? '')), 'auto_increment');
                case 'Postgre':
                    foreach ($fields as $field) {
                        if ($field->name === $column) {
                            return str_contains(strtolower((string) ($field->default ?? '')), 'nextval(')
                                || $this->postgresIsIdentity($db, $table, $column);
                        }
                    }
                    return false;
                case 'OCI8':
                case 'Firebird':
                case 'SQLSRV':
                    // IDENTITY o DEFAULT secuencia.NEXTVAL (Oracle) / generador + trigger (Firebird).
                    foreach ($fields as $field) {
                        if ($field->name === $column) {
                            return !empty($field->identity) || str_contains(strtolower((string) ($field->default ?? '')), 'nextval');
                        }
                    }
                    return false;
                case 'SQLite3':
                    // INTEGER PRIMARY KEY es el rowid: se numera solo.
                    foreach ($fields as $field) {
                        if ($field->name === $column) {
                            return !empty($field->primary_key) && strtoupper(trim((string) $field->type)) === 'INTEGER';
                        }
                    }
                    return false;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function postgresIsIdentity(\CodeIgniter\Database\ConnectionInterface $db, string $table, string $column): bool
    {
        $row = $db->query(
            'SELECT attidentity FROM pg_attribute WHERE attrelid = CAST(? AS regclass) AND attname = ?',
            [$this->postgresName($db, $table), $column]
        )->getRowArray();

        return ($row['attidentity'] ?? '') !== '';
    }

    /**
     * Valores de los tipos enum de una tabla de PostgreSQL, en el orden del
     * enum: columna => [valores]. information_schema los reporta como
     * USER-DEFINED y getFieldData() no los trae. Vacío en otros motores, o
     * si la consulta falla (permisos): esas columnas siguen como texto.
     *
     * @return array<string, list<string>>
     */
    public function postgresEnumValues(\CodeIgniter\Database\ConnectionInterface $db, string $table): array
    {
        if ($db->getPlatform() !== 'Postgre') {
            return [];
        }

        try {
            $rows = $db->query(
                'SELECT a.attname AS column_name, e.enumlabel AS label'
                . ' FROM pg_attribute a'
                . ' JOIN pg_type t ON t.oid = a.atttypid'
                . ' JOIN pg_enum e ON e.enumtypid = t.oid'
                . ' WHERE a.attrelid = CAST(? AS regclass) AND a.attnum > 0 AND NOT a.attisdropped'
                . ' ORDER BY a.attnum, e.enumsortorder',
                [$this->postgresName($db, $table)]
            )->getResultArray();
        } catch (\Throwable) {
            return [];
        }

        $values = [];
        foreach ($rows as $row) {
            $values[(string) $row['column_name']][] = (string) $row['label'];
        }

        return $values;
    }

    /**
     * @param list<string>|null $enumValues Valores de un enum de PostgreSQL
     *                                      (postgresEnumValues()); con ellos la
     *                                      columna sale como un enum de MySQL.
     */
    public function mapDatasetField(object $field, ?array $enumValues = null): array
    {
        $name     = (string) ($field->name ?? 'field');
        $rawType  = $this->normalizeType($field);
        $nullable = (bool) ($field->nullable ?? false);
        $rules    = $nullable ? 'permit_empty' : 'required';

        $config = [
            'label' => ucfirst(str_replace('_', ' ', $name)),
            'type'  => 'text',
            'rules' => $rules,
        ];

        $values = null;
        if ($enumValues !== null && $enumValues !== []) {
            $values = array_values($enumValues);
        } elseif (str_starts_with($rawType, 'enum')) {
            preg_match_all("/'([^']+)'/", $rawType, $matches);
            $values = $matches[1];
        }

        if ($values !== null) {
            $config['type'] = 'dropdown';
            if ($values !== []) {
                $options = [];
                foreach ($values as $opt) {
                    $options[$opt] = ucfirst($opt);
                }
                $config['options'] = $options;
                $config['rules']  .= '|in_list[' . implode(',', $values) . ']';
            }
        } elseif ($rawType === 'boolean' || ($rawType === 'tinyint' && (int) ($field->max_length ?? 0) === 1)) {
            $config['type']  = 'switch';
            $config['rules'] = 'permit_empty';
        } elseif (in_array($rawType, ['int', 'smallint', 'mediumint', 'bigint', 'integer'], true)) {
            // Antes, un nombre como cliente_id generaba 'type' => 'search' sin
            // addSearch(), y el campo no funcionaba. Ahora las relaciones salen
            // de las llaves foráneas (foreignKeys() + renderSearchStatement()).
            $config['type']   = 'number';
            $config['rules'] .= '|integer';
        } elseif (in_array($rawType, ['decimal', 'float', 'double', 'numeric'], true)) {
            $config['type']   = 'money';
            $config['rules'] .= '|decimal';
        } elseif ($rawType === 'date') {
            $config['type'] = 'date';
        } elseif (in_array($rawType, ['datetime', 'timestamp'], true)) {
            $config['type'] = 'datetime';
        } elseif (in_array($rawType, ['text', 'mediumtext', 'longtext'], true)) {
            $config['type'] = 'textarea';
        }

        if (in_array($rawType, ['varchar', 'char'], true) && $this->declaredLength($field) > 0) {
            $config['rules'] .= '|max_length[' . $this->declaredLength($field) . ']';
        }

        if (str_contains(strtolower($name), 'image') || str_contains(strtolower($name), 'foto')) {
            $config['type']  = 'imageupload';
            $config['rules'] = 'permit_empty';
        }

        return $config;
    }

    /**
     * @param mixed $sample Valor de la primera fila. SQLite solo informa la
     *                      clase de almacenamiento (text, integer, float), así
     *                      que ahí una fecha se reconoce por su valor.
     */
    public function mapQueryField(object $field, mixed $sample = null): array
    {
        $type   = $this->normalizeType($field);
        if (in_array($type, ['text', 'null'], true) && ($field->type_name ?? null) !== null && is_int($field->type ?? null)
            && in_array((int) $field->type, [SQLITE3_TEXT, SQLITE3_NULL], true) && !isset($field->primary_key)) {
            // Resultado de SQLite: "text" es cualquier texto, no un TEXT largo.
            $type = match (true) {
                is_string($sample) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sample) === 1               => 'date',
                is_string($sample) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $sample) === 1 => 'datetime',
                default                                                                                => 'varchar',
            };
        }
        $config = [
            'label' => ucfirst(str_replace('_', ' ', (string) ($field->name ?? 'field'))),
            'type'  => 'text',
        ];

        if (in_array($type, ['int', 'tinyint', 'smallint', 'mediumint', 'bigint', 'integer'], true)) {
            $config['type'] = 'number';
        } elseif (in_array($type, ['decimal', 'float', 'double', 'numeric'], true)) {
            $config['type'] = 'money';
        } elseif ($type === 'date') {
            $config['type'] = 'date';
        } elseif (in_array($type, ['datetime', 'timestamp'], true)) {
            $config['type'] = 'datetime';
        } elseif (in_array($type, ['text', 'mediumtext', 'longtext'], true)) {
            $config['type'] = 'textarea';
        }

        return $config;
    }

    /**
     * $limit 0 trae solo el esquema. SQLite no conoce el tipo de una columna
     * de resultado sin una fila, así que ahí se pide 1.
     */
    public function normalizeMetadataQuery(string $query, int $limit = 0): string
    {
        $normalized = rtrim(trim($query), " \t\r\n;");

        if ($normalized === '') {
            throw new InvalidArgumentException(Msg::t('emptyQuery'));
        }

        return $normalized . ' LIMIT ' . max(0, $limit);
    }

    public function renderDatasetController(
        string $namespace,
        string $className,
        string $tableName,
        string $primaryKey,
        array $fields,
        array $gridFields,
        ?bool $autoIncrement = null,
    ): string {
        return $this->renderController(
            $namespace,
            $className,
            'RDatasetController',
            $this->renderDatasetConfiguration($tableName, $primaryKey, $fields, $gridFields, $autoIncrement),
        );
    }

    public function renderQueryController(
        string $namespace,
        string $className,
        string $query,
        string $primaryKey,
        array $fields,
        array $gridFields,
    ): string {
        $this->assertPhpIdentifier($className, 'class name');
        $this->assertNamespace($namespace);

        return $this->renderController(
            $namespace,
            $className,
            'RQueryController',
            "        \$this->setQuery(" . var_export($query, true) . ");\n"
            . "        \$this->setIdField(" . var_export($primaryKey, true) . ");\n\n"
            . $this->renderFields($fields)
            . "\n        // Configuración de la Grilla (DataTables)\n"
            . "        \$this->setTableFields(" . $this->renderStringList($gridFields) . ");",
        );
    }

    public function renderFieldStatement(string $fieldName, array $config): string
    {
        $options = [];
        foreach ($config as $key => $value) {
            // 'options' de un dropdown es un arreglo; antes salía como 'Array'.
            $rendered  = is_array($value) ? $this->renderArray($value, '            ') : var_export((string) $value, true);
            $options[] = '            ' . var_export((string) $key, true) . ' => ' . $rendered . ',';
        }

        return "        \$this->addField(" . var_export($fieldName, true) . ", [\n"
            . implode("\n", $options)
            . "\n        ]);";
    }

    private function renderDatasetConfiguration(string $tableName, string $primaryKey, array $fields, array $gridFields, ?bool $autoIncrement = null): string
    {
        $autoIncrementLine = match ($autoIncrement) {
            true    => "        \$this->setAutoIncrement(true);\n\n",
            false   => "        // La clave no es autonumérica: se escribe en el formulario o en _beforeInsert().\n"
                . "        \$this->setAutoIncrement(false);\n\n",
            default => "        // \$this->setAutoIncrement(true); // Descomentar si la PK es AI\n\n",
        };

        return "        \$this->setTableName(" . var_export($tableName, true) . ");\n"
            . "        \$this->setIdField(" . var_export($primaryKey, true) . ");\n"
            . $autoIncrementLine
            . $this->renderFields($fields)
            . "\n        // Configuración de la Grilla (DataTables)\n"
            . "        \$this->setTableFields(" . $this->renderStringList($gridFields) . ");";
    }

    private function renderFields(array $fields): string
    {
        $statements = [];
        foreach ($fields as $field) {
            $statements[] = is_string($field) ? $field : $this->renderFieldStatement($field['name'], $field['config']);
        }

        return implode("\n\n", $statements);
    }

    private function renderArray(array $values, string $indent): string
    {
        $lines = [];
        foreach ($values as $key => $value) {
            $lines[] = $indent . '    ' . var_export((string) $key, true) . ' => ' . var_export((string) $value, true) . ',';
        }

        return "[\n" . implode("\n", $lines) . "\n" . $indent . ']';
    }

    // ── Relaciones (llaves foráneas → addSearch) ─────────────────────────

    /**
     * Campos y columnas de grilla de un dataset a partir de la tabla: tipos,
     * reglas y, para cada llave foránea, su addSearch() (o la sugerencia
     * comentada si el dataset de la tabla referida aún no existe).
     *
     * @param list<object>                                $fields getFieldData() de la tabla.
     * @param array{name: string, autoIncrement: ?bool}   $pkInfo detectPrimaryKey().
     *
     * @return array{fields: list<array{name: string, config: array}|string>, grid: list<string>, searches: array<string, ?string>}
     */
    public function buildDatasetFields(
        \CodeIgniter\Database\ConnectionInterface $db,
        string $table,
        array $fields,
        array $pkInfo,
        string $controllersPath,
        string $namespaceSuffix = '',
    ): array {
        $foreignKeys = $this->foreignKeys($db, $table);
        $enumValues  = $this->postgresEnumValues($db, $table);
        $generated   = [];
        $grid        = [];
        $searches    = [];

        foreach ($fields as $field) {
            // La clave no va en el formulario si se numera sola; si no, el
            // usuario la escribe (o la asigna _beforeInsert()).
            if ($field->name === $pkInfo['name'] && $pkInfo['autoIncrement'] !== false) {
                continue;
            }

            $config = $this->mapDatasetField($field, $enumValues[$field->name] ?? null);

            if (isset($foreignKeys[$field->name])) {
                // El campo relacionado muestra la descripción del otro dataset:
                // ni tipo numérico ni regla integer.
                unset($config['type']);
                $config['rules'] = str_replace('|integer', '', $config['rules']);
                $foreignTable    = $foreignKeys[$field->name];
                $controller      = $this->findDatasetForTable($foreignTable, $controllersPath);
                if ($controller === null && ! str_contains($foreignTable, '.')) {
                    // El dataset pudo declararse con el esquema: 'dbo.clientes', 'public.clientes'.
                    $schema = match ($db->getPlatform()) {
                        'SQLSRV'  => $db->schema,
                        'Postgre' => $this->postgresSchema($db, $foreignTable),
                        default   => null,
                    };
                    $controller = $schema !== null ? $this->findDatasetForTable($schema . '.' . $foreignTable, $controllersPath) : null;
                }

                // addField() y su addSearch() juntos, sin línea en blanco.
                $generated[] = $this->renderFieldStatement($field->name, $config) . "\n"
                    . $this->renderSearchStatement(
                        $field->name,
                        $foreignTable,
                        $controller,
                        $this->suggestDatasetName($foreignTable, $namespaceSuffix),
                    );
                $searches[$field->name] = $controller;
            } else {
                $generated[] = ['name' => $field->name, 'config' => $config];
            }

            // Primeras 5 columnas en la grilla, para no saturarla.
            if (count($grid) < 5) {
                $grid[] = $field->name;
            }
        }

        return ['fields' => $generated, 'grid' => $grid, 'searches' => $searches];
    }

    /**
     * Agrega una entrada al menú declarativo (app/Config/RagnosMenu.php), justo
     * arriba de la línea marcadora. No duplica una URL que ya esté.
     *
     * @param array{title: string, url: string, icon?: string, parent?: string, groups?: list<string>} $entry
     *
     * @return string 'added', 'exists' o 'no-marker'
     */
    public function addMenuEntry(string $configFile, array $entry): string
    {
        $code = is_file($configFile) ? (string) file_get_contents($configFile) : '';
        if (!preg_match('/^([ \t]*)\/\/ ragnos:make agrega[^\n]*$/m', $code, $marker, PREG_OFFSET_CAPTURE)) {
            return 'no-marker';
        }
        $active = preg_replace('/^[ \t]*\/\/.*$/m', '', $code); // sin los ejemplos comentados
        if (preg_match("/'url'\s*=>\s*" . preg_quote(var_export($entry['url'], true), '/') . '/', (string) $active)) {
            return 'exists';
        }

        $parts = [];
        foreach (['title', 'url', 'icon', 'parent'] as $key) {
            if (isset($entry[$key]) && $entry[$key] !== '') {
                $parts[] = var_export($key, true) . ' => ' . var_export((string) $entry[$key], true);
            }
        }

        if (!empty($entry['groups'])) {
            $parts[] = "'groups' => " . $this->renderStringList(array_values((array) $entry['groups']));
        }

        $line = $marker[1][0] . '[' . implode(', ', $parts) . "],\n";
        $code = substr_replace($code, $line, $marker[0][1], 0);

        return file_put_contents($configFile, $code) !== false ? 'added' : 'no-marker';
    }

    /**
     * Llaves foráneas de una sola columna: columna => tabla referida.
     * Las compuestas se omiten (addSearch relaciona una sola columna).
     *
     * @return array<string, string>
     */
    public function foreignKeys(\CodeIgniter\Database\ConnectionInterface $db, string $table): array
    {
        if ($db->getPlatform() === 'Postgre') {
            return $this->postgresForeignKeys($db, $table);
        }

        $result = [];

        try {
            foreach ($db->getForeignKeyData($table) as $fk) {
                $columns = (array) ($fk->column_name ?? []);
                if (count($columns) === 1) {
                    $result[(string) $columns[0]] = (string) $fk->foreign_table_name;
                }
            }
        } catch (\Throwable) {
            // Sin metadatos (motor o permisos): se genera sin relaciones.
        }

        // CodeIgniter no lee las llaves de SQLite si foreignKeys está apagado
        // en el .env, pero el PRAGMA las conoce igual.
        if ($result === [] && $db->getPlatform() === 'SQLite3') {
            try {
                $rows    = $db->query('PRAGMA foreign_key_list(' . $db->escapeIdentifiers($table) . ')')->getResult();
                $byId    = [];
                foreach ($rows as $row) {
                    $byId[$row->id][] = $row;
                }
                foreach ($byId as $parts) {
                    if (count($parts) === 1) {
                        $result[(string) $parts[0]->from] = (string) $parts[0]->table;
                    }
                }
            } catch (\Throwable) {
            }
        }

        return $result;
    }

    /**
     * getForeignKeyData() de CodeIgniter no encuentra "esquema.tabla" ni dice
     * el esquema de la tabla referida. Aquí sale como "esquema.tabla" cuando el
     * nombre solo no bastaría para llegar a ella (search_path de la conexión).
     *
     * @return array<string, string>
     */
    private function postgresForeignKeys(\CodeIgniter\Database\ConnectionInterface $db, string $table): array
    {
        try {
            $rows = $db->query(
                'SELECT a.attname AS column_name,'
                . " CASE WHEN pg_table_is_visible(r.oid) THEN r.relname ELSE n.nspname || '.' || r.relname END AS foreign_table"
                . ' FROM pg_constraint c'
                . ' JOIN pg_class r ON r.oid = c.confrelid'
                . ' JOIN pg_namespace n ON n.oid = r.relnamespace'
                . ' JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]'
                . " WHERE c.conrelid = CAST(? AS regclass) AND c.contype = 'f' AND cardinality(c.conkey) = 1"
                . ' ORDER BY c.conname',
                [$this->postgresName($db, $table)]
            )->getResultArray();
        } catch (\Throwable) {
            return []; // Sin metadatos (permisos): se genera sin relaciones.
        }

        return array_column($rows, 'foreign_table', 'column_name');
    }

    /**
     * Busca en app/Controllers un dataset que use esa tabla y devuelve su clase
     * relativa a App\Controllers ('Tienda\Clientes'), o null.
     */
    public function findDatasetForTable(string $table, string $controllersPath): ?string
    {
        if (!is_dir($controllersPath)) {
            return null;
        }

        $root     = rtrim(str_replace('\\', '/', $controllersPath), '/') . '/';
        $pattern  = '/setTableName\(\s*([\'"])' . preg_quote($table, '/') . '\1\s*\)/i';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($controllersPath, \FilesystemIterator::SKIP_DOTS));
        $matches  = [];

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match('/extends\s+(?:\\\\?Ragnos\\\\Controllers\\\\)?RDatasetController\b/', $code) && preg_match($pattern, $code)) {
                $relative  = substr(str_replace('\\', '/', $file->getPathname()), strlen($root), -4);
                $matches[] = str_replace('/', '\\', $relative);
            }
        }

        sort($matches);

        return $matches[0] ?? null;
    }

    /** Nombre sugerido para el dataset de una tabla: 'product_lines' → 'Tienda\Productlines' (una sola mayúscula: la URL va en minúsculas). */
    public function suggestDatasetName(string $table, string $namespaceSuffix = ''): string
    {
        $class = preg_replace('/[^A-Za-z0-9]/', '', strtolower($table)) ?: 'Catalogo';

        return ($namespaceSuffix !== '' ? $namespaceSuffix . '\\' : '') . ucfirst($class);
    }

    /**
     * Nombres que el Auto Routing no abrirá en su URL en minúsculas: un
     * controlador que tapa la carpeta (Ventas.php y Ventas/Clientes.php) o una
     * segunda mayúscula (OrdenesDetalles), que da 404 en Linux.
     *
     * @return list<string>
     */
    public function routeWarnings(string $controllersPath, string $namespaceSuffix, string $className): array
    {
        $warnings = [];
        $folders  = $namespaceSuffix !== '' ? explode('\\', $namespaceSuffix) : [];

        $path = '';
        foreach ($folders as $folder) {
            $path .= '/' . $folder;
            if (is_file(rtrim($controllersPath, '/\\') . $path . '.php')) {
                $warnings[] = Msg::t('routeShadowed', ltrim($path, '/') . '.php', ltrim($path, '/') . '/');
            }
        }

        $current   = implode('/', [...$folders, $className]);
        $suggested = implode('/', array_map('ucfirst', explode('/', strtolower($current))));
        if ($suggested !== $current) {
            $warnings[] = Msg::t('routeCase', strtolower($current), $suggested);
        }

        return $warnings;
    }

    /**
     * addSearch() de una columna relacionada. Si el dataset de la tabla referida
     * aún no existe, deja la línea comentada con el comando para crearlo.
     */
    public function renderSearchStatement(string $column, string $foreignTable, ?string $controller, string $suggested): string
    {
        if ($controller !== null) {
            return '        $this->addSearch(' . var_export($column, true) . ', ' . var_export($controller, true) . ');';
        }

        return "        // TODO: crea el dataset de la tabla '{$foreignTable}' y descomenta la búsqueda:\n"
            . '        //   php spark ragnos:make ' . str_replace('\\', '/', $suggested) . ' --table ' . $foreignTable . "\n"
            . '        // $this->addSearch(' . var_export($column, true) . ', ' . var_export($suggested, true) . ');';
    }

    // ── Desde una spec JSON (docs/spec/dataset-spec.md) ──────────────────

    /**
     * Código del controlador descrito por una spec. No toca la base de datos.
     *
     * @return array{source: string, searches: array<string, ?string>}
     */
    public function renderFromSpec(DatasetSpec $spec, string $controllersPath): array
    {
        $d = $spec->data;
        $this->assertPhpIdentifier($d['className'], 'class name');
        $namespace = 'App\\Controllers' . ($d['namespaceSuffix'] !== '' ? '\\' . $d['namespaceSuffix'] : '');
        $this->assertNamespace($namespace);

        $statements = [];
        $searches   = [];
        foreach ($d['fields'] as $field) {
            $config = array_diff_key($field, ['name' => true, 'search' => true]);
            $config = array_map(static fn ($v) => is_bool($v) ? ($v ? '1' : '0') : $v, $config);
            $line   = $this->renderFieldStatement($field['name'], $config);

            if (isset($field['search'])) {
                $controller = null;
                if (isset($field['search']['controller'])) {
                    $relative = str_replace('/', '\\', $field['search']['controller']);
                    if (is_file(rtrim($controllersPath, '/\\') . '/' . $field['search']['controller'] . '.php')) {
                        $controller = $relative;
                    }
                }
                $controller ??= $this->findDatasetForTable($field['search']['table'], $controllersPath);
                $suggested    = isset($relative) ? $relative : $this->suggestDatasetName($field['search']['table'], $d['namespaceSuffix']);
                $line        .= "\n" . $this->renderSearchStatement($field['name'], $field['search']['table'], $controller, $suggested);
                $searches[$field['name']] = $controller;
                unset($relative);
            }
            $statements[] = $line;
        }

        $access = $d['groups'] !== []
            ? '        $this->checkUserInGroup(' . (count($d['groups']) === 1 ? var_export($d['groups'][0], true) : $this->renderStringList($d['groups'])) . ");\n"
            : "        \$this->checkLogin();\n";

        $autoIncrement = $d['autoIncrement']
            ? "        \$this->setAutoIncrement(true);\n\n"
            : "        // La clave no es autonumérica: se escribe en el formulario o en _beforeInsert().\n        \$this->setAutoIncrement(false);\n\n";

        $operations = '';
        foreach (['canInsert' => 'setCanInsert', 'canUpdate' => 'setCanUpdate', 'canDelete' => 'setCanDelete'] as $flag => $method) {
            if ($d[$flag] === false) {
                $operations .= "        \$this->{$method}(false);\n";
            }
        }
        if ($d['canImport']) {
            $operations .= "        \$this->setCanImport(true);\n";
        }

        $source = "<?php\n\nnamespace {$namespace};\n\n"
            . "use Ragnos\\Controllers\\RDatasetController;\n\n"
            . ($d['generator'] !== null ? '// Generado con ragnos:make desde una spec de ' . str_replace(["\n", '*/'], ' ', $d['generator']) . ".\n" : '')
            . "class {$d['className']} extends RDatasetController\n{\n"
            . "    public function __construct()\n    {\n"
            . "        parent::__construct();\n\n"
            . "        // Configuración General\n"
            . $access
            . '        $this->setTitle(' . var_export($d['title'], true) . ");\n\n"
            . '        $this->setTableName(' . var_export($d['table'], true) . ");\n"
            . '        $this->setIdField(' . var_export($d['primaryKey'], true) . ");\n"
            . $autoIncrement
            . ($operations !== '' ? $operations . "\n" : '')
            . implode("\n\n", $statements) . "\n"
            . "\n        // Configuración de la Grilla (DataTables)\n"
            . '        $this->setTableFields(' . $this->renderStringList($d['grid']) . ");\n"
            . ($d['sorting'] !== null ? '        $this->setSortingField(' . var_export($d['sorting']['field'], true) . ', ' . var_export($d['sorting']['direction'], true) . ");\n" : '')
            . "    }\n}\n";

        return ['source' => $source, 'searches' => $searches];
    }

    private function renderStringList(array $values): string
    {
        return '[' . implode(', ', array_map(static fn($value): string => var_export((string) $value, true), $values)) . ']';
    }

    private function renderController(string $namespace, string $className, string $parentClass, string $configuration): string
    {
        $this->assertPhpIdentifier($className, 'class name');
        $this->assertNamespace($namespace);

        return "<?php\n\nnamespace {$namespace};\n\n"
            . "use Ragnos\\Controllers\\{$parentClass};\n\n"
            . "class {$className} extends {$parentClass}\n{\n"
            . "    public function __construct()\n    {\n"
            . "        parent::__construct();\n\n"
            . "        // Configuración General\n"
            . "        \$this->checkLogin();\n"
            . "        \$this->setTitle(" . var_export($className, true) . ");\n\n"
            . $configuration . "\n"
            . "    }\n}\n";
    }

    private function assertPhpIdentifier(string $value, string $label): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $value)) {
            throw new InvalidArgumentException("Invalid {$label}: {$value}");
        }
    }

    private function assertNamespace(string $namespace): void
    {
        foreach (explode('\\', $namespace) as $segment) {
            $this->assertPhpIdentifier($segment, 'namespace segment');
        }
    }
}
