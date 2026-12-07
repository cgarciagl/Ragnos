<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    /** Catálogo de marcas: destino de un addSearch y parte de una clave compuesta. */
    final class MarcasModos extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('marcasModos');
            $this->setIdField('codigo');
            $this->setAutoIncrement(false);
            $this->addField('codigo', ['label' => 'Código']);
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->setTableFields(['nombre']);
        }
    }

    /** Productos con código único, marca por búsqueda y un hook que puede fallar. */
    class ProductosModos extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('productosModos');
            $this->setIdField('id');
            $this->setAutoIncrement(true);
            $this->setCanImport(true);
            $this->setImportModes(['append', 'update', 'append_update', 'append_without_update', 'delete', 'copy']);
            $this->addField('codigo', ['label' => 'Código', 'rules' => 'required|is_unique']);
            $this->addField('nombre', ['label' => 'Nombre', 'rules' => 'required']);
            $this->addField('marca', ['label' => 'Marca', 'rules' => 'required']);
            $this->addSearch('marca', 'RagnosTestFixtures\MarcasModos');
            $this->addField('precio', ['label' => 'Precio', 'rules' => 'money', 'default' => '1']);
            $this->setTableFields(['nombre', 'codigo', 'marca']);
        }

        public function _beforeUpdate(&$data)
        {
            if (($data['nombre'] ?? '') === 'BOOM') {
                raise('Nombre prohibido');
            }
        }

        public function _beforeDelete()
        {
            if (oldValue('codigo') === 'P-LOCK') {
                raise('Este producto no se puede borrar');
            }
        }
    }

    /** El mismo catálogo, pero el usuario solo ve la marca FO (como un detalle o _filters()). */
    final class ProductosModosFord extends ProductosModos
    {
        public function _filters()
        {
            $this->modelo->builder()->where('productosModos.marca', 'FO');
        }
    }
}

namespace Tests\Ragnos\Import {

    use App\Controllers\RagnosTestFixtures\ProductosModos;
    use App\Controllers\RagnosTestFixtures\ProductosModosFord;
    use Ragnos\Import\DatasetImporter;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Modos de importación (los mismos de PyroStudio): agregar, actualizar,
     * agregar o actualizar, agregar sin actualizar, borrar y copiar. Las
     * claves pueden ser la llave, un campo único o búsquedas por su texto, y
     * todo sigue siendo todo o nada, en los tres motores.
     */
    final class ImportModesTest extends RagnosTestCase
    {
        use RequestSimulator;

        private const MAP = ['codigo' => 0, 'nombre' => 1, 'marca' => 2];

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->dropTables();
            $q = fn (string $id) => $this->db->escapeIdentifiers($id);
            $this->db->query('CREATE TABLE ' . $q('marcasModos') . ' (codigo VARCHAR(10) PRIMARY KEY, nombre VARCHAR(40))');
            $this->db->query('CREATE TABLE ' . $q('productosModos') . ' (' . self::autoIncrementPk('id') . ', codigo VARCHAR(20) NOT NULL, nombre VARCHAR(40) NOT NULL, marca VARCHAR(10), precio DECIMAL(10,2))');
            $this->insertMultiple('marcasModos', [
                ['codigo' => 'FO', 'nombre' => 'Ford'],
                ['codigo' => 'CH', 'nombre' => 'Chevrolet'],
            ]);
            $this->insertMultiple('productosModos', [
                ['codigo' => 'P-1', 'nombre' => 'Mustang', 'marca' => 'FO', 'precio' => 100],
                ['codigo' => 'P-2', 'nombre' => 'Camaro', 'marca' => 'CH', 'precio' => 200],
                ['codigo' => 'P-3', 'nombre' => 'Bronco', 'marca' => 'FO', 'precio' => 300],
            ]);
        }

        protected function tearDown(): void
        {
            $this->dropTables();
            parent::tearDown();
        }

