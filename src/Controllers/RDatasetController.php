<?php

namespace Ragnos\Controllers;

use Ragnos\Controllers\Ragnos;
use CodeIgniter\API\ResponseTrait;


abstract class RDatasetController extends RDataset
{
    private $hasDetailsProp = FALSE;
    public $detailsController = NULL;
    /** @var string|false '' = pestaña "Resumen"; texto = otra etiqueta; false = debajo del formulario */
    private string|false $footerTab = '';
    private $sortingField = -1;
    private $sortingDir = 'asc';

    public $master = NULL;

    /** @var list<string> Controladores ancestros en la jerarquía de detalles (para cortar ciclos). */
    public array $detailAncestors = [];
    private int $maxDetailDepth = 3;

    use ResponseTrait;

    public function getOpenApiDefinition(): array
    {
        return [];
    }

    /**
     * Constructor de la clase
     */
    function __construct()
    {
        parent::__construct();
        //si en el request viene el parametro "master" se asigna a la propiedad "master"
        $this->master = getInputValue('Ragnos_master', null);
        $rawAncestors = (string) getInputValue('Ragnos_ancestors', '');
        if ($rawAncestors !== '') {
            $parsed = [];
            foreach (explode(',', $rawAncestors) as $item) {
                $norm = self::normalizeDetailController($item);
                if ($norm !== '' && ! in_array($norm, $parsed, true)) {
                    $parsed[] = $norm;
                }
            }
            $this->detailAncestors = $parsed;
        }
    }

    function setEnableAudit($band): void
    {
        $this->modelo->setEnableAudit((bool) $band);
    }

    /**
     * Aviso de conflicto (activo por defecto): si otra persona cambió el mismo
     * campo mientras se editaba, no se guarda y el usuario elige qué valor
     * queda. Con false gana el último que guarda.
     */
    function setConflictCheck(bool $band): void
    {
        $this->modelo->setConflictCheck($band);
    }

    function setSortingField($value, $dir = 'asc')
    {
        $v = -1;
        if (is_string($value)) {
            $pos = array_search($value, $this->modelo->tablefields);
            if ($pos !== FALSE) {
                $v = $pos;
            }
        } elseif (is_integer($value)) {
            $v = $value;
        }
        $this->sortingField                = $v;
        $this->sortingDir                  = $dir;
        $this->modelo->defaultSortingField = $value;
        $this->modelo->defaultSortingDir   = $dir;
    }

    function setHasDetails($band): void
    {
        $this->hasDetailsProp = (bool) $band;
    }

    function hasDetails(): bool
    {
        return $this->hasDetailsProp;
    }

    /**
     * Detalle(s) del maestro. Con un arreglo, cada detalle va en su pestaña
     * debajo del formulario: setDetailsController(['Tienda\Pagos', 'Tienda\Notas']).
     *
     * @param string|list<string> $controllerClassName clase(s) sin App\Controllers\
     */
    function setDetailsController($controllerClassName): void
    {
        $this->detailsController = $controllerClassName;
        $this->setHasDetails(TRUE);
    }

    /**
     * En un maestro con detalles, el contenido de _customFormDataFooter() se
     * muestra como la primera pestaña, antes de los detalles. $title es su
     * etiqueta ('' = "Resumen"); false lo deja debajo del formulario, como
     * en los datasets sin detalles.
     */
    function setFooterTab(string|false $title = ''): void
    {
        $this->footerTab = $title;
    }

    /** Etiqueta de la pestaña del footer, o null si va debajo del formulario. */
    function footerTabTitle(): ?string
    {
        if ($this->footerTab === false) {
            return null;
        }

        return $this->footerTab !== '' ? $this->footerTab : lang('Ragnos.summary');
    }

    /** @var bool|null caché de _isMasterVisible() */
    private ?bool $masterVisible = null;

    /** @var array{table: string, key: string}|null tabla del maestro que dejó pasar _isMasterVisible() */
    private ?array $masterSource = null;

    /** @return array{table: string, key: string}|null */
    public function _masterSource(): ?array
    {
        return $this->masterSource;
    }

    /** @var array<string, array<string, list<string>>> raíz => detalle => maestros que lo declaran */
    private static array $mastersByDetail = [];

    /** @var array<string, list<string>>|null mapa fijo para pruebas */
    private static ?array $testMastersMap = null;

    /** Pruebas: fija el mapa detalle => maestros (null = leer app/Controllers). */
    public static function useMastersMap(?array $map): void
    {
        self::$testMastersMap = $map;
    }

    /**
     * Maestro-detalle: el valor de Ragnos_master lo manda el cliente. Un
     * detalle solo responde si el usuario puede ver ese registro en alguno de
     * los maestros que lo declaran con setDetailsController() (su permiso de
     * lectura y sus _filters()). Sin esto, por la API o por MCP se podían
     * leer y escribir los renglones de un maestro que sus filtros ocultan.
     *
     * - Sin Ragnos_master, o si ningún dataset de app/Controllers declara a
     *   este como detalle, no hay nada que comprobar.
     * - Un maestro que a su vez es detalle (tercer nivel) no se puede revisar
     *   con sus propios filtros, porque eso exige el registro de su maestro:
     *   ahí basta con que el usuario pueda leer ese dataset y el registro
     *   exista. Si necesitas más, valídalo en _filters() del detalle.
     * - Para otra regla, redefine este método en el detalle.
     */
    public function _isMasterVisible(): bool
    {
        if ($this->master === null || $this->master === '' || \Ragnos\OpenApi\OpenApiDiscovery::isActive()) {
            return true;
        }
        if ($this->masterVisible !== null) {
            return $this->masterVisible;
        }

        $map     = self::mastersByDetail();
        $self    = strtolower(self::normalizeDetailController(static::class));
        $masters = $map[$self] ?? [];
        if ($masters === []) {
            return $this->masterVisible = true;
        }

        foreach ($masters as $masterClass) {
            $nested  = isset($map[strtolower($masterClass)]);
            $visible = self::probeDataset('App\\Controllers\\' . $masterClass, function (RDatasetController $c) use ($nested): bool {
                if (!$c->isAllowed('read')) {
                    return false;
                }
                $this->masterSource = empty($c->modelo->baseQuerySQL)
                    ? ['table' => (string) $c->modelo->table, 'key' => (string) $c->modelo->primaryKey]
                    : null;
                if (!$nested) {
                    return $c->_isRecordVisible($this->master);
                }
                return (bool) $c->modelo->find($this->master);
            });
            if ($visible === true) {
                return $this->masterVisible = true;
            }
        }

        return $this->masterVisible = false;
    }

