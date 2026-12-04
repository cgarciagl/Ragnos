<?php

namespace Tests\Ragnos\Database;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Database\PortableSql;

class PortableSqlTest extends CIUnitTestCase
{
    private function db(string $platform): BaseConnection
    {
        $db = $this->createMock(BaseConnection::class);
        $db->method('getPlatform')->willReturn($platform);
        return $db;
    }

    public function testEnMysqlNoCambiaNada(): void
    {
        $sql = 'SELECT `customerNumber` AS `Cliente` FROM customers';
        $this->assertSame($sql, PortableSql::translate($sql, $this->db('MySQLi')));
    }

    public function testEnPostgresCambiaAcentosGravesPorComillasDobles(): void
    {
        $this->assertSame(
            'SELECT c."customerNumber" AS "Cliente" FROM customers c',
            PortableSql::translate('SELECT c.`customerNumber` AS `Cliente` FROM customers c', $this->db('Postgre'))
        );
    }

    public function testNoTocaCadenasNiIdentificadoresYaCitados(): void
    {
        $this->assertSame(
            "SELECT 'it''s `literal`', \"ya`citado\", \"x\" FROM t",
            PortableSql::translate("SELECT 'it''s `literal`', \"ya`citado\", `x` FROM t", $this->db('Postgre'))
        );
    }

    public function testSinAcentosGravesDevuelveIgual(): void
    {
        $sql = 'SELECT 1';
        $this->assertSame($sql, PortableSql::translate($sql, $this->db('Postgre')));
    }

    public function testEnSqliteNoCambiaElSql(): void
    {
        $sql = 'SELECT `customerNumber` AS `Cliente` FROM customers';
        $this->assertSame($sql, PortableSql::translate($sql, $this->db('SQLite3')));
    }

    public function testConcatAgregadoParaSqliteViejoIgnoraNulos(): void
    {
        $conn = new \SQLite3(':memory:');
        PortableSql::registerConcat($conn);

        $this->assertSame('Pérez, Ana', $conn->querySingle("SELECT CONCAT('Pérez', ', ', 'Ana')"));
        $this->assertSame('ab', $conn->querySingle("SELECT CONCAT('a', NULL, 'b')"));
        $this->assertSame('7/2004', $conn->querySingle("SELECT CONCAT(7, '/', 2004)"));
        $this->assertSame('a-b', $conn->querySingle("SELECT CONCAT_WS('-', 'a', NULL, 'b')"));
        $conn->close();
    }

    public function testConexionSqliteDeRagnosTieneConcat(): void
    {
        $db = \Config\Database::connect('tests');
        if ($db->getPlatform() !== 'SQLite3') {
            $this->markTestSkipped('Solo con SQLite.');
        }

        PortableSql::translate('SELECT 1', $db);
        $row = $db->query("SELECT CONCAT('a', ', ', 'b') AS v")->getRowArray();
        $this->assertSame('a, b', $row['v']);
    }
}
