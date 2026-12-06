<?php

namespace Ragnos\Controllers;

/**
 * Tablero declarativo: indicadores, gráficas y tablas, cada uno con su SQL
 * (o un callable), en una cuadrícula responsiva con ECharts.
 *
 *   class Tablero extends RDashboardController
 *   {
 *       public function __construct()
 *       {
 *           parent::__construct();
 *           $this->checkLogin();
 *           $this->setTitle('Tablero de ventas');
 *           $this->addKpi('clientes', 'Clientes', 'SELECT COUNT(*) FROM customers', ['icon' => 'bi-people']);
 *           $this->addChart('lineas', 'Ventas por línea', 'bar', 'SELECT productLine AS label, SUM(...) AS value ...');
 *           $this->addTable('top', 'Mejores clientes', 'SELECT ... LIMIT 10');
 *       }
 *   }
 *
 * - SQL con identificadores entre acentos graves: pasa por portableSql().
 *   Para fechas, Ragnos\Database\PortableSql::year()/month()/yearMonth().
 * - Gráficas: la primera columna es la etiqueta; cada columna numérica
 *   siguiente es una serie (el nombre de la columna es el de la serie).
 * - Opciones comunes: 'width' (1-12), 'groups' (quién lo ve), 'cache'
 *   (segundos), 'subtitle'.
 * - En modo API (Accept: application/json) responde los datos en JSON.
 */
abstract class RDashboardController extends RController
{
    public const CHART_TYPES = ['bar', 'hbar', 'line', 'area', 'pie', 'doughnut', 'map'];
    public const FORMATS     = ['number', 'money', 'percent', 'text'];

    protected string $title = '';

    /** @var array<string, array<string, mixed>> */
    private array $widgets = [];

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Indicador: un número grande. La consulta devuelve un valor (primera
     * columna de la primera fila). Opciones: icon, color (primary, success,
     * warning, danger, info, secondary), format, decimals, width (3).
     */
    public function addKpi(string $id, string $label, string|callable $source, array $options = []): void
    {
        $format = $options['format'] ?? 'number';
        if (!in_array($format, self::FORMATS, true)) {
            throw new \InvalidArgumentException("Formato no válido para {$id}: {$format}");
        }
        $this->addWidget($id, 'kpi', $label, $source, $options + ['width' => 3, 'icon' => 'bi-graph-up', 'color' => 'primary', 'format' => $format]);
    }

    /**
     * Gráfica: bar, hbar, line, area, pie, doughnut o map (países con el
     * nombre en inglés, como world.js). Opciones: width (6), height (320),
     * format (de los valores), stacked (bar/area), nameMap (map: nombre en
     * world.js => nombre en tus datos, p. ej. ['United States' => 'USA']).
     */
    public function addChart(string $id, string $label, string $type, string|callable $source, array $options = []): void
    {
        if (!in_array($type, self::CHART_TYPES, true)) {
            throw new \InvalidArgumentException("Tipo de gráfica no válido para {$id}: {$type}. Usa: " . implode(', ', self::CHART_TYPES));
        }
        $this->addWidget($id, 'chart', $label, $source, $options + ['width' => 6, 'height' => 320, 'chart' => $type, 'format' => 'number']);
    }

    /**
     * Tabla: las columnas de la consulta. Opciones: width (12), formats
     * (['columna' => 'money', ...]).
     */
    public function addTable(string $id, string $label, string|callable $source, array $options = []): void
    {
        $this->addWidget($id, 'table', $label, $source, $options + ['width' => 12, 'formats' => []]);
    }

    private function addWidget(string $id, string $kind, string $label, string|callable $source, array $options): void
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $id) !== 1 || isset($this->widgets[$id])) {
            throw new \InvalidArgumentException("Identificador de widget no válido o repetido: {$id}");
        }
        $options['width'] = max(1, min(12, (int) $options['width']));
        $this->widgets[$id] = ['id' => $id, 'kind' => $kind, 'label' => $label, 'source' => $source, 'options' => $options];
    }

    /** ¿El usuario actual ve el widget? (opción 'groups') */
    protected function canSee(array $widget): bool
    {
        $groups = (array) ($widget['options']['groups'] ?? []);
        if ($groups === []) {
            return true;
        }
        $auth = service('Admin_aut');
        foreach ($groups as $group) {
            if ($auth->isUserInGroup((string) $group)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Datos de los widgets visibles, ya calculados.
     *
     * @return list<array<string, mixed>>
     */
    public function widgetData(): array
    {
        $result = [];
        foreach ($this->widgets as $widget) {
            if (!$this->canSee($widget)) {
                continue;
            }
            $ttl  = (int) ($widget['options']['cache'] ?? 0);
            $key  = 'ragnos_dash_' . md5(static::class . ':' . $widget['id']);
            $data = $ttl > 0 ? cache($key) : null;
            if ($data === null) {
                $data = $this->resolve($widget);
                if ($ttl > 0) {
                    cache()->save($key, $data, $ttl);
                }
            }
            $options = $widget['options'];
            unset($options['groups'], $options['cache']);
            $result[] = ['id' => $widget['id'], 'kind' => $widget['kind'], 'label' => $widget['label'], 'options' => $options, 'data' => $data];
        }

        return $result;
    }

    /** Ejecuta la fuente de un widget y da forma al resultado. */
    private function resolve(array $widget): mixed
    {
        $source = $widget['source'];
        $rows   = is_callable($source) && !is_string($source)
            ? $source()
            : db_connect()->query(portableSql((string) $source))->getResultArray();

        if ($widget['kind'] === 'kpi') {
            if (is_array($rows)) {
                $first = $rows[0] ?? null;
                $rows  = is_array($first) ? (array_values($first)[0] ?? null) : $first;
            }

            return is_numeric($rows) ? $rows + 0 : $rows;
        }

        $rows = array_values(array_map(static fn ($row) => (array) $row, (array) $rows));
        if ($widget['kind'] === 'table') {
            return ['columns' => array_keys($rows[0] ?? []), 'rows' => array_map('array_values', $rows)];
        }

        // Gráfica: etiqueta + una serie por columna numérica.
        $columns = array_keys($rows[0] ?? []);
        $labels  = array_map(static fn ($row) => (string) (array_values($row)[0] ?? ''), $rows);
        $series  = [];
        foreach (array_slice($columns, 1) as $column) {
            $series[] = ['name' => (string) $column, 'data' => array_map(static fn ($row) => is_numeric($row[$column] ?? null) ? $row[$column] + 0 : null, $rows)];
        }

        return ['labels' => $labels, 'series' => $series];
    }

    public function index()
    {
        $widgets = $this->widgetData();
        if (isApiCall()) {
            return $this->response->setJSON(['title' => $this->title, 'widgets' => $widgets]);
        }

        helper('Ragnos\Helpers\ragnos_helper');

        return view('Ragnos\Views\rdashboard/dashboard', ['title' => $this->title, 'widgets' => $widgets]);
    }
}
