<?php

namespace Ragnos\Controllers;

use Ragnos\Controllers\RDatasetController;
use Ragnos\Controllers\RSimpleLevelReport;

class RDatasetReportGenerator
{
    private RDatasetController $controller;
    private $model;
    private array $filters = []; // Estructura: [$field => [ ['value'=>v, 'type'=>t, 'display_text'=>txt], ... ]]
    private array $groupings = [];
    private array $dateFilters = []; // Estructura: [$field => [ ['start'=>s, 'end'=>e], ... ]]
    private array $numericFilters = []; // Estructura: [$field => [ ['min'=>m, 'max'=>max], ... ]]
    private bool $filters_loaded_from_session = false;
    private array $filterTypes = []; // Para saber si el filtro es exacto o parcial (LIKE)

    // Introspection cache
    private array $availableFilters = [];
    private array $availableGroupings = [];

    public function __construct(RDatasetController $controller)
    {
        $this->controller = $controller;

        // Obtener modelo y asegurar carga de configuración de campos
        $this->model = $controller->getModelo() ?? $controller->modelo;
        if (method_exists($this->model, 'completeFieldList')) {
            $this->model->completeFieldList();
        }

        // Analizar campos para autoconfiguración
        $this->detectCapabilities();
    }

    private function detectCapabilities(): void
    {
        $fields = $this->model->ofieldlist ?? [];
        $pk     = $this->model->primaryKey ?? null;

        // Intentar obtener configuración original del controlador (array) para rescate de propiedades
        $rawConfig = [];
        if (method_exists($this->controller, 'getFieldsConfig')) {
            $rawConfig = $this->controller->getFieldsConfig();
        }

        foreach ($fields as $field => $config) {
            // Normalizar acceso (Array u Objeto)
            $label = is_array($config) ? ($config['label'] ?? ucfirst($field)) :
                (method_exists($config, 'getLabel') ? $config->getLabel() : ($config->label ?? ucfirst($field)));

            $type = is_array($config) ? ($config['type'] ?? 'text') :
                (method_exists($config, 'getType') ? $config->getType() : ($config->type ?? 'text'));

            $hasOptions = is_array($config) ? isset($config['options']) :
                (method_exists($config, 'getOptions') ? !empty($config->getOptions()) : isset($config->options));

            $options = is_array($config) ? ($config['options'] ?? []) :
                (method_exists($config, 'getOptions') ? $config->getOptions() : ($config->options ?? []));

            $rules = is_array($config) ? ($config['rules'] ?? '') :
                (method_exists($config, 'getRules') ? ($config->getRules() ?? '') : ($config->rules ?? ''));

            // Extract custom query if available
            $customQuery = is_array($config) ? ($config['query'] ?? null) :
                (method_exists($config, 'getQuery') ? $config->getQuery() : ($config->query ?? null));

            // Ignorar Llave primaria o Campos únicos (No suelen ser buenos para agrupar ni filtrar rangos generales)
            // También ignorar explícitamente archivos, imágenes y contraseñas
            if ($field === $pk || strpos($rules, 'is_unique') !== false || in_array($type, ['fileupload', 'imageupload', 'password'])) {
                continue;
            }

            // 'report' => false lo quita del reporte; un campo oculto en el
            // formulario tampoco se ofrece, salvo con 'report' => true.
            $inReport = is_object($config) && method_exists($config, 'getReport') ? $config->getReport() : null;
            if ($inReport === false || ($inReport === null && $type === 'hidden')) {
                continue;
            }

            // 1. Detectar Filtros
            if ($type === 'date' || $type === 'datetime') {
                $this->availableFilters[$field] = [
                    'label' => $label,
                    'type'  => 'date_range'
                ];
            } elseif (strpos($rules, 'money') !== false || $type === 'decimal' || strpos($rules, 'decimal') !== false || strpos($rules, 'numeric') !== false) {
                // Filtros para campos monetarios o numéricos
                $this->availableFilters[$field] = [
                    'label' => $label,
                    'type'  => 'numeric_range'
                ];
            } elseif ($hasOptions || $type === 'enum') {
                $this->availableFilters[$field] = [
                    'label'   => $label,
                    'type'    => 'select',
                    'options' => $options
                ];
            } elseif ($type === 'boolean' || $type === 'switch' || $type === 'tinyint') {

                // Lógica robusta para recuperar onValue/offValue
                $onVal  = 1;
                $offVal = 0;

                if (is_array($config)) {
                    $onVal  = $config['onValue'] ?? 1;
                    $offVal = $config['offValue'] ?? 0;
                } else {
                    // Si es objeto, intentamos método getter, propiedad directa o fallback al rawConfig del controlador
                    if (method_exists($config, 'getOnValue')) {
                        $onVal = $config->getOnValue();
                    } elseif (isset($config->onValue)) {
                        $onVal = $config->onValue;
                    } elseif (isset($rawConfig[$field]) && is_array($rawConfig[$field]) && isset($rawConfig[$field]['onValue'])) {
                        $onVal = $rawConfig[$field]['onValue'];
                    }

                    if (method_exists($config, 'getOffValue')) {
                        $offVal = $config->getOffValue();
                    } elseif (isset($config->offValue)) {
                        $offVal = $config->offValue;
                    } elseif (isset($rawConfig[$field]) && is_array($rawConfig[$field]) && isset($rawConfig[$field]['offValue'])) {
                        $offVal = $rawConfig[$field]['offValue'];
                    }
                }

                $this->availableFilters[$field] = [
                    'label'    => $label,
                    'type'     => 'boolean',
                    'onValue'  => $onVal,
                    'offValue' => $offVal
                ];
            } else {
                // Asumimos que todo lo demás es filtrable por texto/match simple
                $filterData = [
                    'label' => $label,
                    'type'  => 'text'
                ];

                if (is_object($config) && method_exists($config, 'getController')) {
                    $c = $config->getController();
                    if (!empty($c)) {
                        $filterData['search_controller'] = $c;
                    }
                } elseif (isset($rawConfig[$field]) && is_array($rawConfig[$field]) && isset($rawConfig[$field]['search_controller'])) {
                    $filterData['search_controller'] = $rawConfig[$field]['search_controller'];
                } elseif (is_array($config) && isset($config['search_controller'])) {
                    $filterData['search_controller'] = $config['search_controller'];
                }

                $this->availableFilters[$field] = $filterData;
            }

            // Inject custom_query if available
            if (!empty($customQuery) && isset($this->availableFilters[$field])) {
                $this->availableFilters[$field]['custom_query'] = $customQuery;
            }

            // 2. Detectar Agrupamiento
            // Agrupar por Fechas
            if ($type === 'date' || $type === 'datetime') {
                $this->availableGroupings[] = [
                    'value' => "date_month::$field",
                    'label' => "$label (" . lang('Ragnos.Ragnos_group_by_month') . ")"
                ];
                $this->availableGroupings[] = [
                    'value' => "date_year::$field",
                    'label' => "$label (" . lang('Ragnos.Ragnos_group_by_year') . ")"
                ];
            }
            // Agrupar por Relaciones o Enums
            else if (
                $hasOptions ||
                (isset($this->availableFilters[$field]) && isset($this->availableFilters[$field]['search_controller'])) ||
                $type === 'enum'
            ) {
                $this->availableGroupings[] = [
                    'value' => "raw::$field",
                    'label' => "$label (" . lang('Ragnos.Ragnos_group_exact_value') . ")"
                ];
            }
        }
    }

