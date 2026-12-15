<?php

namespace Tests\Ragnos\Database;

use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Database\DbErrorMessage;
use Ragnos\Database\SQLSRV\Connection;
use Ragnos\Database\SqlsrvSql;

/**
 * Traducción a SQL Server (SqlsrvSql), CTE sin prefijo y errores de SQL Server.
 * No necesita servidor SQL Server: corre en todos los motores.
 * Ver docs/plans/sqlserver.md.
 */
class SqlsrvSqlTest extends CIUnitTestCase
{
    public function testAcentosGravesYLimit(): void
    {
        $this->assertSame(
            'SELECT [customerNumber], [city] FROM [customers] ORDER BY [city] OFFSET 0 ROWS FETCH NEXT 10 ROWS ONLY;',
            SqlsrvSql::translate('SELECT `customerNumber`, `city` FROM `customers` ORDER BY `city` LIMIT 10;')
        );
        $this->assertSame(
            'SELECT a FROM t ORDER BY (SELECT NULL) OFFSET 20 ROWS FETCH NEXT 10 ROWS ONLY',
            SqlsrvSql::translate('SELECT a FROM t LIMIT 10 OFFSET 20')
        );
        $this->assertSame(
            'SELECT a FROM t ORDER BY (SELECT NULL) OFFSET 5 ROWS FETCH NEXT 3 ROWS ONLY',
            SqlsrvSql::translate('SELECT a FROM t LIMIT 5, 3')
        );
        $this->assertSame(
            'WITH c AS (SELECT a FROM t ORDER BY a OFFSET 0 ROWS FETCH NEXT 12 ROWS ONLY) SELECT a FROM c',
            SqlsrvSql::translate('WITH c AS (SELECT a FROM t ORDER BY a LIMIT 12) SELECT a FROM c')
        );
    }

    public function testNoTocaCadenasNiComillasDobles(): void
    {
        $this->assertSame(
            "SELECT '`literal`' AS [col], \"ya_citado\", [con]]corchete] FROM [tabla]",
            SqlsrvSql::translate("SELECT '`literal`' AS `col`, \"ya_citado\", `con]corchete` FROM `tabla`")
        );
    }

    public function testStripCteQualification(): void
    {
        $sql = ' WITH "rqcte_prueba" AS (SELECT id FROM t)  SELECT "rqcte_prueba"."id" FROM "ragnos_tests"."dbo"."rqcte_prueba"';
        $this->assertSame(
            ' WITH "rqcte_prueba" AS (SELECT id FROM t)  SELECT "rqcte_prueba"."id" FROM "rqcte_prueba"',
            Connection::stripCteQualification($sql)
        );
    }

    public function testErroresDeSqlServerConMensajeClaro(): void
    {
        $this->assertSame('unique', DbErrorMessage::classify([
            'code'    => '23000/2627',
            'message' => "Violation of UNIQUE KEY constraint 'UQ_clientes'. Cannot insert duplicate key in object 'dbo.clientes'.",
        ]));
        $this->assertSame('unique', DbErrorMessage::classify([
            'code'    => '23000/2601',
            'message' => "Cannot insert duplicate key row in object 'dbo.clientes' with unique index 'IX_email'.",
        ]));
        $this->assertSame('referenced', DbErrorMessage::classify([
            'code'    => '23000/547',
            'message' => 'The DELETE statement conflicted with the REFERENCE constraint "FK_pedidos_cliente".',
        ], DbErrorMessage::DELETE));
        $this->assertSame('missing_ref', DbErrorMessage::classify([
            'code'    => '23000/547',
            'message' => 'The INSERT statement conflicted with the FOREIGN KEY constraint "FK_pedidos_cliente".',
        ], DbErrorMessage::SAVE));
        $this->assertSame('check', DbErrorMessage::classify([
            'code'    => '23000/547',
            'message' => 'The INSERT statement conflicted with the CHECK constraint "CK_precio".',
        ], DbErrorMessage::SAVE));
        $this->assertSame('not_null', DbErrorMessage::classify([
            'code'    => '23000/515',
            'message' => "Cannot insert the value NULL into column 'nombre', table 'dbo.clientes'.",
        ]));
        $this->assertSame('too_long', DbErrorMessage::classify([
            'code'    => '22001/2628',
            'message' => "String or binary data would be truncated in table 'dbo.clientes', column 'nombre'.",
        ]));
        $this->assertSame('range', DbErrorMessage::classify([
            'code'    => '22003/8115',
            'message' => 'Arithmetic overflow error converting expression to data type numeric.',
        ]));
        $this->assertSame('format', DbErrorMessage::classify([
            'code'    => '22005/245',
            'message' => "Conversion failed when converting the nvarchar value 'abc' to data type int.",
        ]));
    }

    public function testElInstaladorDivideScriptsPorGo(): void
    {
        $script = "-- comentario\nCREATE TABLE t (a NVARCHAR(10));\nGO\nINSERT INTO t VALUES (N'linea1\nGO\nlinea2');\ngo -- fin\n";
        $this->assertSame(
            [
                'CREATE TABLE t (a NVARCHAR(10));',
                "INSERT INTO t VALUES (N'linea1\nGO\nlinea2');",
            ],
            \Ragnos\Database\SqlsrvInstaller::batches($script)
        );
    }
}
