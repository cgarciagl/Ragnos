<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Models\RDatasetModel;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

class SqlsrvRegresionModel extends RDatasetModel
{
    public $table      = 'rv_articulos';
    public $primaryKey = 'id';
    protected $returnType = 'array';

    public function __construct($db = null)
    {
        parent::__construct();
        if ($db !== null) {
            $this->db = $db;
        }
    }
}

/**
 * Regresiones de SQL Server encontradas al revisar el soporte (RAGNOS_TEST_DB=sqlsrv),
 * todas sobre una base con la collation por omisión SQL_Latin1_General_CP1_CI_AS:
 * - Texto fuera de Latin-1 (cirílico, chino, emoji) se guarda y se busca sin volverse "?".
 * - Consulta base de RQuery con ORDER BY (SQL Server lo rechaza dentro de una CTE).
 * - LIMIT dentro de una subconsulta sin ORDER BY propio.
 * - Varias CTE seguidas en la misma consulta.
 * - UPDATE que solo trae la columna IDENTITY.
 * - insertBatch con ids NULL (y mezclados con ids explícitos).
 * - Decimales entre -1 y 1 con cero a la izquierda y fechas sin fracción vacía.
 * - Un INSERT con id explícito no se pierde al llegar la siguiente consulta.
 * - LIKE con [ literal.
 */
