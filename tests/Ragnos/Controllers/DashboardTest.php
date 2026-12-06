<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDashboardController;
    use Ragnos\Database\PortableSql;

    final class TableroPrueba extends RDashboardController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Tablero de prueba');
            $mes = PortableSql::yearMonth('`fechaVenta`');

            $this->addKpi('total', 'Ventas', 'SELECT SUM(`monto`) FROM `ventasTablero`', ['format' => 'money']);
            $this->addKpi('fijo', 'Fijo', static fn () => 42, ['groups' => ['Administrador']]);
            $this->addChart('porMes', 'Por mes', 'line', "SELECT {$mes} AS `Mes`, SUM(`monto`) AS `Ventas`, COUNT(*) AS `Ventas_cuenta`
                FROM `ventasTablero` GROUP BY {$mes} ORDER BY 1");
            $this->addChart('porRegion', 'Por región', 'pie', 'SELECT `region`, SUM(`monto`) AS `Total` FROM `ventasTablero` GROUP BY `region` ORDER BY `region`', ['width' => 20]);
            $this->addTable('detalle', 'Detalle', 'SELECT `region` AS `Región`, `monto` AS `Monto` FROM `ventasTablero` ORDER BY `monto` DESC', ['formats' => ['Monto' => 'money']]);
        }
    }
}

namespace Tests\Ragnos\Controllers {

    use App\Controllers\RagnosTestFixtures\FakeAuth;
    use App\Controllers\RagnosTestFixtures\TableroPrueba;
    use CodeIgniter\Config\Services;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    require_once __DIR__ . '/PermissionsTest.php';

    /**
     * RDashboardController: tablero declarativo (indicadores, gráficas y tablas).
     */
    final class DashboardTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            Services::injectMock('Admin_aut', new FakeAuth('Administrador'));

            $this->createTestTable('ventasTablero', [
                'fechaVenta' => ['type' => 'DATE'],
                'region'     => ['type' => 'VARCHAR(20)'],
                'monto'      => ['type' => 'DECIMAL(10,2)'],
            ]);
            $this->insertMultiple('ventasTablero', [
                ['fechaVenta' => '2026-01-15', 'region' => 'Norte', 'monto' => 100],
                ['fechaVenta' => '2026-01-20', 'region' => 'Sur', 'monto' => 50],
                ['fechaVenta' => '2026-02-03', 'region' => 'Norte', 'monto' => 25.5],
            ]);
        }

        protected function tearDown(): void
        {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('ventasTablero'));
            Services::reset(true);
            parent::tearDown();
        }

        private function controller(): TableroPrueba
        {
            $controller = new TableroPrueba();
            $controller->initController(Services::request(), Services::response(), Services::logger());

            return $controller;
        }

        /** @return array<string, array<string, mixed>> */
        private function byId(TableroPrueba $c): array
        {
            return array_column($c->widgetData(), null, 'id');
        }

        public function testWidgetsAreResolvedOnEveryEngine(): void
        {
            $w = $this->byId($this->controller());

            $this->assertEqualsWithDelta(175.5, $w['total']['data'], 0.001);
            $this->assertSame(42, $w['fijo']['data']);

            $this->assertSame(['2026-01', '2026-02'], $w['porMes']['data']['labels']);
            $this->assertSame(['Ventas', 'Ventas_cuenta'], array_column($w['porMes']['data']['series'], 'name'));
            $this->assertEqualsWithDelta([150, 25.5], $w['porMes']['data']['series'][0]['data'], 0.001);
            $this->assertSame([2, 1], $w['porMes']['data']['series'][1]['data']);

            $this->assertSame(['Norte', 'Sur'], $w['porRegion']['data']['labels']);
            $this->assertSame(12, $w['porRegion']['options']['width'], 'El ancho se limita a 12 columnas');

            $this->assertSame(['Región', 'Monto'], $w['detalle']['data']['columns']);
            $this->assertCount(3, $w['detalle']['data']['rows']);
            $this->assertSame('Norte', $w['detalle']['data']['rows'][0][0]);
        }

        public function testGroupsHideWidgets(): void
        {
            Services::injectMock('Admin_aut', new FakeAuth('Ventas'));
            $w = $this->byId($this->controller());

            $this->assertArrayNotHasKey('fijo', $w);
            $this->assertArrayHasKey('total', $w);
            $this->assertArrayNotHasKey('groups', $w['total']['options'], 'Las opciones internas no se publican');
        }

        public function testHtmlPageRendersEveryWidget(): void
        {
            $html = (string) $this->controller()->index();

            $this->assertStringContainsString('Tablero de prueba', $html);
            foreach (['total', 'fijo', 'porMes', 'porRegion', 'detalle'] as $id) {
                $this->assertStringContainsString('data-widget="' . $id . '"', $html);
            }
            $this->assertStringContainsString('echarts.min.js', $html);
            $this->assertStringNotContainsString('world.js', $html, 'Sin gráficas de mapa no carga el mapa');
            $this->assertStringContainsString('dash_porMes', $html);
        }

        public function testApiCallGetsJson(): void
        {
            $request = Services::request();
            $request->setHeader('Accept', 'application/json');
            $controller = new TableroPrueba();
            $controller->initController($request, Services::response(), Services::logger());

            $json = json_decode((string) $controller->index()->getBody(), true);

            $this->assertSame('Tablero de prueba', $json['title']);
            $this->assertCount(5, $json['widgets']);
            $this->assertSame('kpi', $json['widgets'][0]['kind']);
        }

        public function testInvalidDefinitionsAreProgrammingErrors(): void
        {
            $c = $this->controller();
            try {
                $c->addChart('radar', 'Radar', 'radar', 'SELECT 1');
                $this->fail('Tipo de gráfica no válido');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('radar', $e->getMessage());
            }
            $this->expectException(\InvalidArgumentException::class);
            $c->addKpi('total', 'Repetido', 'SELECT 1');
        }
    }
}
