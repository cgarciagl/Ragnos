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

    /** @var array<string, array{id: string, class: string, path: string, tag?: string}> */
    private array $entries = [];

    /**
     * @param list<array<string, mixed>> $entries Entradas de Ragnos_openapi_controllers.
     */
    public function __construct(array $entries, private McpIdentity $auth)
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
        return $this->run($id, function (RDatasetController $c) use ($id) {
            $model = $c->modelo;
            $model->completeFieldList();
            $fields = [];
            foreach ($model->ofieldlist as $name => $field) {
                $info = [
                    'name'     => (string) $name,
                    'label'    => $field->getLabel(),
                    'type'     => $field->getType(),
                    'required' => $field->isRequired(),
                ];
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

    /**
     * Búsqueda como la de la grilla (texto en las columnas de búsqueda), con
     * los valores ya formateados como los muestra la grilla. $filters agrega
     * condiciones por campo (todas deben cumplirse), y las filas traen también
     * los campos filtrados que no están en la grilla.
     *
     * @param array<mixed> $filters lista de {field, op, value}
     */
    public function search(string $id, string $query = '', int $offset = 0, int $limit = 20, ?string $master = null, array $filters = []): array
    {
        $limit  = max(1, min(self::MAX_ROWS, $limit));
        $offset = max(0, $offset);
        $get    = ['start' => (string) $offset, 'length' => (string) $limit];
        if ($query !== '') {
            $get['search'] = ['value' => $query];
        }

        $body = $this->run($id, function (RDatasetController $c) use ($filters, $id) {
            if ($filters !== []) {
                $c->modelo->setCodeConditions($this->conditions($c, $filters, $id));
            }

            return $this->decode($c->index());
        }, 'GET', $get, null, $master);

        return [
            'dataset' => $id,
            'total'   => (int) ($body['total'] ?? 0),
            'offset'  => $offset,
            'count'   => count($body['data'] ?? []),
            'rows'    => $body['data'] ?? [],
        ];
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
        $readable = $c->readableFields();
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
            // "contiene" busca en las etiquetas; una clave exacta también vale.
            return $isKey ? ['=', $value] : [$op, $value];
        }
        if ($key === null && in_array($op, ['=', '!='], true)) {
            $list = array_map(static fn ($k, $label): string => $k . (is_scalar($label) ? " ({$label})" : ''), array_keys($options), $options);
            throw new McpToolError("'{$value}' no es una opción de '{$name}'. Opciones: " . implode(', ', array_slice($list, 0, 50)));
        }

        return [$op, $key ?? $value];
    }

    /** Un registro por su llave primaria (sin columnas internas ni contraseñas). */
    public function get(string $id, string $recordId, ?string $master = null): array
    {
        $record = $this->run($id, fn (RDatasetController $c) => $c->findForClient($recordId), 'GET', [], null, $master);
        if ($record === null) {
            throw new McpToolError("No existe el registro {$recordId} en {$id}, o no lo puedes ver.");
        }

        return ['dataset' => $id, 'record' => $record];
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
        try {
            $controller = new $entry['class']();
            $controller->initController(Services::request(), Services::response(), Services::logger());

            return $fn($controller);
        } catch (McpHalt $halt) {
            throw new McpToolError($halt->status === 403 || $halt->status === 401
                ? "No tienes permiso para esta acción en {$id}."
                : $this->errorText(is_array($halt->payload) ? $halt->payload : ['error' => $halt->payload], "Error {$halt->status}"));
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            throw new McpToolError("Error de base de datos en {$id}: " . $e->getMessage());
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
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
