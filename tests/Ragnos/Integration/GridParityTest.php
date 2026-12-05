<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    final class JefesParidad extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Jefes');
            $this->setTableName('jefes_paridad');
            $this->setIdField('id');
            $this->addField('completo', ['label' => 'Nombre', 'query' => "CONCAT(japellido, ', ', jnombre)"]);
            $this->setTableFields(['completo']);
        }
    }

    final class PersonasParidad extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Personas');
            $this->setTableName('personas_paridad');
            $this->setIdField('id');
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->addField('ciudad', ['label' => 'Ciudad']);
            $this->addField('saldo', ['label' => 'Saldo']);
            $this->addSearch('jefe', 'RagnosTestFixtures\JefesParidad');
            $this->setTableFields(['nombre', 'ciudad', 'saldo', 'jefe']);
        }
    }
}

namespace Tests\Ragnos\Integration {

    use App\Controllers\RagnosTestFixtures\PersonasParidad;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * La grilla da el mismo resultado en MySQL, PostgreSQL y SQLite: dónde
     * van los NULL, orden sin distinguir mayúsculas, desempate estable,
     * búsqueda sin acentos, relación vacía y números como texto.
     */
    class GridParityTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->createTestTable('jefes_paridad', [
                'jnombre'   => ['type' => 'VARCHAR(50)'],
                'japellido' => ['type' => 'VARCHAR(50)'],
            ]);
            $this->createTestTable('personas_paridad', [
                'nombre' => ['type' => 'VARCHAR(50)'],
                'ciudad' => ['type' => 'VARCHAR(50)', 'null' => true],
                'saldo'  => ['type' => 'DECIMAL(10,2)', 'null' => true],
                'jefe'   => ['type' => 'INTEGER', 'null' => true],
            ]);
            $this->insertTestData('jefes_paridad', ['jnombre' => 'Diane', 'japellido' => 'Murphy']);
            $this->insertMultiple('personas_paridad', [
                ['nombre' => 'zeta', 'ciudad' => 'Querétaro', 'saldo' => 10, 'jefe' => 1],
                ['nombre' => 'Alfa', 'ciudad' => null, 'saldo' => 2.5, 'jefe' => null],
                ['nombre' => 'beta', 'ciudad' => 'Monterrey', 'saldo' => null, 'jefe' => 1],
                ['nombre' => 'Núñez', 'ciudad' => 'Monterrey', 'saldo' => 7, 'jefe' => null],
            ]);
        }

        protected function tearDown(): void
        {
            $this->dropTestTable('personas_paridad');
            $this->dropTestTable('jefes_paridad');
            $this->resetRequest();
            parent::tearDown();
        }

        private function grid(array $get): array
        {
            $this->setGet($get + ['length' => 10]);
            return json_decode((new PersonasParidad())->modelo->getTableAjax(), true)['data'];
        }

        private function column(array $rows, int $i): array
        {
            return array_map(static fn ($r) => $r[$i], $rows);
        }

        public function testNullVaPrimeroAlSubirYAlFinalAlBajar(): void
        {
            $asc  = $this->grid(['order' => [['name' => 'ciudad', 'dir' => 'asc']]]);
            $desc = $this->grid(['order' => [['name' => 'ciudad', 'dir' => 'desc']]]);

            $this->assertSame('', $asc[0][1]);
            $this->assertSame('', end($desc)[1]);
        }

        public function testEmpateSeDesempataPorLaClave(): void
        {
            // Dos personas en Monterrey: siempre en el orden de su id.
            $rows = $this->grid(['order' => [['name' => 'ciudad', 'dir' => 'asc']]]);
            $this->assertSame(['', 'Monterrey', 'Monterrey', 'Querétaro'], $this->column($rows, 1));
            $this->assertSame(['2', '3', '4', '1'], $this->column($rows, 4));
        }

        public function testTextoSeOrdenaSinDistinguirMayusculas(): void
        {
            $rows = $this->grid(['order' => [['name' => 'nombre', 'dir' => 'asc']]]);
            $this->assertSame(['Alfa', 'beta', 'Núñez', 'zeta'], $this->column($rows, 0));
        }

        public function testBusquedaSinAcentosNiMayusculas(): void
        {
            $this->assertCount(1, $this->grid(['search' => ['value' => 'queretaro']]));
            $this->assertCount(1, $this->grid(['search' => ['value' => 'NUNEZ']]));
            $this->assertCount(1, $this->grid(['search' => ['value' => 'núñez']]));
        }

        public function testRelacionVaciaSeMuestraVacia(): void
        {
            // CONCAT(NULL, ', ', NULL) da ', ' en PostgreSQL y SQLite.
            $rows = $this->grid(['order' => [['name' => 'nombre', 'dir' => 'asc']]]);
            $this->assertSame(['', 'Murphy, Diane', '', 'Murphy, Diane'], $this->column($rows, 3));
        }

        public function testClaveYDecimalesComoTextoEnLosTresMotores(): void
        {
            $model = (new PersonasParidad())->modelo;
            $model->completeFieldList();
            $row = $model->find(2);
            $this->assertSame('2', (string) $row['id']);
            $this->assertSame('2.50', $row['saldo']);
        }
    }
}
