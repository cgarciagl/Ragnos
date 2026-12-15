<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Database\PortableSql;
use Ragnos\Generators\ControllerGenerator;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\CrudTestSetup;

/**
 * Lo propio de SQL Server (RAGNOS_TEST_DB=sqlsrv):
 * - Esquema distinto de dbo (p. ej. ventas.facturas).
 * - Inserción con clave IDENTITY explícita y actualización que incluye la clave IDENTITY.
 * - NVARCHAR(MAX) largo (> 10 KB) de ida y vuelta y búsqueda dentro de él.
 * - Columna con collation que distingue mayúsculas y acentos (Latin1_General_CS_AS)
 *   buscable sin acentos gracias a COLLATE Latin1_General_CI_AI.
 * - Columna BIT reconocida como interruptor y columna IDENTITY como autonumérica
 *   por ControllerGenerator.
 * - Transacciones y savepoints (SAVE TRANSACTION / ROLLBACK TRANSACTION).
 * Ver docs/plans/sqlserver.md.
 */
class SqlsrvSchemaTest extends RagnosTestCase
{
    use CrudTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        if (! self::isSqlsrvRun()) {
            $this->markTestSkipped('Solo con SQL Server (RAGNOS_TEST_DB=sqlsrv).');
        }
        $this->loadRagnosHelpers();
    }

    protected function tearDown(): void
    {
        if (self::isSqlsrvRun()) {
            $this->cleanupCrudTest();
            $this->db->query("IF OBJECT_ID(N'ventas.facturas', N'U') IS NOT NULL DROP TABLE ventas.facturas");
            $this->db->query("IF SCHEMA_ID(N'ventas') IS NOT NULL EXEC(N'DROP SCHEMA ventas')");
        }
        parent::tearDown();
    }

    public function testEsquemaPropioBitIdentityYNvarcharMax(): void
    {
        $this->db->query("IF SCHEMA_ID(N'ventas') IS NULL EXEC(N'CREATE SCHEMA ventas')");
        $this->db->query('CREATE TABLE ventas.facturas (
            id INT IDENTITY(1,1) PRIMARY KEY,
            cliente NVARCHAR(100) COLLATE Latin1_General_CS_AS NOT NULL,
            notas NVARCHAR(MAX) NULL,
            activa BIT NOT NULL DEFAULT 1,
            fecha DATE NOT NULL DEFAULT \'2025-03-15\',
            total DECIMAL(10,2) NOT NULL DEFAULT 0
        )');

        $fields = $this->db->getFieldData('ventas.facturas');
        $gen    = new ControllerGenerator();
        $pk     = $gen->detectPrimaryKey($this->db, 'ventas.facturas', $fields);

        $this->assertSame('id', $pk['name']);
        $this->assertTrue($pk['autoIncrement'], 'IDENTITY se detecta como autonumérico en esquema propio');

        $byName = [];
        foreach ($fields as $f) {
            $byName[$f->name] = $f;
        }
        $this->assertSame('boolean', $gen->normalizeType($byName['activa']), 'BIT → boolean/switch');
        $this->assertSame('text', $gen->normalizeType($byName['notas']), 'NVARCHAR(MAX) → text');

        // Insert con clave IDENTITY explícita.
        $longNote = str_repeat('Nota larga con acentos: ñandú y José. ', 300);
        $this->db->table('ventas.facturas')->insert([
            'id'      => 500,
            'cliente' => 'José Núñez',
            'notas'   => $longNote,
            'activa'  => 1,
            'fecha'   => '2025-03-15',
            'total'   => 123.45,
        ]);

        // Update que incluye la columna IDENTITY (el Builder debe quitarla del SET).
        $this->db->table('ventas.facturas')->where('id', 500)->update([
            'id'      => 500,
            'cliente' => 'José Núñez Actualizado',
        ]);

        $row = $this->db->table('ventas.facturas')->where('id', 500)->get()->getRowArray();
        $this->assertSame('José Núñez Actualizado', $row['cliente']);
        $this->assertSame($longNote, $row['notas']);

        // PortableSql: acentos graves, year, month, yearMonth, LIMIT sin ORDER BY.
        $sql = PortableSql::translate(
            'SELECT `id`, ' . PortableSql::year('`fecha`') . ' AS y, '
            . PortableSql::month('`fecha`') . ' AS m, '
            . PortableSql::yearMonth('`fecha`') . ' AS ym'
            . ' FROM ventas.`facturas` LIMIT 1'
        );
        $portable = $this->db->query($sql)->getRowArray();
        $this->assertSame(500, (int) $portable['id']);
        $this->assertSame(2025, (int) $portable['y']);
        $this->assertSame(3, (int) $portable['m']);
        $this->assertSame('2025-03', $portable['ym']);
    }

    public function testBusquedaIgnoraAcentosYMayusculasInclusoEnCollationCSAS(): void
    {
        $this->db->query('CREATE TABLE csas_clientes (
            id INT IDENTITY(1,1) PRIMARY KEY,
            nombre NVARCHAR(100) COLLATE Latin1_General_CS_AS NOT NULL,
            notas NVARCHAR(MAX) COLLATE Latin1_General_CS_AS NULL
        )');
        $this->testTable = 'csas_clientes';

        $this->initModelOnly('csas_clientes', 'id', ['nombre', 'notas']);
        $this->setPost([
            'nombre' => 'José Núñez',
            'notas'  => str_repeat('Detalle técnico de ñandú. ', 400),
        ]);
        $this->model->processFormInput();
        $this->assertSame([], $this->model->errors);

        $this->resetRequest();
        $this->setGet(['search' => ['value' => 'jose nunez']]);
        $this->assertSame(1, $this->model->getCountForSearch(), 'Encuentra "José Núñez" en columna CS_AS');

        $this->resetRequest();
        $this->setGet(['search' => ['value' => 'NANDU']]);
        $this->assertSame(1, $this->model->getCountForSearch(), 'Encuentra dentro de NVARCHAR(MAX) CS_AS');
    }

    public function testTransaccionesYSavepointsDeshacenEscrituras(): void
    {
        $this->db->query('CREATE TABLE tx_sqlsrv (id INT IDENTITY(1,1) PRIMARY KEY, nombre NVARCHAR(50))');
        $this->testTable = 'tx_sqlsrv';

        $this->db->transStart();
        $this->db->table('tx_sqlsrv')->insert(['nombre' => 'uno']);
        $this->db->query('SAVE TRANSACTION sp1');
        $this->db->table('tx_sqlsrv')->insert(['nombre' => 'dos']);
        $this->db->query('ROLLBACK TRANSACTION sp1');
        $this->db->transComplete();

        $rows = $this->db->table('tx_sqlsrv')->get()->getResultArray();
        $this->assertCount(1, $rows);
        $this->assertSame('uno', $rows[0]['nombre']);
    }

    private function initModelOnly(string $table, string $pk, array $fields): void
    {
        $this->loadRagnosHelpers();
        $this->resetRequest();
        \Ragnos\Controllers\Ragnos::$CI = null;
        $this->controller               = new \Tests\Support\Controllers\TestRDataset();
        $this->model                    = new \Tests\Support\Models\CrudTestModel($this->db);
        $this->model->primaryKey        = $pk;
        $this->controller->setModel($this->model);
        $this->model->configure($table, $fields, false);
    }
}
