<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;
    use Ragnos\Controllers\RQueryController;

    final class ClientesGrandes extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Clientes');
            $this->setTableName('clientesGrandes');
            $this->setIdField('id');
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->setTableFields(['nombre']);
        }
    }

    /** Relación y campo calculado con subconsulta: la grilla usa los dos pasos. */
    final class OrdenesGrandes extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTitle('Órdenes');
            $this->setTableName('ordenesGrandes');
            $this->setIdField('id');
            $this->addField('folio', ['label' => 'Folio']);
            $this->addSearch('cliente', 'RagnosTestFixtures\ClientesGrandes');
            $this->addField('total', [
                'label' => 'Total',
                'rules' => 'readonly|numeric',
                'query' => 'select sum(r.`importe`) from `renglonesGrandes` r where r.`orden` = `ordenesGrandes`.`id`',
            ]);
            $this->setTableFields(['folio', 'cliente', 'total']);
        }
    }

    final class ConsultaGrande extends RQueryController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setQuery('select `id`, `folio` from `ordenesGrandes`');
            $this->setIdField('id');
            $this->addField('folio', ['label' => 'Folio']);
            $this->setTableFields(['folio']);
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\RagnosTestFixtures\ConsultaGrande;
    use App\Controllers\RagnosTestFixtures\OrdenesGrandes;
    use CodeIgniter\Events\Events;
    use Ragnos\Controllers\RDatasetReportGenerator;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Lo que se corrigió al medir Ragnos con un millón de registros: página en
     * dos pasos, conteos de más, consultas que crecían en cada vuelta y el
     * tope del reporte avanzado.
     */
    class LargeTablesTest extends RagnosTestCase
    {
        use RequestSimulator;

        /** @var list<string> */
        private array $queries = [];

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();

            $this->createTestTable('clientesGrandes', ['nombre' => ['type' => 'TEXT']]);
            $this->createTestTable('ordenesGrandes', ['folio' => ['type' => 'TEXT'], 'cliente' => ['type' => 'INTEGER', 'null' => true]]);
            $this->createTestTable('renglonesGrandes', ['orden' => ['type' => 'INTEGER'], 'importe' => ['type' => 'INTEGER']]);
            $this->insertMultiple('clientesGrandes', [['nombre' => 'García'], ['nombre' => 'Benítez'], ['nombre' => 'Zúñiga']]);
            for ($i = 1; $i <= 25; $i++) {
                $this->insertTestData('ordenesGrandes', ['folio' => sprintf('F%02d', $i), 'cliente' => $i === 25 ? null : 1 + $i % 3]);
                $this->insertTestData('renglonesGrandes', ['orden' => $i, 'importe' => ($i * 7) % 25]);
            }
        }

        protected function tearDown(): void
        {
            Events::removeAllListeners('DBQuery');
            foreach (['renglonesGrandes', 'ordenesGrandes', 'clientesGrandes'] as $table) {
                $this->dropTestTable($this->db->escapeIdentifiers($table));
            }
            $this->resetRequest();
            parent::tearDown();
        }

        private function listen(): void
        {
            $this->queries = [];
            Events::removeAllListeners('DBQuery');
            Events::on('DBQuery', function ($query): void {
                $this->queries[] = (string) $query;
            });
        }

        private function counts(): int
        {
            return count(array_filter($this->queries, static fn (string $q) => preg_match('/\bCOUNT\((\*|1)\)/i', $q) === 1));
        }

        private function grid(array $request): array
        {
            $this->resetRequest();
            $this->setGet($request);

            return json_decode((new OrdenesGrandes())->modelo->getTableAjax(), true);
        }

        public function testLasPaginasJuntasDanTodaLaTablaEnOrden(): void
        {
            foreach (['folio', 'cliente', 'total'] as $column) {
                foreach (['asc', 'desc'] as $dir) {
                    $order = ['order' => [['name' => $column, 'dir' => $dir]]];
                    $all   = $this->grid($order + ['start' => 0, 'length' => 100])['data'];
                    $this->assertCount(25, $all);

                    $pages = [];
                    foreach ([0, 10, 20] as $start) {
                        $page = $this->grid($order + ['start' => $start, 'length' => 10]);
                        $this->assertSame(25, $page['recordsTotal'], "{$column} {$dir} desde {$start}");
                        $pages = [...$pages, ...$page['data']];
                    }
                    $this->assertSame($all, $pages, "{$column} {$dir}");
                }
            }

            // El orden es el pedido y cada fila lleva sus propios datos.
            $first = $this->grid(['order' => [['name' => 'total', 'dir' => 'desc']], 'length' => 1])['data'][0];
            $this->assertSame('F07', $first[0]);
            $this->assertStringContainsString('Benítez', $first[1]);
            $this->assertStringContainsString('24', (string) $first[2]);
        }

        public function testElTotalSoloSeCalculaParaLasFilasDeLaPagina(): void
        {
            $this->listen();
            $this->grid(['order' => [['name' => 'folio', 'dir' => 'asc']], 'length' => 5]);

            $withTotal = array_values(array_filter($this->queries, static fn (string $q) => stripos($q, 'sum(') !== false));
            $this->assertCount(1, $withTotal);
            $this->assertMatchesRegularExpression('/\bIN \(/i', $withTotal[0]);
        }

        public function testLaUltimaPaginaNoNecesitaContar(): void
        {
            $this->listen();
            $page = $this->grid(['start' => 20, 'length' => 10]);
            $this->assertSame(25, $page['recordsTotal']);
            $this->assertSame(0, $this->counts());

            // Una página completa o más allá del final sí cuenta.
            $this->listen();
            $this->assertSame(25, $this->grid(['start' => 0, 'length' => 10])['recordsTotal']);
            $this->assertSame(1, $this->counts());
            $beyond = $this->grid(['start' => 100, 'length' => 10]);
            $this->assertSame(25, $beyond['recordsTotal']);
            $this->assertSame([], $beyond['data']);
        }

        public function testBuscarLetrasNoCalculaElCampoNumerico(): void
        {
            $this->listen();
            $model = new OrdenesGrandes();
            $this->setGet(['search' => ['value' => 'benitez']]);
            $this->assertSame(8, $model->modelo->getCountForSearch());
            $this->assertStringNotContainsStringIgnoringCase('sum(', implode("\n", $this->queries));

            // Un número sí se busca también en el total.
            $this->resetRequest();
            $this->setGet(['search' => ['value' => '24']]);
            $this->assertSame(2, (new OrdenesGrandes())->modelo->getCountForSearch(), 'F24 y el total 24 de F07');
        }

        public function testLaConsultaDeRQueryLaCuentaElMotor(): void
        {
            $this->listen();
            $this->setGet(['length' => 10, 'search' => ['value' => 'F']]);
            $model = (new ConsultaGrande())->modelo;
            $page  = json_decode($model->getTableAjaxBySQL($model->baseQuerySQL), true);

            $this->assertSame(25, $page['recordsTotal']);
            $this->assertCount(10, $page['data']);
            $this->assertSame(1, $this->counts());
        }

        public function testRevisarMuchosRegistrosNoAcumulaValores(): void
        {
            $controller = new OrdenesGrandes();
            for ($i = 1; $i <= 25; $i++) {
                $this->assertTrue($controller->_isRecordVisible($i));
            }
            $this->assertFalse($controller->_isRecordVisible(999));
            $this->assertLessThanOrEqual(1, count($controller->modelo->builder()->getBinds()));
        }

        public function testElReporteAvanzadoTieneTope(): void
        {
            $controller = new OrdenesGrandes();
            $this->assertSame(20000, $controller->modelo->reportLimit);

            $controller->setReportLimit(24);
            $html = (new RDatasetReportGenerator($controller))->generateHTML();
            $this->assertStringContainsString('alert-warning', $html);
            $this->assertStringContainsString('25', $html);
            $this->assertStringNotContainsString('F01', $html);

            // Justo en el tope, o sin tope, el reporte sale completo.
            foreach ([25, 0] as $limit) {
                $controller = new OrdenesGrandes();
                $controller->setReportLimit($limit);
                $html = (new RDatasetReportGenerator($controller))->generateHTML();
                $this->assertStringContainsString('F01', $html);
                $this->assertStringContainsString('F25', $html);
            }
        }
    }
}
