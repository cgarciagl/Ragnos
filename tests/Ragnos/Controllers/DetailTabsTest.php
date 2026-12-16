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

        public function testReadOnlyDetailFormOmitsDetailSaveAlert(): void
        {
            $html = view('Ragnos\Views\rdatasetmodel/form_data', [
                'fields'            => [],
                'detailsController' => null,
                'detailTabs'        => [],
                'primaryKey'        => 'id',
                'primaryKeyValue'   => '10390',
                'summaryTab'        => null,
                'canSave'           => false,
            ]);

            $this->assertStringNotContainsString('alert-detail-form', $html, 'En un detalle de solo consulta no debe emitirse el recuadro de guardado');
            $this->assertStringNotContainsString('border-warning', $html, 'Sin botón de guardar tampoco debe destacarse la tarjeta en amarillo');
        }

        public function testEditableDetailFormRequiresVisibleSaveButtonForAlert(): void
        {
            $html = view('Ragnos\Views\rdatasetmodel/form_data', [
                'fields'            => [],
                'detailsController' => null,
                'detailTabs'        => [],
                'primaryKey'        => 'id',
                'primaryKeyValue'   => '10390',
                'summaryTab'        => null,
                'canSave'           => true,
            ]);

            $this->assertStringContainsString('alert-detail-form', $html);
            $this->assertStringContainsString('.card-footer [id$="btn_ok"]', $html);
            $this->assertStringContainsString('if (button && !button.hidden && form)', $html);
            $this->assertStringContainsString("form.addEventListener('input', onFieldChange)", $html);
        }

        public function testDetailTabsSkipsAncestorsToPreventCycles(): void
        {
            Services::injectMock('Admin_aut', new FakeAuth('Consulta'));
            $master = new MaestroConPestanas();
            $master->detailAncestors = ['RagnosTestFixtures\DetalleAbierto'];

            $tabs = $master->detailTabs();
            $this->assertSame(['PedidosPermisos', 'NoExiste'], array_column($tabs, 'title'), 'Un detalle ya presente en los ancestros se omite para evitar ciclos');

            $childrenAncestors = $master->detailAncestorsForChildren();
            $this->assertSame(
                ['RagnosTestFixtures\DetalleAbierto', 'RagnosTestFixtures\MaestroConPestanas'],
                $childrenAncestors,
            );
        }

        public function testDetailTabsStopsAtMaxDetailDepth(): void
        {
            Services::injectMock('Admin_aut', new FakeAuth('Consulta'));
            $master = new MaestroConPestanas();
            $master->setMaxDetailDepth(2);
            $master->detailAncestors = ['NivelUno', 'NivelDos'];

            $this->assertSame([], $master->detailTabs(), 'Al alcanzar maxDetailDepth no se renderizan más niveles de detalle');
        }
    }
}
