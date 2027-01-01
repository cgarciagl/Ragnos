<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    /** Catálogo referenciado por addSearch() desde ProductosImport. */
    final class LineasImport extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('lineasImport');
            $this->setIdField('codigo');
            $this->setAutoIncrement(false);
            $this->setCanImport(true);
            $this->addField('codigo', ['label' => 'Código']);
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->setTableFields(['nombre']);
        }
    }

    /** El mismo catálogo con el nombre único (regla is_unique). */
    final class LineasUnicasImport extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('lineasImport');
            $this->setIdField('codigo');
            $this->setAutoIncrement(false);
            $this->setCanImport(true);
            $this->addField('codigo', ['label' => 'Código', 'rules' => 'required']);
            $this->addField('nombre', ['label' => 'Nombre', 'rules' => 'required|is_unique']);
            $this->setTableFields(['nombre']);
        }
    }

    final class ProductosImport extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('productosImport');
            $this->setIdField('id');
            $this->setAutoIncrement(true);
            $this->setCanImport(true);
            $this->addField('nombre', ['label' => 'Nombre', 'rules' => 'required']);
            $this->addField('linea', ['label' => 'Línea', 'rules' => 'required']);
            $this->addSearch('linea', 'RagnosTestFixtures\LineasImport');
            $this->addField('estado', ['label' => 'Estado', 'type' => 'dropdown', 'options' => ['A' => 'Activo', 'D' => 'Descontinuado'], 'rules' => 'required|in_list[A,D]', 'default' => 'A']);
            $this->addField('publicado', ['label' => 'Publicado', 'type' => 'switch']);
            $this->addField('alta', ['label' => 'Fecha de alta', 'type' => 'date']);
            $this->addField('precio', ['label' => 'Precio', 'rules' => 'money']);
            $this->addField('total', ['label' => 'Total', 'query' => 'precio * 2']);
            $this->setTableFields(['nombre', 'linea', 'estado']);
        }

        /** Un hook que rechaza una fila: debe deshacer toda la importación. */
        public function _beforeInsert(&$data)
        {
            if (($data['nombre'] ?? '') === 'BOOM') {
                raise('Producto prohibido');
            }
            $data['nombre'] = trim($data['nombre']);
        }
    }
}

namespace Tests\Ragnos\Import {

    use App\Controllers\RagnosTestFixtures\LineasImport;
    use App\Controllers\RagnosTestFixtures\LineasUnicasImport;
    use App\Controllers\RagnosTestFixtures\ProductosImport;
    use Ragnos\Import\DatasetImporter;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Importación de filas a un dataset en los tres motores: conversión de
     * valores, búsquedas por texto visible, errores por fila y todo o nada.
     */
    final class DatasetImporterTest extends RagnosTestCase
    {
        use RequestSimulator;

        private DatasetImporter $importer;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $q = fn (string $id) => $this->db->escapeIdentifiers($id);
            $this->dropTables();
            $this->db->query('CREATE TABLE ' . $q('lineasImport') . ' (codigo VARCHAR(10) PRIMARY KEY, nombre VARCHAR(40))');
            $this->db->query('CREATE TABLE ' . $q('productosImport') . ' (' . self::autoIncrementPk('id') . ', nombre VARCHAR(40) NOT NULL, linea VARCHAR(10), estado VARCHAR(1), publicado INTEGER, alta DATE, precio DECIMAL(10,2))');
            $this->insertMultiple('lineasImport', [
                ['codigo' => 'CL', 'nombre' => 'Clásicos'],
                ['codigo' => 'MO', 'nombre' => 'Motos'],
                ['codigo' => 'M2', 'nombre' => 'Motos'], // nombre repetido: ambiguo
            ]);

            $this->importer = new DatasetImporter((new ProductosImport())->getModel());
        }

        protected function tearDown(): void
        {
            $this->dropTables();
            parent::tearDown();
        }

