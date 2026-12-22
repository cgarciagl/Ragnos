<?php

namespace Tests\Ragnos\Regression;

use Ragnos\Controllers\RProcessController;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\CrudTestSetup;

/**
 * Altas sin todos los campos (API) y columnas que llena un hook: lo que el
 * proyecto guiado del libro da por hecho en los capítulos 15 y 16.
 */
class InsertDefaultsTest extends RagnosTestCase
{
    use CrudTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initCrudTest('tareas_alta', [
            'titulo'     => ['type' => 'TEXT', 'null' => true],
            'estado'     => ['type' => 'VARCHAR(20)', 'null' => true],
            'prioridad'  => ['type' => 'VARCHAR(20)', 'null' => false, 'default' => "'media'"],
            'creado_por' => ['type' => 'INTEGER', 'null' => true],
        ], ['titulo', 'estado', 'prioridad']);

        $this->model->addFieldFromArray('estado', [
            'rules' => 'required',
        ])->setDefault('pendiente');
        $this->model->completeFieldList();
    }

    protected function tearDown(): void
    {
        $this->cleanupCrudTest();
        parent::tearDown();
    }

    private function row(): array
    {
        return $this->db->table('tareas_alta')->get()->getRowArray() ?? [];
    }

    public function testCampoNoEnviadoTomaSuValorPorDefecto(): void
    {
        $this->setPost(['titulo' => 'Llamar']);

        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $this->assertSame('pendiente', $this->row()['estado']);
    }

    public function testColumnaNoEnviadaTomaElDefaultDeLaBase(): void
    {
        $this->setPost(['titulo' => 'Llamar']);

        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $this->assertSame('media', $this->row()['prioridad']);
    }

    public function testValorVacioEnviadoNoSeCambiaPorElValorPorDefecto(): void
    {
        $this->setPost(['titulo' => 'Llamar', 'estado' => '']);

        $this->model->processFormInput();

        $this->assertNotSame([], $this->model->errors);
        $this->assertSame([], $this->row());
    }

    public function testActualizacionParcialNoAplicaValoresPorDefecto(): void
    {
        $this->db->table('tareas_alta')->insert(['titulo' => 'A', 'estado' => 'cerrada']);
        $id = (int) $this->db->insertID();
        $this->setPost(['id' => (string) $id, 'Ragnos_action' => 'update', 'titulo' => 'B']);

        $this->model->processFormInput();

        $this->assertSame('B', $this->row()['titulo']);
        $this->assertSame('cerrada', $this->row()['estado']);
    }

    public function testHookLlenaUnaColumnaNoDeclarada(): void
    {
        $this->controller->onBeforeInsert = static function (&$data) {
            $data['creado_por'] = 7;
            $data['no_existe']  = 'x';
        };
        $this->setPost(['titulo' => 'Llamar']);

        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $this->assertEquals(7, $this->row()['creado_por']);
    }

    public function testLaPeticionNoLlenaColumnasNoDeclaradas(): void
    {
        $this->setPost(['titulo' => 'Llamar', 'creado_por' => '99']);

        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $this->assertNull($this->row()['creado_por']);
    }

    /** La URL de arranque conserva las mayúsculas de la clase (Linux las distingue). */
    public function testUrlDelProcesoUsaElNombreExactoDeLaClase(): void
    {
        $process = (new \ReflectionClass(CierreDeMes::class))->newInstanceWithoutConstructor();

        $this->assertStringContainsString('CierreDeMes/start', $process->showProgress());
    }
}

class CierreDeMes extends RProcessController {}