    /* -------------------------------------------------------------------------- */
    /* Métodos para uso Automatizado (Generic View)                               */
    /* -------------------------------------------------------------------------- */

    /**
     * Procesa automáticamente el request POST de la vista genérica
     */
    public function processRequest(\CodeIgniter\HTTP\IncomingRequest $request): void
    {
        // Acción de limpiar vía POST (AJAX)
        if ($request->getPost('clear_ragnos_session')) {
            $session    = service('session');
            $sessionKey = 'ragnos_report_' . md5(get_class($this->controller));
            $session->remove($sessionKey);
            returnAsJSON(['success' => true]);
        }

        // 1. Procesar Filtros
        // Los filtros ahora vienen en un array principal de POST: 'filters_data'
        $allFilters = $request->getPost('filters_data') ?? [];

        foreach ($allFilters as $field => $entries) {
            $conf = $this->availableFilters[$field] ?? null;
            if (!$conf)
                continue;

            foreach ($entries as $entry) {
                // Verificar que la entrada tenga contenido antes de procesar
                $hasContent = false;
                if ($conf['type'] === 'date_range') {
                    if (!empty($entry['start']) || !empty($entry['end']))
                        $hasContent = true;
                } elseif ($conf['type'] === 'numeric_range') {
                    if ((isset($entry['min']) && $entry['min'] !== '') || (isset($entry['max']) && $entry['max'] !== ''))
                        $hasContent = true;
                } else {
                    if (isset($entry['value']) && $entry['value'] !== '')
                        $hasContent = true;
                }

                if (!$hasContent)
                    continue;

                if ($conf['type'] === 'date_range') {
                    $this->addDateRangeFilter($field, $entry['start'] ?? null, $entry['end'] ?? null);
                } elseif ($conf['type'] === 'numeric_range') {
                    $this->addNumericRangeFilter($field, $entry['min'] ?? null, $entry['max'] ?? null);
                } else {
                    $val       = $entry['value'];
                    $matchType = $entry['match_type'] ?? null;

                    if ($matchType === null) {
                        $usePartial = ($conf['type'] === 'text' && !isset($conf['search_controller']));
                    } else {
                        $usePartial = ($matchType === 'partial');
                    }

                    $dispText = !empty($entry['display_text']) ? $entry['display_text'] : null;
                    $this->addFilter($field, $val, $usePartial, $dispText);

                }
            }
        }

        // 2. Procesar Agrupamiento
        // Iterar posibles niveles de agrupamiento (1, 2, 3...)
        for ($i = 1; $i <= 3; $i++) {
            $groupSelection = $request->getPost("grouping_$i");

            if ($groupSelection && strpos($groupSelection, '::') !== false) {
                list($mode, $field) = explode('::', $groupSelection, 2);

                // Solo lo que se ofrece: agrupar por otro campo mostraría sus valores.
                $label = null;
                foreach ($this->availableGroupings as $g) {
                    if ($g['value'] === $groupSelection) {
                        $label = $g['label'];
                        break;
                    }
                }

                if ($label !== null) {
                    $this->setGrouping($field, $mode, $label);
                }
            }
        }

        // 3. Guardar en Sesión para persistencia
        $session    = service('session');
        $sessionKey = 'ragnos_report_' . md5(get_class($this->controller));
        $session->set($sessionKey, [
            'filters'        => $this->filters,
            'dateFilters'    => $this->dateFilters,
            'numericFilters' => $this->numericFilters,
            'groupings'      => $this->groupings
        ]);
    }