    /** ¿Algún dataset de app/Controllers declara a este como su detalle? */
    public static function isDetailDataset(): bool
    {
        return isset(self::mastersByDetail()[strtolower(self::normalizeDetailController(static::class))]);
    }

    /**
     * Al guardar, ¿puede el usuario enlazar el campo addSearch $fieldName con
     * el registro $key? Debe poder leer el otro dataset y ver ese registro
     * con sus _filters(), igual que en la ventana de búsqueda del formulario.
     * Sin esto, por la API, por MCP o alterando el formulario se podía
     * enlazar un registro oculto y leer su texto en la grilla.
     *
     * El filtro propio de addSearch() (tercer parámetro) solo acota la
     * ventana de búsqueda: no se revisa aquí. Para otra regla, redefine este
     * método en el dataset.
     */
    public function _isSearchKeyVisible(string $fieldName, $key): bool
    {
        $field = $this->modelo->ofieldlist[$fieldName] ?? null;
        if (!$field instanceof \Ragnos\Models\Fields\RSearchField) {
            return true;
        }

        return self::probeDataset(
            'App\\Controllers\\' . $field->getController(),
            static fn (RDatasetController $c): bool => $c->isAllowed('read') && $c->_isRecordVisible($key),
        ) === true;
    }

    /**
     * Construye otro dataset solo para preguntarle algo ($fn), sin el
     * maestro de esta petición, y sin que su "acceso denegado" corte la
     * petición. null si no se puede construir o niega el acceso.
     *
     * @template T
     * @param callable(RDatasetController): T $fn
     * @return T|null
     */
    public static function probeDataset(string $class, callable $fn): mixed
    {
        if (!class_exists($class) || !is_subclass_of($class, self::class)) {
            return null;
        }
        $before    = setInputOverride();
        $wasActive = \Ragnos\Mcp\McpRuntime::isActive();
        setInputOverride('Ragnos_master', '');
        setInputOverride('Ragnos_ancestors', '');
        \Ragnos\Mcp\McpRuntime::activate();
        try {
            return $fn(new $class());
        } catch (\Ragnos\Mcp\McpHalt) {
            return null;
        } catch (\Throwable $e) {
            log_message('error', '[RDatasetController::probeDataset] ' . $class . ': ' . $e->getMessage());

            return null;
        } finally {
            \Ragnos\Mcp\McpRuntime::activate($wasActive);
            foreach (['Ragnos_master', 'Ragnos_ancestors'] as $key) {
                setInputOverride($key, $before[$key] ?? null);
            }
        }
    }

