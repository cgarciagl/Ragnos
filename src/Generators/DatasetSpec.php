<?php

namespace Ragnos\Generators;

use InvalidArgumentException;

/**
 * Spec JSON de dataset (formato v1, docs/spec/dataset-spec.md).
 *
 * Valida la spec sin dependencias (mismas reglas que
 * docs/spec/ragnos-dataset-spec-1.schema.json) y la deja normalizada, con los
 * valores por defecto que pondría ragnos:make leyendo la tabla.
 */
final class DatasetSpec
{
    public const VERSION = 1;

    public const FIELD_TYPES = [
        'text', 'number', 'money', 'textarea', 'htmltextarea', 'date', 'datetime', 'dropdown',
        'multiselect', 'switch', 'pillbox', 'fileupload', 'imageupload', 'hidden',
    ];

    private const ROOT_KEYS   = ['$schema', 'ragnosSpec', 'generator', 'controller', 'title', 'table', 'primaryKey', 'fields', 'grid', 'sorting', 'access', 'menu'];
    private const FIELD_KEYS  = ['name', 'label', 'type', 'rules', 'default', 'options', 'onValue', 'offValue', 'tab', 'uploadPath', 'accept', 'search'];
    private const ACCESS_KEYS = ['groups', 'canInsert', 'canUpdate', 'canDelete', 'canImport'];
    private const CONTROLLER  = '/^([A-Z][A-Za-z0-9_]*\/)*[A-Z][A-Za-z0-9_]*$/';
    private const IDENTIFIER  = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /** @var list<string> */
    private array $errors = [];

    /** @param array<string, mixed> $data Spec ya normalizada. */
    private function __construct(public readonly array $data)
    {
    }

    /** @throws InvalidArgumentException con un error por línea ("ruta: problema"). */
    public static function fromJson(string $json): self
    {
        $json = preg_replace('/^\xEF\xBB\xBF/', '', $json) ?? $json;

        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('JSON inválido: ' . $e->getMessage());
        }

        if (! is_array($data) || array_is_list($data)) {
            throw new InvalidArgumentException('La spec debe ser un objeto JSON.');
        }

        return self::fromArray($data);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $spec = new self([]);
        $spec->check($data);
        if ($spec->errors !== []) {
            throw new InvalidArgumentException(implode("\n", $spec->errors));
        }

