<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    class RestorableDataset extends RDatasetController
    {
        public static bool $soft = false;
        public static bool $writable = true;
        public static bool $fail = false;
        public static ?string $only = null;
        public static bool $strict = false;
        /** @var list<array> */
        public static array $restored = [];

        public function __construct()
        {
            parent::__construct();
            $this->setTableName('restaurables');
            $this->setIdField('id');
            $this->setAutoIncrement(true);
            $this->addField('nombre', ['label' => 'Nombre', 'rules' => 'required']);
            $this->addField('precio', ['label' => 'Precio', 'rules' => 'money']);
            $this->addField('clave', ['label' => 'Clave', 'type' => 'password']);
            $this->addField('padre', ['label' => 'Padre']);
            $this->addSearch('padre', 'RagnosTestFixtures\\RestorableDataset');
            if (self::$strict) {
                $this->addField('nombre', ['label' => 'Nombre', 'rules' => 'required|is_unique']);
                $this->addField('nota', ['label' => 'Nota', 'type' => 'htmltextarea']);
            }
            $this->setTableFields(['nombre', 'precio']);
            $this->setUseSoftDeletes(self::$soft);
            $this->setDeletedField('borrado');
            $this->setCanInsert(self::$writable);
            $this->setCanDelete(self::$writable);
        }

        public function _filters()
        {
            if (self::$only !== null) {
                $this->modelo->builder()->where('restaurables.nombre', self::$only);
            }
        }

        public function _beforeInsert(&$data)
        {
            $data['nombre'] = 'cambiado por el hook';
        }

        public function _afterRestore(array $record)
        {
            // $this->db existe, igual que en los demás ganchos
            $this->db->table('restaurables')->where('id', $record['id'])->countAllResults();
            self::$restored[] = $record;
            if (self::$fail) {
                raise('No se admite');
            }
        }
    }
}

namespace Tests\Ragnos\Audit {