    /**
     * Renderiza la vista de configuración genérica
     */
    public function renderConfigView(string $actionUrl)
    {
        $session    = service('session');
        $sessionKey = 'ragnos_report_' . md5(get_class($this->controller));

        // Acción de limpiar vía GET
        if (request()->getGet('clear')) {
            $session->remove($sessionKey);
            return redirect()->to(current_url());
        }

        // Intentar cargar desde Sesión si están vacíos
        $saved = $session->get($sessionKey);

        if ($saved && empty($this->filters) && empty($this->dateFilters) && empty($this->numericFilters) && empty($this->groupings)) {
            $this->filters        = $saved['filters'] ?? [];
            $this->dateFilters    = $saved['dateFilters'] ?? [];
            $this->numericFilters = $saved['numericFilters'] ?? [];
            $this->groupings      = $saved['groupings'] ?? [];
            // Lo guardado en la sesión puede nombrar un campo que ya no se ofrece.
            foreach (['filters', 'dateFilters', 'numericFilters'] as $kind) {
                $this->$kind = array_intersect_key($this->$kind, $this->availableFilters);
            }
        }

        $data = [
            'title'            => lang('Ragnos.Ragnos_report_generator') . ': ' . ($this->controller->getTitle() ?? 'Dataset'),
            'action'           => $actionUrl,
            'filters'          => $this->availableFilters,
            'groupingOpts'     => $this->availableGroupings,
            // Valores actuales para repoblar la vista
            'currentFilters'   => $this->filters,
            'currentDateFil'   => $this->dateFilters,
            'currentNumFil'    => $this->numericFilters,
            'currentGroupings' => $this->groupings
        ];

        return view('Ragnos\Views\rdatasetreportgenerator\config_generic', $data);
    }

    /**
     * Renderiza la vista de resultados genérica
     */
    public function renderResultView(): string
    {
        $html = $this->generateHTML(); // Método existente que genera la tabla
        return view('Ragnos\Views\rdatasetreportgenerator\result_generic', [
            'reportContent' => $html
        ]);
    }

    /* -------------------------------------------------------------------------- */
    /* Métodos Core (Existentes)                                                  */
    /* -------------------------------------------------------------------------- */

