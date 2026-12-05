<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Controllers\RDatasetController;
use Ragnos\Controllers\RDatasetReportGenerator;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

final class VentasCamelController extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();
        $this->setTitle('Ventas');
        $this->setTableName('ventasCamel');
        $this->setIdField('id');
        $this->setAutoIncrement(true);
        $this->addField('productName', ['label' => 'Producto']);
        $this->addField('productLine', ['label' => 'Línea']);
        $this->addField('buyPrice', ['label' => 'Precio', 'rules' => 'numeric']);
        $this->addField('quantity', ['label' => 'Cantidad', 'rules' => 'integer']);
        $this->setTableFields(['productName', 'productLine', 'buyPrice', 'quantity']);
    }
}

/**
 * Reporte avanzado sobre una tabla con columnas camelCase.
 *
 * Corre igual en SQLite y en PostgreSQL (RAGNOS_TEST_DB=postgre); ver
 * docs/plans/postgresql.md, tareas 1.4 y 1.9.
 */
class ReportPortabilityTest extends RagnosTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->createTestTable('ventasCamel', [
            'productName' => ['type' => 'TEXT', 'null' => true],
            'productLine' => ['type' => 'TEXT', 'null' => true],
            'buyPrice'    => ['type' => 'REAL', 'null' => true],
            'quantity'    => ['type' => 'INTEGER', 'null' => true],
        ]);

        $this->insertMultiple('ventasCamel', [
            ['productName' => 'Harley Davidson 1969', 'productLine' => 'Motorcycles', 'buyPrice' => 48.81, 'quantity' => 10],
            ['productName' => 'Ducati 900', 'productLine' => 'Motorcycles', 'buyPrice' => 68.99, 'quantity' => 5],
            ['productName' => 'Ford Falcon', 'productLine' => 'Classic Cars', 'buyPrice' => 95.34, 'quantity' => 7],
            ['productName' => '50% Off Special', 'productLine' => 'Classic Cars', 'buyPrice' => 10.00, 'quantity' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropTestTable($this->db->escapeIdentifiers('ventasCamel'));
        $this->resetRequest();
        parent::tearDown();
    }

    private function generator(): RDatasetReportGenerator
    {
        return new RDatasetReportGenerator(new VentasCamelController());
    }

    public function testReporteAgrupadoPorColumnaCamelCase(): void
    {
        $gen = $this->generator();
        $gen->setGrouping('productLine', 'raw', 'Línea');
        $html = $gen->generateHTML();

        $this->assertStringContainsString('Motorcycles', $html);
        $this->assertStringContainsString('Classic Cars', $html);
        $this->assertStringContainsString('Ducati 900', $html);
    }

    public function testFiltroParcialNoDistingueMayusculas(): void
    {
        // En MySQL la colación habitual no distingue mayúsculas; en
        // PostgreSQL LIKE sí, así que el reporte debe igualarlo.
        $gen = $this->generator();
        $gen->addFilter('productName', 'harley', true);
        $html = $gen->generateHTML();

        $this->assertStringContainsString('Harley Davidson 1969', $html);
        $this->assertStringNotContainsString('Ducati 900', $html);
    }

    public function testFiltroExactoYRangoNumerico(): void
    {
        $gen = $this->generator();
        $gen->addFilter('productLine', 'Motorcycles');
        $gen->addNumericRangeFilter('buyPrice', 60, 100);
        $html = $gen->generateHTML();

        $this->assertStringContainsString('Ducati 900', $html);
        $this->assertStringNotContainsString('Harley Davidson 1969', $html);
        $this->assertStringNotContainsString('Ford Falcon', $html);
    }

    public function testFiltroParcialTrataPorcentajeComoTexto(): void
    {
        $gen = $this->generator();
        $gen->addFilter('productName', '%', true);
        $html = $gen->generateHTML();

        // "%" se busca literalmente, como en la búsqueda de la grilla.
        $this->assertStringContainsString('50% Off Special', $html);
        $this->assertStringNotContainsString('Ford Falcon', $html);
        $this->assertStringNotContainsString('Ducati 900', $html);
    }

    public function testFiltroParcialNoDistingueAcentos(): void
    {
        $this->insertTestData('ventasCamel', ['productName' => 'Peugeot Ñandú', 'productLine' => 'Vintage', 'buyPrice' => 1, 'quantity' => 1]);
        $gen = $this->generator();
        $gen->addFilter('productName', 'nandu', true);
        $html = $gen->generateHTML();

        $this->assertStringContainsString('Peugeot Ñandú', $html);
        $this->assertStringNotContainsString('Ducati 900', $html);
    }

    public function testFilasEnElOrdenDeLaClaveDentroDeCadaGrupo(): void
    {
        // Sin ORDER BY, PostgreSQL devuelve al final las filas editadas.
        $this->db->table('ventasCamel')->where('productName', 'Harley Davidson 1969')->update(['quantity' => 11]);
        $gen = $this->generator();
        $gen->setGrouping('productLine', 'raw', 'Línea');
        $html = $gen->generateHTML();

        $this->assertLessThan(strpos($html, 'Ducati 900'), strpos($html, 'Harley Davidson 1969'));
    }
}
