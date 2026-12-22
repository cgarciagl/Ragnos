<?php

namespace App\Controllers\Conflictos {

    use Ragnos\Controllers\RDatasetController;

    final class Categorias extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('choque_categorias');
            $this->setIdField('id');
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->setTableFields(['nombre']);
        }
    }

    final class Articulos extends RDatasetController
    {
        public static int $updates = 0;
        public static string $table = 'choque_articulos';
        /** @var (callable(): void)|null */
        public static $duringUpdate = null;

        public function __construct()
        {
            parent::__construct();
            $this->setTableName(self::$table);
            $this->setIdField('id');
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->addField('precio', ['label' => 'Precio', 'rules' => 'money']);
            $this->addField('nota', ['label' => 'Nota', 'type' => 'textarea']);
            $this->addField('estado', ['label' => 'Estado', 'type' => 'dropdown', 'default' => 'A', 'options' => ['A' => 'Abierto', 'C' => 'Cerrado']]);
            $this->addField('activo', ['label' => 'Activo', 'type' => 'switch']);
            $this->addField('clave', ['label' => 'Clave', 'type' => 'password']);
            $this->addField('categoria', ['label' => 'Categoría']);
            $this->addSearch('categoria', 'Conflictos\Categorias');
            $this->setTableFields(['nombre']);
        }

        public function _beforeUpdate(&$data)
        {
            self::$updates++;
            if (self::$duringUpdate !== null) {
                (self::$duringUpdate)();
            }
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\Conflictos\Articulos;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Dos personas cambian el mismo campo: la segunda no pisa a la primera sin
     * saberlo. Ver CrudOperationsTrait::detectConflicts().
     */
    final class ConflictCheckTest extends RagnosTestCase
    {
        use RequestSimulator;

        private Articulos $dataset;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->dropTables();
            $this->db->query('CREATE TABLE choque_categorias (' . self::autoIncrementPk('id') . ', nombre VARCHAR(20))');
            $this->db->query('CREATE TABLE choque_articulos (' . self::autoIncrementPk('id') . ', nombre VARCHAR(20), precio DECIMAL(10,2), nota VARCHAR(200), estado VARCHAR(1), activo INTEGER, clave VARCHAR(50), categoria INTEGER)');
            foreach (['Sillas', 'Mesas', 'Bancos'] as $nombre) {
                $this->db->table('choque_categorias')->insert(['nombre' => $nombre]);
            }
            $this->db->table('choque_articulos')->insert([
                'nombre' => 'Uno', 'precio' => 1500, 'nota' => "a\nb", 'estado' => null, 'activo' => null, 'clave' => 'hash', 'categoria' => 1,
            ]);
            Articulos::$updates = 0;
        }

        protected function tearDown(): void
        {
            Articulos::$table        = 'choque_articulos';
            Articulos::$duringUpdate = null;
            $this->dropTables();
            $this->resetRequest();
            parent::tearDown();
        }

        private function dropTables(): void
        {
            foreach (['choque_articulos', 'choque_categorias'] as $table) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($table));
            }
        }

        /** Lo que envía el formulario abierto antes del cambio de la otra persona. */
        private function save(array $post, bool $check = true): array
        {
            $this->dataset = new Articulos();
            $this->dataset->setEnableAudit(false);
            $this->dataset->setConflictCheck($check);
            $this->setPost($post + ['Ragnos_action' => 'update', 'id' => '1', 'Ragnos_value_ant_id' => '1']);
            $this->dataset->modelo->processFormInput();

            return $this->dataset->modelo->conflicts;
        }

        private function other(array $data): void
        {
            $this->db->table('choque_articulos')->where('id', 1)->update($data);
        }

        private function row(): array
        {
            return $this->db->table('choque_articulos')->where('id', 1)->get()->getRowArray();
        }

        public function testSameFieldIsReportedAndNothingIsSaved(): void
        {
            $this->other(['nombre' => 'Ana']);
            $conflicts = $this->save([
                'nombre' => 'Luis', 'Ragnos_value_ant_nombre' => 'Uno',
                'precio' => '9', 'Ragnos_value_ant_precio' => '1500.00',
            ]);

            $this->assertSame([['field' => 'nombre', 'label' => 'Nombre', 'current' => 'Ana', 'currentText' => 'Ana', 'yoursText' => 'Luis']], $conflicts);
            $this->assertStringContainsString('Nombre', $this->dataset->modelo->errors['general_error']);
            $this->assertSame('Ana', $this->row()['nombre']);
            $this->assertEquals(1500, $this->row()['precio']);
            $this->assertSame(0, Articulos::$updates);
        }

        public function testSavingAgainOverTheCurrentValueWorks(): void
        {
            $this->other(['nombre' => 'Ana']);
            $this->assertSame([], $this->save(['nombre' => 'Luis', 'Ragnos_value_ant_nombre' => 'Ana']));
            $this->assertSame('Luis', $this->row()['nombre']);
        }

        public function testDifferentFieldsDoNotConflict(): void
        {
            $this->other(['nombre' => 'Ana']);
            $this->assertSame([], $this->save(['precio' => '9', 'Ragnos_value_ant_precio' => '1500.00']));
            $this->assertSame('Ana', $this->row()['nombre']);
            $this->assertEquals(9, $this->row()['precio']);
        }

        public function testSameNewValueIsNotAConflict(): void
        {
            $this->other(['nombre' => 'Ana']);
            $this->assertSame([], $this->save(['nombre' => 'Ana', 'Ragnos_value_ant_nombre' => 'Uno']));
            $this->assertSame([], $this->dataset->modelo->errors);
            $this->assertSame(0, Articulos::$updates);
        }

        /** Formatos, NULL con valor por defecto y contraseñas no son cambios de otra persona. */
        public function testNoFalseConflicts(): void
        {
            $this->assertSame([], $this->save([
                'nota'  => 'c', 'Ragnos_value_ant_nota' => "a\r\nb",
                'precio' => '7', 'Ragnos_value_ant_precio' => '1500',
                'estado' => 'C', 'Ragnos_value_ant_estado' => 'A',
                'activo' => '1', 'Ragnos_value_ant_activo' => '0',
                'clave'  => 'nueva', 'Ragnos_value_ant_clave' => '',
            ]));
            $this->assertSame([], $this->dataset->modelo->errors);
            $row = $this->row();
            $this->assertSame(['c', 'C', 'nueva'], [$row['nota'], $row['estado'], $row['clave']]);
        }

        public function testLookupAndDropdownShowTheirTexts(): void
        {
            $this->other(['categoria' => 2, 'estado' => 'C']);
            $conflicts = $this->save([
                'categoria'            => 'Bancos', 'Ragnos_id_categoria' => '3', 'Ragnos_value_ant_Ragnos_id_categoria' => '1',
                'estado'               => '', 'Ragnos_value_ant_estado' => 'A',
            ]);
            $byField = array_column($conflicts, null, 'field');

            $this->assertSame(['2', 'Mesas', 'Bancos'], [$byField['categoria']['current'], $byField['categoria']['currentText'], $byField['categoria']['yoursText']]);
            $this->assertSame(['C', 'Cerrado'], [$byField['estado']['current'], $byField['estado']['currentText']]);
        }

        public function testCanBeTurnedOff(): void
        {
            $this->other(['nombre' => 'Ana']);
            $this->assertSame([], $this->save(['nombre' => 'Luis', 'Ragnos_value_ant_nombre' => 'Uno'], false));
            $this->assertSame('Luis', $this->row()['nombre']);
        }

        /** Desde que se compara hasta que se guarda, nadie más cambia la fila. */
        public function testRowIsLockedUntilItIsSaved(): void
        {
            if (!in_array($this->db->DBDriver, ['MySQLi', 'Postgre'], true)) {
                $this->markTestSkipped('Solo se bloquea la fila en MySQL/MariaDB y PostgreSQL.');
            }
            // connect_timeout distinto: con el mismo DSN, pg_connect() reutiliza la conexión.
            $other = \Config\Database::connect(['connect_timeout' => '7'] + config('Database')->tests, false);
            $other->query($other->DBDriver === 'Postgre' ? "SET lock_timeout = '300ms'" : 'SET innodb_lock_wait_timeout = 1');
            $blocked                 = null;
            Articulos::$duringUpdate = static function () use ($other, &$blocked): void {
                try {
                    $blocked = $other->simpleQuery("UPDATE choque_articulos SET nombre = 'Intruso' WHERE id = 1") === false;
                } catch (\Throwable) {
                    $blocked = true;
                }
            };
            $this->assertSame([], $this->save(['nombre' => 'Luis', 'Ragnos_value_ant_nombre' => 'Uno']));
            $other->close();

            $this->assertTrue($blocked);
            $this->assertSame('Luis', $this->row()['nombre']);
        }

        /** Una vista con trigger INSTEAD OF no admite FOR UPDATE: se guarda igual. */
        public function testViewThatCannotBeLockedIsStillSaved(): void
        {
            if ($this->db->DBDriver !== 'Postgre') {
                $this->markTestSkipped('Solo PostgreSQL.');
            }
            $this->db->query('CREATE VIEW choque_vista AS SELECT DISTINCT * FROM choque_articulos');
            $this->db->query("CREATE FUNCTION choque_guarda() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN UPDATE choque_articulos SET nombre = NEW.nombre WHERE id = OLD.id; RETURN NEW; END'");
            $this->db->query('CREATE TRIGGER choque_t INSTEAD OF UPDATE ON choque_vista FOR EACH ROW EXECUTE FUNCTION choque_guarda()');
            Articulos::$table = 'choque_vista';
            try {
                $this->assertSame([], $this->save(['nombre' => 'Luis', 'Ragnos_value_ant_nombre' => 'Uno']));
                $this->assertSame([], $this->dataset->modelo->errors);
                $this->assertSame('Luis', $this->row()['nombre']);
            } finally {
                $this->db->query('DROP VIEW choque_vista');
                $this->db->query('DROP FUNCTION choque_guarda()');
            }
        }

        /** La API sin valores anteriores guarda como siempre. */
        public function testRequestWithoutPreviousValuesIsNotChecked(): void
        {
            $this->other(['nombre' => 'Ana']);
            $this->dataset = new Articulos();
            $this->dataset->setEnableAudit(false);
            $this->setPost(['id' => '1', 'nombre' => 'Api', 'Ragnos_action' => 'update']);
            $this->dataset->modelo->processFormInput();

            $this->assertSame([], $this->dataset->modelo->conflicts);
            $this->assertSame('Api', $this->row()['nombre']);
        }
    }
}
