<?php

namespace App\Controllers\SeguridadImport {

    use Ragnos\Controllers\RDatasetController;

    /** Líneas con filtro de fila: el usuario no ve la línea 'SE' (secreta). */
    final class LineasFiltradas extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('segLineas');
            $this->setIdField('codigo');
            $this->setAutoIncrement(false);
            $this->addField('codigo', ['label' => 'Código']);
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->setTableFields(['nombre']);
        }

        public function _filters()
        {
            $this->modelo->builder()->where('codigo !=', 'SE');
        }
    }

    final class ProductosConLinea extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('segProductos');
            $this->setIdField('id');
            $this->setCanImport(true);
            $this->addField('nombre', ['label' => 'Nombre', 'rules' => 'required']);
            $this->addField('linea', ['label' => 'Línea', 'rules' => 'required']);
            $this->addSearch('linea', 'SeguridadImport\LineasFiltradas');
            $this->setTableFields(['nombre', 'linea']);
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\SeguridadImport\ProductosConLinea;
    use Ragnos\Import\DatasetImporter;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Al importar, un addSearch solo encuentra los registros que el usuario
     * ve en el otro dataset (sus _filters), igual que la ventana de búsqueda.
     */
    final class ImportLookupScopeTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->dropTables();
            $this->db->query('CREATE TABLE ' . $this->db->escapeIdentifiers('segLineas') . ' (codigo VARCHAR(10) PRIMARY KEY, nombre VARCHAR(40))');
            $this->db->query('CREATE TABLE ' . $this->db->escapeIdentifiers('segProductos') . ' (' . self::autoIncrementPk('id') . ', nombre VARCHAR(40) NOT NULL, linea VARCHAR(10))');
            $this->db->table('segLineas')->insertBatch([
                ['codigo' => 'CL', 'nombre' => 'Clásicos'],
                ['codigo' => 'SE', 'nombre' => 'Secreta'],
                ['codigo' => 'S2', 'nombre' => 'Motos'],
                ['codigo' => 'S3', 'nombre' => 'Motos'],
            ]);
        }

        protected function tearDown(): void
        {
            $this->dropTables();
            parent::tearDown();
        }

        private function dropTables(): void
        {
            foreach (['segProductos', 'segLineas'] as $t) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($t));
            }
        }

        private function import(string $linea): array
        {
            $importer = new DatasetImporter((new ProductosConLinea())->getModel());

            return $importer->run([['Uno', $linea]], ['nombre' => 0, 'linea' => 1], DatasetImporter::MODE_VALIDATE);
        }

        public function testUnaLineaVisibleSeEncuentraPorClaveYPorNombre(): void
        {
            $this->assertTrue($this->import('CL')['ok']);
            $this->assertTrue($this->import('Clásicos')['ok']);
        }

        public function testUnaLineaOcultaNoSeEncuentraNiPorClaveNiPorNombre(): void
        {
            $byKey = $this->import('SE');
            $this->assertFalse($byKey['ok']);
            $this->assertSame('linea', $byKey['errors'][0]['field']);
            $this->assertFalse($this->import('Secreta')['ok']);
        }
    }
}
