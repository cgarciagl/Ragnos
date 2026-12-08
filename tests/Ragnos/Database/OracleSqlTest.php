<?php

namespace Tests\Ragnos\Database;

use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Database\DbErrorMessage;
use Ragnos\Database\OracleNames;
use Ragnos\Database\OCI8\Result;
use Ragnos\Database\OracleSql;

/**
 * Traducción a Oracle y regla de nombres del driver Ragnos\Database\OCI8.
 * No necesita un servidor Oracle: corre en todos los motores.
 * Ver docs/plans/oracle.md.
 */
class OracleSqlTest extends CIUnitTestCase
{
    public function testReglaDeNombres(): void
    {
        $this->assertSame('GEN_USUARIOS', OracleNames::stored('gen_usuarios'));
        $this->assertSame('SPRIDEN_PIDM', OracleNames::stored('spriden_pidm'));
        $this->assertSame('customerNumber', OracleNames::stored('customerNumber'));
        $this->assertSame('SPRIDEN', OracleNames::stored('SPRIDEN'));
        $this->assertSame('Órdenes', OracleNames::stored('Órdenes'));

        $this->assertSame('gen_usuarios', OracleNames::ragnos('GEN_USUARIOS'));
        $this->assertSame('total', OracleNames::ragnos('TOTAL'));
        $this->assertSame('customerNumber', OracleNames::ragnos('customerNumber'));
        $this->assertSame('Órdenes', OracleNames::ragnos('Órdenes'));
    }

    public function testNombreEscritoEnMayusculasVuelveEnMayusculas(): void
    {
        $this->assertSame('zz_upper_col', OracleNames::ragnos('ZZ_UPPER_COL'));
        OracleNames::rememberUpper('ZZ_UPPER_COL');
        $this->assertSame('ZZ_UPPER_COL', OracleNames::stored('ZZ_UPPER_COL'));
        $this->assertSame('ZZ_UPPER_COL', OracleNames::ragnos('ZZ_UPPER_COL'));
        OracleNames::forgetUpper();
    }

    public function testComillasDeIdentificadoresYaCitados(): void
    {
        $this->assertSame('"GEN_USUARIOS"."USU_ID"', OracleNames::foldQuoted('"gen_usuarios"."usu_id"'));
        $this->assertSame('"CUSTOMERS"."customerNumber"', OracleNames::foldQuoted('"customers"."customerNumber"'));
    }

    public function testAcentosGravesSiguenLaRegla(): void
    {
        $this->assertSame(
            'SELECT "customerNumber", "CITY" FROM "CUSTOMERS" WHERE note = \'`no`\'',
            OracleSql::quoteBackticks('SELECT `customerNumber`, `city` FROM `customers` WHERE note = \'`no`\'')
        );
    }

    public function testLimitPasaAFetchFirst(): void
    {
        $this->assertSame('SELECT a FROM t ORDER BY a FETCH NEXT 10 ROWS ONLY', OracleSql::limit('SELECT a FROM t ORDER BY a LIMIT 10'));
        $this->assertSame('SELECT a FROM t OFFSET 20 ROWS FETCH NEXT 10 ROWS ONLY', OracleSql::limit('SELECT a FROM t LIMIT 10 OFFSET 20;'));
        $this->assertSame('SELECT a FROM t OFFSET 5 ROWS FETCH NEXT 3 ROWS ONLY', OracleSql::limit('SELECT a FROM t LIMIT 5, 3'));
        $this->assertSame('SELECT a FROM t', OracleSql::limit('SELECT a FROM t'));
    }

    public function testConcatDeVariasPartes(): void
    {
        $this->assertSame("SELECT (a || ', ' || b) AS n", OracleSql::concat("SELECT CONCAT(a, ', ', b) AS n"));
        $this->assertSame('SELECT CONCAT(a, b)', OracleSql::concat('SELECT CONCAT(a, b)'));
        $this->assertSame("SELECT 'CONCAT(a,b,c)'", OracleSql::concat("SELECT 'CONCAT(a,b,c)'"));
        $this->assertSame(
            "SUBSTR(CASE WHEN (a) IS NOT NULL THEN ' ' || (a) END || CASE WHEN (b) IS NOT NULL THEN ' ' || (b) END, NVL(LENGTH(' '), 0) + 1)",
            OracleSql::concat("CONCAT_WS(' ', a, b)")
        );
    }

