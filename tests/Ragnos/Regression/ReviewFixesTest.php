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
        // El valor va escapado como literal (cada motor escapa a su modo).
        $this->assertStringContainsString('(UPPER(nombre)) = ' . $this->db->escape("x' OR '1'='1"), $sql);
    }

    private function insertRow(array $data): int
    {
        $this->db->table('productos_review')->insert($data);
        return (int) $this->db->insertID();
    }

    private function rows(): array
    {
        return $this->db->table('productos_review')->orderBy('id')->get()->getResultArray();
    }

    public function testPostConClavePrimariaDeRegistroExistenteActualiza(): void
    {
        $id = $this->insertRow(['nombre' => 'A', 'precio' => 10]);
        $this->model->completeFieldList();
        $this->setPost(['id' => (string) $id, 'precio' => '20']);

        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertEquals(20, $rows[0]['precio']);
    }

    public function testPostSinClavePrimariaInserta(): void
    {
        $this->insertRow(['nombre' => 'A']);
        $this->model->completeFieldList();
        $this->setPost(['nombre' => 'B']);

        $this->model->processFormInput();

        $this->assertCount(2, $this->rows());
    }

    public function testActualizacionParcialNoTocaCamposNoEnviados(): void
    {
        $id = $this->insertRow(['nombre' => 'A', 'estado' => 'X', 'precio' => 10]);
        $this->model->completeFieldList();
        $this->setPost(['id' => (string) $id, 'Ragnos_action' => 'update', 'precio' => '20']);

        $this->model->processFormInput();

        $row = $this->rows()[0];
        $this->assertSame('A', $row['nombre']);
        $this->assertSame('X', $row['estado']);
        $this->assertEquals(20, $row['precio']);
    }

    public function testFormularioWebPuedeVaciarUnCampo(): void
    {
        // El formulario envía Ragnos_value_ant_ aunque el control no mande valor
        // (p. ej. un multiselect sin selección): el campo se vacía.
        $id = $this->insertRow(['nombre' => 'A', 'estado' => 'X']);
        $this->model->completeFieldList();
        $this->setPost([
            'id' => (string) $id, 'Ragnos_action' => 'update',
            'nombre' => 'A', 'Ragnos_value_ant_nombre' => 'A',
            'Ragnos_value_ant_estado' => 'X',
        ]);

        $this->model->processFormInput();

        $this->assertNull($this->rows()[0]['estado']);
    }

    private function restrictToNombreA(): void
    {
        $controller = new class extends \Tests\Support\Controllers\TestRDataset {
            public function _filters()
            {
                $this->modelo->builder()->where('nombre', 'A');
            }
        };
        $controller->setModel($this->model);
        $this->controller = $controller;
    }

    public function testFiltersImpidenEditarRegistrosOcultos(): void
    {
        $this->insertRow(['nombre' => 'A']);
        $oculto = $this->insertRow(['nombre' => 'B', 'precio' => 1]);
        $this->restrictToNombreA();
        $this->model->completeFieldList();
        $this->setPost(['id' => (string) $oculto, 'Ragnos_action' => 'update', 'precio' => '99']);

        $this->model->processFormInput();

        $this->assertArrayHasKey('general_error', $this->model->errors);
        $this->assertEquals(1, $this->rows()[1]['precio']);
    }

    public function testFiltersImpidenBorrarRegistrosOcultos(): void
    {
        $visible = $this->insertRow(['nombre' => 'A']);
        $oculto  = $this->insertRow(['nombre' => 'B']);
        $this->restrictToNombreA();

        $this->assertTrue($this->controller->_isRecordVisible($visible));
        $this->assertFalse($this->controller->_isRecordVisible($oculto));
        $this->assertFalse($this->model->performDelete($oculto));
        $this->assertCount(2, $this->rows());
        $this->assertTrue($this->model->performDelete($visible));
        $this->assertCount(1, $this->rows());
    }

    public function testTextoCompletoParaAgruparSinTruncar(): void
    {
        $this->model->completeFieldList();
        $largo = str_repeat('Distribuidora del Norte ', 3) . 'Sucursal 1';

        $this->assertSame($largo, $this->model->textForTable(['nombre' => $largo], 'nombre', false));
        $this->assertNotSame($largo, $this->model->textForTable(['nombre' => $largo], 'nombre'));
    }

    public function testActualizacionParcialNoExigeCamposRequeridosAusentes(): void
    {
        $this->model->addFieldFromArray('nombre', ['rules' => 'required']);
        $id = $this->insertRow(['nombre' => 'A', 'precio' => 10]);
        $this->model->completeFieldList();
        $this->setPost(['id' => (string) $id, 'precio' => '30']);

        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $row = $this->rows()[0];
        $this->assertSame('A', $row['nombre']);
        $this->assertEquals(30, $row['precio']);
    }

    public function testFormularioWebSigueValidandoRequeridos(): void
    {
        $this->model->addFieldFromArray('nombre', ['rules' => 'required']);
        $id = $this->insertRow(['nombre' => 'A']);
        $this->model->completeFieldList();
        $this->setPost([
            'id' => (string) $id, 'Ragnos_action' => 'update',
            'nombre' => '', 'Ragnos_value_ant_nombre' => 'A',
        ]);

        $this->model->processFormInput();

        $this->assertArrayHasKey('nombre', $this->model->errors);
    }

    public function testGuardarSinCambiosNoEscribeAuditoriaVacia(): void
    {
        $this->createAuditLogTable();
        $this->model->setEnableAudit(true);
        $id = $this->insertRow(['nombre' => 'A', 'precio' => 10]);
        $this->model->completeFieldList();

        $this->setPost([
            'id' => (string) $id, 'Ragnos_action' => 'update',
            'nombre' => 'A', 'Ragnos_value_ant_nombre' => 'A',
        ]);
        $this->model->processFormInput();
        $this->assertCount(0, $this->getAuditLogs());

        $this->setPost([
            'id' => (string) $id, 'Ragnos_action' => 'update',
            'nombre' => 'B', 'Ragnos_value_ant_nombre' => 'A',
        ]);
        $this->model->processFormInput();
        $logs = $this->getAuditLogs();
        $this->assertCount(1, $logs);
        $this->assertSame('UPDATE', $logs[0]['action']);
    }

    public function testListadoDeLaApiNoTruncaTextosLargos(): void
    {
        $largo = str_repeat('Distribuidora del Norte ', 3) . 'Sucursal 1';
        $this->insertRow(['nombre' => $largo]);
        $this->model->completeFieldList();

        $result = $this->model->getTableForAPI();

        $this->assertSame($largo, $result['data'][0]['nombre']);
    }

    public function testRegistroParaElNavegadorSoloLlevaCamposDeclarados(): void
    {
        $controller = new class extends RDatasetController {
            public function __construct()
            {
                parent::__construct();
                $this->setTableName('productos_review');
                $this->setIdField('id');
                $this->addField('nombre', ['label' => 'Nombre']);
                $this->addField('clave', ['label' => 'Clave', 'type' => 'password']);
                $this->setTableFields(['nombre']);
            }

            public function exponer(array $row): array
            {
                $this->modelo->completeFieldList();
                return $this->recordForClient($row);
            }
        };

        $row = $controller->exponer([
            'id' => 7, 'nombre' => 'A', 'clave' => '$2y$10$hash', 'token' => 'secreto',
        ]);

        $this->assertSame(['id' => 7, 'nombre' => 'A'], $row);
    }

    public function testBorradoUsaLosValoresDeLaBaseYNoLosDelCliente(): void
    {
        $id = $this->insertRow(['nombre' => 'A']);
        $this->model->completeFieldList();
        $visto = null;
        $this->controller->onBeforeDelete = static function () use (&$visto) {
            $visto = [oldValue('id'), oldValue('nombre')];
        };
        $this->setPost([
            'id' => (string) $id,
            'Ragnos_value_ant_id' => '999', 'Ragnos_value_ant_nombre' => 'falso',
        ]);

        $this->model->performDelete();

        $this->assertEquals([$id, 'A'], $visto);
    }

    public function testPasswordNoViajaAlFormularioYVacioNoSeCambia(): void
    {
        $this->model->addFieldFromArray('estado', ['type' => 'password', 'rules' => 'required']);
        $id = $this->insertRow(['nombre' => 'A', 'estado' => '$2y$10$hash']);
        $this->model->completeFieldList();

        $campo = $this->model->ofieldlist['estado'];
        $campo->setValue('$2y$10$hash');
        $this->assertSame('', $campo->loadVars()['value']);

        $this->setPost([
            'id' => (string) $id, 'Ragnos_action' => 'update',
            'nombre' => 'B', 'Ragnos_value_ant_nombre' => 'A',
            'estado' => '', 'Ragnos_value_ant_estado' => '',
        ]);
        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $row = $this->rows()[0];
        $this->assertSame('B', $row['nombre']);
        $this->assertSame('$2y$10$hash', $row['estado']);
    }

    public function testImagenOpcionalNoEsObligatoriaSiNoSeEnvia(): void
    {
        $this->model->addFieldFromArray('alta', [
            'type' => 'imageupload', 'rules' => 'is_image[alta]',
        ]);
        $this->model->completeFieldList();
        $this->setPost(['nombre' => 'Sin imagen']);

        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $this->assertCount(1, $this->rows());
    }
}
