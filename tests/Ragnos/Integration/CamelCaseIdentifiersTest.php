<?php

namespace Tests\Ragnos\Integration;

use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;
use Ragnos\Models\RDatasetModel;

class ClienteCamelModel extends RDatasetModel
{
    public $table = 'clientesCamel';
    public $primaryKey = 'customerNumber';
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
 * Tabla y columnas en camelCase (como classicmodels).
 *
 * PostgreSQL pasa a minúsculas los identificadores sin comillas, así que el
 * SQL que arma el núcleo debe citarlos. En SQLite/MySQL estas pruebas pasan
 * igual; su valor está en correr la suite con RAGNOS_TEST_DB=postgre.
 * Ver docs/plans/postgresql.md (tareas 1.3 y 1.9).
 */
class CamelCaseIdentifiersTest extends RagnosTestCase
{
    use RequestSimulator;

    private ClienteCamelModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();

        $q = fn (string $id) => $this->db->escapeIdentifiers($id);
        $pk = self::isPostgresRun()
            ? $q('customerNumber') . ' SERIAL PRIMARY KEY'
            : $q('customerNumber') . ' INTEGER PRIMARY KEY AUTOINCREMENT';
        $this->db->query('CREATE TABLE ' . $q('clientesCamel') . " ({$pk}, "
            . $q('customerName') . ' TEXT NOT NULL, '
            . $q('creditLimit') . ' ' . $this->columnType('REAL') . ' NULL)');

        $this->insertMultiple('clientesCamel', [
            ['customerName' => 'Atelier graphique', 'creditLimit' => 21000],
            ['customerName' => 'Signal Gift Stores', 'creditLimit' => 71800],
            ['customerName' => 'Australian Collectors', 'creditLimit' => 117300],
        ]);

        $this->model              = new ClienteCamelModel($this->db);
        $this->model->tablefields = ['customerName', 'creditLimit'];
    }

    protected function tearDown(): void
    {
        $this->dropTestTable($this->db->escapeIdentifiers('clientesCamel'));
        $this->resetRequest();
        parent::tearDown();
    }

    public function testBusquedaGlobal(): void
    {
        $this->setGet(['search' => ['value' => 'gift']]);
        $this->assertSame(1, $this->model->getCountForSearch());
    }

    public function testBusquedaSoloEnUnCampo(): void
    {
        $this->setGet(['search' => ['value' => 'Atelier'], 'sOnlyField' => 'customerName']);
        $this->assertSame(1, $this->model->getCountForSearch());
    }

    public function testFiltroEstructurado(): void
    {
        $filter = base64_encode(json_encode([
            ['field' => 'creditLimit', 'op' => '>', 'value' => 50000],
        ]));
        $this->setGet(['sFilter' => $filter]);
        $this->assertSame(2, $this->model->getCountForSearch());
    }

    public function testListadoOrdenadoPorColumnaCamelCase(): void
    {
        $this->setGet(['order' => [['column' => '1', 'dir' => 'desc']]]);
        $decoded = json_decode($this->model->getTableAjax(), true);

        $this->assertIsArray($decoded);
        $this->assertCount(3, $decoded['data']);
    }

    public function testLeerPorId(): void
    {
        $row = $this->model->find(2);
        $this->assertSame('Signal Gift Stores', $row['customerName'] ?? null);
    }
}
