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
}
