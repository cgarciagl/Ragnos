<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Controllers\RDatasetController;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

final class TiposPortablesController extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();
        $this->setTitle('Tipos');
        $this->setTableName('tipos_portables');
        $this->setIdField('id');
        $this->setAutoIncrement(true);
        $this->addField('nombre', ['label' => 'Nombre', 'rules' => 'required']);
        $this->addField('cantidad', ['label' => 'Cantidad', 'rules' => 'permit_empty|integer']);
        $this->addField('precio', ['label' => 'Precio', 'type' => 'money', 'rules' => 'permit_empty']);
        $this->addField('fecha', ['label' => 'Fecha', 'type' => 'date', 'rules' => 'permit_empty']);
        $this->addField('activo', ['label' => 'Activo', 'type' => 'switch']);
        $this->setTableFields(['nombre', 'cantidad', 'precio', 'fecha', 'activo']);
    }
}

/**
 * Valores vacíos en columnas numéricas y de fecha.
 *
 * MySQL sin modo estricto convierte '' a 0 o a fecha cero; PostgreSQL
 * rechaza '' en esas columnas y SQLite lo guarda como texto. Ver
 * docs/plans/postgresql.md (tarea 1.6) y docs/plans/sqlite.md (tarea 1.2).
 */
class PortableTypesTest extends RagnosTestCase
{
    use RequestSimulator;

    private RDatasetController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->createTestTable('tipos_portables', [
            'nombre'   => ['type' => 'TEXT'],
            'cantidad' => ['type' => 'INTEGER', 'null' => true],
            'precio'   => ['type' => 'NUMERIC(12,2)', 'null' => true],
            'fecha'    => ['type' => 'DATE', 'null' => true],
            'activo'   => ['type' => 'INTEGER', 'null' => true],
        ]);
        $this->controller = new TiposPortablesController();
        $this->controller->setEnableAudit(false);
    }

    protected function tearDown(): void
    {
        $this->dropTestTable('tipos_portables');
        $this->resetRequest();
        parent::tearDown();
    }

    public function testAltaConNumerosYFechaVacios(): void
    {
        $this->setPost(['nombre' => 'Vacío', 'cantidad' => '', 'precio' => '', 'fecha' => '', 'activo' => '0']);
        $this->controller->modelo->processFormInput();

        $this->assertSame([], $this->controller->modelo->errors ?? []);
        $row = $this->getTableRecord('tipos_portables', ['nombre' => 'Vacío']);
        $this->assertNotNull($row);
        $this->assertEmpty($row['cantidad']);
        $this->assertEmpty($row['fecha']);

        // PostgreSQL rechaza '' y SQLite lo guardaría como texto: ahí va NULL.
        if (in_array(db_connect('tests')->getPlatform(), ['Postgre', 'SQLite3'], true)) {
            $this->assertNull($row['cantidad']);
            $this->assertNull($row['precio']);
            $this->assertNull($row['fecha']);
        }
    }

    public function testAltaConValores(): void
    {
        $this->setPost(['nombre' => 'Lleno', 'cantidad' => '3', 'precio' => '12.50', 'fecha' => '2026-12-04', 'activo' => '1']);
        $this->controller->modelo->processFormInput();

        $row = $this->getTableRecord('tipos_portables', ['nombre' => 'Lleno']);
        // insertedId sale de la secuencia (SERIAL) en PostgreSQL; la API lo devuelve.
        $this->assertEquals($row['id'], $this->controller->modelo->insertedId);
        $this->assertSame(3, (int) $row['cantidad']);
        $this->assertSame('2026-12-04', substr((string) $row['fecha'], 0, 10));
        $this->assertSame(1, (int) $row['activo']);
    }

    public function testListadoYBusquedaConCamposNumericosYFecha(): void
    {
        $this->insertTestData('tipos_portables', ['nombre' => 'Uno', 'cantidad' => 7, 'precio' => 1.5, 'fecha' => '2026-01-31', 'activo' => 1]);
        $this->setGet(['search' => ['value' => '2026-01']]);

        $this->assertSame(1, $this->controller->modelo->getCountForSearch());
    }
}
