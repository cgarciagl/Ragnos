<?php

namespace App\Controllers\LlaveNueva {

    use Ragnos\Controllers\RDatasetController;

    final class Clientes extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('llave_clientes');
            $this->setIdField('id');
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->setTableFields(['nombre']);
        }
    }

    final class Ordenes extends RDatasetController
    {
        /** @var array<string, mixed> */
        public static array $seen = [];

        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('llave_ordenes');
            $this->setIdField('id');
            $this->addField('cliente', ['label' => 'Cliente']);
            $this->addSearch('cliente', 'LlaveNueva\\Clientes');
            $this->addField('estado', ['label' => 'Estado']);
            $this->setTableFields(['estado']);
        }

        private function look(): void
        {
            self::$seen = ['new' => newValue('cliente'), 'old' => oldValue('cliente'), 'changed' => fieldHasChanged('cliente')];
        }

        public function _beforeInsert(&$data)
        {
            $this->look();
        }

        public function _beforeUpdate(&$data)
        {
            $this->look();
            if (oldValue('estado') === 'cerrada' && fieldHasChanged('estado')) {
                raise('No se reabre.');
            }
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\LlaveNueva\Ordenes;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * El formulario web manda el texto de un campo addSearch y su llave. En los
     * hooks newValue() es lo que se guarda, la llave, como en la API.
     */
    final class SearchFieldNewValueTest extends RagnosTestCase
    {
        use RequestSimulator;

        private const TABLES = ['llave_ordenes', 'llave_clientes'];

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            Ordenes::$seen = [];
            $this->dropTables();
            $this->db->query('CREATE TABLE llave_clientes (' . self::autoIncrementPk('id') . ', nombre VARCHAR(20))');
            $this->db->query('CREATE TABLE llave_ordenes (' . self::autoIncrementPk('id') . ', cliente INT, estado VARCHAR(10))');
            foreach (['Ana', 'Luis'] as $name) {
                $this->db->table('llave_clientes')->insert(['nombre' => $name]);
            }
            $this->db->table('llave_ordenes')->insert(['cliente' => 1, 'estado' => 'cerrada']);
        }

        protected function tearDown(): void
        {
            $this->dropTables();
            $this->resetRequest();
            parent::tearDown();
        }

        private function dropTables(): void
        {
            foreach (self::TABLES as $table) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($table));
            }
        }

        /** @return array<string, string> errores */
        private function save(array $post): array
        {
            $dataset = new Ordenes();
            $this->setPost($post);
            $dataset->modelo->processFormInput();

            return $dataset->modelo->errors;
        }

        /** Lo que manda el formulario web al editar la orden 1. */
        private function form(array $changes = []): array
        {
            return $changes + [
                'id' => '1', 'Ragnos_value_ant_id' => '1',
                'cliente' => 'Ana', 'Ragnos_value_ant_cliente' => 'Ana',
                'Ragnos_id_cliente' => '1', 'Ragnos_value_ant_Ragnos_id_cliente' => '1',
                'estado' => 'cerrada', 'Ragnos_value_ant_estado' => 'cerrada',
            ];
        }

        public function testEnUnAltaEsLaLlave(): void
        {
            $this->assertSame([], $this->save(['cliente' => 'Luis', 'Ragnos_id_cliente' => '2', 'estado' => 'abierta']));
            $this->assertSame('2', (string) Ordenes::$seen['new']);
            $this->assertSame(2, (int) $this->db->table('llave_ordenes')->where('estado', 'abierta')->get()->getRow()->cliente);
        }

        public function testAlEditarEsLaLlaveNueva(): void
        {
            $this->assertSame([], $this->save($this->form(['cliente' => 'Luis', 'Ragnos_id_cliente' => '2'])));
            $this->assertSame(['new' => '2', 'old' => '1', 'changed' => true], array_map(static fn ($v) => is_bool($v) ? $v : (string) $v, Ordenes::$seen));
        }

        public function testUnRegistroSinCambiosNoCambiaDeCliente(): void
        {
            $this->db->table('llave_ordenes')->where('id', 1)->update(['estado' => 'abierta']);
            $this->assertSame([], $this->save($this->form(['Ragnos_value_ant_estado' => 'abierta', 'estado' => 'lista'])));
            $this->assertSame(['new' => '1', 'old' => '1', 'changed' => false], array_map(static fn ($v) => is_bool($v) ? $v : (string) $v, Ordenes::$seen));
        }

        /** Un Ragnos_id_ en un campo que no es addSearch lo inventó el cliente. */
        public function testUnaLlaveInventadaNoEscondeElCambio(): void
        {
            $forged = ['estado' => 'abierta', 'Ragnos_id_estado' => 'cerrada', 'Ragnos_value_ant_Ragnos_id_estado' => 'cerrada'];
            $this->assertSame('No se reabre.', $this->save($this->form($forged))['general_error'] ?? null);
            $this->assertSame('cerrada', $this->db->table('llave_ordenes')->where('id', 1)->get()->getRow()->estado);
        }
    }
}