    public function testAliasDeTablaSinAsYFromDual(): void
    {
        $this->assertSame(
            'SELECT o.a, (SELECT AVG(t) FROM (SELECT 1 AS t FROM x) "Sub") AS "Promedio" FROM orders o JOIN lines l ON 1 = 1 FROM DUAL',
            OracleSql::translate('SELECT o.a, (SELECT AVG(t) FROM (SELECT 1 AS t FROM x) AS `Sub`) AS `Promedio` FROM orders AS o JOIN lines AS l ON 1 = 1 FROM DUAL')
        );
        // Sin AS también es un alias de columna válido en Oracle.
        $this->assertSame("SELECT (SELECT COUNT(*) FROM t) total FROM DUAL", OracleSql::translate('SELECT (SELECT COUNT(*) FROM t) AS total;'));
        $this->assertSame("SELECT 'FROM' AS x FROM DUAL", OracleSql::translate("SELECT 'FROM' AS x"));
        $this->assertSame(
            'WITH c AS (SELECT a FROM t ORDER BY a FETCH NEXT 12 ROWS ONLY) SELECT a FROM c',
            OracleSql::translate('WITH c AS (SELECT a FROM t ORDER BY a LIMIT 12) SELECT a FROM c')
        );
    }

    public function testElInstaladorDivideScriptsDeSqlPlus(): void
    {
        $script = "-- comentario\nSET DEFINE OFF\nBEGIN\n  NULL;\nEND;\n/\n\nCREATE TABLE t (a VARCHAR2(10)); -- fin\nINSERT INTO t VALUES ('uno;\n\ndos');\nCOMMIT;\n";
        $this->assertSame(
            ["BEGIN\n  NULL;\nEND;", 'CREATE TABLE t (a VARCHAR2(10))', "INSERT INTO t VALUES ('uno;\n\ndos')", 'COMMIT'],
            \Ragnos\Database\OracleInstaller::statements($script)
        );
    }

    public function testLiteralesLargosSeEnlazan(): void
    {
        if (!extension_loaded('oci8')) {
            $this->markTestSkipped('El driver de Oracle necesita la extensión oci8.');
        }
        $long = str_repeat("x'", 2500);
        [$sql, $values] = \Ragnos\Database\OCI8\Connection::extractLongLiterals("INSERT INTO t (a, b) VALUES ('corto', '" . str_replace("'", "''", $long) . "')");
        $this->assertSame("INSERT INTO t (a, b) VALUES ('corto', :ragnos_lob0)", $sql);
        $this->assertSame([':ragnos_lob0' => $long], $values);
    }

    public function testNumerosConCeroInicial(): void
    {
        $this->assertSame('0.5', Result::fixNumber('.5'));
        $this->assertSame('-0.25', Result::fixNumber('-.25'));
        $this->assertSame('12.5', Result::fixNumber('12.5'));
    }

    public function testErroresDeOracleConMensajeClaro(): void
    {
        $this->assertSame('unique', DbErrorMessage::classify(['code' => 1, 'message' => 'ORA-00001: unique constraint (RAGNOS.SYS_C1) violated']));
        $this->assertSame('referenced', DbErrorMessage::classify(['code' => 2292, 'message' => 'ORA-02292: integrity constraint violated - child record found'], DbErrorMessage::DELETE));
        $this->assertSame('missing_ref', DbErrorMessage::classify(['code' => 2291, 'message' => 'ORA-02291: integrity constraint violated - parent key not found']));
        $this->assertSame('not_null', DbErrorMessage::classify(['code' => 1400, 'message' => 'ORA-01400: cannot insert NULL into ("RAGNOS"."T"."A")']));
        $this->assertSame('too_long', DbErrorMessage::classify(['code' => 12899, 'message' => 'ORA-12899: value too large for column']));
    }

    public function testRaiseApplicationErrorLlegaAlUsuario(): void
    {
        $error = ['code' => 20001, 'message' => "ORA-20001: La persona ya tiene una inscripción activa.\nORA-06512: at \"SATURN.TRG_SPRIDEN\", line 4\nORA-04088: error during execution of trigger"];
        $this->assertSame('application', DbErrorMessage::classify($error));
        $this->assertSame('La persona ya tiene una inscripción activa.', DbErrorMessage::friendly($error, DbErrorMessage::SAVE, 'Error'));
        $this->assertSame('Error', DbErrorMessage::friendly(['code' => 20001, 'message' => 'ORA-20001: '], DbErrorMessage::SAVE, 'Error'));
    }
}
