<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Controllers\RDatasetController;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

final class PersonalJefeController extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();
        $this->setTitle('Personal');
        $this->setTableName('personal_jefe');
        $this->setIdField('id');
        $this->setAutoIncrement(true);
        $this->addField('nombre', ['label' => 'Nombre']);
        $this->addField('jefe', [
            'label'   => 'Reporta a',
            'type'    => 'dropdown',
            'options' => ['' => 'Nadie', '1' => "Ana O'Neil", '2' => 'Beto'],
        ]);
        $this->setTableFields(['nombre', 'jefe']);
    }
}

/**
 * Búsqueda de la grilla sobre un dropdown con opción vacía ("Nadie") en una
 * columna numérica. PostgreSQL rechazaba "jefe IN ('', ...)" con un error
 * 500 (lo encontró la prueba de la demo en CI, pantalla de Empleados).
 * Ver docs/plans/postgresql.md, tarea 5.2.
 */
class DropdownSearchPortabilityTest extends RagnosTestCase
{
    use RequestSimulator;

    private PersonalJefeController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->createTestTable('personal_jefe', [
            'nombre' => ['type' => 'TEXT'],
            'jefe'   => ['type' => 'INTEGER', 'null' => true],
        ]);
        $this->insertMultiple('personal_jefe', [
            ['nombre' => 'Ana', 'jefe' => null],
            ['nombre' => 'Carla', 'jefe' => 1],
            ['nombre' => 'Dario', 'jefe' => 2],
        ]);
        $this->controller = new PersonalJefeController();
    }

    protected function tearDown(): void
    {
        $this->dropTestTable('personal_jefe');
        $this->resetRequest();
        parent::tearDown();
    }

    private function countFor(string $text): int
    {
        $this->setGet(['search' => ['value' => $text]]);
        return $this->controller->modelo->getCountForSearch();
    }

    public function testBuscarOpcionVaciaEnColumnaNumerica(): void
    {
        // "nadie" solo coincide con la opción vacía: el registro con jefe NULL.
        $this->assertSame(1, $this->countFor('nadie'));
    }

    public function testBuscarTextoQueCoincideConVariasOpciones(): void
    {
        // "a": nombres Ana/Carla/Dario y opciones "Nadie" y "Ana O'Neil".
        $this->assertSame(3, $this->countFor('a'));
    }

    public function testBuscarOpcionConApostrofo(): void
    {
        $this->assertSame(1, $this->countFor("o'neil"));
    }
}
