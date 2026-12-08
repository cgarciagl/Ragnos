<?php

namespace Tests\Ragnos\Grid;

use App\Database\Migrations\AddSavedFiltersTable;
use Config\Database;
use Ragnos\Grid\SavedFilters;
use Ragnos\Models\RDatasetModel;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

require_once APPPATH . 'Database/Migrations/2026-12-06-100000_AddSavedFiltersTable.php';

class ArticuloFiltroModel extends RDatasetModel
{
    public $table = 'articulos_filtro';
    public $primaryKey = 'id';
    protected $returnType = 'array';

    public function __construct($db = null)
    {
        parent::__construct();
        if ($db !== null) {
            $this->db = $db;
        }
    }
}

/**
 * Botón Filtros de la grilla: condiciones (sConditions) en los tres motores y
 * filtros guardados por usuario (gen_filtros).
 */
final class GridConditionsTest extends RagnosTestCase
{
    use RequestSimulator;

    private ArticuloFiltroModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->db->query('DROP TABLE IF EXISTS gen_filtros');
        SavedFilters::reset();

        $this->createTestTable('articulos_filtro', [
            'nombre'    => ['type' => 'TEXT', 'null' => true], // en Oracle '' es NULL
            'categoria' => ['type' => 'TEXT'],
            'precio'    => ['type' => 'REAL'],
            'alta'      => ['type' => 'DATE', 'null' => true],
        ]);
        $this->insertMultiple('articulos_filtro', [
            ['nombre' => 'Widget Álamo', 'categoria' => 'T', 'precio' => 50, 'alta' => '2024-01-10'],
            ['nombre' => 'Widget Beta', 'categoria' => 'T', 'precio' => 150, 'alta' => '2024-06-01'],
            ['nombre' => 'Gadget', 'categoria' => 'G', 'precio' => 350, 'alta' => '2025-02-01'],
            ['nombre' => '', 'categoria' => 'G', 'precio' => 75, 'alta' => null],
        ]);

