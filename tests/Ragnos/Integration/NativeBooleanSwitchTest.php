<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Controllers\RDatasetController;
use Ragnos\Controllers\RDatasetReportGenerator;
use Ragnos\Models\Fields\RSwitchField;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

final class TareasBoolController extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();
        $this->setTitle('Tareas');
        $this->setTableName('tareas_bool');
        $this->setIdField('id');
        $this->setAutoIncrement(true);
        $this->addField('titulo', ['label' => 'Título', 'rules' => 'required']);
        $this->addField('hecha', ['label' => 'Hecha', 'type' => 'switch']);
        $this->setTableFields(['titulo', 'hecha']);
    }
}

/**
 * Campo switch sobre una columna BOOLEAN nativa.
 *
 * En PostgreSQL la columna llega a PHP como 't'/'f' y no acepta "= 1".
 * En SQLite BOOLEAN se guarda como 1/0, así que la prueba corre en ambos.
 * Ver docs/plans/postgresql.md, tarea 5.1.
 */
class NativeBooleanSwitchTest extends RagnosTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->createTestTable('tareas_bool', [
            'titulo' => ['type' => 'TEXT'],
            'hecha'  => ['type' => 'BOOLEAN', 'null' => true],
        ]);
        $this->insertMultiple('tareas_bool', [
            ['titulo' => 'Lista', 'hecha' => '1'],
            ['titulo' => 'Pendiente', 'hecha' => '0'],
            ['titulo' => 'Sin marcar', 'hecha' => null],
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropTestTable('tareas_bool');
        $this->resetRequest();
        parent::tearDown();
    }

    private function generator(): RDatasetReportGenerator
    {
        return new RDatasetReportGenerator(new TareasBoolController());
    }

    public function testFiltroSiDelReporte(): void
    {
        $gen = $this->generator();
        $gen->addFilter('hecha', '1');
        $html = $gen->generateHTML();

        $this->assertStringContainsString('Lista', $html);
        $this->assertStringNotContainsString('Pendiente', $html);
        $this->assertStringNotContainsString('Sin marcar', $html);
    }

    public function testFiltroNoDelReporteIncluyeNulos(): void
    {
        $gen = $this->generator();
        $gen->addFilter('hecha', '0');
        $html = $gen->generateHTML();

        $this->assertStringNotContainsString('Lista', $html);
        $this->assertStringContainsString('Pendiente', $html);
        $this->assertStringContainsString('Sin marcar', $html);
    }

    public function testLecturaDevuelveOnValueYOffValue(): void
    {
        $controller = new TareasBoolController();
        $controller->modelo->completeFieldList();
        $lista     = $this->getTableRecord('tareas_bool', ['titulo' => 'Lista']);
        $pendiente = $this->getTableRecord('tareas_bool', ['titulo' => 'Pendiente']);

        $this->assertSame('1', (string) $controller->modelo->find($lista['id'])['hecha']);
        $this->assertSame('0', (string) $controller->modelo->find($pendiente['id'])['hecha']);
    }

    public function testGrillaMuestraPalomita(): void
    {
        $controller = new TareasBoolController();
        $row = $this->getTableRecord('tareas_bool', ['titulo' => 'Lista']);

        $this->assertSame('✅', $controller->modelo->textForTable($row, 'hecha'));
    }

    public function testGuardarCambioEnBoolean(): void
    {
        $controller = new TareasBoolController();
        $controller->setEnableAudit(false);
        $controller->modelo->completeFieldList();
        $row = $this->getTableRecord('tareas_bool', ['titulo' => 'Pendiente']);

        $this->setPost([
            'id'                      => (string) $row['id'],
            'Ragnos_action'           => 'update',
            'titulo'                  => 'Pendiente',
            'Ragnos_value_ant_titulo' => 'Pendiente',
            'hecha'                   => '1',
            'Ragnos_value_ant_hecha'  => '0',
        ]);
        $controller->modelo->processFormInput();

        $this->assertSame([], $controller->modelo->errors ?? []);
        $row = $this->getTableRecord('tareas_bool', ['id' => $row['id']]);
        $this->assertTrue(in_array($row['hecha'], [1, '1', 't', true], true));
    }

    public function testNormalizeValue(): void
    {
        $f = new RSwitchField('hecha');
        $this->assertSame('1', $f->normalizeValue('t'));
        $this->assertSame('0', $f->normalizeValue('f'));
        $this->assertSame('1', $f->normalizeValue(true));
        $this->assertSame('0', $f->normalizeValue(false));
        $this->assertSame('1', $f->normalizeValue('1'));
        $this->assertNull($f->normalizeValue(null));

        $sn = new RSwitchField('activo');
        $sn->setOnValue('S');
        $sn->setOffValue('N');
        $this->assertSame('S', $sn->normalizeValue('S'));
        $this->assertSame('S', $sn->normalizeValue('t'));
    }
}
