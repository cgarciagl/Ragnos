<?php

namespace App\Controllers\SinTocar {

    use Ragnos\Controllers\RDatasetController;

    final class Articulos extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('sintocar_articulos');
            $this->setIdField('id');
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->addField('precio', ['label' => 'Precio', 'rules' => 'money']);
            $this->addField('codigo', ['label' => 'Código']);
            $this->setTableFields(['nombre']);
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\SinTocar\Articulos;
    use Ragnos\Models\Fields\RSimpleTextField;
    use Ragnos\Models\Fields\RSwitchField;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Dos personas abren el mismo registro. Lo que la segunda no tocó no se
     * guarda: antes, un importe ("1500" por "1500.00"), un texto con formato o
     * un interruptor vacío contaban como cambio y pisaban en silencio lo que
     * la primera acababa de guardar.
     */
    final class UntouchedFieldTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('sintocar_articulos'));
            $this->db->query('CREATE TABLE sintocar_articulos (' . self::autoIncrementPk('id') . ', nombre VARCHAR(20), precio DECIMAL(10,2), codigo VARCHAR(10))');
            // Lo que hay ahora en la base: el precio ya lo cambió otra persona.
            $this->db->table('sintocar_articulos')->insert(['nombre' => 'Silla', 'precio' => 2000, 'codigo' => '1']);
        }

        protected function tearDown(): void
        {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('sintocar_articulos'));
            $this->resetRequest();
            parent::tearDown();
        }

        private function save(array $post): array
        {
            $dataset = new Articulos();
            $dataset->setEnableAudit(false);
            $this->setPost($post + [
                'Ragnos_action'           => 'update',
                'id'                      => '1', 'Ragnos_value_ant_id' => '1',
                'nombre'                  => 'Silla', 'Ragnos_value_ant_nombre' => 'Silla',
                'precio'                  => '1500', 'Ragnos_value_ant_precio' => '1500.00',
                'codigo'                  => '1', 'Ragnos_value_ant_codigo' => '1',
            ]);
            $dataset->modelo->processFormInput();
            $this->assertSame([], $dataset->modelo->errors);

            return $this->db->table('sintocar_articulos')->where('id', 1)->get()->getRowArray();
        }

        public function testUntouchedAmountKeepsTheOtherUsersChange(): void
        {
            $row = $this->save(['nombre' => 'Mesa']);

            $this->assertSame('Mesa', $row['nombre']);
            $this->assertEquals(2000, $row['precio']);
        }

        public function testEditedAmountIsSaved(): void
        {
            $this->assertEquals(1500.5, $this->save(['precio' => '1500.5', 'Ragnos_value_ant_precio' => '2000.00'])['precio']);
        }

        /** Fuera de los importes, "01" y "1" son valores distintos. */
        public function testNumericLookingTextStillCounts(): void
        {
            $this->assertSame('01', (string) $this->save(['codigo' => '01'])['codigo']);
        }

        public function testEmptySwitchReportsOffAsItsPreviousValue(): void
        {
            $field = new RSwitchField('activo');
            $field->loadFromArray(['label' => 'Activo', 'offValue' => 'N', 'onValue' => 'S']);

            $this->assertSame(2, substr_count($field->constructControl(), 'data-valueant="N"'));

            $field->setValue('S');
            $this->assertSame(2, substr_count($field->constructControl(), 'data-valueant="S"'));
        }

        public function testRichTextSendsItsPreviousValue(): void
        {
            $field = new RSimpleTextField('html');
            $field->loadFromArray(['label' => 'Html', 'type' => 'htmltextarea', 'value' => '<p>a "b"</p>']);

            $this->assertStringContainsString('data-valueant="&lt;p&gt;a &quot;b&quot;&lt;/p&gt;"', $field->constructControl());
        }
    }
}
