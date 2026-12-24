<?php

namespace Tests\Ragnos\Database;

use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Database\DbErrorMessage;
use Ragnos\Database\Firebird\Connection;
use Ragnos\Database\FirebirdSql;

/**
 * Traducción a Firebird (FirebirdSql), literales largos y errores de
 * Firebird. No necesita servidor Firebird: corre en todos los motores.
 * Ver docs/plans/firebird.md.
 */
class FirebirdSqlTest extends CIUnitTestCase
{
    public function testAcentosGravesYLimit(): void
    {
        $this->assertSame(
            'SELECT "customerNumber", "CITY" FROM "CUSTOMERS" ORDER BY "CITY" FETCH NEXT 10 ROWS ONLY',
            FirebirdSql::translate('SELECT `customerNumber`, `city` FROM `customers` ORDER BY `city` LIMIT 10;')
        );
        $this->assertSame(
            'SELECT a FROM t OFFSET 20 ROWS FETCH NEXT 10 ROWS ONLY',
            FirebirdSql::translate('SELECT a FROM t LIMIT 10 OFFSET 20')
        );
        $this->assertSame(
            'SELECT a FROM t OFFSET 5 ROWS FETCH NEXT 3 ROWS ONLY',
            FirebirdSql::translate('SELECT a FROM t LIMIT 5, 3')
        );
        $this->assertSame(
            'WITH c AS (SELECT a FROM t ORDER BY a FETCH NEXT 12 ROWS ONLY) SELECT a FROM c',
            FirebirdSql::translate('WITH c AS (SELECT a FROM t ORDER BY a LIMIT 12) SELECT a FROM c')
        );
    }

    public function testConcatYConcatWs(): void
    {
        $this->assertSame(
            "SELECT (COALESCE(a, '') || COALESCE(', ', '') || COALESCE(b, '')) AS n",
            FirebirdSql::concat("SELECT CONCAT(a, ', ', b) AS n")
        );
        $this->assertSame(
            "SELECT (COALESCE(a, '') || COALESCE(b, ''))",
            FirebirdSql::concat('SELECT CONCAT(a, b)')
        );
        $this->assertSame(
            "SELECT 'CONCAT(a,b)'",
            FirebirdSql::concat("SELECT 'CONCAT(a,b)'")
        );
        $this->assertSame(
            "CASE WHEN (' ') IS NULL THEN NULL ELSE SUBSTRING((CASE WHEN (a) IS NOT NULL THEN (' ') || (a) ELSE '' END || CASE WHEN (b) IS NOT NULL THEN (' ') || (b) ELSE '' END) FROM CHAR_LENGTH(' ') + 1) END",
            FirebirdSql::concat("CONCAT_WS(' ', a, b)")
        );
    }

    public function testSelectSinFromRecibeFromRdbDatabase(): void
    {
        $this->assertSame(
            'SELECT (SELECT COUNT(*) FROM t) AS total FROM RDB$DATABASE',
            FirebirdSql::translate('SELECT (SELECT COUNT(*) FROM t) AS total;')
        );
        $this->assertSame(
            "SELECT 'FROM' AS x FROM RDB\$DATABASE",
            FirebirdSql::translate("SELECT 'FROM' AS x")
        );
        $this->assertSame(
            'SELECT a FROM t',
            FirebirdSql::translate('SELECT a FROM t;')
        );
    }

    public function testLiteralesLargosSeEnlazan(): void
    {
        $long = str_repeat("x'", 16000); // > LONG_LITERAL_BYTES (30000)
        [$sql, $values] = Connection::extractLongLiterals(
            "INSERT INTO t (a, b) VALUES ('corto', '" . str_replace("'", "''", $long) . "')"
        );
        $this->assertSame("INSERT INTO t (a, b) VALUES ('corto', ?)", $sql);
        $this->assertSame([$long], $values);
    }

