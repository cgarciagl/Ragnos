<?php

namespace Ragnos\Mcp;

use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\App;
use Ragnos\Controllers\RDatasetController;
use Ragnos\Database\PortableSql;
use Ragnos\Generators\ControllerGenerator;
use Ragnos\Grid\SavedFilters;
use Ragnos\Models\Fields\RFileUploadField;
use Ragnos\Models\Fields\RSearchField;
use Ragnos\Models\Fields\RSwitchField;

/**
 * Lo que el servidor MCP puede hacer con los datasets de la aplicación.
 *
 * Cada operación construye el dataset como lo haría una llamada a la API con
 * el token del usuario elegido: mismos permisos (setPermissions, setCan*),
 * mismos filtros de fila (_filters), mismas validaciones, hooks y auditoría.
 * Los datasets son los registrados para OpenAPI (Ragnos_openapi_controllers).
 */
final class DatasetGateway
{
    public const MAX_ROWS = 100;
    public const METRICS  = ['count', 'count_distinct', 'sum', 'avg', 'min', 'max'];

    /** @var array<string, array{id: string, class: string, path: string, tag?: string}> */
    private array $entries = [];

    /**
     * @param list<array<string, mixed>>  $entries      Entradas de Ragnos_openapi_controllers.
     * @param array<string, list<string>> $hiddenFields Campos que no se muestran, ni sirven para buscar, filtrar,
     *                                                  ordenar o sumar, aunque el usuario los pueda ver: id del dataset => campos.
     * @param bool                        $hideErrors   No contar los errores internos (SQL, rutas) a quien pregunta: van a la bitácora.
     */
    public function __construct(array $entries, private McpIdentity $auth, private array $hiddenFields = [], private bool $hideErrors = false)
    {
        foreach ($entries as $entry) {
            if (!isset($entry['class'], $entry['path']) || !is_subclass_of($entry['class'], RDatasetController::class)) {
                continue;
            }
            $id                 = (string) ($entry['id'] ?? trim(strtolower((string) $entry['path']), '/'));
            $this->entries[$id] = ['id' => $id] + $entry;
        }
        ksort($this->entries);
    }

    public function auth(): McpIdentity
    {
        return $this->auth;
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_keys($this->entries);
    }

    /**
     * Datasets que el usuario puede leer, con lo que puede hacer en cada uno.
     *
     * @return list<array<string, mixed>>
     */
    public function listDatasets(): array
    {
        $result = [];
        foreach ($this->entries as $id => $entry) {
            try {
                $result[$id] = $this->run($id, fn (RDatasetController $c) => [
                    'dataset'     => $id,
                    'title'       => (string) ($c->getTitle() ?: ($entry['tag'] ?? $id)),
                    'path'        => $entry['path'],
                    'permissions' => $this->permissions($c),
                ] + (($details = $this->detailsOf($c)) !== [] ? ['details' => $details] : []));
            } catch (McpToolError) {
                // Sin permiso de lectura o sin tabla en esta base: no se lista.
            }
        }
        // Maestro-detalle: el detalle necesita la llave del maestro (argumento master).
        foreach ($result as $id => $info) {
            foreach ($info['details'] ?? [] as $detail) {
                if (isset($result[$detail]) && ! isset($result[$detail]['detailOf'])) {
                    $result[$detail]['detailOf'] = $id;
                }
            }
        }

        return array_values($result);
    }

    /** Campos, llave primaria, columnas de la grilla y permisos de un dataset. */
    public function describe(string $id, ?string $master = null): array
    {
        $result = $this->rawDescribe($id, $master);

        // addSearch(): a qué dataset apunta el campo, si el usuario lo puede leer.
        foreach ($result['fields'] as &$info) {
            if (isset($info['references']) && !$this->canRead($info['references'])) {
                unset($info['references']);
            }
        }

        return $result;
    }

    /**
     * Los datasets que el usuario puede leer con los campos que puede usar para
     * buscar, filtrar, ordenar y sumar, y cómo se relacionan entre sí. Es lo que
     * recibe el chat de una vez, en lugar de preguntar dataset por dataset.
     *
     * @return array<string, array<string, mixed>> id => title, path, primaryKey, fields, details, detailOf
     */
    public function catalog(): array
    {
        $catalog = [];
        foreach (array_keys($this->entries) as $id) {
            try {
                $catalog[$id] = $this->rawDescribe((string) $id, null, true) + ['path' => $this->entries[$id]['path']];
            } catch (McpToolError) {
                // Sin permiso de lectura o sin tabla en esta base: no existe para el usuario.
            }
        }
        foreach ($catalog as $id => $info) {
            foreach ($info['fields'] as $i => $field) {
                if (isset($field['references']) && !isset($catalog[$field['references']])) {
                    unset($catalog[$id]['fields'][$i]['references']);
                }
            }
        }
        // Un detalle puede colgar de varios maestros: se prefiere uno que no sea a su vez detalle.
        $details = array_merge([], ...array_map(static fn (array $info): array => $info['details'] ?? [], array_values($catalog)));
        foreach ([false, true] as $nested) {
            foreach ($catalog as $id => $info) {
                foreach (in_array($id, $details, true) === $nested ? ($info['details'] ?? []) : [] as $detail) {
                    if (isset($catalog[$detail])) {
                        $catalog[$detail]['detailOf'] ??= $id;
                    }
                }
            }
        }

        return $catalog;
    }

