<?php

namespace Tests\Ragnos\Regression;

use CodeIgniter\Events\Events;
use Ragnos\Controllers\RDatasetController;
use Ragnos\Database\PortableSql;
use Ragnos\Database\SqliteOnce;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

/** Lo que se corrigió al medir SQLite con un millón de registros. */
class SqliteLargeTablesTest extends RagnosTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        if ($this->db->getPlatform() !== 'SQLite3') {
            $this->markTestSkipped('Solo SQLite.');
        }
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->createTestTable('valores', ['texto' => ['type' => 'TEXT', 'null' => true], 'fecha' => ['type' => 'DATE', 'null' => true]]);
    }

    protected function tearDown(): void
    {
        Events::removeAllListeners('DBQuery');
        if ($this->db->getPlatform() === 'SQLite3') {
            $this->dropTestTable($this->db->escapeIdentifiers('valores'));
        }
        $this->resetRequest();
        parent::tearDown();
    }

    public function testBuscarSinPasarPorPhpEncuentraLoMismo(): void
    {
        PortableSql::prepareSqlite($this->db);
        $literals = ["'García'", "'GARCIA'", "'garcía lópez'", "'Zúñiga'", "'50% de a_b'", "'uno\ndos'", "''", 'NULL', '100', '100.0', '1210.5', "'100.0'", "'日本'", "'São João'", "'AÇÕES'", "'O''Hara'"];
        foreach ($literals as $literal) {
            $value = $this->db->query("SELECT {$literal} AS v")->getRowArray()['v'];
            foreach (['garcia', 'GARCÍA', 'ñiga', '50%', 'a_b', '100', '100.0', '.5', 'dos', '本', 'sao j', 'SÃO', 'acoes', "o'h", '!'] as $text) {
                $expected = $value !== null && str_contains((string) PortableSql::fold((string) $value), (string) PortableSql::fold($text));
                $sql      = PortableSql::foldContains('v', $text, $this->db);
                $count    = $this->db->query("SELECT COUNT(*) AS n FROM (SELECT {$literal} AS v) WHERE {$sql}")->getRowArray()['n'];
                $this->assertSame($expected ? 1 : 0, (int) $count, "{$text} en {$literal}");
            }
        }
    }

    public function testUnaSubconsultaNoSeRepiteEnLaBusqueda(): void
    {
        $sql = PortableSql::foldContains('select sum(x) from t', 'abc', $this->db);
        $this->assertSame(1, substr_count($sql, 'select sum(x) from t'));
    }

    public function testUnaSolaPasadaDaLasMismasFilas(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->insertTestData('valores', ['texto' => 'v' . $i, 'fecha' => sprintf('2026-01-%02d', 13 - $i)]);
        }
        $this->assertSame([12, 11, 10], SqliteOnce::column($this->db, 'SELECT id FROM valores ORDER BY fecha LIMIT 3', 'id'));
        $this->assertSame([], SqliteOnce::column($this->db, 'SELECT id FROM valores WHERE id > 99', 'id'));
        $this->assertSame(12, SqliteOnce::value($this->db, 'SELECT COUNT(*) FROM valores'));
        $this->assertSame(1, SqliteOnce::value($this->db, 'SELECT COUNT(*) FROM valores WHERE texto = :t:', ['t' => ['v3', true]]));
        // Con un error, null: el llamador hace la consulta normal y ve el suyo.
        $this->assertNull(SqliteOnce::value($this->db, 'SELECT nada FROM no_existe'));
    }

    public function testOrdenarPorFechaPuedeUsarSuIndice(): void
    {
        $this->insertTestData('valores', ['texto' => 'b', 'fecha' => '2026-01-01']);
        $queries = '';
        Events::on('DBQuery', static function ($query) use (&$queries): void {
            $queries .= $query . "\n";
        });

        foreach (['fecha' => false, 'texto' => true] as $column => $noCase) {
            $queries = '';
            $this->resetRequest();
            $this->setGet(['length' => 5, 'order' => [['name' => $column, 'dir' => 'desc']]]);
            $dataset = new class () extends RDatasetController {
                public function __construct()
                {
                    parent::__construct();
                    $this->setTitle('Valores');
                    $this->setTableName('valores');
                    $this->setIdField('id');
                    $this->addField('texto', ['label' => 'Texto']);
                    $this->addField('fecha', ['label' => 'Fecha', 'type' => 'date']);
                    $this->setTableFields(['texto', 'fecha']);
                }
            };
            $page = json_decode((string) $dataset->modelo->getTableAjax(), true);

            $this->assertSame(1, $page['recordsTotal']);
            $this->assertStringContainsString('ORDER BY', $queries);
            $this->assertSame($noCase, str_contains($queries, 'COLLATE NOCASE'), $column);
        }
    }
}