class SqlsrvRegressionTest extends RagnosTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        if (! self::isSqlsrvRun()) {
            $this->markTestSkipped('Solo con SQL Server (RAGNOS_TEST_DB=sqlsrv).');
        }
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->db->query("IF OBJECT_ID(N'rv_articulos', N'U') IS NOT NULL DROP TABLE rv_articulos");
        $this->db->query('CREATE TABLE rv_articulos (
            id INT IDENTITY(1,1) PRIMARY KEY,
            nombre NVARCHAR(100) NOT NULL,
            precio DECIMAL(10,2) NOT NULL DEFAULT 0,
            alta DATETIME2 NULL
        )');
    }

    protected function tearDown(): void
    {
        if (self::isSqlsrvRun()) {
            $this->db->query("IF OBJECT_ID(N'rv_articulos', N'U') IS NOT NULL DROP TABLE rv_articulos");
            $this->resetRequest();
        }
        parent::tearDown();
    }

    public function testTextoUnicodeFueraDeLatin1(): void
    {
        $texto = 'Привет 世界 😀 José';
        $this->db->table('rv_articulos')->insert(['nombre' => $texto, 'precio' => 1]);
        $id = (int) $this->db->insertID();

        $row = $this->db->table('rv_articulos')->where('id', $id)->get()->getRowArray();
        $this->assertSame($texto, $row['nombre']);

        $this->db->table('rv_articulos')->where('id', $id)->update(['nombre' => '日本語 ✓']);
        $this->assertSame('日本語 ✓', $this->db->table('rv_articulos')->where('id', $id)->get()->getRow()->nombre);

        $found = $this->db->table('rv_articulos')->where('nombre', '日本語 ✓')->countAllResults();
        $this->assertSame(1, $found, 'WHERE con texto Unicode');

        $found = $this->db->query('SELECT COUNT(*) AS n FROM rv_articulos WHERE nombre = ?', ['日本語 ✓'])->getRow()->n;
        $this->assertSame(1, (int) $found, 'consulta con parámetros Unicode');
    }

    public function testBusquedaDeLaGrillaConUnicodeYCorchetes(): void
    {
        $this->db->table('rv_articulos')->insertBatch([
            ['nombre' => 'Чай зелёный', 'precio' => 10],
            ['nombre' => 'Caja [A]', 'precio' => 20],
            ['nombre' => 'Caja A', 'precio' => 30],
        ]);
        $model              = new SqlsrvRegresionModel($this->db);
        $model->tablefields = ['nombre', 'precio'];

        $this->setPost(['start' => 0, 'length' => 50, 'search' => ['value' => 'зелёный']]);
        $respuesta = json_decode($model->getTableAjax(), true);
        $this->assertSame(['Чай зелёный'], array_column($respuesta['data'], 0));

        $model = new SqlsrvRegresionModel($this->db);
        $model->tablefields = ['nombre', 'precio'];
        $this->setPost(['start' => 0, 'length' => 50, 'search' => ['value' => '[A]']]);
        $respuesta = json_decode($model->getTableAjax(), true);
        $this->assertSame(['Caja [A]'], array_column($respuesta['data'], 0), '[ es literal en la búsqueda');
    }

    public function testConsultaBaseConOrderByEnRQuery(): void
    {
        $this->db->table('rv_articulos')->insertBatch([
            ['nombre' => 'Beta', 'precio' => 150],
            ['nombre' => 'Alfa', 'precio' => 50],
            ['nombre' => 'Gama', 'precio' => 350],
        ]);
        $model              = new SqlsrvRegresionModel($this->db);
        $model->table       = 'rqcte_prueba';
        $model->tablefields = ['nombre', 'precio'];
        $model->builder('rqcte_prueba')->where('precio >', 100);
        $this->setPost(['start' => 0, 'length' => 50]);

        $sql       = 'SELECT id, nombre, precio FROM rv_articulos ORDER BY nombre';
        $respuesta = json_decode($model->getTableAjaxBySQL($sql), true);

        $this->assertSame(2, $respuesta['recordsTotal']);
        $this->assertEqualsCanonicalizing(['Beta', 'Gama'], array_column($respuesta['data'], 0));
    }

    public function testLimitEnSubconsultaSinOrderBy(): void
    {
        $this->db->table('rv_articulos')->insertBatch([
            ['nombre' => 'A', 'precio' => 1],
            ['nombre' => 'B', 'precio' => 2],
            ['nombre' => 'C', 'precio' => 3],
        ]);
        $rows = $this->db->query(portableSql('SELECT s.nombre FROM (SELECT nombre FROM rv_articulos LIMIT 2) s'))->getResultArray();
        $this->assertCount(2, $rows);
    }

    public function testVariasCteEnLaMismaConsulta(): void
    {
        $this->db->table('rv_articulos')->insert(['nombre' => 'X', 'precio' => 5]);
        $sql = 'WITH a AS (SELECT id, nombre FROM rv_articulos), b AS (SELECT nombre FROM a) '
            . $this->db->table('b')->select('nombre')->getCompiledSelect();
        $this->assertSame([['nombre' => 'X']], $this->db->query($sql)->getResultArray());
    }

    public function testUpdateSoloConLaColumnaIdentity(): void
    {
        $this->db->table('rv_articulos')->insert(['nombre' => 'Uno', 'precio' => 1]);
        $id = (int) $this->db->insertID();

        $this->assertTrue($this->db->table('rv_articulos')->where('id', $id)->update(['id' => $id]));
        $this->assertSame('Uno', $this->db->table('rv_articulos')->where('id', $id)->get()->getRow()->nombre);
    }

    public function testInsertBatchConIdsNulosYExplicitos(): void
    {
        $this->db->table('rv_articulos')->insertBatch([
            ['id' => null, 'nombre' => 'Generado 1', 'precio' => 1],
            ['id' => null, 'nombre' => 'Generado 2', 'precio' => 2],
        ]);
        $this->db->table('rv_articulos')->insertBatch([
            ['id' => 900, 'nombre' => 'Explícito', 'precio' => 3],
            ['id' => null, 'nombre' => 'Generado 3', 'precio' => 4],
        ]);

        $this->assertSame(4, $this->db->table('rv_articulos')->countAllResults());
        $this->assertSame('Explícito', $this->db->table('rv_articulos')->where('id', 900)->get()->getRow()->nombre);
    }

    public function testInsertConIdExplicitoTerminaAntesDeLaSiguienteConsulta(): void
    {
        $this->db->transBegin();
        $this->db->table('rv_articulos')->insert(['id' => 700, 'nombre' => 'Explícito', 'precio' => 3]);
        $this->assertSame(1, $this->db->affectedRows());
        $this->db->query('UPDATE rv_articulos SET precio = 4 WHERE id = 700');
        $this->db->transCommit();
        $this->assertSame('4.00', $this->db->table('rv_articulos')->where('id', 700)->get()->getRow()->precio);

        try {
            $ok = $this->db->table('rv_articulos')->insert(['id' => 700, 'nombre' => 'Repetido', 'precio' => 3]);
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException) {
            $ok = false;
        }
        $this->assertFalse($ok, 'Un error dentro del lote no pasa por éxito');
    }

    public function testDecimalesYFechasComoEnLosOtrosMotores(): void
    {
        $this->db->table('rv_articulos')->insertBatch([
            ['nombre' => 'Medio', 'precio' => 0.5, 'alta' => '2025-03-15 10:00:00'],
            ['nombre' => 'Negativo', 'precio' => -0.25, 'alta' => '2025-03-15 10:00:00.1234567'],
        ]);
        $rows = $this->db->table('rv_articulos')->orderBy('id')->get()->getResultArray();
        $this->assertSame('0.50', $rows[0]['precio']);
        $this->assertSame('-0.25', $rows[1]['precio']);

        $model = new SqlsrvRegresionModel($this->db);
        $this->assertSame('2025-03-15 10:00:00', $model->portableRow($rows[0])['alta']);
        $this->assertSame('2025-03-15 10:00:00.1234567', $model->portableRow($rows[1])['alta'], 'una fracción real se conserva');
    }
}