        $this->model = new ArticuloFiltroModel($this->db);
        $this->model->addFieldFromArray('nombre', ['label' => 'Nombre']);
        $this->model->addFieldFromArray('categoria', ['label' => 'Categoría', 'type' => 'dropdown', 'options' => ['T' => 'Herramientas', 'G' => 'Gadgets']]);
        $this->model->addFieldFromArray('precio', ['label' => 'Precio', 'rules' => 'numeric']);
        $this->model->addFieldFromArray('alta', ['label' => 'Alta', 'type' => 'date']);
        $this->model->addFieldFromArray('doble', ['label' => 'Doble', 'query' => 'precio * 2', 'rules' => 'readonly|numeric']);
        $this->model->tablefields = ['nombre', 'categoria', 'precio', 'alta', 'doble'];
    }

    protected function tearDown(): void
    {
        $this->dropTestTable('articulos_filtro');
        $this->db->query('DROP TABLE IF EXISTS gen_filtros');
        SavedFilters::reset();
        $this->resetRequest();
        parent::tearDown();
    }

    private function rows(array $conditions): int
    {
        $this->resetRequest();
        $this->setGet(['sConditions' => json_encode($conditions)]);

        return $this->model->getCountForSearch();
    }

    public function testEachOperatorFiltersTheGrid(): void
    {
        $this->assertSame(2, $this->rows([['field' => 'nombre', 'op' => 'contains', 'value' => 'widget']]));
        $this->assertSame(1, $this->rows([['field' => 'nombre', 'op' => 'contains', 'value' => 'alamo']]), 'Sin acentos ni mayúsculas');
        $this->assertSame(2, $this->rows([['field' => 'categoria', 'op' => '=', 'value' => 'G']]), 'Una lista compara su clave');
        $this->assertSame(2, $this->rows([['field' => 'categoria', 'op' => 'contains', 'value' => 'herram']]), 'contiene busca en la etiqueta');
        $this->assertSame(2, $this->rows([['field' => 'precio', 'op' => '>=', 'value' => '100']]));
        $this->assertSame(1, $this->rows([['field' => 'precio', 'op' => '>', 'value' => '100'], ['field' => 'categoria', 'op' => '=', 'value' => 'T']]), 'Todas deben cumplirse');
        $this->assertSame(2, $this->rows([['field' => 'alta', 'op' => '>=', 'value' => '2024-06-01']]));
        $this->assertSame(1, $this->rows([['field' => 'alta', 'op' => 'empty', 'value' => '']]));
        $this->assertSame(3, $this->rows([['field' => 'nombre', 'op' => 'notempty', 'value' => '']]));
        $this->assertSame(1, $this->rows([['field' => 'doble', 'op' => '>', 'value' => '400']]), 'Un campo calculado compara su expresión');
    }

    public function testBadConditionsAreRejectedBeforeReachingTheDatabase(): void
    {
        foreach ([
            [['field' => 'precio', 'op' => '>', 'value' => 'mucho']],
            [['field' => 'alta', 'op' => '<', 'value' => 'ayer']],
            [['field' => 'id; DROP TABLE x', 'op' => '=', 'value' => '1']],
            [['field' => 'precio', 'op' => 'LIKE 1 OR 1=1 --', 'value' => '1']],
            array_fill(0, 11, ['field' => 'precio', 'op' => '=', 'value' => '1']),
        ] as $bad) {
            try {
                $this->rows($bad);
                $this->fail('Debía rechazar ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSavedFiltersArePersonalAndReplaceByName(): void
    {
        (new AddSavedFiltersTable(Database::forge($this->db)))->up();
        (new AddSavedFiltersTable(Database::forge($this->db)))->up(); // idempotente
        $store = new SavedFilters($this->db);
        $this->assertTrue($store->isAvailable());

        $state = SavedFilters::normalizeState([
            'search' => 'widget', 'field' => 'nombre', 'order' => [[2, 'DESC'], [99, 'asc']],
            'conditions' => [['field' => 'precio', 'op' => '>', 'value' => 100]], 'extra' => 'x',
        ], $this->model->tablefields);
        $this->assertSame(['search' => 'widget', 'field' => 'nombre', 'order' => [[2, 'desc']], 'conditions' => [['field' => 'precio', 'op' => '>', 'value' => '100']]], $state);

        $id = $store->save(1, 'Tienda\Productos', 'Caros', $state);
        $store->save(1, 'Tienda\Productos', 'Caros', ['search' => 'otra'] + $state);
        $store->save(2, 'Tienda\Productos', 'De Ana', $state);
        $mine = $store->list(1, 'Tienda\Productos');
        $this->assertCount(1, $mine, 'Mismo nombre: se reemplaza');
        $this->assertSame([$id, 'Caros', 'otra'], [$mine[0]['id'], $mine[0]['name'], $mine[0]['state']['search']]);
        $this->assertSame([], $store->list(1, 'Tienda\Clientes'), 'Cada dataset tiene los suyos');

        $theirs = $store->list(2, 'Tienda\Productos')[0]['id'];
        $this->assertFalse($store->delete(1, 'Tienda\Productos', $theirs), 'No se borra el filtro de otro usuario');
        $this->assertTrue($store->delete(1, 'Tienda\Productos', $id));
        $this->assertSame([], $store->list(1, 'Tienda\Productos'));

        $this->expectException(\InvalidArgumentException::class);
        $store->save(1, 'Tienda\Productos', '   ', $state);
    }

    public function testTheNumberOfSavedFiltersIsLimited(): void
    {
        (new AddSavedFiltersTable(Database::forge($this->db)))->up();
        $store = new SavedFilters($this->db);
        for ($i = 0; $i < SavedFilters::MAX_PER_DATASET; $i++) {
            $store->save(1, 'X', 'F' . $i, ['search' => (string) $i]);
        }
        $this->expectException(\InvalidArgumentException::class);
        $store->save(1, 'X', 'Uno más', ['search' => 'x']);
    }
}
