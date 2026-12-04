<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    /** Catálogo referenciado por addSearch() (importModelFromController busca en App\Controllers). */
    final class OficinasCamel extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Oficinas');
            $this->setTableName('oficinasCamel');
            $this->setIdField('officeCode');
            $this->addField('cityName', ['label' => 'Ciudad']);
            $this->setTableFields(['cityName']);
        }
    }

    final class EmpleadosCamel extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Empleados');
            $this->setTableName('empleadosCamel');
            $this->setIdField('employeeNumber');
            $this->setAutoIncrement(true);
            $this->addField('lastName', ['label' => 'Apellido']);
            $this->addSearch('officeCode', 'RagnosTestFixtures\OficinasCamel');
            $this->setTableFields(['lastName', 'officeCode']);
        }
    }
}

namespace Tests\Ragnos\Integration {

    use App\Controllers\RagnosTestFixtures\EmpleadosCamel;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Campo de búsqueda (addSearch) entre tablas camelCase, como
     * employees -> offices en classicmodels. Corre en SQLite y en PostgreSQL
     * (RAGNOS_TEST_DB=postgre). Ver docs/plans/postgresql.md, tarea 1.9.
     */
    class CamelCaseSearchFieldTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();

            $q = fn (string $id) => $this->db->escapeIdentifiers($id);
            $this->db->query('CREATE TABLE ' . $q('oficinasCamel') . ' (' . $q('officeCode') . ' VARCHAR(10) PRIMARY KEY, ' . $q('cityName') . ' TEXT)');
            $this->createTestTable('empleadosCamel', [
                'lastName'   => ['type' => 'TEXT'],
                'officeCode' => ['type' => 'VARCHAR(10)', 'null' => true],
            ]);
            // createTestTable crea la PK "id"; el controlador usa employeeNumber.
            $this->db->query('ALTER TABLE ' . $q('empleadosCamel') . ' RENAME COLUMN id TO ' . $q('employeeNumber'));

            $this->insertMultiple('oficinasCamel', [
                ['officeCode' => '1', 'cityName' => 'San Francisco'],
                ['officeCode' => '4', 'cityName' => 'Paris'],
            ]);
            $this->insertMultiple('empleadosCamel', [
                ['lastName' => 'Murphy', 'officeCode' => '1'],
                ['lastName' => 'Bondur', 'officeCode' => '4'],
                ['lastName' => 'Hernandez', 'officeCode' => '4'],
            ]);
        }

        protected function tearDown(): void
        {
            $this->dropTestTable($this->db->escapeIdentifiers('empleadosCamel'));
            $this->dropTestTable($this->db->escapeIdentifiers('oficinasCamel'));
            $this->resetRequest();
            parent::tearDown();
        }

        public function testBusquedaPorElCampoRelacionado(): void
        {
            $this->setGet(['search' => ['value' => 'paris']]);
            $this->assertSame(2, (new EmpleadosCamel())->modelo->getCountForSearch());
        }

        public function testListadoMuestraElTextoDeLaRelacion(): void
        {
            $this->setGet(['order' => [['column' => '0', 'dir' => 'asc']]]);
            $decoded = json_decode((new EmpleadosCamel())->modelo->getTableAjax(), true);

            $this->assertIsArray($decoded);
            $this->assertCount(3, $decoded['data']);
            $this->assertStringContainsString('San Francisco', json_encode($decoded['data']));
        }
    }
}
