<?php

namespace App\Controllers\SeguridadLlaves {

    use Ragnos\Controllers\RDatasetController;

    /** Cada vendedor ve solo sus clientes: aquí, los de Ana. */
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

        public function _filters()
        {
            $this->modelo->builder()->where('vendedor', 'ana');
        }
    }

    /** Un catálogo que el usuario no puede leer. */
    final class Privados extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('llave_clientes');
            $this->setIdField('id');
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->setTableFields(['nombre']);
            $this->modelo->grantedActions = [];
        }
    }

    class Pedidos extends RDatasetController
    {
        public static mixed $default = null;
        public static string $rules = '';
        public static ?int $hookCliente = null;
        public static string $catalogo = 'SeguridadLlaves\Clientes';

        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('llave_pedidos');
            $this->setIdField('id');
            $this->addField('texto', ['label' => 'Texto', 'rules' => 'required']);
            $this->addField('cliente', ['label' => 'Cliente', 'rules' => self::$rules, 'default' => self::$default]);
            $this->addSearch('cliente', self::$catalogo);
            $this->setTableFields(['texto', 'cliente']);
        }

        public function _beforeInsert(&$data)
        {
            if (self::$hookCliente !== null) {
                $data['cliente'] = self::$hookCliente;
            }
        }
    }

    /** Redefine la regla: acepta cualquier cliente. */
    final class PedidosSinRegla extends Pedidos
    {
        public function _isSearchKeyVisible(string $fieldName, $key): bool
        {
            return true;
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\SeguridadLlaves\Pedidos;
    use App\Controllers\SeguridadLlaves\PedidosSinRegla;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Al guardar, la llave de un addSearch debe ser un registro que el
     * usuario ve en el otro dataset (su permiso de lectura y sus _filters).
     */
    final class SearchKeyScopeTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            $this->dropTables();
            $this->db->query('CREATE TABLE llave_clientes (' . self::autoIncrementPk('id') . ', nombre VARCHAR(40), vendedor VARCHAR(20))');
            $this->db->query('CREATE TABLE llave_pedidos (' . self::autoIncrementPk('id') . ', texto VARCHAR(40), cliente INTEGER)');
            $this->db->table('llave_clientes')->insertBatch([
                ['nombre' => 'Uno', 'vendedor' => 'ana'],
                ['nombre' => 'Dos', 'vendedor' => 'ana'],
                ['nombre' => 'Ajeno', 'vendedor' => 'luis'],
                ['nombre' => 'Otro ajeno', 'vendedor' => 'luis'],
            ]);
            // 1 = cliente visible; 2 = ya apuntaba a un cliente oculto (3).
            $this->db->table('llave_pedidos')->insertBatch([['texto' => 'a', 'cliente' => 1], ['texto' => 'b', 'cliente' => 3]]);
        }

        protected function tearDown(): void
        {
            Pedidos::$default     = null;
            Pedidos::$hookCliente = null;
            Pedidos::$rules       = '';
            Pedidos::$catalogo    = 'SeguridadLlaves\Clientes';
            $this->dropTables();
            parent::tearDown();
        }

        private function dropTables(): void
        {
            foreach (['llave_pedidos', 'llave_clientes'] as $t) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($t));
            }
        }

        /** @return array<string, string> errores */
        private function save(array $post, string $class = Pedidos::class): array
        {
            $dataset = new $class();
            $this->setPost($post);
            $dataset->modelo->processFormInput();

            return $dataset->modelo->errors;
        }

        /** Lo que envía el formulario web: texto visible, llave y valores anteriores. */
        private function form(int $id, string $texto, array $cliente, array $clienteAnt): array
        {
            return [
                'id' => (string) $id, 'Ragnos_value_ant_id' => (string) $id,
                'texto' => $texto, 'Ragnos_value_ant_texto' => $this->db->table('llave_pedidos')->where('id', $id)->get()->getRowArray()['texto'],
                'cliente' => $cliente[1], 'Ragnos_id_cliente' => (string) $cliente[0],
                'Ragnos_value_ant_cliente' => $clienteAnt[1], 'Ragnos_value_ant_Ragnos_id_cliente' => (string) $clienteAnt[0],
            ];
        }

        private function clienteDe(int $id): ?int
        {
            $v = $this->db->table('llave_pedidos')->where('id', $id)->get()->getRowArray()['cliente'];

            return $v === null ? null : (int) $v;
        }

        private function total(): int
        {
            return $this->db->table('llave_pedidos')->countAllResults();
        }

        public function testAltaConLlaveVisible(): void
        {
            $this->assertSame([], $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '2']));
            $this->assertSame(2, $this->clienteDe(3));
        }

        public function testAltaConLlaveOcultaOInexistenteSeRechazaIgual(): void
        {
            $hidden  = $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '3']);
            $missing = $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '999']);
            $text    = $this->save(['texto' => 'n', 'Ragnos_id_cliente' => 'abc']);

            $this->assertSame(['cliente'], array_keys($hidden));
            $this->assertStringContainsString('Cliente', $hidden['cliente']);
            $this->assertStringNotContainsString('Ragnos_search_key', $hidden['cliente']);
            $this->assertSame($hidden, $missing, 'El mensaje no revela si el registro existe');
            $this->assertSame($hidden, $text, 'Un texto en una clave numérica tampoco da un error del motor');
            $this->assertSame(2, $this->total());
        }

        public function testAltaSinLlave(): void
        {
            $this->assertSame([], $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '']));
            $this->assertNull($this->clienteDe(3));
        }

        public function testCambiarAUnaLlaveOcultaSeRechaza(): void
        {
            $errors = $this->save($this->form(1, 'z', [3, 'Ajeno'], [1, 'Uno']));

            $this->assertArrayHasKey('cliente', $errors);
            $this->assertSame(1, $this->clienteDe(1));
            $this->assertSame('a', $this->db->table('llave_pedidos')->where('id', 1)->get()->getRowArray()['texto']);
        }

        public function testEditarOtroCampoConservaLaLlaveOcultaQueYaTenia(): void
        {
            // El formulario la reenvía sin cambios.
            $this->assertSame([], $this->save($this->form(2, 'c', [3, 'Ajeno'], [3, 'Ajeno'])));
            // Una petición tipo API la reenvía con el registro completo.
            $this->assertSame([], $this->save(['id' => '2', 'texto' => 'd', 'cliente' => 'x', 'Ragnos_id_cliente' => '3']));

            $this->assertSame(3, $this->clienteDe(2));
            $this->assertSame('d', $this->db->table('llave_pedidos')->where('id', 2)->get()->getRowArray()['texto']);
        }

        public function testElValorAnteriorQueMandaElClienteNoCuenta(): void
        {
            // El registro 1 apunta al 1; el cliente finge otra llave anterior.
            $this->assertArrayHasKey('cliente', $this->save($this->form(1, 'z', [3, 'Ajeno'], [4, 'Otro ajeno'])));
            $this->assertSame(1, $this->clienteDe(1));

            // Si finge que ya tenía la 3, el campo cuenta como no cambiado: no se escribe.
            $this->save($this->form(1, 'z', [3, 'Ajeno'], [3, 'otro texto']));
            $this->assertSame(1, $this->clienteDe(1));
        }

        public function testCambiarEntreDosRegistrosConElMismoNombreSeGuarda(): void
        {
            $this->db->table('llave_clientes')->where('id', 2)->update(['nombre' => 'Uno']);

            $this->assertSame([], $this->save($this->form(1, 'z', [2, 'Uno'], [1, 'Uno'])));
            $this->assertSame(2, $this->clienteDe(1));
        }

        public function testVaciarLaLlaveSeGuardaComoNull(): void
        {
            $this->assertSame([], $this->save($this->form(1, 'z', ['', ''], [1, 'Uno'])));
            $this->assertNull($this->clienteDe(1));
        }

        public function testUnBuscadorDeSoloLecturaNoCambiaAunqueElTextoSeaIgual(): void
        {
            Pedidos::$rules = 'readonly';
            $this->assertArrayHasKey('cliente', $this->save($this->form(1, 'z', [2, 'Uno'], [1, 'Uno'])));
            $this->assertSame(1, $this->clienteDe(1));
        }

        public function testDeUnaOcultaAOtraOcultaSeRechazaYAUnaVisibleSeAcepta(): void
        {
            $this->assertArrayHasKey('cliente', $this->save($this->form(2, 'z', [4, 'Otro ajeno'], [3, 'Ajeno'])));
            $this->assertSame([], $this->save($this->form(2, 'z', [2, 'Dos'], [3, 'Ajeno'])));
            $this->assertSame(2, $this->clienteDe(2));
        }

        public function testSinPermisoDeLecturaEnElOtroDataset(): void
        {
            Pedidos::$catalogo = 'SeguridadLlaves\Privados';
            $this->assertArrayHasKey('cliente', $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '1']));
        }

        public function testElValorPorDefectoDelCampoSeAcepta(): void
        {
            Pedidos::$default = ['id' => 3, 'text' => 'Ajeno'];
            $this->assertSame([], $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '3']));
            $this->assertArrayHasKey('cliente', $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '4']));
        }

        public function testLoQuePoneUnHookNoSeRevisa(): void
        {
            Pedidos::$hookCliente = 3;
            $this->assertSame([], $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '1']));
            $this->assertSame(3, $this->clienteDe(3));
        }

        public function testUnaLlaveQueNoEsUnValorSimpleSeRechaza(): void
        {
            $this->assertArrayHasKey('cliente', $this->save(['texto' => 'n', 'Ragnos_id_cliente' => ['3']]));
            $this->assertSame(2, $this->total());
        }

        public function testElDatasetPuedeRedefinirLaRegla(): void
        {
            $this->assertSame([], $this->save(['texto' => 'n', 'Ragnos_id_cliente' => '3'], PedidosSinRegla::class));
        }
    }
}
