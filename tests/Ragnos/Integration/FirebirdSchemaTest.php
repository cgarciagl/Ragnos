<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Database\PortableSql;
use Ragnos\Generators\ControllerGenerator;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\CrudTestSetup;

/**
 * Lo propio de Firebird (RAGNOS_TEST_DB=firebird):
 * - Tabla heredada en MAYÚSCULAS con generador + trigger BEFORE INSERT.
 * - BLOB SUB_TYPE TEXT largo (> 32 KB, enlazado como parámetro).
 * - Tabla camelCase con IDENTITY, fechas y PortableSql.
 * - Columna BOOLEAN nativa ('1'/'0' → TRUE/FALSE) y SMALLINT con CHECK (0, 1)
 *   detectado como interruptor por ControllerGenerator.
 * - Transacciones y savepoints reales (rollback deshace escrituras).
 * Ver docs/plans/firebird.md.
 */
class FirebirdSchemaTest extends RagnosTestCase
{
    use CrudTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        if (!self::isFirebirdRun()) {
            $this->markTestSkipped('Solo con Firebird (RAGNOS_TEST_DB=firebird).');
        }
        $this->loadRagnosHelpers();
    }

    protected function tearDown(): void
    {
        if (self::isFirebirdRun()) {
            $this->cleanupCrudTest();
        }
        parent::tearDown();
    }

    private function legacyGeneratorTable(): void
    {
        $this->db->query('CREATE SEQUENCE GEN_FACTURAS_ID');
        $this->db->query('ALTER SEQUENCE GEN_FACTURAS_ID RESTART WITH 1000');
        $this->db->query('CREATE TABLE FACTURAS (
            FAC_ID INTEGER NOT NULL PRIMARY KEY,
            FAC_CLIENTE VARCHAR(80) NOT NULL,
            FAC_NOTAS BLOB SUB_TYPE TEXT,
            FAC_ACTIVA SMALLINT DEFAULT 1 CHECK (FAC_ACTIVA IN (0, 1))
        )');
        $this->db->query('CREATE TRIGGER TRG_FACTURAS_BI FOR FACTURAS ACTIVE BEFORE INSERT POSITION 0 AS
            BEGIN
                IF (NEW.FAC_ID IS NULL) THEN
                    NEW.FAC_ID = NEXT VALUE FOR GEN_FACTURAS_ID;
            END');
        $this->testTable = 'facturas';
    }

    public function testTablaMayusculasConGeneradorTriggerYBlobLargo(): void
    {
        $this->legacyGeneratorTable();
        $this->assertTrue($this->db->tableExists('facturas'));
        $this->assertSame(['fac_id', 'fac_cliente', 'fac_notas', 'fac_activa'], $this->db->getFieldNames('facturas'));

        $this->initModelOnly('facturas', 'fac_id', ['fac_cliente', 'fac_notas', 'fac_activa']);

        // > 32 KB para probar extractLongLiterals() con BLOB SUB_TYPE TEXT.
        $notes = str_repeat('Nota larga con acentos: ñandú y José. ', 1000);
        $this->setPost(['fac_cliente' => 'José Núñez', 'fac_notas' => $notes, 'fac_activa' => '1']);
        $this->model->processFormInput();
        $this->assertSame([], $this->model->errors);
        // Firebird 3 entrega 1001 después de RESTART WITH 1000 y Firebird 4+ entrega 1000:
        // se compara con el valor actual del generador.
        $current = (string) $this->db->query('SELECT GEN_ID(GEN_FACTURAS_ID, 0) AS v FROM RDB$DATABASE')->getRow()->v;
        $this->assertGreaterThanOrEqual(1000, (int) $current);
        $this->assertSame($current, (string) $this->model->insertedId, 'insertID() lee RETURNING del generador + trigger');

        $saved = $this->model->find((int) $current);
        $this->assertSame($notes, $saved['fac_notas'], 'BLOB SUB_TYPE TEXT > 32 KB de ida y vuelta');

        $this->resetRequest();
        $this->setGet(['search' => ['value' => 'JOSE NUNEZ']]);
        $this->assertSame(1, $this->model->getCountForSearch(), 'Búsqueda sin mayúsculas ni acentos (UNICODE_CI_AI)');

        // Un texto de más de 8191 caracteres no debe romper la búsqueda (antes:
        // CAST a VARCHAR(8191) daba "string right truncation" en toda la grilla).
        $this->resetRequest();
        $this->setGet(['search' => ['value' => 'NANDU']]);
        $this->assertSame(1, $this->model->getCountForSearch(), 'Búsqueda dentro de un BLOB de texto largo');
    }

    public function testBuscaEnColumnasDeOtrosJuegosDeCaracteres(): void
    {
        $this->db->query('CREATE TABLE HEREDADA (HER_ID INTEGER NOT NULL PRIMARY KEY, HER_WIN VARCHAR(30) CHARACTER SET WIN1252,
            HER_ISO VARCHAR(30) CHARACTER SET ISO8859_1, HER_MONTO NUMERIC(10,2), HER_FECHA DATE)');
        $this->testTable = 'heredada';
        $this->db->table('heredada')->insert(['her_id' => 1, 'her_win' => 'José', 'her_iso' => 'Núñez', 'her_monto' => 12.5, 'her_fecha' => '2026-01-31']);

        $found = fn (string $expression, string $text): int => $this->db->table('heredada')
            ->where(\Ragnos\Database\PortableSql::foldContains(portableSql($expression), $text, $this->db), null, false)
            ->countAllResults();
        $this->assertSame(1, $found('`her_win`', 'JOSE'));
        $this->assertSame(1, $found('`her_iso`', 'nuñez'));
        $this->assertSame(1, $found("CONCAT(`her_win`, ' ', `her_iso`)", 'jose nunez'));
        $this->assertSame(1, $found('`her_monto`', '12.5'));
        $this->assertSame(0, $found('`her_fecha`', 'jose'));
        $this->assertSame(1, $found('`her_fecha`', '2026-01'));
    }

    public function testGeneradorReconoceTriggerYSmallintConCheckComoSwitch(): void
    {
        $this->legacyGeneratorTable();
        $gen    = new ControllerGenerator();
        $fields = $this->db->getFieldData('facturas');
        $pk     = $gen->detectPrimaryKey($this->db, 'facturas', $fields);

        $this->assertSame('fac_id', $pk['name']);
        $this->assertTrue($pk['autoIncrement'], 'Trigger BEFORE INSERT con generador se detecta como autonumérico');

        $byName = [];
        foreach ($fields as $f) {
            $byName[$f->name] = $f;
        }
        $this->assertSame('boolean', $gen->normalizeType($byName['fac_activa']), 'SMALLINT con CHECK (0,1) → boolean/switch');
        $this->assertSame('text', $gen->normalizeType($byName['fac_notas']), 'BLOB SUB_TYPE TEXT → text');
    }

    public function testTablaCamelCaseConIdentityFechasYBooleanNativo(): void
    {
        $q = fn (string $id) => $this->db->escapeIdentifiers($id);
        $this->db->query('CREATE TABLE ' . $q('pedidosCamel') . ' ('
            . $q('orderNumber') . ' INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY, '
            . $q('orderDate') . ' DATE NOT NULL, '
            . $q('amount') . ' DECIMAL(10,2))');
        // Columna BOOLEAN nativa real (sin traducción del DDL de pruebas).
        $this->db->query("EXECUTE BLOCK AS BEGIN EXECUTE STATEMENT 'ALTER TABLE \"pedidosCamel\" ADD \"isActive\" BOOLEAN DEFAULT TRUE'; END");
        $this->db->resetDataCache();
        $this->testTable = 'pedidosCamel';
        $this->assertSame('"pedidosCamel"', $q('pedidosCamel'));

        $this->db->table('pedidosCamel')->insert([
            'orderDate' => '2025-03-15',
            'amount'    => 12.50,
            'isActive'  => '1',
        ]);
        $this->assertSame(1, $this->db->insertID());

        $sql = PortableSql::translate(
            'SELECT `orderNumber`, ' . PortableSql::yearMonth('`orderDate`') . ' AS mes, '
            . "`isActive`, CONCAT(`orderNumber`, '-', `amount`) AS etiqueta FROM `pedidosCamel` LIMIT 1"
        );
        $row = $this->db->query($sql)->getRowArray();
        $this->assertSame(1, $row['orderNumber']);
        $this->assertSame('2025-03', $row['mes']);
        $this->assertSame(1, $row['isActive']);
        $this->assertSame('1-12.50', $row['etiqueta']);
    }

    public function testTransaccionesYSavepointsDeshacenEscrituras(): void
    {
        $this->db->query('CREATE TABLE TX_FB (ID INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY, NOMBRE VARCHAR(50))');
        $this->testTable = 'tx_fb';

        $this->db->transStart();
        $this->db->table('tx_fb')->insert(['nombre' => 'uno']);
        $this->db->query('SAVEPOINT sp1');
        $this->db->table('tx_fb')->insert(['nombre' => 'dos']);
        $this->db->query('ROLLBACK TO SAVEPOINT sp1');
        $this->db->query('RELEASE SAVEPOINT sp1');
        $this->db->transComplete();

        $rows = $this->db->table('tx_fb')->get()->getResultArray();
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