    use App\Controllers\RagnosTestFixtures\RestorableDataset;
    use CodeIgniter\Config\Services;
    use Ragnos\Audit\AuditExplorer;
    use Ragnos\Audit\RecordRestorer;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /** Restaurar un registro borrado desde la bitácora, en todos los motores. */
    final class RecordRestorerTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->dropTables();
            $this->db->query('CREATE TABLE gen_audit_logs (' . self::autoIncrementPk('id') . ', user_id INTEGER NULL, table_name VARCHAR(100) NOT NULL, record_id VARCHAR(50) NOT NULL, action VARCHAR(10) NOT NULL, changes TEXT NULL, ip_address VARCHAR(45) NULL, user_agent TEXT NULL, created_at ' . $this->columnType('DATETIME') . ' NULL)');
            $this->db->query('CREATE TABLE restaurables (' . self::autoIncrementPk('id') . ', nombre VARCHAR(40) NOT NULL, precio DECIMAL(10,2), nota VARCHAR(40), padre INTEGER NULL, clave VARCHAR(100) NOT NULL, borrado ' . $this->columnType('DATETIME') . ' NULL)');
            foreach (['Ñandú "1"', 'Dos', 'Tres'] as $i => $name) {
                $this->db->table('restaurables')->insert(['nombre' => $name, 'precio' => 10.5 + $i, 'nota' => $i === 0 ? null : 'nota', 'clave' => 'hash' . $i]);
            }
            RestorableDataset::$soft     = false;
            RestorableDataset::$writable = true;
            RestorableDataset::$fail     = false;
            RestorableDataset::$only     = null;
            RestorableDataset::$strict   = false;
            RestorableDataset::$restored = [];
        }

        protected function tearDown(): void
        {
            $this->dropTables();
            Services::reset(true);
            parent::tearDown();
        }

        private function dropTables(): void
        {
            foreach (['gen_audit_logs', 'restaurables'] as $table) {
                $this->db->query('DROP TABLE IF EXISTS ' . $table);
            }
        }

        private function delete(int $id): int
        {
            $dataset = new RestorableDataset();
            $this->assertTrue($dataset->modelo->performDelete($id), implode(' ', $dataset->modelo->errors));

            return (int) $this->db->table('gen_audit_logs')->selectMax('id', 'n')->get()->getRow()->n;
        }

        private function row(int $id): ?array
        {
            return $this->db->table('restaurables')->where('id', $id)->get()->getRowArray();
        }

        public function testTheRecordComesBackWithItsKeyAndValues(): void
        {
            $before = $this->row(2);
            $audit  = $this->delete(2);
            $this->assertNull($this->row(2));
            $this->assertTrue((new AuditExplorer($this->db))->search([])['rows'][0]['restorable']);

            $result = (new RecordRestorer($this->db))->restore($audit);
            $this->assertTrue($result['ok'], $result['message']);
            $this->assertMatchesRegularExpression('/clave|ragnos_restore_masked/i', $result['message'], 'Avisa qué valor no guarda la bitácora');

            $after = $this->row(2);
            $this->assertNotSame($before['clave'], $after['clave']);
            $this->assertStringStartsWith('!', $after['clave'], 'Ninguna contraseña lo produce');
            unset($before['clave'], $after['clave']);
            $this->assertEquals($before, $after, 'Los hooks de alta no lo cambian');
            $this->assertCount(1, RestorableDataset::$restored);

            $rows = (new AuditExplorer($this->db))->search([])['rows'];
            $this->assertSame('INSERT', $rows[0]['action']);
            $this->assertSame($audit, $rows[0]['restored_from']);
            $this->assertFalse($rows[1]['restorable'], 'Ya volvió');
            $this->assertStringNotContainsString($this->row(2)['clave'], (string) $rows[0]['changes']);
        }

        public function testAnExistingKeyIsNeverOverwritten(): void
        {
            $audit = $this->delete(3);
            $this->assertTrue((new RecordRestorer($this->db))->restore($audit)['ok']);
            $this->db->table('restaurables')->where('id', 3)->update(['nombre' => 'otro']);

            $result = (new RecordRestorer($this->db))->restore($audit);
            $this->assertFalse($result['ok']);
            $this->assertSame('otro', $this->row(3)['nombre']);
        }

        public function testOnlyTheLatestDeletionCanBeRestored(): void
        {
            $old = $this->delete(3);
            $this->assertTrue((new RecordRestorer($this->db))->restore($old)['ok']);
            $this->db->table('restaurables')->where('id', 3)->update(['nombre' => 'corregido']);
            $new = $this->delete(3);

            $this->assertFalse((new RecordRestorer($this->db))->restore($old)['ok'], 'Volvería con datos viejos');
            $this->assertNull($this->row(3));
            $this->assertTrue((new RecordRestorer($this->db))->restore($new)['ok']);
            $this->assertSame('corregido', $this->row(3)['nombre']);
        }

        public function testAUniqueValueTakenMeanwhileIsNotRepeated(): void
        {
            foreach ([false, true] as $soft) {
                RestorableDataset::$strict = true;
                RestorableDataset::$soft   = $soft;
                $id                        = $soft ? 2 : 1;
                $name                      = $this->row($id)['nombre'];
                $audit                     = $this->delete($id);
                $this->db->table('restaurables')->insert(['nombre' => $name, 'clave' => 'x']);
                $other = (int) $this->db->table('restaurables')->selectMax('id', 'n')->get()->getRow()->n;

                $result = (new RecordRestorer($this->db))->restore($audit);
                $this->assertFalse($result['ok']);
                $this->assertStringContainsString('Nombre', $result['message']);
                $this->assertSame($soft, ($this->row($id)['borrado'] ?? null) !== null, 'Sigue borrado');

                $this->db->table('restaurables')->where('id', $other)->delete();
                $this->assertTrue((new RecordRestorer($this->db))->restore($audit)['ok']);
            }
        }

        public function testRichTextComesBackClean(): void
        {
            $this->db->table('restaurables')->where('id', 2)->update(['nota' => '<b>a</b><img src=x onerror=y>']);
            RestorableDataset::$strict = true;
            $this->assertTrue((new RecordRestorer($this->db))->restore($this->delete(2))['ok']);
            $this->assertStringContainsString('<b>a</b>', $this->row(2)['nota']);
            $this->assertStringNotContainsString('onerror', $this->row(2)['nota']);
        }

        public function testSoftDeleteOnlyRemovesTheMark(): void
        {
            RestorableDataset::$soft = true;
            $audit                   = $this->delete(1);
            $this->assertNotNull($this->row(1)['borrado']);

            $result = (new RecordRestorer($this->db))->restore($audit);
            $this->assertTrue($result['ok'], $result['message']);
            $this->assertNull($this->row(1)['borrado']);
            $this->assertSame('hash0', $this->row(1)['clave'], 'La fila conservaba su valor');
        }

        public function testAHookCanRejectItAndNothingIsSaved(): void
        {
            $audit                   = $this->delete(1);
            RestorableDataset::$fail = true;
            $result                  = (new RecordRestorer($this->db))->restore($audit);
            $this->assertFalse($result['ok']);
            $this->assertStringContainsString('No se admite', $result['message']);
            $this->assertNull($this->row(1));
            $this->assertSame(1, $this->db->table('gen_audit_logs')->countAllResults());
        }

        public function testWhatTheFiltersHideIsNotRestored(): void
        {
            $audit                   = $this->delete(2);
            RestorableDataset::$only = 'Tres';
            $this->assertFalse((new RecordRestorer($this->db))->restore($audit)['ok']);
            $this->assertNull($this->row(2), 'Se deshace');

            RestorableDataset::$only = 'Dos';
            $this->assertTrue((new RecordRestorer($this->db))->restore($audit)['ok']);
        }

        public function testAMissingRelatedRecordIsReported(): void
        {
            $this->db->table('restaurables')->where('id', 2)->update(['padre' => 1]);
            $child = $this->delete(2);
            $this->delete(1);

            $result = (new RecordRestorer($this->db))->restore($child);
            $this->assertTrue($result['ok'], $result['message']);
            $this->assertStringContainsString(lang('Ragnos.Ragnos_restore_dangling', ['padre']), $result['message']);
            $this->assertEquals(1, $this->row(2)['padre'], 'El valor vuelve tal como estaba');

            $this->db->table('restaurables')->insert(['nombre' => 'Hija', 'clave' => 'x', 'padre' => 3]);
            $id = (int) $this->db->table('restaurables')->selectMax('id', 'n')->get()->getRow()->n;
            $this->assertStringNotContainsString('padre', strtolower((new RecordRestorer($this->db))->restore($this->delete($id))['message']));
        }

        public function testABinaryValueDoesNotLoseTheRestOfTheCopy(): void
        {
            if ($this->db->getPlatform() !== 'SQLite3') {
                $this->markTestSkipped('Los demás motores no admiten bytes sueltos en una columna de texto');
            }
            $this->db->query("UPDATE restaurables SET nota = CAST(x'FFD8FF00' AS TEXT) WHERE id = 2");
            $result = (new RecordRestorer($this->db))->restore($this->delete(2));
            $this->assertTrue($result['ok'], $result['message']);
            $this->assertStringContainsString('nota', $result['message'], 'Avisa qué valor falta');
            $this->assertSame('Dos', $this->row(2)['nombre']);
            $this->assertNull($this->row(2)['nota']);
        }

        public function testPermissionAndUnusableEntries(): void
        {
            $audit                       = $this->delete(1);
            RestorableDataset::$writable = false;
            $this->assertFalse((new RecordRestorer($this->db))->restore($audit)['ok']);
            $this->assertNull($this->row(1));

            $insert = ['user_id' => 1, 'record_id' => '9'];
            $this->db->table('gen_audit_logs')->insert($insert + ['table_name' => 'restaurables', 'action' => 'UPDATE', 'changes' => '{"nombre":{"old":"a","new":"b"}}']);
            $this->assertFalse((new RecordRestorer($this->db))->restore($audit + 1)['ok'], 'Solo las bajas');
            $this->db->table('gen_audit_logs')->insert($insert + ['table_name' => 'gen_audit_logs', 'action' => 'DELETE', 'changes' => json_encode(['deleted_data' => ['id' => 9], 'dataset' => RestorableDataset::class])]);
            $this->assertFalse((new RecordRestorer($this->db))->restore($audit + 2)['ok'], 'La tabla debe ser la del dataset');
            $this->assertFalse((new RecordRestorer($this->db))->restore(99999)['ok']);
        }
    }
}
