<?php

namespace App\Controllers\ValorAnterior {

    use Ragnos\Controllers\RDatasetController;

    final class Facturas extends RDatasetController
    {
        /** @var list<string> */
        public static array $changed = [];
        /** @var array<string, mixed> */
        public static array $seen = [];

        public function __construct()
        {
            parent::__construct();
            $this->setTableName('ant_facturas');
            $this->setIdField('id');
            $this->addField('concepto', ['label' => 'Concepto']);
            $this->addField('estado', ['label' => 'Estado']);
            $this->addField('folio', ['label' => 'Folio', 'rules' => 'readonly']);
            $this->addField('saldo', ['label' => 'Saldo', 'rules' => 'disabled|money']);
            $this->addField('origen', ['label' => 'Origen', 'rules' => 'readonly', 'default' => 'web']);
            $this->addField('fecha', ['label' => 'Fecha', 'type' => 'datetime']);
            $this->addField('clave', ['label' => 'Clave', 'type' => 'password']);
            $this->setTableFields(['concepto']);
            $this->addBulkAction('cerrar', 'Cerrar', 'cerrarUna');
            $this->addBulkAction('abrir', 'Abrir', 'abrirUna');
        }

        public function _beforeUpdate(&$data)
        {
            self::$seen = ['old' => oldValue('estado'), 'new' => newValue('estado'), 'clave' => oldValue('clave'), 'id' => oldValue('id')];
            if (oldValue('estado') === 'cerrada') {
                raise('Factura cerrada');
            }
        }

        public function _afterUpdate()
        {
            foreach (['concepto', 'estado', 'folio', 'saldo', 'origen', 'fecha', 'clave'] as $field) {
                if (fieldHasChanged($field)) {
                    self::$changed[] = $field;
                }
            }
        }

        protected function cerrarUna($id)
        {
            db_connect()->table('ant_facturas')->where('id', $id)->update(['estado' => 'cerrada']);
        }

        public function abrirUna($id)
        {
        }

        public function resumen()
        {
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\ValorAnterior\Facturas;
    use CodeIgniter\Config\Services;
    use CodeIgniter\Exceptions\PageNotFoundException;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * El formulario manda el valor anterior de cada campo (Ragnos_value_ant_),
     * y eso lo puede alterar cualquiera. Ni los hooks, ni la bitácora, ni los
     * campos de solo lectura deben depender de él.
     */
    final class TrustedOldValueTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('ant_facturas'));
            $this->db->query('CREATE TABLE ant_facturas (' . self::autoIncrementPk('id') . ', concepto VARCHAR(50), estado VARCHAR(20), folio VARCHAR(20), saldo DECIMAL(10,2), origen VARCHAR(20), fecha VARCHAR(30), clave VARCHAR(80))');
            $this->db->table('ant_facturas')->insert(['concepto' => 'Renta', 'estado' => 'cerrada', 'folio' => 'F-1', 'saldo' => 100, 'origen' => null, 'fecha' => '2026-01-05 10:30:00', 'clave' => 'hash']);
            Facturas::$changed = [];
            Facturas::$seen    = [];
        }