        return new self(self::normalize($data));
    }

    // ── Validación ──────────────────────────────────────────────────────

    private function error(string $path, string $message): void
    {
        $this->errors[] = "{$path}: {$message}";
    }

    private function unknownKeys(array $value, array $allowed, string $path, bool $extensions): void
    {
        foreach (array_keys($value) as $key) {
            if (! in_array($key, $allowed, true) && ! ($extensions && str_starts_with((string) $key, 'x-'))) {
                $this->error($path === '' ? (string) $key : "{$path}.{$key}", 'propiedad desconocida');
            }
        }
    }

    private function string(array $value, string $key, string $path, bool $required = false, ?string $pattern = null): void
    {
        if (! array_key_exists($key, $value)) {
            if ($required) {
                $this->error($path === '' ? $key : "{$path}.{$key}", 'es obligatorio');
            }

            return;
        }
        $full = $path === '' ? $key : "{$path}.{$key}";
        if (! is_string($value[$key]) || trim($value[$key]) === '') {
            $this->error($full, 'debe ser un texto no vacío');
        } elseif ($pattern !== null && preg_match($pattern, $value[$key]) !== 1) {
            $this->error($full, "valor '{$value[$key]}' no válido");
        }
    }

    private function object(array $value, string $key, string $path): ?array
    {
        if (! array_key_exists($key, $value)) {
            return null;
        }
        $full = $path === '' ? $key : "{$path}.{$key}";
        if (! is_array($value[$key]) || ($value[$key] !== [] && array_is_list($value[$key]))) {
            $this->error($full, 'debe ser un objeto');

            return null;
        }

        return $value[$key];
    }

    private function check(array $data): void
    {
        $this->unknownKeys($data, self::ROOT_KEYS, '', true);

        if (! array_key_exists('ragnosSpec', $data)) {
            $this->error('ragnosSpec', 'es obligatorio');
        } elseif ($data['ragnosSpec'] !== self::VERSION) {
            $this->error('ragnosSpec', 'versión ' . json_encode($data['ragnosSpec']) . ' no soportada; esta versión de Ragnos lee la ' . self::VERSION);
        }

        $this->string($data, 'controller', '', true, self::CONTROLLER);
        $this->string($data, 'title', '');
        $this->string($data, 'table', '', true);

        if (($generator = $this->object($data, 'generator', '')) !== null) {
            $this->unknownKeys($generator, ['name', 'version'], 'generator', false);
            $this->string($generator, 'name', 'generator');
            $this->string($generator, 'version', 'generator');
        }

        $autoIncrement = true;
        $pkName        = null;
        if (! array_key_exists('primaryKey', $data)) {
            $this->error('primaryKey', 'es obligatorio');
        } elseif (($pk = $this->object($data, 'primaryKey', '')) !== null) {
            $this->unknownKeys($pk, ['name', 'autoIncrement'], 'primaryKey', false);
            $this->string($pk, 'name', 'primaryKey', true, self::IDENTIFIER);
            if (array_key_exists('autoIncrement', $pk) && ! is_bool($pk['autoIncrement'])) {
                $this->error('primaryKey.autoIncrement', 'debe ser true o false');
            }
            $autoIncrement = ($pk['autoIncrement'] ?? true) === true;
            $pkName        = is_string($pk['name'] ?? null) ? $pk['name'] : null;
        }

        $names = [];
        if (! array_key_exists('fields', $data)) {
            $this->error('fields', 'es obligatorio');
        } elseif (! is_array($data['fields']) || ! array_is_list($data['fields']) || $data['fields'] === []) {
            $this->error('fields', 'debe ser una lista con al menos un campo');
        } else {
            foreach ($data['fields'] as $i => $field) {
                $names[] = $this->checkField($field, "fields[{$i}]", $names);
            }
            if ($pkName !== null) {
                if ($autoIncrement && in_array($pkName, $names, true)) {
                    $this->error('fields', "la clave autoincremental '{$pkName}' no va en fields (o usa primaryKey.autoIncrement: false)");
                } elseif (! $autoIncrement && ! in_array($pkName, $names, true)) {
                    $this->error('fields', "con primaryKey.autoIncrement: false, la clave '{$pkName}' debe estar en fields");
                }
            }
        }

        $known = array_filter(array_merge($names, [$pkName]));
        if (array_key_exists('grid', $data)) {
            if (! is_array($data['grid']) || ! array_is_list($data['grid']) || $data['grid'] === []) {
                $this->error('grid', 'debe ser una lista de nombres de campo');
            } else {
                foreach ($data['grid'] as $i => $column) {
                    if (! is_string($column) || ! in_array($column, $known, true)) {
                        $this->error("grid[{$i}]", 'campo ' . json_encode($column) . ' que no está en fields');
                    }
                }
            }
        }

        if (($sorting = $this->object($data, 'sorting', '')) !== null) {
            $this->unknownKeys($sorting, ['field', 'direction'], 'sorting', false);
            $this->string($sorting, 'field', 'sorting', true);
            if (is_string($sorting['field'] ?? null) && ! in_array($sorting['field'], $known, true)) {
                $this->error('sorting.field', "campo '{$sorting['field']}' que no está en fields");
            }
            if (array_key_exists('direction', $sorting) && ! in_array($sorting['direction'], ['asc', 'desc'], true)) {
                $this->error('sorting.direction', "debe ser 'asc' o 'desc'");
            }
        }

        if (($access = $this->object($data, 'access', '')) !== null) {
            $this->unknownKeys($access, self::ACCESS_KEYS, 'access', false);
            foreach (['canInsert', 'canUpdate', 'canDelete', 'canImport'] as $flag) {
                if (array_key_exists($flag, $access) && ! is_bool($access[$flag])) {
                    $this->error("access.{$flag}", 'debe ser true o false');
                }
            }
            if (array_key_exists('groups', $access)) {
                $groups = $access['groups'];
                if (! is_array($groups) || ! array_is_list($groups) || array_filter($groups, static fn ($g) => ! is_string($g) || trim($g) === '') !== []) {
                    $this->error('access.groups', 'debe ser una lista de nombres de grupo');
                }
            }
        }

        if (($menu = $this->object($data, 'menu', '')) !== null) {
            $this->unknownKeys($menu, ['title', 'icon', 'parent'], 'menu', false);
            $this->string($menu, 'title', 'menu', true);
            $this->string($menu, 'icon', 'menu', false, '/^bi-[a-z0-9-]+$/');
            if (array_key_exists('parent', $menu) && ! is_string($menu['parent'])) {
                $this->error('menu.parent', 'debe ser un texto');
            }
        }
    }

    /** @return string|null El nombre del campo, si es válido. */
    private function checkField(mixed $field, string $path, array $seen): ?string
    {
        if (! is_array($field) || ($field !== [] && array_is_list($field)) || $field === []) {
            $this->error($path, 'debe ser un objeto');

            return null;
        }

        $this->unknownKeys($field, self::FIELD_KEYS, $path, true);
        $this->string($field, 'name', $path, true, self::IDENTIFIER);
        $name = is_string($field['name'] ?? null) && preg_match(self::IDENTIFIER, $field['name']) === 1 ? $field['name'] : null;
        if ($name !== null && in_array($name, $seen, true)) {
            $this->error("{$path}.name", "campo '{$name}' repetido");
        }

        foreach (['label', 'rules', 'tab', 'uploadPath', 'accept'] as $key) {
            if (array_key_exists($key, $field) && ! is_string($field[$key])) {
                $this->error("{$path}.{$key}", 'debe ser un texto');
            }
        }

        if (array_key_exists('type', $field) && ! in_array($field['type'], self::FIELD_TYPES, true)) {
            $this->error("{$path}.type", 'valor ' . json_encode($field['type']) . ' no válido; usa uno de: ' . implode(', ', self::FIELD_TYPES));
        }

        foreach (['default', 'onValue', 'offValue'] as $key) {
            if (array_key_exists($key, $field) && ! is_scalar($field[$key])) {
                $this->error("{$path}.{$key}", 'debe ser un texto, número o booleano');
            }
        }

        if (array_key_exists('options', $field)) {
            $options = $field['options'];
            // {"0": "No", "1": "Sí"} llega como lista: también vale.
            if (! is_array($options) || $options === [] || ! self::allStrings($options)) {
                $this->error("{$path}.options", 'debe ser un objeto {clave: etiqueta}');
            }
            if (! in_array($field['type'] ?? null, ['dropdown', 'multiselect'], true)) {
                $this->error("{$path}.options", "solo aplica a type 'dropdown' o 'multiselect'");
            }
        } elseif (in_array($field['type'] ?? null, ['dropdown', 'multiselect'], true)) {
            $this->error("{$path}.options", "es obligatorio con type '{$field['type']}'");
        }

        if (($search = $this->object($field, 'search', $path)) !== null) {
            $this->unknownKeys($search, ['table', 'controller'], "{$path}.search", false);
            $this->string($search, 'table', "{$path}.search", true);
            $this->string($search, 'controller', "{$path}.search", false, self::CONTROLLER);
        }

        return $name;
    }

    private static function allStrings(array $values): bool
    {
        return array_filter($values, static fn ($v) => ! is_string($v)) === [];
    }

    // ── Normalización ───────────────────────────────────────────────────

    private static function normalize(array $data): array
    {
        $parts      = explode('/', $data['controller']);
        $className  = array_pop($parts);
        $fields     = [];

        foreach ($data['fields'] as $field) {
            $field = array_filter($field, static fn ($key) => ! str_starts_with((string) $key, 'x-'), ARRAY_FILTER_USE_KEY);
            $field['label'] ??= ucfirst(str_replace('_', ' ', $field['name']));
            if (isset($field['search'])) {
                unset($field['type']);
                if (isset($field['rules'])) {
                    $field['rules'] = implode('|', array_filter(explode('|', $field['rules']), static fn ($r) => $r !== 'integer'));
                }
            }
            $fields[] = $field;
        }

        return [
            'namespaceSuffix' => implode('\\', $parts),
            'className'       => $className,
            'title'           => $data['title'] ?? $className,
            'table'           => $data['table'],
            'primaryKey'      => $data['primaryKey']['name'],
            'autoIncrement'   => $data['primaryKey']['autoIncrement'] ?? true,
            'fields'          => $fields,
            'grid'            => $data['grid'] ?? array_slice(array_column($fields, 'name'), 0, 5),
            'sorting'         => isset($data['sorting']) ? ['field' => $data['sorting']['field'], 'direction' => $data['sorting']['direction'] ?? 'asc'] : null,
            'groups'          => $data['access']['groups'] ?? [],
            'canInsert'       => $data['access']['canInsert'] ?? true,
            'canUpdate'       => $data['access']['canUpdate'] ?? true,
            'canDelete'       => $data['access']['canDelete'] ?? true,
            'canImport'       => $data['access']['canImport'] ?? false,
            'menu'            => isset($data['menu']) ? ['title' => $data['menu']['title'], 'icon' => $data['menu']['icon'] ?? 'bi-table', 'parent' => $data['menu']['parent'] ?? ''] : null,
            'generator'       => isset($data['generator']['name']) ? trim($data['generator']['name'] . ' ' . ($data['generator']['version'] ?? '')) : null,
        ];
    }

    /** Ruta del controlador con '/', como la acepta ragnos:make ('Tienda/Productos'). */
    public function controllerPath(): string
    {
        return ltrim(str_replace('\\', '/', $this->data['namespaceSuffix'] . '\\' . $this->data['className']), '/');
    }

    /** Copia con otra ruta de controlador (argumento de ragnos:make). */
    public function withController(string $controller): self
    {
        $controller = trim(str_replace('\\', '/', $controller), '/');
        if (preg_match(self::CONTROLLER, $controller) !== 1) {
            throw new InvalidArgumentException("controller: valor '{$controller}' no válido");
        }
        $parts = explode('/', $controller);
        $data  = $this->data;
        $class = array_pop($parts);
        if ($data['title'] === $data['className']) {
            $data['title'] = $class;
        }
        $data['className']       = $class;
        $data['namespaceSuffix'] = implode('\\', $parts);

        return new self($data);
    }
}
