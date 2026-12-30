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
    private const CLAVES = ['database.default.schema', 'database.default.DBDriver'];

    /** @var array<string, array{env: mixed, server: mixed, proceso: string|false}> */
    private array $previas = [];

    /** El .env del proyecto llena $_ENV y $_SERVER, que env() lee antes que getenv(). */
    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::CLAVES as $clave) {
            $this->previas[$clave] = ['env' => $_ENV[$clave] ?? null, 'server' => $_SERVER[$clave] ?? null, 'proceso' => getenv($clave)];
            $this->ponerEnv($clave, null);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->previas as $clave => $previa) {
            putenv($previa['proceso'] === false ? $clave : "{$clave}={$previa['proceso']}");
            unset($_ENV[$clave], $_SERVER[$clave]);
            if ($previa['env'] !== null) {
                $_ENV[$clave] = $previa['env'];
            }
            if ($previa['server'] !== null) {
                $_SERVER[$clave] = $previa['server'];
            }
        }
        parent::tearDown();
    }

    private function ponerEnv(string $clave, ?string $valor): void
    {
        unset($_ENV[$clave], $_SERVER[$clave]);
        putenv($valor === null ? $clave : "{$clave}={$valor}");
    }

    public function testElEsquemaDelEnvLlegaALaConexion(): void
    {
        $this->ponerEnv('database.default.DBDriver', 'Postgre');
        $this->ponerEnv('database.default.schema', 'ventas');

        $this->assertSame('ventas', (new Database())->default['schema']);
    }

    public function testSinEsquemaEnElEnvDecideElDriver(): void
    {
        $this->assertArrayNotHasKey('schema', (new Database())->default);
    }
}