    /**
     * Agrega un filtro de igualdad simple WHERE campo = valor
     * @param string $field Campo a filtrar
     * @param mixed $value Valor del filtro
     * @param bool $usePartialMatch Si es true, usa LIKE para búsqueda parcial
     */
    public function addFilter(string $field, $value, bool $usePartialMatch = false, ?string $displayText = null): void
    {
        if ($value !== null && $value !== '') {
            $this->filters[$field][] = [
                'value'        => $value,
                'type'         => $usePartialMatch ? 'partial' : 'exact',
                'display_text' => $displayText
            ];
        }
    }

    /**
     * Agrega un filtro de rango de fechas
     */
    public function addDateRangeFilter(string $field, ?string $startDate, ?string $endDate): void
    {
        if ($startDate || $endDate) {
            $this->dateFilters[$field][] = [
                'start' => $startDate,
                'end'   => $endDate
            ];
        }
    }

    /**
     * Agrega un filtro de rango numérico
     */
    public function addNumericRangeFilter(string $field, $min, $max): void
    {
        if (($min !== null && $min !== '') || ($max !== null && $max !== '')) {
            $this->numericFilters[$field][] = [
                'min' => $min,
                'max' => $max
            ];
        }
    }

    /**
     * Configura el agrupamiento.
     * @param string $field El campo de la base de datos
     * @param string $mode 'raw' (valor exacto), 'month' (Mes/Año), 'year' (Año)
     * @param string $label Etiqueta para el reporte
     */
    public function setGrouping(string $field, string $mode = 'raw', string $label = 'Grupo'): void
    {
        if ($field) {
            $this->groupings[] = [
                'field' => $field,
                'mode'  => $mode,
                'label' => $label
            ];
        }
    }