    public function testErroresDeFirebirdConMensajeClaro(): void
    {
        $this->assertSame('unique', DbErrorMessage::classify([
            'code'    => -803,
            'message' => 'violation of PRIMARY or UNIQUE KEY constraint "INTEG_2" on table "CLIENTES"',
        ]));
        $this->assertSame('referenced', DbErrorMessage::classify([
            'code'    => -530,
            'message' => 'violation of FOREIGN KEY constraint "FK_PEDIDOS" on table "PEDIDOS" Foreign key references are present for the record',
        ], DbErrorMessage::DELETE));
        $this->assertSame('missing_ref', DbErrorMessage::classify([
            'code'    => -530,
            'message' => 'violation of FOREIGN KEY constraint "FK_PEDIDOS" on table "PEDIDOS" Foreign key reference target does not exist',
        ], DbErrorMessage::SAVE));
        $this->assertSame('not_null', DbErrorMessage::classify([
            'code'    => -625,
            'message' => 'validation error for column "CLIENTES"."NOMBRE", value "*** null ***"',
        ]));
        $this->assertSame('too_long', DbErrorMessage::classify([
            'code'    => -303,
            'message' => 'arithmetic exception, numeric overflow, or string truncation string right truncation',
        ]));
        $this->assertSame('range', DbErrorMessage::classify([
            'code'    => -303,
            'message' => 'arithmetic exception, numeric overflow, or string truncation',
        ]));
        $this->assertSame('format', DbErrorMessage::classify([
            'code'    => -413,
            'message' => 'conversion error from string "mañana"',
        ]));
        $this->assertSame('check', DbErrorMessage::classify([
            'code'    => -297,
            'message' => 'Operation violates CHECK constraint INTEG_5 on view or table ARTICULOS',
        ]));
    }

    public function testElInstaladorDivideScriptsConSetTerm(): void
    {
        $script = "-- comentario\nSET TERM ^ ;\nEXECUTE BLOCK AS BEGIN\n  EXECUTE STATEMENT 'DROP TABLE \"T\"';\nEND^\nSET TERM ; ^\n\nCREATE TABLE t (a VARCHAR(10)); -- fin\nINSERT INTO t VALUES ('uno;\n\ndos');\nCOMMIT;\n";
        $this->assertSame(
            [
                "EXECUTE BLOCK AS BEGIN\n  EXECUTE STATEMENT 'DROP TABLE \"T\"';\nEND",
                'CREATE TABLE t (a VARCHAR(10))',
                "INSERT INTO t VALUES ('uno;\n\ndos')",
                'COMMIT',
            ],
            \Ragnos\Database\FirebirdInstaller::statements($script)
        );
    }

    public function testUnaConsultaConWithEsLectura(): void
    {
        $db = new Connection(['DBDriver' => 'Ragnos\Database\Firebird']);

        // Las búsquedas llevan CHARACTER SET UTF8, que CodeIgniter leía como SET.
        $search = FirebirdSql::translate('WITH c AS (SELECT a FROM t) SELECT a FROM c')
            . ' WHERE CAST((a) AS BLOB SUB_TYPE TEXT CHARACTER SET UTF8) COLLATE UNICODE_CI_AI LIKE \'%x%\'';
        $this->assertFalse($db->isWriteType($search));
        $this->assertFalse($db->isWriteType('SELECT a FROM t'));
        $this->assertTrue($db->isWriteType('UPDATE t SET a = 1'));
        $this->assertTrue($db->isWriteType('UPDATE OR INSERT INTO t (a) VALUES (1)'));
    }

    public function testElPatronDeBusquedaCubreLasVariantesDeCadaLetra(): void
    {
        $pattern = FirebirdSql::containsPattern('Ñu 5%');

        $this->assertStringStartsWith('%[', $pattern);
        $this->assertStringEndsWith(' 5!%%', $pattern);
        foreach (['n', 'N', 'ñ', 'Ñ', 'u', 'U', 'ú', 'Ü'] as $variant) {
            $this->assertStringContainsString($variant, $pattern);
        }
        $this->assertSame($pattern, FirebirdSql::containsPattern('nú 5%'), 'Da igual cómo se escriba');
        $this->assertSame('%!(1!-2!)!!%', FirebirdSql::containsPattern('(1-2)!'));
    }

    public function testBuscarConvierteLosNumerosATexto(): void
    {
        $escape = static fn (string $value): string => str_replace("'", "''", $value);

        $this->assertStringStartsWith("('' || (\"precio\")) SIMILAR TO '", FirebirdSql::contains('"precio"', '5', $escape));
        $this->assertStringContainsString("''", FirebirdSql::contains('"a"', "O'Neil", $escape));
        $this->assertStringContainsString('UNICODE_CI_AI', FirebirdSql::contains('"a"', str_repeat('a', 101), $escape));
    }
}