        protected function tearDown(): void
        {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('ant_facturas'));
            $this->resetRequest();
            Services::resetSingle('router');
            parent::tearDown();
        }

        /** Lo que envía el formulario web sin tocar nada, más $changes. */
        private function save(array $changes, bool $conflictCheck = true): Facturas
        {
            $dataset = new Facturas();
            $dataset->setEnableAudit(false);
            $dataset->setConflictCheck($conflictCheck);
            $this->setPost($changes + [
                'Ragnos_action' => 'update',
                'id'            => '1', 'Ragnos_value_ant_id' => '1',
                'concepto'      => 'Renta', 'Ragnos_value_ant_concepto' => 'Renta',
                'estado'        => 'cerrada', 'Ragnos_value_ant_estado' => 'cerrada',
                'folio'         => 'F-1', 'Ragnos_value_ant_folio' => 'F-1',
                'Ragnos_value_ant_saldo' => '100.00', // deshabilitado: el navegador no manda su valor
                'origen'        => 'web', 'Ragnos_value_ant_origen' => 'web',
                'fecha'         => '2026-01-05 10:30', 'Ragnos_value_ant_fecha' => '2026-01-05 10:30',
                'clave'         => '', 'Ragnos_value_ant_clave' => '',
            ]);
            $dataset->modelo->processFormInput();

            return $dataset;
        }

        private function row(): array
        {
            return $this->db->table('ant_facturas')->where('id', 1)->get()->getRowArray();
        }

        public function testFalsifiedPreviousValueDoesNotSkipAHookRule(): void
        {
            $dataset = $this->save(['concepto' => 'Otro', 'estado' => 'abierta', 'Ragnos_value_ant_estado' => 'abierta']);

            $this->assertNotSame([], $dataset->modelo->errors);
            $this->assertSame('Renta', $this->row()['concepto']);
            $this->assertSame('cerrada', Facturas::$seen['old']);
            $this->assertSame('cerrada', Facturas::$seen['new'], 'Un campo que no se guarda expone lo que hay en la base.');
        }

        /** MySQL convierte "1abc" en 1: un hook que protege al registro 1 debe ver el 1. */
        public function testLooseKeyStillIdentifiesTheRecord(): void
        {
            $dataset = $this->save(['concepto' => 'Otro', 'id' => '1abc', 'Ragnos_value_ant_id' => '1abc']);

            $this->assertNotSame([], $dataset->modelo->errors);
            $this->assertSame('Renta', $this->row()['concepto']);
            if ($this->db->DBDriver === 'MySQLi') {
                $this->assertEquals(1, Facturas::$seen['id']);
            }
        }

        public function testOnlyEditedFieldsCountAsChanged(): void
        {
            $this->db->table('ant_facturas')->where('id', 1)->update(['estado' => 'abierta']);
            $dataset = $this->save(['concepto' => 'Otro', 'estado' => 'abierta', 'Ragnos_value_ant_estado' => 'abierta']);

            $this->assertSame([], $dataset->modelo->errors);
            $this->assertSame(['concepto'], Facturas::$changed);
            $this->assertSame('', Facturas::$seen['clave'], 'El hash no sale a los hooks.');
            $row = $this->row();
            $this->assertSame('Otro', $row['concepto']);
            $this->assertEquals(100, $row['saldo'], 'Un campo deshabilitado no se borra al guardar.');
            $this->assertSame('hash', $row['clave']);
        }

        /** @return iterable<string, array{array<string, mixed>, bool}> */
        public static function lockedFieldAttacks(): iterable
        {
            yield 'readonly sin valor anterior' => [['folio' => '', 'Ragnos_value_ant_folio' => null], true];
            yield 'readonly con anterior como arreglo' => [['folio' => 'F-9', 'Ragnos_value_ant_folio' => ['x']], true];
            yield 'readonly con anterior equivalente' => [['folio' => '5', 'Ragnos_value_ant_folio' => '5.0'], false];
            yield 'disabled' => [['saldo' => '0', 'Ragnos_value_ant_saldo' => '100.00'], true];
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('lockedFieldAttacks')]
        public function testLockedFieldsCannotBeWritten(array $changes, bool $conflictCheck): void
        {
            $this->db->table('ant_facturas')->where('id', 1)->update(['estado' => 'abierta']);
            $dataset = $this->save(array_filter($changes, static fn ($v) => $v !== null) + ['estado' => 'abierta', 'Ragnos_value_ant_estado' => 'abierta'], $conflictCheck);

            $row = $this->row();
            $this->assertSame('F-1', $row['folio']);
            $this->assertEquals(100, $row['saldo']);
            $this->assertNotSame([], $dataset->modelo->errors);
        }

        public function testInsertCannotFillLockedFields(): void
        {
            $post = [
                'Ragnos_action' => 'insert', 'concepto' => 'Nueva', 'Ragnos_value_ant_concepto' => '',
                'origen'        => 'falso', 'Ragnos_value_ant_origen' => 'falso',
            ];
            $dataset = new Facturas();
            $dataset->setEnableAudit(false);
            $this->setPost($post);
            $dataset->modelo->processFormInput();
            $this->assertSame([], $dataset->modelo->errors);
            $this->assertSame('web', $this->db->table('ant_facturas')->where('concepto', 'Nueva')->get()->getRowArray()['origen'], 'Se guarda el valor por defecto.');

            $this->setPost(['concepto' => 'Dos', 'folio' => 'F-77', 'Ragnos_value_ant_folio' => 'F-77'] + $post);
            $dataset = new Facturas();
            $dataset->setEnableAudit(false);
            $dataset->modelo->processFormInput();
            $this->assertArrayHasKey('folio', $dataset->modelo->errors);
            $this->assertSame(0, $this->db->table('ant_facturas')->where('concepto', 'Dos')->countAllResults());
        }

        public function testUrlOnlyReachesActionsAndOwnMethods(): void
        {
            $dataset = new Facturas();
            foreach (['index', 'getformdata', 'savedFilters', 'bulk', 'resumen'] as $method) {
                $this->assertTrue($dataset->_isRoutable($method), $method);
            }
            foreach (['cerrarUna', 'abrirUna', 'ABRIRUNA', 'probeDataset', 'setTableName', 'findForClient', 'performDelete'] as $method) {
                $this->assertFalse($dataset->_isRoutable($method), $method);
            }

            $router = $this->createMock(\CodeIgniter\Router\Router::class);
            $router->method('controllerName')->willReturn('\\' . Facturas::class);
            $router->method('methodName')->willReturn('abrirUna');
            Services::injectMock('router', $router);
            $this->expectException(PageNotFoundException::class);
            $dataset->initController(service('request'), service('response'), service('logger'));
        }

        public function testBulkActionRunsAProtectedMethod(): void
        {
            $this->db->table('ant_facturas')->where('id', 1)->update(['estado' => 'abierta']);
            $dataset = new Facturas();
            $dataset->setEnableAudit(false);

            $this->assertNull($dataset->modelo->runBulkRow('cerrar', 1, $dataset->modelo->customBulkActions['cerrar']['handler']));
            $this->assertSame('cerrada', $this->row()['estado']);
        }

        /** PostgreSQL, Oracle, Firebird y SQL Server fallan al comparar "abc" con una llave numérica. */
        public function testAnIdOfAnotherTypeIsJustNotFound(): void
        {
            $dataset = new Facturas();
            $this->assertFalse($dataset->_isRecordVisible('abc'));
        }
    }
}