    /** describe() sin revisar todavía si el usuario puede leer los datasets relacionados. */
    private function rawDescribe(string $id, ?string $master = null, bool $onlyReadable = false): array
    {
        return $this->run($id, function (RDatasetController $c) use ($id, $onlyReadable) {
            $model = $c->modelo;
            $model->completeFieldList();
            $readable = $onlyReadable ? $this->readableNames($c, $id) : null;
            $fields   = [];
            foreach ($model->ofieldlist as $name => $field) {
                if (in_array((string) $name, $this->hiddenIn($c, $id), true) || ($readable !== null && !in_array((string) $name, $readable, true))) {
                    continue;
                }
                $info = [
                    'name'     => (string) $name,
                    'label'    => $field->getLabel(),
                    'type'     => $field->getType(),
                    'required' => $field->isRequired(),
                ];
                if ($field instanceof RSearchField && ($related = $this->idOf((string) $field->getController())) !== null) {
                    $info['references'] = $related;
                }
                if (($rules = $field->getRules()) !== null && $rules !== '') {
                    $info['rules'] = $rules;
                }
                if (($options = $field->getOptions()) !== []) {
                    $info['options'] = $options;
                }
                if (!is_object($default = $field->getDefault()) && $default !== null && $default !== '' && $field->getType() !== 'password') {
                    $info['default'] = $default;
                }
                $fields[] = $info;
            }

            return [
                'dataset'     => $id,
                'title'       => (string) $c->getTitle(),
                'table'       => (string) $model->table,
                'primaryKey'  => (string) $model->primaryKey,
                'gridColumns' => array_values((array) $model->tablefields),
                'fields'      => $fields,
                'permissions' => $this->permissions($c),
            ] + (($details = $this->detailsOf($c)) !== [] ? ['details' => $details] : []);
        }, 'GET', [], null, $master);
    }

    /** ¿Puede el usuario leer este dataset? */
    private function canRead(string $id): bool
    {
        try {
            return $this->run($id, static fn (): bool => true);
        } catch (McpToolError) {
            return false;
        }
    }

    /** Id del dataset registrado con ese controlador ('Tienda\\Clientes'), o null. */
    private function idOf(string $controller): ?string
    {
        $controller = trim(str_replace('/', '\\', $controller), '\\');
        if (!str_starts_with($controller, 'App\\Controllers\\')) {
            $controller = 'App\\Controllers\\' . $controller;
        }
        foreach ($this->entries as $id => $entry) {
            if (strcasecmp(ltrim((string) $entry['class'], '\\'), $controller) === 0) {
                return (string) $id;
            }
        }

        return null;
    }

    /**
     * Búsqueda como la de la grilla (texto en las columnas de búsqueda), con
     * los valores ya formateados como los muestra la grilla. $filters agrega
     * condiciones por campo (todas deben cumplirse), y las filas traen también
     * los campos filtrados que no están en la grilla.
     *
     * @param array<mixed> $filters lista de {field, op, value}
     * @param array<mixed> $columns campos que se agregan a las filas
     * @param array<mixed> $sort    {field, dir}
     */
    public function search(string $id, string $query = '', int $offset = 0, int $limit = 20, ?string $master = null, array $filters = [], array $columns = [], array $sort = []): array
    {
        $limit  = max(1, min(self::MAX_ROWS, $limit));
        $offset = max(0, $offset);
        $get    = ['start' => (string) $offset, 'length' => (string) $limit];
        if ($query !== '') {
            $get['search'] = ['value' => $query];
        }

        $hint = null;
        $body = $this->run($id, function (RDatasetController $c) use ($filters, $columns, $sort, $id, $query, &$hint) {
            if ($filters !== []) {
                $c->modelo->setCodeConditions($this->conditions($c, $filters, $id));
            }
            if ($columns !== []) {
                $c->modelo->addCodeColumns(array_map(fn ($name): string => $this->readable($c, $name, $id), array_values($columns)));
            }
            if ($sort !== []) {
                $c->modelo->setCodeSort($this->readable($c, $sort['field'] ?? null, $id), is_string($sort['dir'] ?? null) ? $sort['dir'] : 'asc');
            }

            $body = $this->decode($c->index());
            $hint = (int) ($body['total'] ?? 0) === 0 ? $this->noMatchHint($c, $filters, $query) : null;

            return $body;
        }, 'GET', $get, null, $master);

        return [
            'dataset' => $id,
            'total'   => (int) ($body['total'] ?? 0),
            'offset'  => $offset,
            'count'   => count($body['data'] ?? []),
            'rows'    => $body['data'] ?? [],
        ] + ($hint !== null ? ['hint' => $hint] : []);
    }

