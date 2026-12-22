<?php

namespace Tests\App;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * PostgreSQL: database.default.schema del .env se ignoraba: CodeIgniter solo lee del .env
 * las claves declaradas en $default.
 */
final class DatabaseSchemaEnvTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        putenv('database.default.schema');
        putenv('database.default.DBDriver');
        parent::tearDown();
    }

    public function testElEsquemaDelEnvLlegaALaConexion(): void
    {
        putenv('database.default.DBDriver=Postgre');
        putenv('database.default.schema=ventas');

        $this->assertSame('ventas', (new Database())->default['schema']);
    }

    public function testSinEsquemaEnElEnvDecideElDriver(): void
    {
        $this->assertArrayNotHasKey('schema', (new Database())->default);
    }
}
