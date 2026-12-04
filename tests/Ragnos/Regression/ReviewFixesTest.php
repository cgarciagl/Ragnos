<?php

namespace Tests\Ragnos\Regression;

use Ragnos\Controllers\RDatasetController;
use Ragnos\Controllers\RDatasetReportGenerator;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\CrudTestSetup;

/**
 * Pruebas de regresión de la revisión general (diciembre 2026).
 */
class ReviewFixesTest extends RagnosTestCase
{
    use CrudTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initCrudTest('productos_review', [
            'nombre' => ['type' => 'TEXT', 'null' => true],
            'estado' => ['type' => 'TEXT', 'null' => true],
            'alta'   => ['type' => 'TEXT', 'null' => true],
            'precio' => ['type' => 'REAL', 'null' => true],
        ], ['nombre', 'estado', 'alta', 'precio']);
    }

    protected function tearDown(): void
    {
        $this->cleanupCrudTest();
        parent::tearDown();
    }

    public function testSetEnableAuditNoFallaYCambiaElEstado(): void
    {
        $controller = new class extends RDatasetController {};

        $controller->setEnableAudit(false);
        $this->assertFalse($controller->modelo->isAuditEnabled());

        $controller->setEnableAudit(true);
        $this->assertTrue($controller->modelo->isAuditEnabled());
    }

    public function testBusquedaSinCoincidenciasEnDropdownGeneraSqlValido(): void
    {
        $this->model->addFieldFromArray('estado', [
            'type'    => 'dropdown',
            'options' => ['A' => 'Activo', 'I' => 'Inactivo'],
        ]);
        $this->model->tablefields = ['estado'];
        $this->model->completeFieldList();

        $method = new \ReflectionMethod($this->model, 'setWhereForSearchInMultipleFields');
        $method->invoke($this->model, 'texto que no es opcion', 'estado');

        $sql = $this->model->builder()->getCompiledSelect();
        $this->assertStringContainsString('(1 = 0)', $sql);
        $this->assertStringNotContainsString('()', $sql);
    }

    public function testFechaVaciaSeMuestraVaciaEnLaGrilla(): void
    {
        $this->model->addFieldFromArray('alta', ['type' => 'date']);
        $this->model->completeFieldList();

        $this->assertSame('', $this->model->textForTable(['alta' => null], 'alta'));
        $this->assertSame('', $this->model->textForTable(['alta' => ''], 'alta'));
        $this->assertSame('15/03/2024', $this->model->textForTable(['alta' => '2024-03-15'], 'alta'));
    }

    public function testCampoMoneyVacioNoRompeLaGrilla(): void
    {
        $this->model->addFieldFromArray('precio', ['type' => 'money']);
        $this->model->completeFieldList();

        $this->assertSame('', $this->model->textForTable(['precio' => null], 'precio'));
        $this->assertNotSame('', $this->model->textForTable(['precio' => '12.5'], 'precio'));
    }

    public function testFiltroDeReporteSobreCampoCalculadoEscapaElValor(): void
    {
        $generator = (new \ReflectionClass(RDatasetReportGenerator::class))->newInstanceWithoutConstructor();
        $model     = new \ReflectionProperty($generator, 'model');
        $model->setValue($generator, $this->model);

        $builder = $this->model->builder();
        $method  = new \ReflectionMethod($generator, 'applyCondition');
        $method->invoke($generator, $builder, 'where', 'UPPER(nombre)', '=', "x' OR '1'='1", false);

        $sql = $builder->getCompiledSelect();
        $this->assertStringContainsString("(UPPER(nombre)) = 'x'' OR ''1''=''1'", $sql);
    }
}
