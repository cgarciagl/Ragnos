<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Controllers\RDatasetController;
use Ragnos\Controllers\RDatasetReportGenerator;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

final class SueldosReporte extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();
        $this->setTitle('Sueldos');
        $this->setTableName('sueldosReporte');
        $this->setIdField('id');
        $this->setAutoIncrement(true);
        $this->addField('nombre', ['label' => 'Nombre']);
        $this->addField('sueldo', ['label' => 'Sueldo', 'rules' => 'numeric', 'report' => false]);
        $this->addField('ingreso', ['label' => 'Ingreso', 'type' => 'date', 'report' => false]);
        $this->addField('oculto', ['label' => 'Oculto', 'type' => 'hidden']);
        $this->addField('visto', ['label' => 'Visto', 'type' => 'hidden', 'report' => true]);
        $this->setTableFields(['nombre', 'sueldo', 'oculto']);
    }
}

/** Opción 'report' de addField(): qué campos ofrece el reporte avanzado. */
final class ReportFieldOptionTest extends RagnosTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->createTestTable('sueldosReporte', array_fill_keys(['nombre', 'sueldo', 'ingreso', 'oculto', 'visto'], ['type' => 'TEXT', 'null' => true]));
        $this->insertMultiple('sueldosReporte', [
            ['nombre' => 'Ana', 'sueldo' => '98765', 'ingreso' => '2021-03-04', 'oculto' => 'o1', 'visto' => 'v1'],
            ['nombre' => 'Luis', 'sueldo' => '12345', 'ingreso' => '2022-05-06', 'oculto' => 'o2', 'visto' => 'v2'],
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropTestTable($this->db->escapeIdentifiers('sueldosReporte'));
        $this->resetRequest();
        parent::tearDown();
    }

    private function options(RDatasetReportGenerator $generator, string $property): array
    {
        return (new \ReflectionProperty($generator, $property))->getValue($generator);
    }

    public function testHiddenAndExcludedFieldsAreNotOffered(): void
    {
        $generator = new RDatasetReportGenerator(new SueldosReporte());
        $this->assertSame(['nombre', 'visto'], array_keys($this->options($generator, 'availableFilters')));
        $this->assertSame([], $this->options($generator, 'availableGroupings'));
    }

    public function testAForgedRequestCannotUseAnExcludedField(): void
    {
        $this->setPost([
            'filters_data' => ['sueldo' => [['min' => '50000', 'max' => '']], 'ingreso' => [['start' => '2022-01-01', 'end' => '']]],
            'grouping_1'   => 'raw::sueldo',
            'grouping_2'   => 'date_year::ingreso',
        ]);
        $generator = new RDatasetReportGenerator(new SueldosReporte());
        $generator->processRequest(service('request'));
        $html = $generator->generateHTML();

        $this->assertStringContainsString('Ana', $html);
        $this->assertStringContainsString('Luis', $html, 'El filtro ajeno no se aplica');
        $this->assertStringNotContainsString('98765', $html, 'Ni columna ni grupo');
        $this->assertStringNotContainsString('Sueldo<', $html);
        $this->assertStringNotContainsString('2022', strip_tags((string) preg_replace('/<div class="[^"]*text-end.*?<\/div>/s', '', $html)));
        $this->assertStringContainsString('o1', $html, 'Un oculto que está en setTableFields() sigue como columna');
    }
}
