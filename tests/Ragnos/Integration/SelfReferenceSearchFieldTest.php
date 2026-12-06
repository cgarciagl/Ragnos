<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    /** Usuarios: catálogo al que apuntan dos búsquedas de la misma tabla. */
    final class UsuariosRef extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Usuarios');
            $this->setTableName('usuariosRef');
            $this->setIdField('id');
            $this->addField('usuario', ['label' => 'Usuario']);
            $this->setTableFields(['usuario']);
        }
    }

    /** employees.reportsTo → employees, como en classicmodels. */
    final class EmpleadosRef extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Empleados');
            $this->setTableName('empleadosRef');
            $this->setIdField('id');
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->addSearch('jefe', 'RagnosTestFixtures\EmpleadosRef');
            $this->addSearch('creadoPor', 'RagnosTestFixtures\UsuariosRef');
            $this->addSearch('revisadoPor', 'RagnosTestFixtures\UsuariosRef');
            $this->setTableFields(['nombre', 'jefe', 'creadoPor', 'revisadoPor']);
        }
    }
}

namespace Tests\Ragnos\Integration {

    use App\Controllers\RagnosTestFixtures\EmpleadosRef;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Búsqueda a la propia tabla y dos búsquedas a la misma tabla: antes la
     * grilla fallaba con "Not unique table/alias" (dataset de employees
     * generado por PyroStudio o por ragnos:make).
     */
    class SelfReferenceSearchFieldTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();

            $this->createTestTable('usuariosRef', ['usuario' => ['type' => 'TEXT']]);
            $this->createTestTable('empleadosRef', [
                'nombre'      => ['type' => 'TEXT'],
                'jefe'        => ['type' => 'INTEGER', 'null' => true],
                'creadoPor'   => ['type' => 'INTEGER', 'null' => true],
                'revisadoPor' => ['type' => 'INTEGER', 'null' => true],
            ]);
            $this->insertMultiple('usuariosRef', [['usuario' => 'Ana'], ['usuario' => 'Beto']]);
            $this->insertMultiple('empleadosRef', [
                ['nombre' => 'Murphy', 'jefe' => null, 'creadoPor' => 1, 'revisadoPor' => 2],
                ['nombre' => 'Patterson', 'jefe' => 1, 'creadoPor' => 2, 'revisadoPor' => null],
            ]);
        }

        protected function tearDown(): void
        {
            $this->dropTestTable($this->db->escapeIdentifiers('empleadosRef'));
            $this->dropTestTable($this->db->escapeIdentifiers('usuariosRef'));
            $this->resetRequest();
            parent::tearDown();
        }

        public function testListadoMuestraLosTextosDeLasRelaciones(): void
        {
            $this->setGet(['order' => [['column' => '0', 'dir' => 'asc']]]);
            $decoded = json_decode((new EmpleadosRef())->modelo->getTableAjax(), true);

            $this->assertIsArray($decoded);
            $this->assertCount(2, $decoded['data']);
            $patterson = json_encode($decoded['data'][1]);
            $this->assertStringContainsString('Patterson', $patterson);
            $this->assertStringContainsString('Murphy', $patterson, 'jefe → empleadosRef');
            $this->assertStringContainsString('Beto', $patterson, 'creadoPor → usuariosRef');
            $murphy = json_encode($decoded['data'][0]);
            $this->assertStringContainsString('Ana', $murphy);
            $this->assertStringContainsString('Beto', $murphy, 'revisadoPor → usuariosRef (segunda búsqueda a la misma tabla)');
        }

        public function testBuscaPorElTextoDeLaPropiaTabla(): void
        {
            $this->setGet(['search' => ['value' => 'murphy']]);
            // Murphy por su nombre y Patterson porque su jefe es Murphy.
            $this->assertSame(2, (new EmpleadosRef())->modelo->getCountForSearch());
        }
    }
}
