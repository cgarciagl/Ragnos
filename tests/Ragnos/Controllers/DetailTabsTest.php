<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    /** Maestro con dos detalles: uno con permisos por grupo y otro abierto. */
    final class MaestroConPestanas extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->checkLogin();
            $this->setTableName('pedidosPermisos');
            $this->setIdField('id');
            $this->addField('cliente', ['label' => 'Cliente']);
            $this->setDetailsController(['RagnosTestFixtures\PedidosPermisos', 'App\Controllers\RagnosTestFixtures/DetalleAbierto', 'RagnosTestFixtures\NoExiste']);
        }
    }

    final class DetalleAbierto extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->checkLogin();
            $this->setTitle('Notas');
            $this->setTableName('pedidosPermisos');
            $this->setIdField('id');
            $this->addField('cliente', ['label' => 'Cliente']);
        }
    }
}

namespace Tests\Ragnos\Controllers {

    use App\Controllers\RagnosTestFixtures\FakeAuth;
    use App\Controllers\RagnosTestFixtures\MaestroConPestanas;
    use CodeIgniter\Config\Services;
    use Ragnos\Mcp\McpRuntime;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    require_once __DIR__ . '/PermissionsTest.php';

    /** Maestro con varios detalles: una pestaña por detalle que el usuario puede leer. */
    final class DetailTabsTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
        }

        protected function tearDown(): void
        {
            Services::reset(true);
            parent::tearDown();
        }

        public function testEachReadableDetailIsATab(): void
        {
            Services::injectMock('Admin_aut', new FakeAuth('Consulta'));
            $master = new MaestroConPestanas();

            $this->assertSame(
                ['RagnosTestFixtures\PedidosPermisos', 'RagnosTestFixtures\DetalleAbierto', 'RagnosTestFixtures\NoExiste'],
                $master->detailControllers(),
                'Se normalizan el prefijo App\Controllers\ y las diagonales',
            );
            $tabs = $master->detailTabs();
            $this->assertSame(['PedidosPermisos', 'Notas', 'NoExiste'], array_column($tabs, 'title'));
            $this->assertStringContainsString('ragnostestfixtures/detalleabierto', strtolower($tabs[1]['url']));
        }

        public function testADetailWithoutReadPermissionIsNotShown(): void
        {
            Services::injectMock('Admin_aut', new FakeAuth('Otro'));
            $tabs = (new MaestroConPestanas())->detailTabs();

            $this->assertSame(['Notas', 'NoExiste'], array_column($tabs, 'title'), 'Sin read en PedidosPermisos, su pestaña no aparece');
            $this->assertFalse(McpRuntime::isActive(), 'La sonda deja el estado como estaba');
        }
    }
}