    /**
     * Qué datasets declaran a cuál como detalle, leído del código de
     * app/Controllers (como PermissionStore::editableDatasets()): no crea
     * los controladores.
     *
     * @return array<string, list<string>> detalle (minúsculas) => maestros
     */
    public static function mastersByDetail(?string $root = null): array
    {
        if ($root === null && self::$testMastersMap !== null) {
            return self::$testMastersMap;
        }
        $root ??= APPPATH . 'Controllers';
        if (isset(self::$mastersByDetail[$root])) {
            return self::$mastersByDetail[$root];
        }
        $map = [];
        if (is_dir($root)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (!str_contains($code, 'setDetailsController(') || !preg_match('/^namespace\s+([^;]+);/m', $code, $ns)
                    || !preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $code, $cls)
                    || !preg_match_all('/setDetailsController\s*\(([^;]*)\)\s*;/', $code, $calls)) {
                    continue;
                }
                $master = self::normalizeDetailController(trim($ns[1]) . '\\' . $cls[1]);
                foreach ($calls[1] as $args) {
                    preg_match_all('/[\'"]([^\'"]+)[\'"]/', $args, $names);
                    foreach ($names[1] as $detail) {
                        $key = strtolower(self::normalizeDetailController(str_replace('\\\\', '\\', $detail)));
                        if ($key !== '' && !in_array($master, $map[$key] ?? [], true)) {
                            $map[$key][] = $master;
                        }
                    }
                }
            }
        }

        return self::$mastersByDetail[$root] = $map;
    }

    /** Sin un maestro visible, el detalle no muestra ni toca nada. */
    protected function applyFilters()
    {
        if (!$this->_isMasterVisible()) {
            $this->modelo->builder()->where('1 = 0', null, false);
        }
        parent::applyFilters();
    }

    /** Normaliza un nombre de controlador de detalle sin App\Controllers\ y con \ como separador. */
    private static function normalizeDetailController(string $dc): string
    {
        $dc = trim(str_replace('/', '\\', $dc), '\\');
        if (str_starts_with($dc, 'App\\Controllers\\')) {
            $dc = substr($dc, strlen('App\\Controllers\\'));
        }

        return $dc;
    }

    /** Límite máximo de niveles de detalle anidados (por defecto 3). */
    function setMaxDetailDepth(int $depth): void
    {
        $this->maxDetailDepth = max(1, $depth);
    }

    function getMaxDetailDepth(): int
    {
        return $this->maxDetailDepth;
    }

    /**
     * Cadena de ancestros que heredarán los detalles de este controlador
     * (los ancestros recibidos más el propio controlador).
     *
     * @return list<string>
     */
    function detailAncestorsForChildren(): array
    {
        $chain   = $this->detailAncestors;
        $current = self::normalizeDetailController(static::class);
        if ($current !== '' && ! in_array(strtolower($current), array_map('strtolower', $chain), true)) {
            $chain[] = $current;
        }

        return $chain;
    }

    /** Clases de detalle registradas, sin App\Controllers\ y con \ como separador. */
    function detailControllers(): array
    {
        $list = [];
        foreach ((array) ($this->detailsController ?? []) as $dc) {
            $dc = self::normalizeDetailController((string) $dc);
            if ($dc !== '') {
                $list[] = $dc;
            }
        }

        return $list;
    }

    /**
     * Pestañas de detalle que el usuario puede ver: controller, url y title (el
     * setTitle() del detalle). Un detalle sin permiso de lectura no aparece, en
     * lugar de romper el formulario del maestro con su 403. También omite
     * cualquier controlador ya presente en la cadena de ancestros (evita ciclos)
     * y corta al alcanzar maxDetailDepth.
     *
     * @return list<array{controller: string, url: string, title: string}>
     */
    function detailTabs(): array
    {
        if (count($this->detailAncestors) >= $this->maxDetailDepth) {
            return [];
        }

        $seenLower = array_map('strtolower', $this->detailAncestorsForChildren());
        $tabs      = [];
        foreach ($this->detailControllers() as $dc) {
            if (in_array(strtolower($dc), $seenLower, true)) {
                continue;
            }
            $class    = 'App\\Controllers\\' . $dc;
            $title    = basename(str_replace('\\', '/', $dc));
            $readable = true;
            if (class_exists($class)) {
                // Se construye el detalle como sonda: sus salidas de acceso
                // denegado (redirect + exit) se vuelven una excepción atrapable.
                $wasActive = \Ragnos\Mcp\McpRuntime::isActive();
                \Ragnos\Mcp\McpRuntime::activate();
                try {
                    $detail = new $class();
                    if (method_exists($detail, 'getTitle') && (string) $detail->getTitle() !== '') {
                        $title = (string) $detail->getTitle();
                    }
                    if (method_exists($detail, 'isAllowed') && ! $detail->isAllowed('read')) {
                        $readable = false;
                    }
                } catch (\Ragnos\Mcp\McpHalt) {
                    $readable = false;
                } catch (\Throwable) {
                    // Si no se puede construir aquí, se intenta al cargar la pestaña.
                } finally {
                    \Ragnos\Mcp\McpRuntime::activate($wasActive);
                }
            }
            if ($readable) {
                $tabs[] = ['controller' => $dc, 'url' => controllerNameToURL($dc), 'title' => $title];
            }
        }

        return $tabs;
    }

    /**
     * El Auto Routing de CodeIgniter expone por URL todo método público. En un
     * dataset solo responden las acciones de Ragnos y los métodos propios del
     * controlador; no los heredados que sirven para configurarlo ni los que
     * ejecutan una acción masiva (addBulkAction), que solo pueden correr dentro
     * de bulk(): ahí se comprueban el POST con token, el permiso, los
     * _filters() y la transacción de cada fila.
     */
    public function initController(
        \CodeIgniter\HTTP\RequestInterface $request,
        \CodeIgniter\HTTP\ResponseInterface $response,
        \Psr\Log\LoggerInterface $logger
    ) {
        parent::initController($request, $response, $logger);

        $method = $this->routedMethod();
        if ($method !== null && ! $this->_isRoutable($method)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forMethodNotFound($method);
        }
    }

    /** ¿Puede llamarse este método desde una URL? */
    public function _isRoutable(string $method): bool
    {
        if (! method_exists($this, $method)) {
            return false;
        }
        foreach ($this->modelo->customBulkActions as $action) {
            $handler = $action['method'] ?? null;
            if ($handler !== null && strcasecmp($handler, $method) === 0) {
                return false;
            }
        }
        if (in_array(strtolower($method), array_map('strtolower', \Ragnos\Routing\RagnosRoutes::DATASET_ACTIONS), true)) {
            return true;
        }

        return ! str_starts_with((new \ReflectionMethod($this, $method))->class, 'Ragnos\\');
    }

    /**
     * Las acciones que cambian datos (guardar, borrar, masivas, importar) no
     * deben responder a GET/HEAD: el token CSRF solo se exige en métodos
     * "inseguros" (POST/PUT/PATCH/DELETE), así que un GET los ejecutaría sin
     * token, y bastaría un enlace o <img src> para hacer cambios con la sesión
     * de la víctima. Devuelve una respuesta 405 si el método no corresponde, o
     * null si puede continuar. La interfaz usa POST (formProcess/ajaxdelete) y
     * la API usa POST/PUT/PATCH/DELETE, así que ninguna se ve afectada.
     */
    protected function rejectUnsafeGet(): ?\CodeIgniter\HTTP\ResponseInterface
    {
        $method = strtoupper((string) $this->request->getMethod());
        if ($method === 'GET' || $method === 'HEAD') {
            return $this->response
                ->setStatusCode(405)
                ->setHeader('Allow', 'POST, PUT, PATCH, DELETE')
                ->setJSON(['error' => lang('Ragnos.Ragnos_method_not_allowed')]);
        }

        return null;
    }

    /**
     * Devuelve la vista inicial con los datos de la relación definida
     */
    public function index(): string|\CodeIgniter\HTTP\Response
    {
        // 1. Si es API, delegamos y retornamos inmediatamente (Cláusula de Guarda)
        if (isApiCall()) {
            return $this->handleApiRequest();
        }

        // 2. Si no es API, asumimos flujo de Vista/HTML

        // 2.1 Si no es AJAX, cargamos la plantilla completa
        $request = request();
        if (!$request->isAJAX()) {
            return view('Ragnos\Views\ragnos/catalogo_view', [
                'controller' => get_class($this),
                'object'     => $this
            ]);
        } else {
            checkAjaxRequest();
            return view('Ragnos\Views\ragnos/template', [
                'content' => $this->renderTable()
            ]);
        }
    }

    /**
     * Maneja la lógica específica de la respuesta API
     */
    private function handleApiRequest(): \CodeIgniter\HTTP\Response
    {
        $this->applyFilters();

        // Obtenemos y normalizamos los datos
        $data  = $this->getNormalizedTableData();
        $items = $data['data'] ?? [];
        $total = (int) ($data['countAll'] ?? count($items));
        $count = count($items);

        return $this->respond([
            'status' => 200,
            'meta'   => [
                'total' => $total,
                'count' => $count,
            ],
            'data'   => $items,
            'count'  => $count,
            'total'  => $total,
        ], 200);
    }

    /**
     * Normaliza la respuesta del modelo, asegurando que siempre sea un array
     */
    private function getNormalizedTableData(): array
    {
        try {
            $response = $this->modelo->getTableForAPI();
        } catch (\InvalidArgumentException $e) {
            // Filtro o condición inválidos (sFilter, sConditions): error del cliente.
            returnAsJSON(['error' => $e->getMessage()], 400);
        }

        return is_array($response) ? $response : [];
    }

    /**
     * Devuelve una vista construida para administrar el CRUD del catálogo
     *
     * @return string
     */
    function renderTable(): string
    {
        $this->modelo->completeFieldList();
        $tableData = $this->getTableData();
        return view('Ragnos\Views\rdatasetcontroller/table_view', $tableData);
    }

    private function getCommonData(): array
    {
        return [
            'controller_name'  => $this->getControllerName(),
            'controller_class' => get_class($this),
            'title'            => $this->title,
            'modelo'           => $this->modelo,
            'tablefields'      => $this->modelo->tablefields,
            'fieldlist'        => $this->modelo->ofieldlist,
            'sortingField'     => $this->sortingField,
            'sortingDir'       => $this->sortingDir,
        ];
    }

    private function getTableData(): array
    {
        $data                    = $this->getCommonData();
        $data['hasdetails']      = $this->hasDetails();
        $data['master']          = $this->master;
        $data['detailAncestors'] = $this->detailAncestors;
        $data['bulkActions']     = $this->bulkActions();
        return $data;
    }

    private function getSearchData(): array
    {
        $data               = $this->getCommonData();
        $data['primaryKey'] = $this->modelo->primaryKey;
        $data['sSearch']    = getInputValue('sSearch');
        $data['sFilter']    = getInputValue('sFilter');
        return $data;
    }

    private function getControllerName(): string
    {
        return (new \ReflectionClass($this))->getShortName();
    }

    /**
     * Devuelve una vista construida con los resultados de una búsqueda
     *
     * @return string
     */
    function renderSearchResults(): string
    {
        $this->modelo->completeFieldList();
        $searchData = $this->getSearchData();
        return view('Ragnos\Views\rdatasetcontroller/search_view', $searchData);
    }



    /**
     * devuelve un objeto JSON, ya sea con los errores generados o con el resultado 'ok'
     */
    private function showErrorsOrOk()
    {
        $result = [];
        if (empty($this->modelo->errors)) {
            $result['result'] = 'ok';
            if ($this->modelo->insertedId) {
                $result['insertedid'] = $this->modelo->insertedId;
            }
        } else {
            $result['result'] = 'error';
            $result['errors'] = $this->modelo->errors;
            if ($this->modelo->conflicts !== []) {
                $result['conflicts'] = $this->modelo->conflicts;
            }
        }
        returnAsJSON($result);
    }

    /**
     * Importa un archivo CSV o XLSX (campo `archivo`). Responde JSON.
     *
     * - Ragnos_import_mode = preview  (por defecto): encabezados, primeras filas,
     *   campos importables y el mapeo sugerido.
     * - Ragnos_import_mode = validate: revisa todas las filas, no guarda.
     * - Ragnos_import_mode = import:   guarda todas o ninguna.
     * - Ragnos_import_map: JSON {"campo": índiceDeColumna}; si falta, el sugerido.
     * - Ragnos_import_type: append (por defecto), update, append_update,
     *   append_without_update, delete o copy (ver RDataset::setImportModes()).
     * - Ragnos_import_keys: campos clave para encontrar cada registro (JSON o
     *   separados por coma); si falta, la llave primaria o un campo is_unique.
     *
     * Sirve igual desde la interfaz y desde el modo API (token Bearer).
     */
    public function import()
    {
        if ($blocked = $this->rejectUnsafeGet()) {
            return $blocked;
        }
        // El modo API recibe el código HTTP del error; la interfaz, siempre 200
        // con result = 'error' (su fetch trata cualquier 4xx como falla de red).
        $status = static fn (int $code): int => isApiCall() ? $code : 200;

        if (!$this->canImport()) {
            return $this->respond(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_import_not_allowed')]], $status(403));
        }

        $file = $this->request->getFile('archivo');
        if ($file === null || !$file->isValid()) {
            return $this->respond(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_import_no_file')]], $status(400));
        }
        if ($file->getSize() > 10 * 1024 * 1024) {
            return $this->respond(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_import_too_big')]], $status(400));
        }

        try {
            $table = \Ragnos\Import\TabularReader::read($file->getTempName(), $file->getClientName(), (int) $this->modelo->importLimit);
        } catch (\RuntimeException $e) {
            return $this->respond(['result' => 'error', 'errors' => ['general_error' => $e->getMessage()]], $status(400));
        }

        $importer = new \Ragnos\Import\DatasetImporter($this->modelo);
        $mode     = (string) (getInputValue('Ragnos_import_mode') ?? 'preview');
        $mapping  = json_decode((string) (getInputValue('Ragnos_import_map') ?? ''), true);
        $mapping  = is_array($mapping) ? array_map('intval', $mapping) : $importer->suggestMapping($table['headers']);

        $types = $this->modelo->allowedImportTypes();
        $type  = (string) (getInputValue('Ragnos_import_type') ?? '');
        $type  = $type !== '' ? $type : ($types[0] ?? \Ragnos\Import\DatasetImporter::TYPE_APPEND);
        $keys  = getInputValue('Ragnos_import_keys');
        if (is_string($keys)) {
            $decoded = json_decode($keys, true);
            $keys    = is_array($decoded) ? $decoded : explode(',', $keys);
        }
        $keys = array_values(array_filter(array_map(static fn ($k) => is_scalar($k) ? trim((string) $k) : '', is_array($keys) ? $keys : []), static fn (string $k) => $k !== ''));

        if (!in_array($mode, [\Ragnos\Import\DatasetImporter::MODE_VALIDATE, \Ragnos\Import\DatasetImporter::MODE_IMPORT], true)) {
            return $this->respond([
                'result'  => 'ok',
                'headers' => $table['headers'],
                'preview' => array_slice($table['rows'], 0, 5),
                'total'   => count($table['rows']),
                'fields'  => $importer->describeFields(),
                'mapping' => $mapping,
                'types'   => array_map(static fn (string $t) => ['name' => $t, 'label' => lang('Ragnos.Ragnos_import_type_' . $t), 'help' => lang('Ragnos.Ragnos_import_type_' . $t . '_help'), 'keys' => $importer->needsKeys($t)], $types),
                'keys'    => $importer->suggestKeys($mapping),
            ]);
        }

        $report = $importer->run($table['rows'], $mapping, $mode, $type, $keys);

        return $this->respond(['result' => $report['ok'] ? 'ok' : 'error'] + $report, $report['ok'] ? 200 : $status(422));
    }

    /**
     * Acciones masivas sobre los registros seleccionados (setBulkActions /
     * addBulkAction). POST:
     * - Ragnos_bulk_action: 'delete', 'export' o el nombre de una acción propia.
     * - ids: lista de llaves primarias (ids[] en un formulario, arreglo en JSON).
     *
     * Cada fila va en su propia transacción: las que fallan no detienen a las
     * demás, y la respuesta trae el resumen {total, done, errors: [{id, message}]}.
     * 'export' descarga un .xlsx con las columnas de la grilla (en modo API,
     * devuelve las filas en JSON).
     */
    public function bulk()
    {
        if ($blocked = $this->rejectUnsafeGet()) {
            return $blocked;
        }
        $status  = static fn (int $code): int => isApiCall() ? $code : 200;
        $actions = $this->bulkActions();
        $action  = (string) (getInputValue('Ragnos_bulk_action') ?? '');

        if (!isset($actions[$action])) {
            $code = $actions === [] ? 403 : 400;

            return $this->respond(['result' => 'error', 'errors' => ['general_error' => lang($code === 403 ? 'Ragnos.Ragnos_bulk_not_allowed' : 'Ragnos.Ragnos_bulk_unknown')]], $status($code));
        }

        $ids = getInputValue('ids');
        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            $ids     = is_array($decoded) ? $decoded : explode(',', $ids);
        }
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => is_scalar($id) ? trim((string) $id) : '', is_array($ids) ? $ids : []),
            static fn (string $id) => $id !== ''
        )));
        if ($ids === []) {
            return $this->respond(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_bulk_no_selection')]], $status(400));
        }
        if (count($ids) > 1000) {
            return $this->respond(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_bulk_too_many', [1000])]], $status(400));
        }

        if ($action === 'export') {
            return $this->bulkExport($ids);
        }

        $errors = [];
        foreach ($ids as $id) {
            if ($action === 'delete') {
                $this->modelo->errors = [];
                $message = $this->modelo->performDelete($id) ? null : ($this->modelo->errors['general_error'] ?? lang('Ragnos.Ragnos_bulk_row_failed'));
            } else {
                $message = $this->modelo->runBulkRow($action, $id, $this->modelo->customBulkActions[$action]['handler']);
            }
            if ($message !== null) {
                $errors[] = ['id' => $id, 'message' => $message];
            }
        }

        return $this->respond([
            'result' => $errors === [] ? 'ok' : 'error',
            'action' => $action,
            'total'  => count($ids),
            'done'   => count($ids) - count($errors),
            'errors' => $errors,
        ]);
    }

    /** @param list<string> $ids */
    private function bulkExport(array $ids)
    {
        $this->modelo->builder()->resetQuery();
        $this->applyFilters();
        releaseSession();
        $rows = $this->modelo->rowsForExport($ids);

        if (isApiCall()) {
            return $this->respond(['result' => 'ok', 'total' => count($rows), 'data' => $rows]);
        }
        if ($rows === []) {
            return $this->respond(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_no_records_found')]]);
        }

        helper('xlsxfiles');
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) ($this->getTitle() ?: 'datos')) ?: 'datos';
        $base = (string) tempnam(sys_get_temp_dir(), 'ragnos-bulk');
        $file = $base . '.xlsx';
        if (!arrayToXLSXFile($rows, $file, false, mb_substr((string) ($this->getTitle() ?: 'Datos'), 0, 31), ['typed' => true])) {
            return $this->respond(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_server_error')]]);
        }
        $content = (string) file_get_contents($file);
        @unlink($file);
        @unlink($base);

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '.xlsx"')
            ->setBody($content);
    }

    /**
     * Permite borrar un registro via AJAX
     */
    function ajaxdelete()
    {
        if ($this->modelo->canDelete) {

            checkAjaxRequest();

            try {
                $this->processDelete();
            } catch (\Exception $e) {
                $this->modelo->errors['general_error'] = $e->getMessage();
            }
            $this->showErrorsOrOk();
        }
    }

    /**
     * Ejecuta el proceso de borrado con sus triggers
     */
    private function processDelete()
    {
        checkAjaxRequest();
        $this->modelo->performDelete();
        $this->showErrorsOrOk();
    }

    protected function _customFormDataFooter($id)
    {
        return '';
    }

    /**
     * Obtiene via AJAX el formulario para ingresar datos al catálogo
     *
     * Para mostrar el formulario vacío para un nuevo registro, solo no pasar ningún parámetro
     *
     * @param string $id
     */
    function getFormData($id = 'new')
    {
        checkAjaxRequest();

        if ($id !== 'new' && !$this->_isRecordVisible($id)) {
            returnAsJSON(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_no_records_found')]], 404);
        }

        $customFormDataFooter = (string) $this->_customFormDataFooter($id);

        // Maestro con detalles: el footer va como primera pestaña, junto a los
        // detalles, en lugar de alargar la pantalla debajo de ellos.
        $summary = null;
        if ($customFormDataFooter !== '' && $this->hasDetails() && $id !== 'new' && ($title = $this->footerTabTitle()) !== null) {
            $summary              = ['title' => $title, 'html' => $customFormDataFooter];
            $customFormDataFooter = '';
        }

        echo $this->modelo->getFormData($id, $summary);
        echo $customFormDataFooter;
    }

    /**
     * Devuelve los datos del catálogo en formato JSON, via AJAX
     */
    function getAjaxGridData()
    {
        checkAjaxRequest();
        $this->applyFilters();
        releaseSession();
        try {
            $ajaxTableResponse = $this->modelo->getTableAjax();
        } catch (\InvalidArgumentException $e) {
            // Una condición mal formada (o un número que no lo es) no es un error del servidor.
            returnAsJSON(['result' => 'error', 'errors' => ['general_error' => $e->getMessage()], 'data' => [], 'recordsTotal' => 0, 'recordsFiltered' => 0], isApiCall() ? 400 : 200);
        }
        returnAsJSON($ajaxTableResponse);
    }

    /**
     * Filtros guardados del usuario en esta grilla (botón Filtros).
     * Sin parámetros: la lista. Con Ragnos_filter_name y Ragnos_filter_state
     * (JSON): guarda o reemplaza. Con Ragnos_filter_delete (id): borra. Siempre
     * responde con la lista actualizada.
     */
    public function savedFilters()
    {
        checkAjaxRequest();
        $store  = new \Ragnos\Grid\SavedFilters();
        $userId = (int) (service('Admin_aut')->getUserId() ?? 0);
        if ($userId <= 0 || !$store->isAvailable()) {
            return $this->respond(['result' => 'error', 'available' => false, 'filters' => []], isApiCall() ? 404 : 200);
        }
        $dataset = \Ragnos\Auth\PermissionStore::datasetKey(static::class);

        $delete = getInputValue('Ragnos_filter_delete');
        $name   = getInputValue('Ragnos_filter_name');
        if (($delete !== null && $delete !== '') || $name !== null) {
            try {
                if ($delete !== null && $delete !== '') {
                    $store->delete($userId, $dataset, (int) $delete);
                } else {
                    $state = json_decode((string) (getInputValue('Ragnos_filter_state') ?? ''), true);
                    if (!is_array($state)) {
                        throw new \InvalidArgumentException(lang('Ragnos.filters_bad_condition'));
                    }
                    $this->modelo->completeFieldList();
                    $store->save($userId, $dataset, (string) $name, \Ragnos\Grid\SavedFilters::normalizeState($state, $this->modelo->tablefields));
                }
            } catch (\InvalidArgumentException $e) {
                return $this->respond(['result' => 'error', 'errors' => ['general_error' => $e->getMessage()]], isApiCall() ? 400 : 200);
            }
        }

        return $this->respond(['result' => 'ok', 'available' => true, 'filters' => $store->list($userId, $dataset)]);
    }

    /**
     * Recibe los datos del formulario via AJAX, para procesarles
     */
    function formProcess()
    {
        checkAjaxRequest();

        $this->modelo->processFormInput();
        $this->showErrorsOrOk();

    }

    /**
     * Devuelve los resultados de una búsqueda, via AJAX
     */
    function searchByAjax()
    {
        checkAjaxRequest();
        echo $this->renderSearchResults();
    }

    /**
     * Devuelve una vista construida para mostrar la tabla de resultados de búsquedas
     */
    function search()
    {
        $data['content'] = $this->renderSearchResults();
        echo view('Ragnos\Views\ragnos/template', $data);
    }


    /**
     * Devuelve la vista de tabla para administrar el catálogo, solo via AJAX
     */
    function tableByAjax()
    {
        checkAjaxRequest();
        echo $this->renderTable();
    }


    /**
     * Devuelve un JSON con los datos de un registro , solo via AJAX
     */
    function getRecordByAjax()
    {
        checkAjaxRequest();
        $id = getInputValue('id');
        if ($id) {
            if (!$this->_isRecordVisible($id)) {
                returnAsJSON(['result' => 'error', 'errors' => ['general_error' => lang('Ragnos.Ragnos_no_records_found')]], 404);
            }
            returnAsJSON($this->findForClient($id));
        }
    }

    /**
     * Un registro tal como lo puede ver el cliente (campos declarados y llave
     * primaria, sin contraseñas), o null si no existe o los filtros lo ocultan.
     */
    public function findForClient($id): ?array
    {
        if (!$this->_isRecordVisible($id)) {
            return null;
        }
        $this->modelo->completeFieldList();
        $res = $this->modelo->find($id);

        return is_array($res) ? $this->recordForClient($res) : null;
    }

    /**
     * Campos que el usuario recibe al leer un registro (ver recordForClient()):
     * los únicos que el servidor MCP y el chat pueden agregar a una búsqueda o
     * usar para filtrar, ordenar y sumar.
     *
     * Un dataset que redefine recordForClient() puede ocultar un campo solo en
     * algunos registros, o enmascararlo («****1234»), y eso no se sabe sin leer
     * cada registro: valen solo la llave y las columnas de la grilla, que ya se
     * ven tal cual. Para abrir otros, redefine también este método y devuelve
     * los que siempre se pueden ver.
     *
     * @return list<string>
     */
    public function readableFields(): array
    {
        $this->modelo->completeFieldList();

        if ((new \ReflectionMethod($this, 'recordForClient'))->getDeclaringClass()->getName() !== self::class) {
            $shown = array_keys($this->recordForClient(array_fill_keys(array_keys($this->modelo->ofieldlist), null)));

            return array_values(array_intersect(array_map('strval', $shown), [$this->modelo->primaryKey, ...$this->modelo->tablefields]));
        }

        return array_map('strval', array_keys($this->recordForClient(array_fill_keys(array_keys($this->modelo->ofieldlist), null))));
    }

    /**
     * Entrega el archivo de un campo de subida comprobando sesión y permisos
     * por registro. Es la única vía a los campos privados (guardados fuera de
     * public/). URL: <dataset>/file/<id>?f=<campo> (también <dataset>/file/<id>/<campo>).
     * Los documentos se entregan como descarga (attachment + nosniff); las
     * imágenes, en línea con su tipo real para poder previsualizarlas.
     *
     * Devuelve 404 (sin distinguir "no existe" de "no visible") cuando el
     * registro no es visible para el usuario, el campo no es de archivo o la
     * ruta guardada se sale de la carpeta del campo.
     */
    public function file($id = null, $field = null)
    {
        $this->checkLogin();

        $field = (string) ($field ?? $this->request->getGet('f') ?? '');
        if ($id === null || $id === '' || $field === '') {
            return $this->response->setStatusCode(404);
        }

        $fieldObj = $this->modelo->ofieldlist[$field] ?? null;
        if (! $fieldObj instanceof \Ragnos\Models\Fields\RFileUploadField) {
            return $this->response->setStatusCode(404);
        }

        if (! $this->_isRecordVisible($id)) {
            return $this->response->setStatusCode(404);
        }

        $this->modelo->completeFieldList();
        $record = $this->modelo->find($id);
        $stored = is_array($record) ? (string) ($record[$field] ?? '') : '';
        $full   = $fieldObj->resolveStoredPath($stored);
        if ($full === null) {
            return $this->response->setStatusCode(404);
        }

        $mime        = (new \finfo(FILEINFO_MIME_TYPE))->file($full) ?: 'application/octet-stream';
        $serveInline = $fieldObj->getType() === 'imageupload'
            && str_starts_with($mime, 'image/')
            && $mime !== 'image/svg+xml';

        $response = $this->response
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Content-Length', (string) filesize($full));

        if ($serveInline) {
            $response->setHeader('Content-Type', $mime)
                ->setHeader('Content-Disposition', 'inline');
        } else {
            $response->setHeader('Content-Type', 'application/octet-stream')
                ->setHeader('Content-Disposition', 'attachment; filename="' . basename($full) . '"');
        }

        return $response->setBody((string) file_get_contents($full));
    }

    /**
     * Deja en un registro sólo lo que puede ver el navegador: los campos
     * declarados y la llave primaria. Las columnas internas de la tabla
     * (tokens, etc.) y los hashes de los campos password no salen. Un campo de
     * archivo privado sale como la URL de su ruta de descarga (que exige
     * sesión y permisos), no como la ruta física, que no es accesible.
     * Requiere completeFieldList().
     */
    protected function recordForClient(array $record): array
    {
        $visibles = array_filter(
            $this->modelo->ofieldlist,
            static fn ($field) => $field->getType() !== 'password'
        );

        $result = array_intersect_key($record, $visibles);

        $pk = $record[$this->modelo->primaryKey] ?? null;
        if ($pk !== null && $pk !== '') {
            foreach ($this->modelo->ofieldlist as $name => $field) {
                if ($field instanceof \Ragnos\Models\Fields\RFileUploadField
                    && $field->isPrivate()
                    && ! empty($result[$name] ?? null)) {
                    $result[$name] = site_url(
                        mapClassToURL(static::class) . '/file/' . rawurlencode((string) $pk)
                        . '?f=' . rawurlencode((string) $name)
                    );
                }
            }
        }

        return $result;
    }

    public function is_unique_Ragnos($inputString, $field)
    {
        $inputString     = getInputValue($field);
        $primarykeyvalue = newValue($this->modelo->primaryKey);
        $this->modelo->setWhere($this->modelo->primaryKey . ' <> ', $primarykeyvalue);
        $this->modelo->setWhere($field, $inputString);
        $c = $this->builder()->countAllResults(false);
        if ($c > 0) {
            return FALSE;
        }
        return TRUE;
    }

    public function readonly_Ragnos($string, $field)
    {
        $isFieldChanged = fieldHasChanged($field);
        if ($isFieldChanged) {
            return FALSE;
        }
        return TRUE;
    }

    /**
     * Guarda el registro (Insert o Update)
     */
    public function save()
    {
        if ($blocked = $this->rejectUnsafeGet()) {
            return $blocked;
        }
        // 1. Obtener datos (Soporte híbrido JSON o POST).
        // No se copian a $_POST: getInputValue() y Validation::withRequest()
        // ya leen el cuerpo JSON directamente.
        $data = str_contains(request()->getHeaderLine('Content-Type'), 'application/json')
            ? (array) (request()->getJSON(true) ?? [])
            : request()->getPost();

        // ID enviado (si lo hay); si fue insert o update se sabe al terminar
        $pk = $this->modelo->primaryKey;
        $id = $data[$pk] ?? null;

        try {
            // 2. Ejecutar validación y guardado usando el pipeline interno del modelo
            // Esto dispara completado de listado, carga de reglas, run() y processFormAction() (Insert/Update)
            $this->modelo->processFormInput();

            // 3. Evaluar los errores arrojados por el modelo
            if (!empty($this->modelo->errors)) {
                if (isApiCall()) {
                    if ($this->modelo->conflicts !== []) {
                        return $this->respond([
                            'status'    => 409,
                            'error'     => 409,
                            'messages'  => $this->modelo->errors,
                            'conflicts' => $this->modelo->conflicts,
                        ], 409);
                    }
                    return $this->failValidationErrors($this->modelo->errors);
                }
                return redirect()->back()->withInput()->with('errors', $this->modelo->errors);
            }

            // 4. Respuesta Exitosa
            $isInsert = $this->modelo->insertedId !== null;
            $message      = $isInsert ? lang('Ragnos.Ragnos_record_inserted') : lang('Ragnos.Ragnos_record_updated');
            $responseData = ['id' => $this->modelo->insertedId ?? $id];

            if (isApiCall()) {
                return $this->respond([
                    'status'  => $isInsert ? 201 : 200,
                    'message' => $message,
                    'data'    => $responseData
                ], $isInsert ? 201 : 200);
            }

            // Redirección para Web
            return redirect()->to(current_url())->with('success', $message);

        } catch (\Exception $e) {
            if (isApiCall()) {
                return $this->failServerError($e->getMessage());
            }
            return redirect()->back()->withInput()->with('error', lang('Ragnos.Ragnos_error') . ': ' . $e->getMessage());
        }
    }

    /**
     * Elimina un registro
     */
    public function delete($id = null)
    {
        if ($blocked = $this->rejectUnsafeGet()) {
            return $blocked;
        }
        // Si no viene por parámetro, intentar buscarlo en POST (para forms web) o JSON body
        if (!$id) {
            $id = getInputValue($this->modelo->primaryKey) ?? getInputValue('id');
        }

        if (!$id) {
            return isApiCall()
                ? $this->fail(lang('Ragnos.Ragnos_id_missing'), 400)
                : redirect()->back()->with('error', lang('Ragnos.Ragnos_id_missing'));
        }

        try {
            // Ejecutar borrado
            $deleted = $this->modelo->performDelete($id);

            if (!$deleted) {
                // El modelo deja el motivo en general_error (registro inexistente,
                // sin permiso o un raise() de _beforeDelete). Es un rechazo del
                // borrado, no una falla del servidor: la API responde 400 con ese
                // mensaje en lugar de un 500 genérico.
                $motivo = $this->modelo->errors['general_error'] ?? lang('Ragnos.Ragnos_delete_failed_or_missing');
                if (isApiCall()) {
                    return $this->fail($motivo, 400);
                }
                throw new \Exception($motivo);
            }

            // Respuesta
            if (isApiCall()) {
                return $this->respondDeleted(['id' => $id, 'message' => lang('Ragnos.Ragnos_record_deleted')]);
            }

            return redirect()->to(current_url())->with('success', lang('Ragnos.Ragnos_record_deleted'));

        } catch (\Exception $e) {

            if (isApiCall()) {
                return $this->failServerError($e->getMessage());
            }

            return redirect()->back()->with('error', lang('Ragnos.Ragnos_delete_error', [$e->getMessage()]));
        }
    }

    public function history($id)
    {
        checkApiCall();

        if (!$this->_isRecordVisible($id)) {
            return $this->failNotFound(lang('Ragnos.Ragnos_record_not_found'));
        }

        $auditModel = new \Ragnos\Models\AuditLogModel();
        $logs       = $auditModel->where('table_name', $this->modelo->table)
            ->where('record_id', $id)
            ->orderBy('created_at', 'DESC')
            ->findAll();

        $this->modelo->completeFieldList();
        // Quién, desde qué IP y con qué navegador: solo para administradores,
        // los mismos que pueden abrir el explorador de auditoría.
        $admin = \Ragnos\Auth\AuditAccess::canExplore();
        $logs  = array_map(fn (array $log): array => $this->auditLogForClient($log, $admin), $logs);

        return $this->respond(['data' => $logs]);
    }

    /** Una fila de la bitácora para el historial: sin quién/IP/navegador si no es administrador. */
    protected function auditLogForClient(array $log, bool $admin): array
    {
        $log['changes'] = $this->auditChangesForClient($log['changes'] ?? null);
        if (!$admin) {
            unset($log['user_id'], $log['ip_address'], $log['user_agent']);
        }

        return $log;
    }

    /**
     * Lo que el historial (API) puede mostrar de una fila de auditoría: igual
     * que recordForClient(), solo los campos declarados del dataset y su
     * llave primaria (un DELETE guarda la fila completa de la tabla, con
     * columnas que el dataset no muestra), y con el valor de las contraseñas,
     * tokens y secretos reemplazado por '••••••' (se sabe que cambiaron, no a qué).
     */
    protected function auditChangesForClient(mixed $changes): mixed
    {
        $data = is_string($changes) && $changes !== '' ? json_decode($changes, true) : $changes;
        if (!is_array($data)) {
            return $changes;
        }

        $model   = $this->modelo;
        $visible = [(string) $model->primaryKey => false];
        foreach ($model->ofieldlist as $name => $field) {
            $hide = $field->getType() === 'password' || \Ragnos\Audit\AuditExplorer::isSensitive((string) $name);
            $visible[(string) $name] = $hide;
            $visible[(string) $model->realField($name)] ??= $hide;
        }
        $clean = static function (array $row) use ($visible): array {
            $result = [];
            foreach ($row as $field => $value) {
                $field = (string) $field;
                if (!array_key_exists($field, $visible)) {
                    continue;
                }
                $hide           = $visible[$field] || \Ragnos\Audit\AuditExplorer::isSensitive($field);
                $result[$field] = !$hide || $value === null ? $value
                    : (is_array($value) ? array_map(static fn ($v) => $v === null || $v === '' ? $v : \Ragnos\Audit\AuditExplorer::MASK, $value) : \Ragnos\Audit\AuditExplorer::MASK);
            }

            return $result;
        };

        // Datos de la bitácora para restaurar, no campos del registro.
        if (is_array($data['new'] ?? null) && is_int($data['restored_from'] ?? null)) {
            unset($data['restored_from']);
        } elseif (is_array($data['deleted_data'] ?? null) && is_string($data['dataset'] ?? null)) {
            unset($data['dataset']);
        }

        if (is_array($data['new'] ?? null) && count($data) === 1) {
            $data = ['new' => $clean($data['new'])];
        } elseif (is_array($data['deleted_data'] ?? null) && count($data) === 1) {
            $data = ['deleted_data' => $clean($data['deleted_data'])];
        } elseif (array_key_exists('bulk_action', $data) && count($data) === 1) {
            // Acción masiva: solo su nombre.
        } else {
            $data = $clean($data);
        }

        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Obtiene la configuración de campos (usado por el generador de reportes)
     */
    public function getFieldsConfig()
    {
        return $this->modelo->ofieldlist ?? [];
    }

    /**
     * Obtiene los campos visibles en tabla (usado por el generador de reportes)
     */
    public function getTableFields()
    {
        return $this->modelo->tablefields ?? [];
    }

    /**
     * Genera un reporte avanzado basado en la configuración del Dataset actual.
     * Esta función maneja tanto la visualización del formulario de configuración
     * como el procesamiento del mismo.
     *
     * @param string|null $configUrl La URL a la que debe apuntar el formulario. Si es null, se usa la URL actual.
     * @return mixed string|view Retorna la vista de configuración o el resultado del reporte
     */
    public function genericAdvancedReport($configUrl = null)
    {
        if (!$this->isAllowed('export')) {
            $this->denyForbidden();
        }
        helper(['form', 'url']);

        // Si no se define URL, usamos cadena vacía para que el form haga POST a la misma URL actual
        // esto evita problemas con current_url() vs site_url() y posibles redirecciones que pierdan el POST
        if ($configUrl === null) {
            $configUrl = '';
        }

        // $this es la instancia del controlador Dataset
        $generator = new RDatasetReportGenerator($this);

        $request = \Config\Services::request();

        // A. Procesar POST (Generación)
        if (strtolower($request->getMethod()) === 'post') {
            $generator->processRequest($request);
            releaseSession();
            return $generator->renderResultView();
        }

        // B. Renderizar Configuración (GET)
        return $generator->renderConfigView($configUrl);
    }
}
