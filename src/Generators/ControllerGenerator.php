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
        $type = strtolower(trim((string) ($field->type_name ?? $field->type ?? 'varchar')));
        if (preg_match('/^([a-z][a-z ]*?)\s*\(\s*\d+\s*(?:,\s*\d+\s*)?\)$/', $type, $m)) {
            $type = $m[1];
        }

        return match (true) {
            in_array($type, ['int2', 'smallserial'], true)                      => 'smallint',
            in_array($type, ['int4', 'serial'], true)                           => 'int',
            in_array($type, ['int8', 'bigserial'], true)                        => 'bigint',
            in_array($type, ['character varying'], true)                        => 'varchar',
            in_array($type, ['character', 'bpchar'], true)                      => 'char',
            in_array($type, ['double precision', 'float8', 'float4', 'real'], true) => 'double',
            str_starts_with($type, 'timestamp')                                 => 'timestamp',
            in_array($type, ['bool', 'boolean'], true)                          => 'boolean',
            default                                                             => $type,
        };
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

    public function mapDatasetField(object $field): array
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

        if (str_starts_with($rawType, 'enum')) {
            $config['type'] = 'select';
            preg_match_all("/'([^']+)'/", $rawType, $matches);
            if (!empty($matches[1])) {
                $options = [];
                foreach ($matches[1] as $opt) {
                    $options[$opt] = ucfirst($opt);
                }
                $config['options'] = $options;
            }
        } elseif ($rawType === 'boolean' || ($rawType === 'tinyint' && (int) ($field->max_length ?? 0) === 1)) {
            $config['type']  = 'switch';
            $config['rules'] = 'permit_empty';
        } elseif (in_array($rawType, ['int', 'smallint', 'mediumint', 'bigint', 'integer'], true)) {
            if ((preg_match('/^(.*)_id$/i', $name) || preg_match('/^id_(.*)$/i', $name)) && $name !== 'id') {
                $config['type'] = 'search';
            } else {
                $config['type']   = 'number';
                $config['rules'] .= '|integer';
            }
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
            $config['type']  = 'image';
            $config['rules'] = 'permit_empty';
        }

        return $config;
    }

    public function mapQueryField(object $field): array
    {
        $type   = $this->normalizeType($field);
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
            throw new InvalidArgumentException('La consulta SQL no puede estar vacía.');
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
    ): string {
        return $this->renderController(
            $namespace,
            $className,
            'RDatasetController',
            $this->renderDatasetConfiguration($tableName, $primaryKey, $fields, $gridFields),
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
            $options[] = '            ' . var_export((string) $key, true) . ' => ' . var_export((string) $value, true) . ',';
        }

        return "        \$this->addField(" . var_export($fieldName, true) . ", [\n"
            . implode("\n", $options)
            . "\n        ]);";
    }

    private function renderDatasetConfiguration(string $tableName, string $primaryKey, array $fields, array $gridFields): string
    {
        return "        \$this->setTableName(" . var_export($tableName, true) . ");\n"
            . "        \$this->setIdField(" . var_export($primaryKey, true) . ");\n"
            . "        // \$this->setAutoIncrement(true); // Descomentar si la PK es AI\n\n"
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