        private function dropTables(): void
        {
            foreach (['productosImport', 'lineasImport'] as $t) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($t));
            }
        }

        private const HEADERS = ['NOMBRE', 'linea', 'Estado', 'Publicado', 'Fecha de Alta', 'precio', 'Notas'];

        private function savedRows(): int
        {
            return $this->db->table('productosImport')->countAllResults();
        }

        public function testSuggestedMappingUsesNamesAndLabels(): void
        {
            $mapping = $this->importer->suggestMapping(self::HEADERS);
            $this->assertSame(['nombre' => 0, 'linea' => 1, 'estado' => 2, 'publicado' => 3, 'alta' => 4, 'precio' => 5], $mapping);

            $names = array_column($this->importer->describeFields(), 'name');
            $this->assertNotContains('total', $names, 'Un campo calculado no se importa');
            $byName = array_column($this->importer->describeFields(), null, 'name');
            $this->assertTrue($byName['id']['keyOnly'], 'La clave autonumérica no se escribe: solo sirve de clave');
            $this->assertFalse($byName['nombre']['keyOnly']);
        }

        public function testValuesAreConvertedAndImported(): void
        {
            $rows = [
                ['Mustang 1965', 'Clásicos', 'Activo', 'Sí', '15/01/2024', '$1,234.50', 'x'],
                ['Vespa', 'MO', 'D', 'no', '2024-02-29', '99,90', ''],
                ['Sin estado', 'CL', '', '', '', '', ''],
                ['Fusca', 'CL', 'A', 'Sim', '', 'R$ 1.234,50', ''],
                ['Kombi', 'CL', 'A', 'Não', '', 'R$ 2.500', ''],
            ];
            $mapping = $this->importer->suggestMapping(self::HEADERS);

            $check = $this->importer->run($rows, $mapping, DatasetImporter::MODE_VALIDATE);
            $this->assertTrue($check['ok'], json_encode($check['errors']));
            $this->assertSame(0, $this->savedRows(), 'validate no guarda');

            $result = $this->importer->run($rows, $mapping, DatasetImporter::MODE_IMPORT);
            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame(5, $result['imported']);

            $saved = $this->db->table('productosImport')->orderBy('id')->get()->getResultArray();
            $this->assertSame(['CL', 'A', '1', '2024-01-15'], [$saved[0]['linea'], $saved[0]['estado'], (string) $saved[0]['publicado'], substr((string) $saved[0]['alta'], 0, 10)]);
            $this->assertEqualsWithDelta(1234.5, (float) $saved[0]['precio'], 0.001);
            $this->assertSame(['MO', 'D', '0'], [$saved[1]['linea'], $saved[1]['estado'], (string) $saved[1]['publicado']]);
            $this->assertEqualsWithDelta(99.9, (float) $saved[1]['precio'], 0.001);
            // Celda de estado vacía: toma el valor por defecto del campo.
            $this->assertSame('A', $saved[2]['estado']);
            // Un archivo brasileño: sim/não y reales.
            $this->assertSame(['1', '0'], [(string) $saved[3]['publicado'], (string) $saved[4]['publicado']]);
            $this->assertEqualsWithDelta(1234.5, (float) $saved[3]['precio'], 0.001);
            $this->assertEqualsWithDelta(2500, (float) $saved[4]['precio'], 0.001);
        }

        public function testErrorsAreReportedPerRowAndNothingIsSaved(): void
        {
            $rows = [
                ['Bueno', 'CL', 'A', '1', '', '', ''],
                ['', 'Aviones', 'Z', 'quizá', '31/02/2024', 'abc', ''],
                ['Moto', 'Motos', 'A', '1', '', '', ''],
            ];

            $result = $this->importer->run($rows, $this->importer->suggestMapping(self::HEADERS), DatasetImporter::MODE_IMPORT);

            $this->assertFalse($result['ok']);
            $this->assertSame(0, $result['imported']);
            $this->assertSame(0, $this->savedRows());

            $byField = [];
            foreach ($result['errors'] as $error) {
                $byField[$error['row'] . ':' . $error['field']] = $error['message'];
            }
            $this->assertArrayHasKey('3:nombre', $byField);
            $this->assertStringContainsString('Aviones', $byField['3:linea']);
            $this->assertArrayHasKey('3:estado', $byField);
            $this->assertStringContainsString('quizá', $byField['3:publicado']);
            $this->assertArrayHasKey('3:alta', $byField);
            $this->assertArrayHasKey('3:precio', $byField);
            $this->assertStringContainsString('varios', $byField['4:linea'], 'Dos líneas se llaman "Motos"');
            $this->assertArrayNotHasKey('2:nombre', $byField);
        }

        public function testHookFailureRollsBackEveryRow(): void
        {
            $rows = [
                ['Primero', 'CL', 'A', '1', '', '', ''],
                ['BOOM', 'CL', 'A', '1', '', '', ''],
            ];

            $result = $this->importer->run($rows, $this->importer->suggestMapping(self::HEADERS), DatasetImporter::MODE_IMPORT);

            $this->assertFalse($result['ok']);
            $this->assertSame(3, $result['errors'][0]['row']);
            $this->assertSame('Producto prohibido', $result['errors'][0]['message']);
            $this->assertSame(0, $this->savedRows(), 'La primera fila también se deshizo');

            // Y la conexión queda usable para la siguiente importación.
            $ok = $this->importer->run([$rows[0]], $this->importer->suggestMapping(self::HEADERS), DatasetImporter::MODE_IMPORT);
            $this->assertTrue($ok['ok'], json_encode($ok['errors']));
            $this->assertSame(1, $this->savedRows());
        }

        /**
         * Importar siempre da de alta: no actualiza registros que ya existen.
         * Lo que pasa con una fila repetida depende de lo que la impida.
         */
        public function testExistingRowsAreNeverUpdated(): void
        {
            // 1. Sin regla ni índice único: la fila se da de alta otra vez.
            $rows   = [['Mustang 1965', 'CL'], ['Mustang 1965', 'CL']];
            $result = $this->importer->run($rows, ['nombre' => 0, 'linea' => 1], DatasetImporter::MODE_IMPORT);
            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame(2, $this->savedRows(), 'Sin nada que lo impida, se duplica');

            // 2. Regla is_unique: el paso de revisión lo reporta y no se guarda nada.
            $unique = new DatasetImporter((new LineasUnicasImport())->getModel());
            $check  = $unique->run([['AV', 'Aviones'], ['XX', 'Clásicos']], ['codigo' => 0, 'nombre' => 1], DatasetImporter::MODE_IMPORT);
            $this->assertFalse($check['ok']);
            $this->assertSame([3, 'nombre'], [$check['errors'][0]['row'], $check['errors'][0]['field']]);
            $this->assertSame(3, $this->db->table('lineasImport')->countAllResults(), 'Tampoco entró Aviones');

            // 2b. Dos filas iguales en el mismo archivo: la segunda falla al guardar.
            $twice = $unique->run([['AV', 'Aviones'], ['AW', 'Aviones']], ['codigo' => 0, 'nombre' => 1], DatasetImporter::MODE_IMPORT);
            $this->assertFalse($twice['ok']);
            $this->assertSame(3, $twice['errors'][0]['row']);
            $this->assertSame(3, $this->db->table('lineasImport')->countAllResults(), 'Ninguna de las dos entró');

            // 3. Solo la llave primaria de la base lo impide: falla al guardar y se deshace todo.
            $pk     = new DatasetImporter((new LineasImport())->getModel());
            $result = $pk->run([['AV', 'Aviones'], ['CL', 'Clásicos de nuevo']], ['codigo' => 0, 'nombre' => 1], DatasetImporter::MODE_IMPORT);
            $this->assertFalse($result['ok']);
            $this->assertSame([3, 'general_error'], [$result['errors'][0]['row'], $result['errors'][0]['field']]);
            $this->assertSame(0, $result['imported']);
            $this->assertSame('Clásicos', $this->db->table('lineasImport')->where('codigo', 'CL')->get()->getRowArray()['nombre'], 'El registro existente no cambia');
            $this->assertSame(3, $this->db->table('lineasImport')->countAllResults(), 'Aviones se deshizo');
        }

        public function testUnmappedFieldsUseTheirDefault(): void
        {
            $result = $this->importer->run([['Solo nombre', 'CL']], ['nombre' => 0, 'linea' => 1], DatasetImporter::MODE_IMPORT);

            $this->assertTrue($result['ok'], json_encode($result['errors']));
            $this->assertSame('A', $this->db->table('productosImport')->get()->getRowArray()['estado']);
        }

        public function testNumberHelpers(): void
        {
            $this->assertSame('1234.50', DatasetImporter::plainNumber('$1,234.50'));
            $this->assertSame('1234.50', DatasetImporter::plainNumber('1.234,50'));
            $this->assertSame('1234567', DatasetImporter::plainNumber('1,234,567'));
            $this->assertSame('1234567', DatasetImporter::plainNumber('1.234.567'));
            $this->assertSame('1234.50', DatasetImporter::plainNumber('R$ 1.234,50'));
            $this->assertSame('-1234', DatasetImporter::plainNumber('-R$ 1.234'));
            $this->assertSame('12.50', DatasetImporter::plainNumber('R$12.50'));
            $this->assertSame('1.234', DatasetImporter::plainNumber('1.234'), 'Sin el símbolo, el punto sigue siendo decimal');
            $this->assertSame('12.5', DatasetImporter::plainNumber('12,5'));
            $this->assertSame('abc', DatasetImporter::plainNumber('abc'));
            $this->assertSame('2024-03-05', DatasetImporter::isoDate('5/3/2024'));
            $this->assertSame('2024-03-05 08:30:00', DatasetImporter::isoDate('05-03-2024 8:30'));
            $this->assertSame('2024-03-05', DatasetImporter::isoDate('2024-03-05'));
        }
    }
}