    /**
     * «0 resultados» puede ser un valor mal escrito y el modelo lo da por
     * respuesta. Este aviso le dice cómo comprobarlo.
     *
     * @param array<mixed> $filters ya validados
     */
    private function noMatchHint(RDatasetController $c, array $filters, string $query): ?string
    {
        foreach ($filters as $filter) {
            $name  = (string) $filter['field'];
            $value = is_scalar($filter['value'] ?? null) ? trim((string) $filter['value']) : '';
            $field = $c->modelo->ofieldlist[$name] ?? null;
            $text  = $field instanceof RSearchField || ($field !== null && $field->getType() === 'text' && !$c->modelo->isNumericField($name));
            if (!$text || ($filter['op'] ?? '') !== '=' || $value === '' || is_numeric($value)) {
                continue;
            }
            // La palabra más larga del valor suele bastar para encontrarlo.
            $words = preg_split('/[^\p{L}\d]+/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [$value];
            usort($words, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
            $retry = json_encode(['field' => $name, 'op' => 'contains', 'value' => $words[0]], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

            return "Sin resultados con {$name} = «{$value}»; puede estar escrito de otra forma. Antes de responder, haz otra consulta sin query, con el filtro {$retry}.";
        }

        return $query === '' ? null
            : "Sin resultados con query = «{$query}», que busca ese texto dentro de los registros. Si no es un dato que deban contener, repite la consulta sin query antes de responder.";
    }

    /**
     * Conteos, sumas, promedios, mínimos y máximos de los registros que el
     * usuario puede ver, agrupados o no. Sin esto el asistente tendría que leer
     * todas las filas y sumarlas él, que es caro y se equivoca.
     *
     * @param array<mixed> $metrics lista de {fn, field}
     * @param array<mixed> $groupBy lista de {field, period}
     * @param array<mixed> $filters lista de {field, op, value}
     * @param array<mixed> $sort    {metric, dir}: posición de la métrica (desde 0)
     */
    public function aggregate(string $id, array $metrics, array $groupBy = [], array $filters = [], string $query = '', int $limit = 20, array $sort = [], ?string $master = null): array
    {
        $limit = max(1, min(self::MAX_ROWS, $limit));
        $get   = $query !== '' ? ['search' => ['value' => $query]] : [];

        return $this->run($id, function (RDatasetController $c) use ($id, $metrics, $groupBy, $filters, $limit, $sort, $query): array {
            $model = $c->modelo;
            $model->completeFieldList();
            $metrics = $this->metrics($c, $metrics, $id);
            $groups  = $this->groups($c, $groupBy, $id);
            if ($sort !== [] && $groups === []) {
                // El ejemplo usa un campo de este dataset, de preferencia el que apunta a otro.
                $names   = $this->readableNames($c, $id);
                $related = array_filter($names, static fn (string $name): bool => ($model->ofieldlist[$name] ?? null) instanceof RSearchField);
                $example = json_encode([['field' => array_values($related ?: $names)[0] ?? '']], JSON_UNESCAPED_UNICODE);
                throw new McpToolError("'sort' ordena grupos: falta group_by (p. ej. {$example}). Sin group_by solo hay un total.");
            }
            if ($filters !== []) {
                $model->setCodeConditions($this->conditions($c, $filters, $id));
            }
            $order = null;
            if ($sort !== []) {
                $position = $sort['metric'] ?? 0;
                if (!is_int($position) || !isset($metrics[$position])) {
                    throw new McpToolError("'sort.metric' es la posición de una métrica, desde 0.");
                }
                $order = [$position, ($sort['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc'];
            }

            $c->_applyDatasetFilters();
            try {
                $rows = $model->aggregateRows($groups, $metrics, $limit + 1, $order);
            } catch (\InvalidArgumentException $e) {
                throw new McpToolError($e->getMessage());
            }

            $result = [];
            foreach (array_slice($rows, 0, $limit) as $row) {
                $row  = array_change_key_case($row, CASE_LOWER);
                $line = [];
                foreach ($groups as $i => $group) {
                    $value = $row["g{$i}"] ?? null;
                    $name  = $group['field'] . ($group['period'] !== null ? '_' . $group['period'] : '');
                    $line[$name] = $group['period'] !== null || $value === null
                        ? $value
                        : $model->textForTable([$model->realField($group['field']) => $value], $group['field'], false);
                    if (array_key_exists("k{$i}", $row)) {
                        $line[$name . '_key'] = $row["k{$i}"];
                    }
                }
                foreach ($metrics as $i => $metric) {
                    $line[$metric['fn'] . ($metric['field'] !== null ? '_' . $metric['field'] : '')] = $this->metricValue($c, $metric, $row["m{$i}"] ?? null);
                }
                $result[] = $line;
            }

            // Sin un «count» de filas: junto a un conteo, el modelo lo toma por la respuesta.
            $empty = $rows === [] || ($groups === [] && array_filter((array) $rows[0], static fn ($value): bool => $value !== null && (string) $value !== '0') === []);
            $hint  = $empty ? $this->noMatchHint($c, $filters, $query) : null;

            return ['dataset' => $id, 'rows' => $result, 'more' => count($rows) > $limit] + ($hint !== null ? ['hint' => $hint] : []);
        }, 'GET', $get, null, $master);
    }

    /**
     * @param array<mixed> $metrics
     *
     * @return list<array{fn: string, field: ?string}>
     */
    private function metrics(RDatasetController $c, array $metrics, string $id): array
    {
        if ($metrics === [] || !array_is_list($metrics) || count($metrics) > 5) {
            throw new McpToolError("'metrics' es una lista de 1 a 5 elementos {fn, field}.");
        }
        $result = [];
        foreach ($metrics as $metric) {
            $fn = is_array($metric) ? ($metric['fn'] ?? null) : null;
            if (!in_array($fn, self::METRICS, true)) {
                throw new McpToolError('Métrica no válida. Usa una de: ' . implode(', ', self::METRICS));
            }
            if ($fn === 'count') {
                $result[] = ['fn' => 'count', 'field' => null];
                continue;
            }
            $name = $this->readable($c, $metric['field'] ?? null, $id);
            $type = $c->modelo->ofieldlist[$name]->getType();
            if ($fn !== 'count_distinct' && !$c->modelo->isNumericField($name)
                && !(in_array($fn, ['min', 'max'], true) && in_array($type, ['date', 'datetime'], true))) {
                throw new McpToolError("'{$name}' no es numérico: no se puede usar {$fn}.");
            }
            $result[] = ['fn' => $fn, 'field' => $name];
        }

        return $result;
    }

    /**
     * @param array<mixed> $groupBy
     *
     * @return list<array{field: string, period: ?string}>
     */
    private function groups(RDatasetController $c, array $groupBy, string $id): array
    {
        if (!array_is_list($groupBy) || count($groupBy) > 3) {
            throw new McpToolError("'group_by' es una lista de hasta 3 elementos {field, period}.");
        }
        $result = [];
        foreach ($groupBy as $group) {
            $name   = is_array($group) ? ($group['field'] ?? null) : $group;
            $period = is_array($group) ? ($group['period'] ?? null) : null;
            // Los modelos lo escriben a veces como en SQL: year(fecha).
            if ($period === null && is_string($name) && preg_match('/^(year|month)\(\s*(\w+)\s*\)$/i', $name, $m) === 1) {
                [$period, $name] = [strtolower($m[1]), $m[2]];
            }
            $name  = $this->readable($c, $name, $id);
            $field  = $c->modelo->ofieldlist[$name];
            if ($field instanceof RFileUploadField) {
                throw new McpToolError("'{$name}' es un archivo: no se puede agrupar.");
            }
            if ($period !== null && (!in_array($period, ['year', 'month'], true) || !in_array($field->getType(), ['date', 'datetime'], true))) {
                throw new McpToolError("period es year o month, y solo en campos de fecha ('{$name}' es {$field->getType()}).");
            }
            $result[] = ['field' => $name, 'period' => $period];
        }

        return $result;
    }

    /** @param array{fn: string, field: ?string} $metric */
    private function metricValue(RDatasetController $c, array $metric, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if (in_array($metric['fn'], ['count', 'count_distinct'], true)) {
            return (int) $value;
        }
        $name = (string) $metric['field'];
        if (!is_numeric($value)) {
            return $c->modelo->textForTable([$c->modelo->realField($name) => $value], $name, false);
        }
        if (str_contains((string) $c->modelo->ofieldlist[$name]->getRules(), 'money')) {
            return moneyFormat((float) $value);
        }

        return round((float) $value, 4);
    }

    /** @return list<string> */
    private function readableNames(RDatasetController $c, string $id): array
    {
        return array_values(array_diff($c->readableFields(), $this->hiddenIn($c, $id)));
    }

    /** El nombre del campo, si el usuario lo puede leer. */
    private function readable(RDatasetController $c, mixed $name, string $id): string
    {
        $readable = $this->readableNames($c, $id);
        if (!is_string($name) || !in_array($name, $readable, true)) {
            throw new McpToolError((is_string($name) ? "El campo '{$name}' no existe" : 'Falta el nombre del campo') . " en {$id}. Campos: " . implode(', ', $readable));
        }

        return $name;
    }

    /**
     * Valida los filtros y los traduce a condiciones de la grilla. Solo por
     * campos que el usuario puede leer: si no, contando resultados se
     * adivinaría el valor de los demás (una contraseña, una columna oculta).
     *
     * Lo que se escribe mal da error y no "0 resultados": el asistente lo
     * tomaría por respuesta.
     *
     * @param array<mixed> $filters
     *
     * @return list<array{field: string, op: string, value: string, orKey?: bool}>
     */
    private function conditions(RDatasetController $c, array $filters, string $id): array
    {
        $readable = $this->readableNames($c, $id);
        if (!array_is_list($filters)) {
            throw new McpToolError("'filters' es una lista de {field, op, value}.");
        }
        if (count($filters) > SavedFilters::MAX_CONDITIONS) {
            throw new McpToolError('Máximo ' . SavedFilters::MAX_CONDITIONS . ' filtros por búsqueda.');
        }

        $result = [];
        foreach ($filters as $filter) {
            $name  = is_array($filter) ? ($filter['field'] ?? null) : null;
            $op    = is_array($filter) ? ($filter['op'] ?? null) : null;
            $value = is_array($filter) ? ($filter['value'] ?? '') : null;
            if (!is_string($name) || !in_array($name, $readable, true)) {
                throw new McpToolError('No se puede filtrar por ' . (is_string($name) ? "'{$name}'" : 'un campo sin nombre') . " en {$id}. Campos: " . implode(', ', $readable));
            }
            if (!in_array($op, SavedFilters::OPERATORS, true)) {
                throw new McpToolError("Operador no válido en '{$name}'. Usa uno de: " . implode(', ', SavedFilters::OPERATORS));
            }
            if (!is_scalar($value)) {
                throw new McpToolError("El valor de '{$name}' debe ser un texto o un número.");
            }

            $field = $c->modelo->ofieldlist[$name];
            if ($field instanceof RSwitchField && is_bool($value)) {
                $value = $value ? $field->getOnValue() : $field->getOffValue();
            }
            $value = (string) $value;
            if (mb_strlen($value) > 200) {
                throw new McpToolError("El valor de '{$name}' es demasiado largo (máximo 200 caracteres).");
            }
            if ($value === '' && !in_array($op, ['empty', 'notempty'], true)) {
                $op = match ($op) {
                    '='     => 'empty',
                    '!='    => 'notempty',
                    default => throw new McpToolError("Falta el valor de '{$name}' para '{$op}'."),
                };
            }
            if (in_array($op, ['empty', 'notempty'], true)) {
                $result[] = ['field' => $name, 'op' => $op, 'value' => ''];
                continue;
            }

            if ($field instanceof RFileUploadField && $field->isPrivate()) {
                throw new McpToolError("'{$name}' es un archivo privado: solo admite empty y notempty.");
            }
            if (in_array($op, ['=', 'contains'], true) && in_array($field->getType(), ['date', 'datetime'], true)
                && preg_match('/^(\d{4})(?:-(0[1-9]|1[0-2]))?-?$/', $value, $m) === 1) {
                // «2004» o «2004-03»: el año o el mes completo.
                $from     = "{$m[1]}-" . ($m[2] ?? '01') . '-01';
                $result[] = ['field' => $name, 'op' => '>=', 'value' => $from];
                $result[] = ['field' => $name, 'op' => '<', 'value' => date('Y-m-d', strtotime($from . (isset($m[2]) ? ' +1 month' : ' +1 year')))];
                continue;
            }
            if ($op === 'contains' && in_array($field->getType(), ['date', 'datetime'], true)) {
                throw new McpToolError("'{$name}' es una fecha: usa >= y < con aaaa-mm-dd.");
            }
            if (($options = $field->getOptions()) !== []) {
                [$op, $value] = $this->optionCondition($name, $field->getType(), $options, $op, $value);
            }
            $result[] = ['field' => $name, 'op' => $op, 'value' => $value, 'orKey' => true];
        }

        return $result;
    }

    /**
     * En una lista, la fila de la búsqueda trae la etiqueta ("Enviado") y el
     * registro, la clave ("Shipped"): se acepta cualquiera de las dos.
     *
     * @param array<int|string, mixed> $options
     *
     * @return array{0: string, 1: string}
     */
    private function optionCondition(string $name, string $type, array $options, string $op, string $value): array
    {
        $isKey = array_key_exists($value, $options);
        $key   = $isKey ? $value : null;
        foreach ($isKey ? [] : $options as $k => $label) {
            if (is_scalar($label) && PortableSql::fold((string) $label) === PortableSql::fold($value)) {
                $key = (string) $k;
                break;
            }
        }

        if ($type === 'multiselect') {
            // Se guardan las claves separadas por coma: se busca la clave.
            return [$op, $key ?? $value];
        }
        if ($op === 'contains') {
            // "contiene" busca en las etiquetas; una clave también vale, completa
            // o una parte que solo tenga ella («Dispute» por «Disputed»).
            if ($isKey) {
                return ['=', $value];
            }
            $has = static fn (mixed $text): bool => is_scalar($text) && str_contains(PortableSql::fold((string) $text), PortableSql::fold($value));
            if (array_filter($options, $has) !== []) {
                return [$op, $value];
            }
            $keys = array_values(array_filter(array_map('strval', array_keys($options)), $has));
            if (count($keys) === 1) {
                return ['=', $keys[0]];
            }
        }
        if ($key === null && in_array($op, ['=', '!=', 'contains'], true)) {
            $list = array_map(static fn ($k, $label): string => $k . (is_scalar($label) ? " ({$label})" : ''), array_keys($options), $options);
            throw new McpToolError("'{$value}' no es una opción de '{$name}'. Opciones: " . implode(', ', array_slice($list, 0, 50)));
        }

        return [$op, $key ?? $value];
    }

    /** Un registro por su llave primaria (sin columnas internas ni contraseñas). */
    public function get(string $id, string $recordId, ?string $master = null): array
    {
        $hidden = [];
        $record = $this->run($id, function (RDatasetController $c) use ($recordId, $id, &$hidden): ?array {
            $hidden = $this->hiddenIn($c, $id);

            return $c->findForClient($recordId);
        }, 'GET', [], null, $master);
        if ($record === null) {
            throw new McpToolError("No existe el registro {$recordId} en {$id}, o no lo puedes ver.");
        }

        return ['dataset' => $id, 'record' => array_diff_key($record, array_flip($hidden))];
    }

    /**
     * Inserta (sin $recordId) o actualiza un registro: pasa por la validación,
     * los hooks y la auditoría del dataset.
     */
    public function save(string $id, array $record, ?string $recordId = null, ?string $master = null): array
    {
        $method = 'POST';
        if ($recordId !== null && $recordId !== '') {
            $method = 'PUT';
            $pk     = $this->run($id, fn (RDatasetController $c) => (string) $c->modelo->primaryKey, 'GET', [], null, $master);
            $record = [$pk => $recordId] + $record;
        } elseif ($master !== null && $master !== '') {
            // Como el formulario web: los campos cuyo default es el maestro (la llave
            // foránea oculta del detalle) se llenan solos si no vienen.
            $record += $this->run($id, function (RDatasetController $c) use ($master) {
                $fill = [];
                foreach ($c->modelo->ofieldlist as $name => $field) {
                    $default = $field->getDefault();
                    if (is_scalar($default) && (string) $default === $master) {
                        $fill[(string) $name] = $master;
                    }
                }

                return $fill;
            }, 'GET', [], null, $master);
        }

        $response = $this->run($id, fn (RDatasetController $c) => $c->save(), $method, [], $record, $master);
        $body     = $this->decode($response);
        if ($response->getStatusCode() >= 400) {
            throw new McpToolError($this->errorText($body, 'No se pudo guardar el registro.'));
        }

        return ['dataset' => $id, 'result' => 'ok', 'message' => $body['message'] ?? null, 'id' => $body['data']['id'] ?? $recordId];
    }

    public function delete(string $id, string $recordId, ?string $master = null): array
    {
        $response = $this->run($id, fn (RDatasetController $c) => $c->delete($recordId), 'DELETE', [], null, $master);
        $body     = $this->decode($response);
        if ($response->getStatusCode() >= 400) {
            throw new McpToolError($this->errorText($body, 'No se pudo borrar el registro.'));
        }

        return ['dataset' => $id, 'result' => 'ok', 'id' => $recordId];
    }

    // ---------------------------------------------------------------------
    // Herramientas de desarrollo (--dev)
    // ---------------------------------------------------------------------

    /** @return list<string> */
    public function listTables(): array
    {
        $tables = db_connect()->listTables();
        sort($tables);

        return array_values($tables);
    }

    public function describeTable(string $table): array
    {
        $db        = db_connect();
        $generator = new ControllerGenerator();
        if (!$generator->tableExists($db, $table, false)) {
            throw new McpToolError("La tabla {$table} no existe.");
        }
        $fields    = $generator->fieldData($db, $table);
        $pk        = $generator->detectPrimaryKey($db, $table, $fields);

        return [
            'table'       => $table,
            'primaryKey'  => $pk['name'],
            'columns'     => array_map(static fn ($f) => [
                'name'     => $f->name,
                'type'     => $f->type,
                'length'   => $f->max_length ?? null,
                'nullable' => (bool) ($f->nullable ?? false),
                'default'  => $f->default ?? null,
            ], $fields),
            'foreignKeys' => $generator->foreignKeys($db, $table),
        ];
    }

    /**
     * Código de un dataset para la tabla, como lo haría `php spark ragnos:make`
     * (no escribe nada: lo devuelve para revisarlo).
     */
    public function proposeDataset(string $table, string $controller): array
    {
        $db        = db_connect();
        $generator = new ControllerGenerator();
        if (!$generator->tableExists($db, $table, false)) {
            throw new McpToolError("La tabla {$table} no existe.");
        }
        $parts = explode('/', str_replace('\\', '/', trim($controller, '/\\')));
        $class = array_pop($parts);
        if (preg_match('/^[A-Z][A-Za-z0-9_]*$/', (string) $class) !== 1) {
            throw new McpToolError('controller debe ser como Tienda/Productos (clase con mayúscula inicial).');
        }
        $suffix    = implode('\\', $parts);
        $fields    = $generator->fieldData($db, $table);
        $pk        = $generator->detectPrimaryKey($db, $table, $fields);
        $built     = $generator->buildDatasetFields($db, $table, $fields, $pk, APPPATH . 'Controllers', $suffix);
        $source    = $generator->renderDatasetController(
            'App\\Controllers' . ($suffix !== '' ? '\\' . $suffix : ''),
            $class,
            $table,
            $pk['name'],
            $built['fields'],
            $built['grid'],
            $pk['autoIncrement'],
        );

        return [
            'file'     => 'app/Controllers/' . ($suffix !== '' ? str_replace('\\', '/', $suffix) . '/' : '') . $class . '.php',
            'source'   => $source,
            'warnings' => array_values(array_filter([$pk['warning']])),
            'hint'     => "Para crearlo: php spark ragnos:make {$controller} --table={$table}",
        ];
    }

    // ---------------------------------------------------------------------

    /**
     * Ids de los datasets de detalle registrados (setDetailsController), en el
     * orden de sus pestañas.
     *
     * @return list<string>
     */
    private function detailsOf(RDatasetController $c): array
    {
        $ids = [];
        foreach ($c->detailControllers() as $details) {
            foreach ($this->entries as $id => $entry) {
                $class = ltrim((string) $entry['class'], '\\');
                if ($class === $details || str_ends_with($class, '\\' . $details)) {
                    $ids[] = (string) $id;
                    break;
                }
            }
        }

        return $ids;
    }

    private function permissions(RDatasetController $c): array
    {
        return [
            'read'   => true,
            'insert' => (bool) $c->canInsert(),
            'update' => (bool) $c->canUpdate(),
            'delete' => (bool) $c->canDelete(),
            'export' => $c->isAllowed('export'),
        ];
    }

    /**
     * Construye el dataset dentro de una petición de API simulada del usuario
     * y ejecuta $fn. Lo que el dataset imprima se descarta (stdout es el canal
     * del protocolo).
     *
     * @template T
     * @param callable(RDatasetController): T $fn
     * @return T
     */
    private function run(string $id, callable $fn, string $method = 'GET', array $get = [], ?array $json = null, ?string $master = null): mixed
    {
        if (!isset($this->entries[$id])) {
            throw new McpToolError("No conozco el dataset '{$id}'. Disponibles: " . implode(', ', $this->ids()));
        }
        $entry = $this->entries[$id];
        if ($master !== null && $master !== '') {
            // Maestro-detalle: igual que la API, el detalle recibe Ragnos_master.
            $get['Ragnos_master'] = $master;
            if ($json !== null) {
                $json['Ragnos_master'] = $master;
            }
        }
        $this->prepareRequest($entry['path'], $method, $get, $json);

        $level = ob_get_level();
        ob_start();
        // En producción (DBDebug = false) una consulta que falla devuelve false y
        // aquí parecería «0 resultados»: una respuesta falsa y no un error.
        $strict = $method === 'GET' ? $this->strictQueries(true) : null;
        try {
            $controller = new $entry['class']();
            $controller->initController(Services::request(), Services::response(), Services::logger());
            $this->hideFields($controller, $id);

            return $fn($controller);
        } catch (McpHalt $halt) {
            throw new McpToolError($halt->status === 403 || $halt->status === 401
                ? "No tienes permiso para esta acción en {$id}."
                : $this->errorText(is_array($halt->payload) ? $halt->payload : ['error' => $halt->payload], "Error {$halt->status}"));
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            if ($this->hideErrors) {
                log_message('error', "[DatasetGateway] {$id}: " . $e->getMessage());
                throw new McpToolError("No se pudo consultar {$id}. Prueba con otros campos o filtros.");
            }
            throw new McpToolError("Error de base de datos en {$id}: " . $e->getMessage());
        } finally {
            if ($strict !== null) {
                $this->strictQueries($strict);
            }
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    /** Hace que una consulta que falla lance una excepción; devuelve cómo estaba. */
    private function strictQueries(bool $strict): bool
    {
        return (function () use ($strict): bool {
            $before        = (bool) $this->DBDebug;
            $this->DBDebug = $strict;

            return $before;
        })->call(db_connect());
    }

    /**
     * Quita los campos ocultos de la grilla: si se quedaran, el texto de
     * búsqueda y el orden por omisión dejarían adivinar su valor.
     */
    private function hideFields(RDatasetController $c, string $id): void
    {
        if (($this->hiddenFields[$id] ?? []) === []) {
            return;
        }
        $model = $c->modelo;
        $model->completeFieldList();
        $hidden = $this->hiddenIn($c, $id);
        $model->tablefields = array_values(array_diff($model->tablefields, $hidden)) ?: [$model->primaryKey];
        if (in_array((string) $model->defaultSortingField, $hidden, true)) {
            $model->defaultSortingField = '';
        }
    }

    /**
     * Los campos ocultos y los calculados que los usan: con el apellido oculto,
     * un «Contacto» que lo une al nombre lo seguiría mostrando.
     *
     * @return list<string>
     */
    private function hiddenIn(RDatasetController $c, string $id): array
    {
        $hidden = $this->hiddenFields[$id] ?? [];
        if ($hidden === []) {
            return [];
        }
        do {
            $before = count($hidden);
            $names  = '/(?<![\\w$])(?:' . implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $hidden)) . ')(?![\\w$])/i';
            foreach ($c->modelo->ofieldlist as $name => $field) {
                if (!in_array((string) $name, $hidden, true) && preg_match($names, (string) $field->getQuery()) === 1) {
                    $hidden[] = (string) $name;
                }
            }
        } while (count($hidden) > $before);

        return $hidden;
    }

    /**
     * Campos de $hiddenFields que no existen en su dataset, y datasets que no
     * están registrados: por un error de dedo no ocultarían nada.
     *
     * @return list<string> 'dataset.campo' o 'dataset'
     */
    public function unknownHiddenFields(): array
    {
        $unknown = [];
        foreach ($this->hiddenFields as $id => $fields) {
            if (!isset($this->entries[$id])) {
                $unknown[] = (string) $id;
                continue;
            }
            try {
                $names = $this->run((string) $id, static function (RDatasetController $c): array {
                    $c->modelo->completeFieldList();

                    return array_map('strval', array_keys($c->modelo->ofieldlist));
                });
            } catch (McpToolError) {
                continue; // no se pudo abrir (falta su tabla): tampoco lo abre el chat
            }
            foreach (array_diff($fields, $names) as $field) {
                $unknown[] = "{$id}.{$field}";
            }
        }

        return $unknown;
    }

    /** ¿Se ocultan los errores internos? (ver el constructor) */
    public function hidesErrors(): bool
    {
        return $this->hideErrors;
    }

    private function prepareRequest(string $path, string $method, array $get, ?array $json): void
    {
        $config  = config(App::class);
        $request = new IncomingRequest(
            $config,
            new SiteURI($config, ltrim($path, '/')),
            $json !== null ? json_encode($json, JSON_UNESCAPED_UNICODE) : null,
            new UserAgent(),
        );
        $request = $request->withMethod($method);
        $request->setHeader('Accept', 'application/json');
        $request->setHeader('Authorization', 'Bearer ragnos-mcp');
        if ($json !== null) {
            $request->setHeader('Content-Type', 'application/json');
        }
        $request->setGlobal('get', $get);
        $request->setGlobal('post', []);
        $request->setGlobal('request', $get);

        // Servicios que guardan datos de la petición anterior.
        foreach (['validation', 'negotiator', 'uri', 'superglobals'] as $service) {
            Services::resetSingle($service);
        }
        Services::injectMock('request', $request);
        Services::injectMock('response', new Response($config));
        Services::injectMock('Admin_aut', $this->auth);
        \setOldRecordCache([]);
        \setInputOverride(null, null, true);
    }

    private function decode(mixed $response): array
    {
        if ($response instanceof \CodeIgniter\HTTP\ResponseInterface) {
            $response = (string) $response->getBody();
        }

        return is_string($response) ? (array) (json_decode($response, true) ?? []) : (array) $response;
    }

    private function errorText(array $body, string $fallback): string
    {
        $messages = $body['messages'] ?? $body['errors'] ?? $body['error'] ?? $body['message'] ?? null;
        if (is_array($messages)) {
            $lines = [];
            foreach ($messages as $field => $message) {
                $text    = is_array($message) ? implode(' ', $message) : (string) $message;
                $lines[] = is_string($field) && $field !== 'error' && $field !== 'general_error' ? "{$field}: {$text}" : $text;
            }

            return strip_tags(implode("\n", $lines));
        }

        return $messages !== null ? strip_tags((string) $messages) : $fallback;
    }
}