    /**
     * Ejecuta la consulta y genera el HTML del reporte
     */
    public function generateHTML(): string
    {
        // 1. Preparar Query
        // Los filtros del dataset (_filters(), maestro-detalle, borrado lógico)
        // limitan también el reporte: sin esto, el reporte mostraba filas que
        // la grilla oculta.
        if (method_exists($this->controller, '_applyDatasetFilters')) {
            $this->controller->_applyDatasetFilters();
        }
        $builder = $this->model->builder();

        // Aplicar Filtros Simples con lógica OR si hay múltiples para el mismo campo
        foreach ($this->filters as $field => $entries) {
            $fConfig = $this->availableFilters[$field] ?? null;
            $type    = $fConfig['type'] ?? 'text';

            // Determinar columna y escape (Soporte para campos calculados/queries)
            $colName = $this->model->table . '.' . $field;
            $escape  = null;
            if (!empty($fConfig['custom_query'])) {
                $colName = $fConfig['custom_query'];
                $escape  = false;
            }

            $builder->groupStart();
            foreach ($entries as $idx => $entry) {
                $value      = $entry['value'];
                $filterType = $entry['type'] ?? 'exact';

                $method     = ($idx === 0) ? 'where' : 'orWhere';

                if ($type === 'boolean') {
                    // Como texto ('1'/'0'): PostgreSQL rechaza "boolean = 1" pero
                    // acepta "boolean = '1'", y en columnas numéricas o de texto
                    // '1' sigue funcionando en todos los motores.
                    $targetOn  = $this->boolFilterValue($fConfig['onValue'] ?? 1);
                    $targetOff = $this->boolFilterValue($fConfig['offValue'] ?? 0);

                    if ($value == 0) {
                        $this->applyCondition($builder, $method, $colName, '=', $targetOff, $escape);
                        $builder->orWhere($colName, null, $escape);
                    } else {
                        $this->applyCondition($builder, $method, $colName, '=', $targetOn, $escape);
                    }
                } elseif ($filterType === 'partial') {
                    // Construcción manual en todos los motores: el like() del
                    // Query Builder dejaba "%" y "_" como comodines, en
                    // PostgreSQL LIKE distingue mayúsculas, y con campos
                    // calculados (escape=false) daba error de sintaxis.
                    $builder->$method($this->partialMatchSql($colName, $escape === false, (string) $value), null, false);
                } else {
                    $this->applyCondition($builder, $method, $colName, '=', $value, $escape);
                }
            }
            $builder->groupEnd();
        }

        // Aplicar Filtros de Fecha con lógica OR si hay múltiples para el mismo campo
        foreach ($this->dateFilters as $field => $entries) {
            $fConfig = $this->availableFilters[$field] ?? null;
            $colName = (!empty($fConfig['custom_query'])) ? $fConfig['custom_query'] : $this->model->table . '.' . $field;
            $escape  = (!empty($fConfig['custom_query'])) ? false : null;

            $builder->groupStart();
            foreach ($entries as $idx => $f) {
                if ($idx > 0)
                    $builder->orGroupStart();
                else
                    $builder->groupStart();

                if (!empty($f['start'])) {
                    $this->applyCondition($builder, 'where', $colName, '>=', $f['start'], $escape);
                }
                if (!empty($f['end'])) {
                    $this->applyCondition($builder, 'where', $colName, '<=', $f['end'], $escape);
                }
                $builder->groupEnd();
            }
            $builder->groupEnd();
        }

        // Aplicar Filtros Numéricos con lógica OR si hay múltiples para el mismo campo
        foreach ($this->numericFilters as $field => $entries) {
            $fConfig = $this->availableFilters[$field] ?? null;
            $colName = (!empty($fConfig['custom_query'])) ? $fConfig['custom_query'] : $this->model->table . '.' . $field;
            $escape  = (!empty($fConfig['custom_query'])) ? false : null;

            $builder->groupStart();
            foreach ($entries as $idx => $f) {
                if ($idx > 0)
                    $builder->orGroupStart();
                else
                    $builder->groupStart();

                if (isset($f['min']) && $f['min'] !== '') {
                    $this->applyCondition($builder, 'where', $colName, '>=', $f['min'], $escape);
                }
                if (isset($f['max']) && $f['max'] !== '') {
                    $this->applyCondition($builder, 'where', $colName, '<=', $f['max'], $escape);
                }
                $builder->groupEnd();
            }
            $builder->groupEnd();
        }

        // Copia con los filtros, para decir cuántas filas son si pasan del tope.
        $filtered = clone $builder;

        // 2. Obtener Datos
        // Usamos los campos definidos en setTableFields del controlador si existen
        $selectFields = $this->controller->getTableFields();
        // Aseguramos que el modelo tenga la lista completa si no hay campos seleccionados
        if (empty($selectFields) && method_exists($this->model, 'completeFieldList')) {
            $this->model->completeFieldList();
            $selectFields = $this->controller->getTableFields();
        }

        if (empty($selectFields)) {
            $selectFields = array_keys($this->controller->getFieldsConfig());
        }
        // 'report' => false: tampoco sale como columna.
        $selectFields = array_values(array_filter($selectFields, function ($name): bool {
            $field = $this->model->ofieldlist[$name] ?? null;

            return !is_object($field) || !method_exists($field, 'getReport') || $field->getReport() !== false;
        }));

        // $builder->select(implode(',', $selectFields)); 
        // Reemplazado por lógica que soporta Joins y Queries personalizados (igual que RDatasetModel/SearchFilterTrait)

        foreach ($selectFields as $fieldName) {
            $field = $this->model->ofieldlist[$fieldName] ?? null;

            if (!$field) {
                $builder->select($this->model->table . '.' . $fieldName);
                continue;
            }

            // Detectar query manual (Array u Objeto)
            $customQ = is_array($field) ? ($field['query'] ?? null) :
                (method_exists($field, 'getQuery') ? $field->getQuery() : ($field->query ?? null));

            if ($customQ) {
                // Si es un campo con query, usamos la expresión
                // $fieldName es el alias deseado (la clave del array ofieldlist)
                $builder->select("( $customQ ) as " . $this->model->qi($fieldName), FALSE);

            } else if (is_object($field) && $field instanceof \Ragnos\Models\Fields\RSearchField) {
                // checkRelation añade el join necesario y el select correspondiente
                // Nota: esto asume que RSearchField maneja correctamente si el join ya existe o usa alias únicos si es necesario
                $field->checkRelation($this->model, $this->model->table);
            } else {
                // Campo normal (usar tabla base para evitar ambigüedad)
                $fieldToShow = (is_object($field) && method_exists($field, 'getFieldToShow')) ? $field->getFieldToShow() : $fieldName;
                $builder->select($this->model->table . '.' . $fieldToShow);
            }
        }

        // Ejecutamos la consulta
        // Nota: El ordenamiento lo haremos en memoria para soportar agrupaciones complejas (como fechas formateadas)
        // Orden base igual en los tres motores: el orden del dataset y la
        // clave primaria. Sin ORDER BY cada motor devolvía las filas a su
        // modo (PostgreSQL mueve al final las filas editadas) y el reporte,
        // y el orden dentro de cada grupo, cambiaba de un motor a otro.
        if (method_exists($this->model, 'applyReportOrder')) {
            $this->model->applyReportOrder();
        }
        // Se pide una fila más que el tope: así se sabe si hay de más sin
        // contar antes ni traer toda la tabla a memoria.
        $max = (int) ($this->model->reportLimit ?? 0);
        if ($max > 0) {
            $builder->limit($max + 1);
        }
        // Sin reiniciar: el alias de las tablas sigue haciendo falta para contar.
        $data = $builder->get(null, 0, false)->getResultArray();
        if ($max > 0 && count($data) > $max) {
            unset($data);
            $total = (int) $filtered->countAllResults(false);
            $this->model->discardBuilder();

            return $this->tooManyRowsHTML($total, $max);
        }
        $this->model->discardBuilder();
        if (method_exists($this->model, 'portableRow')) {
            $data = array_map(fn (array $row) => $this->model->portableRow($row), $data);
        }

        // 3. Procesar Datos y Agrupamiento
        $groupsConfig = [];

        if (!empty($this->groupings)) {
            // A. Enriquecer datos con las claves de grupo formateadas
            foreach ($data as &$row) {
                foreach ($this->groupings as $idx => $grp) {
                    $keyName      = "_grp_key_{$idx}";
                    $groupByField = $grp['field'];
                    $mode         = $grp['mode'];
                    $rawValue     = $row[$groupByField] ?? '';

                    if ($mode === 'date_month') {
                        // Convertir "2023-01-15" a "2023-01" o texto legible
                        $time = strtotime($rawValue);
                        // Formato ordenable y legible: "2023-01 (Enero)"
                        $row[$keyName] = $time ? date('Y-m', $time) . ' (' . $this->getMonthName(date('n', $time)) . ')' : lang('Ragnos.Ragnos_no_date');
                    } elseif ($mode === 'date_year') {
                        $time          = strtotime($rawValue);
                        $row[$keyName] = $time ? date('Y', $time) : lang('Ragnos.Ragnos_no_date');
                    } else {
                        // Modo raw/exacto
                        if (method_exists($this->model, 'textForTable')) {
                            // Usamos textForTable para obtener lo que se vería en pantalla (ej: "Administrador")
                            $formatted = $this->model->textForTable($row, $groupByField, false);
                            // Limpiamos tags HTML, queremos agrupar por el texto visible
                            $v             = strip_tags($formatted);
                            $row[$keyName] = ($v !== '' && $v !== null) ? $v : $rawValue;
                        } else {
                            $row[$keyName] = $rawValue;
                        }
                    }

                    // Registrar configuración para el reporte final si no existe
                    if (!isset($groupsConfig[$keyName])) {
                        $groupsConfig[$keyName] = ['label' => $grp['label'] ?? ucfirst($groupByField)];
                    }
                }
            }
            unset($row);

            // B. Ordenar por las claves de grupo en orden de jerarquía
            usort($data, function ($a, $b) {
                foreach ($this->groupings as $idx => $grp) {
                    $keyName = "_grp_key_{$idx}";
                    $valA    = $a[$keyName] ?? '';
                    $valB    = $b[$keyName] ?? '';
                    $cmp     = strcmp($valA, $valB);
                    if ($cmp !== 0) {
                        return $cmp;
                    }
                }
                return 0;
            });
        }

        // 4. Formateo de Valores (Moneda, Fechas comunes, Relaciones)
        // Usamos textForTable del modelo para delegar el formateo correcto

        // Creamos un array temporal para no afectar la iteración original si se modifican claves, 
        // aunque aquí solo modificamos valores in-place.
        foreach ($data as &$row) {
            foreach ($selectFields as $field) {
                // Delegar al modelo el formateo
                if (method_exists($this->model, 'textForTable')) {
                    $row[$field] = $this->model->textForTable($row, $field);
                }
            }
        }

        // 5. Instanciar RSimpleLevelReport
        $reportCheck = new RSimpleLevelReport();
        $reportCheck->setShowTotals(true);

        // Mapear campos a etiquetas legibles y detectar campos sumables con sus formatos
        $listFieldsLabels = [];
        $summables        = [];
        $fieldFormats     = [];
        $pk               = $this->model->primaryKey ?? null;
        $rawConfig        = method_exists($this->controller, 'getFieldsConfig') ? $this->controller->getFieldsConfig() : [];

        foreach ($selectFields as $f) {
            $listFieldsLabels[$f] = $this->getFieldLabel($f);

            // Determinar si el campo es numérico/sumable y su formato
            if ($f === $pk) {
                continue;
            }

            $config = $this->model->ofieldlist[$f] ?? ($rawConfig[$f] ?? null);
            if (!$config) {
                continue;
            }

            $rules = is_array($config) ? ($config['rules'] ?? '') :
                (method_exists($config, 'getRules') ? ($config->getRules() ?? '') : ($config->rules ?? ''));

            $type = is_array($config) ? ($config['type'] ?? 'text') :
                (method_exists($config, 'getType') ? $config->getType() : ($config->type ?? 'text'));

            // Ignorar campos únicos o no acumulables
            if (strpos($rules, 'is_unique') !== false || in_array($type, ['fileupload', 'imageupload', 'password', 'date', 'datetime', 'switch', 'boolean'])) {
                continue;
            }

            $isMoney   = (strpos($rules, 'money') !== false || $type === 'money');
            $isDecimal = (strpos($rules, 'decimal') !== false || $type === 'decimal');
            $isInteger = (strpos($rules, 'integer') !== false || $type === 'integer');
            $isNumeric = ($isMoney || $isDecimal || $isInteger || strpos($rules, 'numeric') !== false || $type === 'number');

            if ($isNumeric) {
                $summables[] = $f;
                if ($isMoney) {
                    $fieldFormats[$f] = 'money';
                } elseif ($isDecimal) {
                    $fieldFormats[$f] = 'decimal';
                } elseif ($isInteger || preg_match('/quantity|stock|cant(idad)?|qty|unidades|count/i', $f)) {
                    $fieldFormats[$f] = 'integer';
                } else {
                    // Verificar si hay decimales en los datos para campos con regla numeric genérica
                    $hasDecimals = false;
                    foreach ($data as $dRow) {
                        $v = $dRow[$f] ?? null;
                        if ($v !== null && $v !== '' && is_numeric($v) && (float) $v != (int) $v) {
                            $hasDecimals = true;
                            break;
                        }
                    }
                    $fieldFormats[$f] = $hasDecimals ? 'decimal' : 'integer';
                }
            }
        }

        $reportCheck->setSummableFields($summables);
        $reportCheck->setFieldFormats($fieldFormats);

        // Titulo del reporte concatenando filtros para contexto
        $reportTitle = lang('Ragnos.Ragnos_report_of') . ' ' . $this->controller->getTitle();
        $descFilter  = $this->buildFilterDescription();

        $reportCheck->quickSetup($reportTitle, $data, $listFieldsLabels, $groupsConfig, $descFilter);

        return $reportCheck->generate(); // Retornamos solo el HTML generado
    }

