<?php

namespace App\Controllers\SeguridadMaestro {

    use Ragnos\Controllers\RDatasetController;

    /** Maestro con fila por dueño: cada usuario ve solo lo suyo. */
    final class Pedidos extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('seg_pedidos');
            $this->setIdField('id');
            $this->addField('dueno', ['label' => 'Dueño']);
            $this->setDetailsController('SeguridadMaestro\Renglones');
        }

        public function _filters()
        {
            $this->modelo->builder()->where('dueno', 'ana');
        }
    }

    final class Renglones extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('seg_renglones');
            $this->setIdField('id');
            $this->addField('pedido', ['label' => 'Pedido', 'type' => 'hidden', 'default' => $this->master]);
            $this->addField('texto', ['label' => 'Texto']);
            $this->setTableFields(['texto']);
        }

        public function _filters()
        {
            $this->modelo->builder()->where('pedido', $this->master);
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\SeguridadMaestro\Renglones;
    use CodeIgniter\Config\Services;
    use Ragnos\Controllers\RDatasetController;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Maestro-detalle: el Ragnos_master que manda el cliente debe ser un
     * registro que el usuario puede ver en el maestro.
     */
    final class MasterDetailScopeTest extends RagnosTestCase
    {
        use RequestSimulator;

        private array $dirs = [];

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            foreach (['seg_renglones', 'seg_pedidos'] as $t) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($t));
            }
            $this->db->query('CREATE TABLE seg_pedidos (' . self::autoIncrementPk('id') . ', dueno VARCHAR(20))');
            $this->db->query('CREATE TABLE seg_renglones (' . self::autoIncrementPk('id') . ', pedido INTEGER, texto VARCHAR(50))');
            $this->db->table('seg_pedidos')->insertBatch([['dueno' => 'ana'], ['dueno' => 'luis']]); // 1 = de Ana, 2 = ajeno
            $this->db->table('seg_renglones')->insertBatch([['pedido' => 1, 'texto' => 'mío'], ['pedido' => 2, 'texto' => 'ajeno']]);
            RDatasetController::useMastersMap(['seguridadmaestro\renglones' => ['SeguridadMaestro\Pedidos']]);
        }

        protected function tearDown(): void
        {
            RDatasetController::useMastersMap(null);
            foreach (['seg_renglones', 'seg_pedidos'] as $t) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($t));
            }
            Services::reset(true);
            parent::tearDown();
        }

        private function detail(string $master): Renglones
        {
            $this->setRequest(['Ragnos_master' => $master], ['Ragnos_master' => $master]);

            return new Renglones();
        }

        public function testLeeLosRenglonesDeUnMaestroVisible(): void
        {
            $detail = $this->detail('1');
            $this->assertTrue($detail->_isMasterVisible());
            $this->assertSame(['1'], $detail->_visibleKeys());
        }

        public function testUnMaestroOcultoNoDejaVerNiTocarSusRenglones(): void
        {
            $detail = $this->detail('2');
            $this->assertFalse($detail->_isMasterVisible());
            $this->assertSame([], $detail->_visibleKeys(), 'El renglón 2 pertenece a un pedido que el usuario no ve');
            $this->assertFalse($detail->_isRecordVisible('2'));
            $this->assertSame('2', getInputValue('Ragnos_master'), 'La sonda no cambia el maestro de la petición');
        }

        public function testNoSeAgreganRenglonesAUnMaestroOculto(): void
        {
            $detail = $this->detail('2');
            $detail->modelo->completeFieldList();
            $this->setPost(['Ragnos_master' => '2', 'pedido' => '2', 'texto' => 'intruso']);
            $detail->modelo->processFormInput();

            $this->assertArrayHasKey('general_error', $detail->modelo->errors);
            $this->assertSame(0, $this->db->table('seg_renglones')->where('texto', 'intruso')->countAllResults());
        }

        public function testNoSeCuelgaUnRenglonDeOtroMaestro(): void
        {
            // Maestro visible (1), pero la llave foránea oculta apunta al ajeno (2).
            $detail = $this->detail('1');
            $detail->modelo->completeFieldList();
            $this->setPost(['Ragnos_master' => '1', 'pedido' => '2', 'texto' => 'colado']);
            $detail->modelo->processFormInput();

            $this->assertArrayHasKey('general_error', $detail->modelo->errors);
            $this->assertSame(0, $this->db->table('seg_renglones')->where('texto', 'colado')->countAllResults());
        }

        public function testElRenglonSeAgregaEnSuMaestro(): void
        {
            $detail = $this->detail('1');
            $detail->modelo->completeFieldList();
            $this->setPost(['Ragnos_master' => '1', 'pedido' => '1', 'texto' => 'nuevo']);
            $detail->modelo->processFormInput();

            $this->assertSame([], $detail->modelo->errors);
            $this->assertSame(1, $this->db->table('seg_renglones')->where('texto', 'nuevo')->countAllResults());
        }

        public function testMapaDeDetallesLeidoDelCodigo(): void
        {
            $dir = sys_get_temp_dir() . '/ragnos-md-' . bin2hex(random_bytes(4));
            mkdir($dir . '/Tienda', 0777, true);
            $this->dirs[] = $dir;
            file_put_contents($dir . '/Tienda/Ordenes.php', "<?php\nnamespace App\\Controllers\\Tienda;\nclass Ordenes {\n function __construct() { \$this->setDetailsController('Tienda\\Ordenesdetalles'); }\n}\n");
            file_put_contents($dir . '/Tienda/Clientes.php', "<?php\nnamespace App\\Controllers\\Tienda;\nfinal class Clientes {\n function __construct() { \$this->setDetailsController([\"Tienda\\\\ClientesOrdenes\", 'App\\Controllers\\Tienda/ClientesPagos']); }\n}\n");

            $map = RDatasetController::mastersByDetail($dir);
            $this->assertSame(['Tienda\Ordenes'], $map['tienda\ordenesdetalles']);
            $this->assertSame(['Tienda\Clientes'], $map['tienda\clientesordenes']);
            $this->assertSame(['Tienda\Clientes'], $map['tienda\clientespagos']);
            array_map('unlink', glob($dir . '/Tienda/*.php'));
            rmdir($dir . '/Tienda');
            rmdir($dir);
        }

        public function testElMapaRealDeLaDemo(): void
        {
            $map = RDatasetController::mastersByDetail(APPPATH . 'Controllers');
            sort($map['tienda\ordenesdetalles']);
            $this->assertSame(['Tienda\Clientesordenes', 'Tienda\Ordenes'], $map['tienda\ordenesdetalles']);
        }
    }
}