        private function dropTables(): void
        {
            foreach (['productosModos', 'marcasModos'] as $t) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($t));
            }
        }

        private function importer(string $class = ProductosModos::class): DatasetImporter
        {
            return new DatasetImporter((new $class())->getModel());
        }

        /** @return array<string, array<string, mixed>> codigo => fila */
        private function products(): array
        {
            $rows = $this->db->table('productosModos')->orderBy('codigo')->get()->getResultArray();

            return array_column($rows, null, 'codigo');
        }

        public function testAppendUpdateUpdatesExistingAndInsertsNew(): void
        {
            $rows = [
                ['P-1', 'Mustang GT', 'Ford'],      // existe: se actualiza (marca por su nombre)
                ['P-9', 'Silverado', 'Chevrolet'],  // no existe: se da de alta
            ];
            $importer = $this->importer();

            $check = $importer->run($rows, self::MAP, DatasetImporter::MODE_VALIDATE, 'append_update', ['codigo']);
            $this->assertTrue($check['ok'], json_encode($check['errors']));
            $this->assertSame([1, 1, 0, 0], [$check['inserted'], $check['updated'], $check['deleted'], $check['skipped']], 'La revisión dice lo que va a pasar');
            $this->assertSame('Mustang', $this->products()['P-1']['nombre'], 'Revisar no guarda');

            $result = $importer->run($rows, self::MAP, DatasetImporter::MODE_IMPORT, 'append_update', ['codigo']);
            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame(2, $result['imported']);

            $products = $this->products();
            $this->assertCount(4, $products);
            $this->assertSame('Mustang GT', $products['P-1']['nombre']);
            $this->assertEqualsWithDelta(100, (float) $products['P-1']['precio'], 0.001, 'Al actualizar, una columna que no viene no cambia ni toma el default');
            $this->assertSame('CH', $products['P-9']['marca']);
            $this->assertEqualsWithDelta(1, (float) $products['P-9']['precio'], 0.001, 'Al dar de alta sí toma el default');
        }

        public function testUpdateSkipsRowsThatDoNotExist(): void
        {
            $rows   = [['P-2', 'Camaro SS', 'CH'], ['P-404', 'Fantasma', 'FO']];
            $result = $this->importer()->run($rows, self::MAP, DatasetImporter::MODE_IMPORT, 'update', ['codigo']);

            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame([0, 1, 1], [$result['inserted'], $result['updated'], $result['skipped']]);
            $this->assertSame('Camaro SS', $this->products()['P-2']['nombre']);
            $this->assertArrayNotHasKey('P-404', $this->products());
        }

        public function testAppendWithoutUpdateLeavesExistingRowsAlone(): void
        {
            $rows   = [['P-3', 'Otro nombre', 'CH'], ['P-10', 'Ranger', 'FO']];
            $result = $this->importer()->run($rows, self::MAP, DatasetImporter::MODE_IMPORT, 'append_without_update', ['codigo']);

            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame([1, 0, 1], [$result['inserted'], $result['updated'], $result['skipped']]);
            $this->assertSame('Bronco', $this->products()['P-3']['nombre']);
            $this->assertSame('Ranger', $this->products()['P-10']['nombre']);
        }

        public function testDeleteRemovesTheRowsInTheFile(): void
        {
            $rows   = [['P-1'], ['P-404']];
            $result = $this->importer()->run($rows, ['codigo' => 0], DatasetImporter::MODE_IMPORT, 'delete', ['codigo']);

            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame([1, 1], [$result['deleted'], $result['skipped']]);
            $this->assertSame(['P-2', 'P-3'], array_keys($this->products()));
        }

        public function testDeleteIsAllOrNothing(): void
        {
            $this->db->table('productosModos')->insert(['codigo' => 'P-LOCK', 'nombre' => 'Fijo', 'marca' => 'FO']);
            $result = $this->importer()->run([['P-1'], ['P-LOCK']], ['codigo' => 0], DatasetImporter::MODE_IMPORT, 'delete', ['codigo']);

            $this->assertFalse($result['ok']);
            $this->assertSame([3, 'Este producto no se puede borrar'], [$result['errors'][0]['row'], $result['errors'][0]['message']]);
            $this->assertArrayHasKey('P-1', $this->products(), 'P-1 se restauró');
        }

        public function testCopyEmptiesOnlyWhatTheUserSeesAndRefills(): void
        {
            // El usuario solo ve los Ford (P-1 y P-3). El archivo vuelve a traer P-1:
            // la revisión ocurre con la tabla ya vaciada, así que is_unique no lo rechaza.
            $rows     = [['P-1', 'Mustang 2025', 'FO'], ['P-20', 'Explorer', 'FO']];
            $importer = $this->importer(ProductosModosFord::class);

            $check = $importer->run($rows, self::MAP, DatasetImporter::MODE_VALIDATE, 'copy');
            $this->assertTrue($check['ok'], json_encode($check['errors']));
            $this->assertSame([2, 2], [$check['deleted'], $check['inserted']]);
            $this->assertCount(3, $this->products(), 'Revisar en modo copiar deshace lo que vació');

            $result = $importer->run($rows, self::MAP, DatasetImporter::MODE_IMPORT, 'copy');
            $this->assertTrue($result['ok'], json_encode($result['errors']));

            $products = $this->products();
            $this->assertSame(['P-1', 'P-2', 'P-20'], array_keys($products), 'P-2 (Chevrolet) no era visible: sigue ahí; P-3 se borró');
            $this->assertSame('Mustang 2025', $products['P-1']['nombre']);
        }

        public function testCompositeKeyWithALookupWrittenByItsText(): void
        {
            // Clave: marca (por su nombre) + nombre. "Ford" + "Bronco" es P-3.
            $rows   = [['P-3B', 'Bronco', 'Ford']];
            $result = $this->importer()->run($rows, self::MAP, DatasetImporter::MODE_IMPORT, 'update', ['marca', 'nombre']);

            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame(1, $result['updated']);
            $this->assertArrayHasKey('P-3B', $this->products(), 'Se cambió el código del registro encontrado');
            $this->assertArrayNotHasKey('P-3', $this->products());
        }

        public function testAutoIncrementKeyFindsTheRecordByItsNumber(): void
        {
            $id     = $this->db->table('productosModos')->where('codigo', 'P-2')->get()->getRowArray()['id'];
            $result = $this->importer()->run([[(string) $id, 'Camaro Z28']], ['id' => 0, 'nombre' => 1], DatasetImporter::MODE_IMPORT, 'update');

            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame('Camaro Z28', $this->products()['P-2']['nombre'], 'Sin claves elegidas, usa la llave primaria del archivo');
        }

        public function testKeyProblemsAreReportedPerRow(): void
        {
            $rows = [
                ['P-1', 'Mustang', 'FO'],
                ['P-1', 'Mustang otra vez', 'FO'], // clave repetida en el archivo
                ['', 'Sin código', 'FO'],          // clave vacía
            ];
            $check = $this->importer()->run($rows, self::MAP, DatasetImporter::MODE_VALIDATE, 'append_update', ['codigo']);
            $this->assertFalse($check['ok']);
            $byRow = array_column($check['errors'], 'message', 'row');
            $this->assertStringContainsString('P-1', $byRow[3]);
            $this->assertArrayHasKey(4, $byRow);

            // Una clave que no es única (dos productos Ford): ambigua.
            $ambiguous = $this->importer()->run([['X', 'X', 'Ford']], self::MAP, DatasetImporter::MODE_VALIDATE, 'update', ['marca']);
            $this->assertFalse($ambiguous['ok']);
            $this->assertSame('marca', $ambiguous['errors'][0]['field']);

            // Sin clave posible: error general antes de leer filas.
            $noKey = $this->importer()->run([['Mustang', 'FO']], ['nombre' => 0, 'marca' => 1], DatasetImporter::MODE_VALIDATE, 'update');
            $this->assertSame([0, 'general_error'], [$noKey['errors'][0]['row'], $noKey['errors'][0]['field']]);
        }

        public function testUpdateKeepsIsUniqueAndHooksAndRollsBackEverything(): void
        {
            // Cambiar el código de P-1 al de P-2 viola is_unique; conservar el propio no.
            $check = $this->importer()->run([['P-1', 'Mustang', 'FO']], self::MAP, DatasetImporter::MODE_VALIDATE, 'update', ['nombre']);
            $this->assertTrue($check['ok'], 'Su propio código no cuenta como repetido: ' . json_encode($check['errors']));
            $clash = $this->importer()->run([['P-2', 'Mustang', 'FO']], self::MAP, DatasetImporter::MODE_VALIDATE, 'update', ['nombre']);
            $this->assertSame('codigo', $clash['errors'][0]['field']);

            // Un hook que falla en la segunda fila deshace también la primera.
            $rows   = [['P-1', 'Mustang GT', 'FO'], ['P-2', 'BOOM', 'CH']];
            $result = $this->importer()->run($rows, self::MAP, DatasetImporter::MODE_IMPORT, 'append_update', ['codigo']);
            $this->assertFalse($result['ok']);
            $this->assertSame('Nombre prohibido', $result['errors'][0]['message']);
            $this->assertSame('Mustang', $this->products()['P-1']['nombre']);
        }

        public function testModesFollowPermissionsAndTheDatasetList(): void
        {
            $controller = new ProductosModos();
            $this->assertSame(['append', 'update', 'append_update', 'append_without_update', 'delete', 'copy'], $controller->getModel()->allowedImportTypes());

            $controller->setCanDelete(false);
            $this->assertSame(['append', 'update', 'append_update', 'append_without_update'], $controller->getModel()->allowedImportTypes());

            $controller->setCanInsert(false);
            $this->assertSame(['update'], $controller->getModel()->allowedImportTypes());
            $this->assertTrue($controller->canImport(), 'Sin altas, todavía puede actualizar');

            $denied = (new DatasetImporter($controller->getModel()))->run([['P-9', 'X', 'FO']], self::MAP, DatasetImporter::MODE_VALIDATE, 'append');
            $this->assertSame('general_error', $denied['errors'][0]['field']);

            // Sin setImportModes(), borrar y copiar no se ofrecen.
            $default = new \App\Controllers\RagnosTestFixtures\MarcasModos();
            $default->setCanImport(true);
            $this->assertSame(['append', 'update', 'append_update', 'append_without_update'], $default->getModel()->allowedImportTypes());

            $limited = new ProductosModos();
            $limited->setImportModes(['append', 'append_without_update']);
            $this->assertSame(['append', 'append_without_update'], $limited->getModel()->allowedImportTypes());

            $this->expectException(\InvalidArgumentException::class);
            $limited->setImportModes(['upsert']);
        }
    }
}