    /** Aviso que sustituye al reporte cuando los filtros dejan más filas que el tope. */
    private function tooManyRowsHTML(int $total, int $max): string
    {
        $message = lang('Ragnos.Ragnos_report_too_many', [number_format($total), number_format($max)]);

        return '<div class="alert alert-warning d-flex align-items-center mb-0" role="alert">'
            . '<i class="bi bi-funnel fs-4 me-3" aria-hidden="true"></i><div>' . htmlspecialchars($message) . '</div></div>';
    }

    /**
     * Agrega una condición "columna operador valor" al Query Builder.
     *
     * Con $escape === false (campos calculados con 'query') CodeIgniter no
     * escapa ni la expresión ni el VALOR, así que el valor que llega del
     * formulario se escapa aquí para evitar inyección SQL.
     */
    private function applyCondition($builder, string $method, string $colName, string $operator, $value, ?bool $escape): void
    {
        if ($escape === false) {
            $builder->$method("({$colName}) {$operator} " . $this->model->db->escape($value), null, false);
            return;
        }

        $builder->$method($colName . ' ' . $operator, $value, $escape);
    }

    /**
     * Condición "contiene" escrita a mano.
     *
     * Lleva la cláusula ESCAPE del driver para que "%" y "_" escritos por el
     * usuario se busquen literalmente. En PostgreSQL compara en minúsculas y
     * convierte a texto, como hace la búsqueda de la grilla.
     */
    private function partialMatchSql(string $colName, bool $isExpression, string $value): string
    {
        $db      = $this->model->db;
        $pattern = "'%" . $db->escapeLikeString($value) . "%'";
        $escape  = sprintf($db->likeEscapeStr, $db->likeEscapeChar);
        // protectIdentifiers() cita y agrega DBPrefix a la tabla, igual que el
        // like() del Query Builder que se usaba antes.
        $column  = $isExpression ? "({$colName})" : $db->protectIdentifiers($colName);

        // Sin distinguir mayúsculas ni acentos en los tres motores, igual que
        // la búsqueda de la grilla (ver PortableSql::foldExpression()).
        if ($this->model->foldsSearchInSql()) {
            if ($this->model->isSqlite()) {
                \Ragnos\Database\PortableSql::prepareSqlite($db);
            }

            return \Ragnos\Database\PortableSql::foldContains($column, $value, $db);
        }

        return "{$column} LIKE {$pattern}{$escape}";
    }

