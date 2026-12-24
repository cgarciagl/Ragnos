<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    final class PedidosBulk extends RDatasetController
    {
        public array $visibleOnly = [];

        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('pedidosBulk');
            $this->setIdField('id');
            $this->setAutoIncrement(true);
            $this->addField('cliente', ['label' => 'Cliente', 'rules' => 'required']);
            $this->addField('estado', ['label' => 'Estado', 'type' => 'dropdown', 'options' => ['N' => 'Nuevo', 'E' => 'Enviado', 'C' => 'Cancelado']]);
            $this->addField('total', ['label' => 'Total', 'rules' => 'money']);
            $this->setTableFields(['cliente', 'estado', 'total']);
            $this->addBulkAction('enviar', 'Marcar enviado', 'enviar', ['icon' => 'bi-truck', 'confirm' => '¿Enviar {0}?']);
        }

        public function enviar($id, array $pedido)
        {
            if ($pedido['estado'] === 'C') {
                return 'Cancelado';
            }
            $this->db->table('pedidosBulk')->where('id', $id)->update(['estado' => 'E']);
            if ($pedido['cliente'] === 'BOOM') {
                raise('Falla después de escribir');
            }

            return null;
        }

        public function _beforeDelete()
        {
            if (oldValue('estado') === 'E') {
                raise('Un pedido enviado no se borra');
            }
        }

        public function _filters(): void
        {
            if ($this->visibleOnly !== []) {
                $this->modelo->builder()->whereIn('pedidosBulk.id', $this->visibleOnly);
            }
        }
    }
}

namespace Tests\Ragnos\Controllers {

    use App\Controllers\RagnosTestFixtures\PedidosBulk;
    use CodeIgniter\Config\Services;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Acciones masivas (setBulkActions / addBulkAction / acción bulk) en los
     * tres motores: cada fila en su transacción, filtros de fila y resumen.
     */
    final class BulkActionsTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->dropTable();
            $this->db->query('CREATE TABLE ' . $this->db->escapeIdentifiers('pedidosBulk') . ' (' . self::autoIncrementPk('id') . ', cliente VARCHAR(40) NOT NULL, estado VARCHAR(1), total DECIMAL(10,2))');
            $this->insertMultiple('pedidosBulk', [
                ['cliente' => 'Ana', 'estado' => 'N', 'total' => 10],
                ['cliente' => 'Beto', 'estado' => 'C', 'total' => 20],
                ['cliente' => 'BOOM', 'estado' => 'N', 'total' => 30],
                ['cliente' => 'Dora', 'estado' => 'E', 'total' => 1234.5],
            ]);
        }

        protected function tearDown(): void
        {
            $this->dropTable();
            parent::tearDown();
        }

        private function dropTable(): void
        {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('pedidosBulk'));
        }

        private function controller(): PedidosBulk
        {
            // bulk() solo responde a métodos inseguros (POST/...), nunca GET.
            Services::injectMock('request', Services::incomingrequest(null, false)->withMethod('POST'));
            $controller = new PedidosBulk();
            $controller->initController(Services::request(), Services::response(), Services::logger());

            return $controller;
        }

        private function call(array $post, ?PedidosBulk $controller = null): array
        {
            $this->setPost($post);
            $response = ($controller ?? $this->controller())->bulk();

            return json_decode((string) $response->getBody(), true);
        }

        private function estados(): array
        {
            $rows = $this->db->table('pedidosBulk')->orderBy('id')->get()->getResultArray();

            return array_column($rows, 'estado', 'cliente');
        }

        public function testAvailableActionsDependOnPermissions(): void
        {
            $controller = $this->controller();
            $this->assertSame(['delete', 'export', 'enviar'], array_keys($controller->bulkActions()));
            $this->assertSame('¿Enviar {0}?', $controller->bulkActions()['enviar']['confirm']);

            $controller->setCanDelete(false);
            $this->assertSame(['export', 'enviar'], array_keys($controller->bulkActions()));

            $plain = $this->controller();
            $plain->modelo->bulkActions = false;
            $this->assertSame([], $plain->bulkActions());

            $this->expectException(\InvalidArgumentException::class);
            $controller->addBulkAction('delete', 'Otro borrar', static fn () => null);
        }

        public function testCustomActionRunsEachRowInItsOwnTransaction(): void
        {
            $result = $this->call(['Ragnos_bulk_action' => 'enviar', 'ids' => ['1', '2', '3', '99']]);

            $this->assertSame('error', $result['result']);
            $this->assertSame(4, $result['total']);
            $this->assertSame(1, $result['done']);
            $messages = array_column($result['errors'], 'message', 'id');
            $this->assertSame('Cancelado', $messages['2']);
            $this->assertSame('Falla después de escribir', $messages['3']);
            $this->assertArrayHasKey('99', $messages);

            // Ana se envió; el update de BOOM se deshizo por el raise().
            $this->assertSame(['Ana' => 'E', 'Beto' => 'C', 'BOOM' => 'N', 'Dora' => 'E'], $this->estados());
        }

        public function testBulkDeleteUsesHooksAndReportsEachRow(): void
        {
            $result = $this->call(['Ragnos_bulk_action' => 'delete', 'ids' => json_encode([1, 4])]);

            $this->assertSame(1, $result['done']);
            $this->assertSame([['id' => '4', 'message' => 'Un pedido enviado no se borra']], $result['errors']);
            $this->assertSame(['Beto', 'BOOM', 'Dora'], array_keys($this->estados()));
        }

        public function testRowFiltersLimitTheSelection(): void
        {
            $controller              = $this->controller();
            $controller->visibleOnly = [2, 3];

            $result = $this->call(['Ragnos_bulk_action' => 'delete', 'ids' => ['1', '2']], $controller);

            $this->assertSame(1, $result['done']);
            $this->assertSame('1', $result['errors'][0]['id']);
            $this->assertArrayHasKey('Ana', $this->estados(), 'Un registro oculto por _filters() no se borra');
        }

        public function testExportReturnsGridColumnsOfTheSelectedRows(): void
        {
            $_SERVER['HTTP_ACCEPT'] = 'application/json';
            $result = $this->call(['Ragnos_bulk_action' => 'export', 'ids' => ['2', '4']]);

            $this->assertSame('ok', $result['result']);
            $this->assertSame(2, $result['total']);
            $this->assertSame(['Cliente', 'Estado', 'Total'], array_keys($result['data'][0]));
            $clientes = array_column($result['data'], 'Cliente');
            sort($clientes);
            $this->assertSame(['Beto', 'Dora'], $clientes);
            $this->assertContains('Cancelado', array_column($result['data'], 'Estado'));
        }

        public function testInvalidRequestsAreRejected(): void
        {
            $this->assertSame('error', $this->call(['Ragnos_bulk_action' => 'nada', 'ids' => ['1']])['result']);
            $this->assertSame('error', $this->call(['Ragnos_bulk_action' => 'enviar', 'ids' => []])['result']);

            $controller                       = $this->controller();
            $controller->modelo->bulkActions  = false;
            $result                           = $this->call(['Ragnos_bulk_action' => 'delete', 'ids' => ['1']], $controller);
            $this->assertSame('error', $result['result']);
            $this->assertArrayHasKey('Ana', $this->estados());
        }
    }
}
