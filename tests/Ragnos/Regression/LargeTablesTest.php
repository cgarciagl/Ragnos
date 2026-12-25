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

        public function testEnFirebirdContarNoRecorreLasRelaciones(): void
        {
            if ($this->db->getPlatform() !== 'Firebird') {
                $this->markTestSkipped('Los demás motores descartan solos el JOIN que no cambia el resultado.');
            }
            $conJoin = fn (): array => array_values(array_filter($this->queries, static fn (string $q) => str_contains($q, 'LEFT JOIN')));

            $this->listen();
            $page = $this->grid(['order' => [['name' => 'folio', 'dir' => 'asc']], 'start' => 0, 'length' => 10]);
            $this->assertSame(25, $page['recordsTotal']);
            $this->assertNotSame('', (string) $page['data'][0][1], 'El nombre del cliente sigue en la página');
            $this->assertCount(1, $conJoin(), 'Solo las filas de la página leen al cliente');

            // Al ordenar por el cliente, el JOIN sí hace falta para las llaves.
            $this->listen();
            $this->grid(['order' => [['name' => 'cliente', 'dir' => 'asc']], 'start' => 0, 'length' => 10]);
            $this->assertCount(2, $conJoin());
        }

        public function testEnFirebirdBuscarNoRecorreLasRelaciones(): void
        {
            if ($this->db->getPlatform() !== 'Firebird') {
                $this->markTestSkipped('Solo Firebird escribe las llaves de la relación en la consulta.');
            }
            $buscar = function (string $texto, int $desde): array {
                $this->resetRequest();
                $this->setGet(['search' => ['value' => $texto], 'start' => 0, 'length' => 100]);
                $modelo                 = (new OrdenesGrandes())->modelo;
                $modelo->wholeTableFrom = $desde;
                $this->listen();

                return json_decode($modelo->getTableAjax(), true);
            };
            $nombre  = (string) $this->db->table('clientesGrandes')->orderBy('id')->get()->getRowArray()['nombre'];
            $normal  = $buscar($nombre, 1000000);
            $porLlave = $buscar($nombre, 0);

            $this->assertNotSame([], $normal['data']);
            $this->assertSame($normal['data'], $porLlave['data']);
            $this->assertSame($normal['recordsTotal'], $porLlave['recordsTotal']);
            $this->assertNotSame([], array_filter($this->queries, static fn (string $q) => preg_match('/"cliente" IN \(/i', $q) === 1));
        }

        public function testEnFirebirdUnIndiceDaElOrden(): void
        {
            if ($this->db->getPlatform() !== 'Firebird') {
                $this->markTestSkipped('Solo Firebird deja el desempate cuando un índice da el orden.');
            }
            $orden = function (string $dir): array {
                $this->listen();
                $page  = $this->grid(['order' => [['name' => 'folio', 'dir' => $dir]], 'start' => 0, 'length' => 10]);
                $first = array_values(array_filter($this->queries, static fn (string $q) => str_contains($q, 'ORDER BY')))[0];

                return [$page['data'], str_contains(substr($first, (int) strpos($first, 'ORDER BY')), '"ID"')];
            };
            [$antes, $desempata] = $orden('asc');
            $this->assertTrue($desempata);

            $this->db->query('CREATE INDEX og_folio ON "ordenesGrandes" COMPUTED BY (LOWER(folio))');
            [$despues, $desempata] = $orden('asc');
            $this->assertFalse($desempata, 'El índice ya da el orden');
            $this->assertSame($antes, $despues);
            $this->assertTrue($orden('desc')[1], 'Un índice ascendente no sirve para el orden descendente');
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

        /** @return array{0: string, 1: string} respuesta y consultas, con la búsqueda por conjuntos desde $from filas */
        private function gridFrom(int $from, array $request): array
        {
            $this->resetRequest();
            $this->setGet($request);
            $model                 = (new OrdenesGrandes())->modelo;
            $model->wholeTableFrom = $from;
            $this->listen();

            return [(string) $model->getTableAjax(), implode("\n", $this->queries)];
        }

        public function testBuscarPorConjuntosDaLoMismoQueUnoPorUno(): void
        {
            // Una orden sin renglones: su total es NULL y no debe aparecer ni sobrar.
            $this->insertTestData('ordenesGrandes', ['folio' => 'F100', 'cliente' => 1]);
            $this->insertTestData('renglonesGrandes', ['orden' => 3, 'importe' => 1210]);

            $condition = static fn (string $f, string $op, string $v): array
                => ['sConditions' => json_encode([['field' => $f, 'op' => $op, 'value' => $v]])];
            $grouped = $this->db->getPlatform() !== 'Firebird';
            $related = in_array($this->db->getPlatform(), ['MySQLi', 'SQLite3', 'OCI8', 'SQLSRV'], true);
            // SQL Server: con un total agrupado, la relación queda en el JOIN.
            $both    = $related && $this->db->getPlatform() !== 'SQLSRV';

            $cases = [
                // [petición, usa GROUP BY, busca la relación en su propia tabla]
                [['search' => ['value' => '123']], $grouped, $both],
                [['search' => ['value' => '100']], $grouped, $both],
                [['search' => ['value' => 'garcia']], false, $related],
                [['search' => ['value' => 'nadie']], false, $related],
                [['search' => ['value' => '1']], false, false],
                [['search' => ['value' => '123'], 'sOnlyField' => 'total'], $grouped, false],
                [$condition('total', '>', '15'), $grouped, false],
                [$condition('total', '!=', '15'), $grouped, false],
                [$condition('total', 'contains', '1'), $grouped, false],
                [$condition('total', 'empty', ''), false, false],
                [$condition('cliente', 'contains', 'ÑIGA'), false, $related],
                [$condition('cliente', 'contains', 'zuniga'), false, $related],
                // Dos condiciones: cada una reduce lo que revisa la otra.
                [['search' => ['value' => '123']] + $condition('folio', 'contains', 'F0'), false, false],
            ];
            foreach ($cases as [$request, $usesGroup, $usesRelated]) {
                $request += ['length' => 7, 'order' => [['name' => 'cliente', 'dir' => 'desc']]];
                $label = (string) json_encode($request);

                [$expected, $before] = $this->gridFrom(1000, $request);
                [$actual, $after]    = $this->gridFrom(5, $request);

                $this->assertSame($expected, $actual, $label);
                $this->assertStringNotContainsString('GROUP BY', $before, $label);
                $this->assertSame($usesGroup, str_contains($after, 'GROUP BY'), $label);
                $this->assertSame($usesRelated, preg_match('/IN \(SELECT \S*clientesGrandes/', $after) === 1, $label);
            }
        }

        /** Un índice pg_trgm sobre la expresión de la guía solo sirve si esa comparación va siempre, unida con AND. */
        public function testLaBusquedaDePostgresAdmiteUnIndiceDeTrigramas(): void
        {
            if ($this->db->getPlatform() !== 'Postgre') {
                $this->markTestSkipped('pg_trgm es de PostgreSQL.');
            }
            $columna = $this->db->escapeIdentifiers('nombre');
            foreach (['García' => 'garcia', '5512' => '5512', 'año' => 'ano'] as $texto => $plegado) {
                $condicion = \Ragnos\Database\PortableSql::foldContains($columna, (string) $texto, $this->db);
                $this->assertStringContainsString(\Ragnos\Database\PortableSql::foldExpression($columna, $this->db) . " LIKE '%{$plegado}%'", $condicion);
                $this->assertStringNotContainsString(' OR ', $condicion);
            }
        }

        public function testBuscarDistingueSoloLoQueDebe(): void
        {
            if ($this->db->getPlatform() === 'MySQLi') {
                $this->markTestSkipped('En MySQL lo resuelve la collation.');
            }
            foreach (['García 1', 'GARCIA 2', 'garcía', 'Garza', 'g_rcia', '100% real', '50_1', '[raro]', 'Ñandú', 'nandu', 'Müller', 'corazón-3', "O'Hara", '5512'] as $nombre) {
                $this->insertTestData('clientesGrandes', ['nombre' => $nombre]);
            }
            \Ragnos\Database\PortableSql::translate('', $this->db); // SQLite: registra RAGNOS_FOLD
            $columna = $this->db->escapeIdentifiers('nombre');
            $fold    = static fn (string $texto): string => (string) \Ragnos\Database\PortableSql::fold($texto);
            $nombres = array_column($this->db->table('clientesGrandes')->select('nombre')->get()->getResultArray(), 'nombre');
            $this->assertCount(17, $nombres);

            foreach (['garcia', 'GARCÍA', 'g_r', '100%', '_1', '[r', 'ñandu', 'NANDU', 'muller', 'corazon-', "o'h", '5512', '1', 'aeo', 'año'] as $texto) {
                $esperado = array_values(array_filter($nombres, static fn (string $nombre): bool => str_contains($fold($nombre), $fold($texto))));
                $hallado  = array_column($this->db->table('clientesGrandes')->select('nombre')
                    ->where(\Ragnos\Database\PortableSql::foldContains($columna, $texto, $this->db), null, false)->get()->getResultArray(), 'nombre');
                sort($esperado);
                sort($hallado);
                $this->assertSame($esperado, $hallado, $texto);
            }
        }

        public function testUnNombreDeColumnaLargoLlegaCompleto(): void
        {
            // PDO los recorta a 31 bytes en Firebird.
            $alias = 'nombreConUnTextoMuyLargo_clientePrincipal';
            $otro  = 'nombreConUnTextoMuyLargo_clientePrincipio';
            $row   = $this->db->table('clientesGrandes')
                ->select($this->db->escapeIdentifiers('nombre') . ' AS ' . $this->db->escapeIdentifiers($alias), false)
                ->select($this->db->escapeIdentifiers('id') . ' AS ' . $this->db->escapeIdentifiers($otro), false)
                ->orderBy('id')->limit(1)->get()->getRowArray();

            $this->assertSame('García', $row[$alias] ?? null);
            $this->assertSame('1', (string) ($row[$otro] ?? ''));
        }

        public function testConFiltroDelDatasetSeBuscaUnoPorUno(): void
        {
            $this->setGet(['search' => ['value' => '123']]);
            $model                 = (new OrdenesGrandes())->modelo;
            $model->wholeTableFrom = 5;
            $model->builder()->where('ordenesGrandes.cliente', 1);
            $this->listen();
            $model->getTableAjax();

            $this->assertStringNotContainsString('GROUP BY', implode("\n", $this->queries));
        }

        public function testSoloSeAgrupanLosTotalesQueNoCambianDeResultado(): void
        {
            $model = (new OrdenesGrandes())->modelo;
            $parts = fn (string $sql): ?array => (new \ReflectionMethod(\Ragnos\Models\RDatasetModel::class, 'totalOfRows'))
                ->invoke($model, \Ragnos\Database\PortableSql::translate($sql));
            if ($this->db->getPlatform() === 'Firebird') {
                $this->markTestSkipped('Firebird no agrupa los totales.');
            }

            $from  = 'from `renglonesGrandes` r where r.`orden` = `ordenesGrandes`.`id`';
            $valid = [
                "select sum(r.`importe`) {$from}",
                "SELECT AVG(r.`importe` * 1.16 + coalesce(`importe`, 0)) AS total {$from};",
                'select max(`importe`) from `renglonesGrandes` where `ordenesGrandes`.`id` = `orden`',
                'select sum(`renglonesGrandes`.`importe`) from `renglonesGrandes` where `renglonesGrandes`.`orden` = `ordenesGrandes`.`id`',
            ];
            foreach ($valid as $sql) {
                $this->assertNotNull($parts($sql), $sql);
            }

            $invalid = [
                "select count(*) {$from}",                              // sin renglones vale 0
                "select coalesce(sum(r.`importe`), 0) {$from}",         // igual
                "select sum(r.`importe` * `ordenesGrandes`.`cliente`) {$from}", // depende del registro
                "select sum(r.`importe` * `cliente`) {$from}",          // también, sin decirlo
                "select sum(r.`importe`) {$from} and r.`importe` > 5",
                "select sum(r.`importe`) {$from} limit 1",
                'select sum(r.`importe`) from `renglonesGrandes` r where r.`orden` = `ordenesGrandes`.`cliente`',
                "select r.`importe` {$from}",
                "concat(`folio`, 'x')",
            ];
            foreach ($invalid as $sql) {
                $this->assertNull($parts($sql), $sql);
            }
        }

        public function testSinBuscarLaRelacionNoEntraEnElConteo(): void
        {
            if (!in_array($this->db->getPlatform(), ['SQLite3', 'Firebird'], true)) {
                $this->markTestSkipped('Los demás motores omiten solos la relación.');
            }
            $this->listen();
            $page = $this->grid(['length' => 5, 'order' => [['name' => 'folio', 'dir' => 'asc']]]);

            $this->assertSame(25, $page['recordsTotal']);
            $count = implode('', array_filter($this->queries, static fn (string $q) => preg_match('/\bCOUNT\((\*|1)\)/i', $q) === 1));
            $this->assertStringNotContainsString('JOIN', $count);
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