    private function boolFilterValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return (string) $value;
    }

    private function getFieldLabel(string $field): string
    {
        $config = $this->model->ofieldlist[$field] ?? null;
        if (!$config) {
            return ucfirst($field);
        }

        if (is_array($config)) {
            return $config['label'] ?? ucfirst($field);
        } elseif (is_object($config)) {
            if (method_exists($config, 'getLabel')) {
                return $config->getLabel();
            }
            return $config->label ?? ucfirst($field);
        }
        return ucfirst($field);
    }

    private function getMonthName($num)
    {
        return lang("Ragnos.Ragnos_month_$num");
    }

    private function buildFilterDescription(): string
    {
        $parts = [];
        foreach ($this->dateFilters as $field => $entries) {
            $label    = $this->getFieldLabel($field);
            $subParts = [];
            foreach ($entries as $f) {
                if (!empty($f['start']) && !empty($f['end']))
                    $subParts[] = "{$f['start']} " . lang('Ragnos.Ragnos_date_range_to') . " {$f['end']}";
                elseif (!empty($f['start']))
                    $subParts[] = lang('Ragnos.Ragnos_from_lowercase') . " {$f['start']}";
                elseif (!empty($f['end']))
                    $subParts[] = lang('Ragnos.Ragnos_to_lowercase') . " {$f['end']}";
            }
            if (!empty($subParts))
                $parts[] = "$label: (" . implode(' ' . lang('Ragnos.Ragnos_or_conjunction') . ' ', $subParts) . ")";
        }
        foreach ($this->numericFilters as $field => $entries) {
            $label    = $this->getFieldLabel($field);
            $subParts = [];
            foreach ($entries as $f) {
                if (isset($f['min']) && $f['min'] !== '' && isset($f['max']) && $f['max'] !== '')
                    $subParts[] = "{$f['min']} - {$f['max']}";
                elseif (isset($f['min']) && $f['min'] !== '')
                    $subParts[] = lang('Ragnos.Ragnos_min_lowercase') . ": {$f['min']}";
                elseif (isset($f['max']) && $f['max'] !== '')
                    $subParts[] = lang('Ragnos.Ragnos_max_lowercase') . ": {$f['max']}";
            }
            if (!empty($subParts))
                $parts[] = "$label: (" . implode(' ' . lang('Ragnos.Ragnos_or_conjunction') . ' ', $subParts) . ")";
        }
        foreach ($this->filters as $k => $entries) {
            $label    = $this->getFieldLabel($k);
            $subParts = [];

            foreach ($entries as $idx => $entry) {
                $v          = $entry['value'];
                $filterType = $entry['type'] ?? 'exact';
                $disp       = $v;

                // Verificar si es un filtro especial (Boolean o Select)
                if (isset($this->availableFilters[$k])) {
                    $fConfig = $this->availableFilters[$k];
                    $type    = $fConfig['type'] ?? 'text';

                    if ($type === 'boolean') {
                        $disp = ($v == 1 || $v === '1' || $v === true) ? lang('Ragnos.Ragnos_yes') : lang('Ragnos.Ragnos_no');
                    } elseif ($type === 'select' && !empty($fConfig['options'])) {
                        $disp = $fConfig['options'][$v] ?? $v;
                    } elseif (isset($fConfig['search_controller'])) {
                        // Usar el display_text almacenado si existe
                        if (!empty($entry['display_text'])) {
                            $disp = $entry['display_text'];
                        }
                    }
                }

                $indicator  = ($filterType === 'partial') ? ' [' . lang('Ragnos.Ragnos_partial_match') . ']' : ' [=]';
                $subParts[] = "{$disp}{$indicator}";
            }

            if (!empty($subParts))
                $parts[] = "$label: (" . implode(' ' . lang('Ragnos.Ragnos_or_conjunction') . ' ', $subParts) . ")";
        }
        return empty($parts) ? lang('Ragnos.Ragnos_all_records') : implode('  •  ', $parts);
    }
}
