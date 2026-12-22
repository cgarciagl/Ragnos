<?php

namespace Tests\Ragnos\Integration;

use App\Commands\MakeDataset;
use CodeIgniter\Test\StreamFilterTrait;
use Tests\Ragnos\RagnosTestCase;

/**
 * ragnos:make con tablas de SQL Server fuera del esquema de la conexión:
 * decía que "ventas.facturas" no existía y no generaba nada.
 */
class SqlsrvMakeDatasetTest extends RagnosTestCase
{
    use StreamFilterTrait;

    private string $folder = '';
    private array $argv    = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! self::isSqlsrvRun()) {
            $this->markTestSkipped('Solo con SQL Server (RAGNOS_TEST_DB=sqlsrv).');
        }

        $this->argv   = $_SERVER['argv'] ?? [];
        $this->folder = 'Zz' . bin2hex(random_bytes(4));

        $this->db->query("IF SCHEMA_ID(N'ventas') IS NULL EXEC(N'CREATE SCHEMA ventas')");
        $this->db->query('CREATE TABLE monedas (id INT IDENTITY(1,1) PRIMARY KEY, nombre NVARCHAR(20) NOT NULL)');
        // Mismo nombre en los dos esquemas: no deben confundirse.
        $this->db->query('CREATE TABLE clientes (id INT IDENTITY(1,1) PRIMARY KEY, nombre NVARCHAR(20) NOT NULL)');
        $this->db->query('CREATE TABLE ventas.clientes (codigo NVARCHAR(10) PRIMARY KEY, nombre NVARCHAR(50) NOT NULL)');
        $this->db->query('CREATE TABLE ventas.facturas (
            serie NVARCHAR(4) NOT NULL,
            numero INT NOT NULL,
            folio INT IDENTITY(1,1) NOT NULL UNIQUE,
            cliente NVARCHAR(10) NOT NULL REFERENCES ventas.clientes (codigo),
            moneda INT NOT NULL REFERENCES dbo.monedas (id),
            PRIMARY KEY (serie, numero)
        )');
        $this->db->query('CREATE TABLE pagos (
            id INT IDENTITY(1,1) PRIMARY KEY,
            folio INT NOT NULL REFERENCES ventas.facturas (folio),
            cliente INT NOT NULL REFERENCES dbo.clientes (id)
        )');
        // La conexión ya tiene la lista de tablas en caché, como en la app.
        $this->db->listTables();
    }

    protected function tearDown(): void
    {
        if (self::isSqlsrvRun()) {
            $_SERVER['argv'] = $this->argv;
            helper('filesystem');
            if (is_dir(APPPATH . 'Controllers/' . $this->folder)) {
                delete_files(APPPATH . 'Controllers/' . $this->folder, true);
                rmdir(APPPATH . 'Controllers/' . $this->folder);
            }
            $this->db->wipe();
            $this->db->query("IF SCHEMA_ID(N'ventas') IS NOT NULL EXEC(N'DROP SCHEMA ventas')");
        }
        parent::tearDown();
    }

    public function testTablaDeOtroEsquema(): void
    {
        $source = $this->make('Facturas', 'ventas.facturas');

        $this->assertStringContainsString("setTableName('ventas.facturas')", $source);
        // Clave compuesta: se usa la columna única, que además es IDENTITY.
        $this->assertStringContainsString("setIdField('folio')", $source);
        $this->assertStringContainsString("\n        \$this->setAutoIncrement(true);", $source);
        foreach (['serie', 'numero', 'cliente', 'moneda'] as $column) {
            $this->assertStringContainsString("addField('{$column}'", $source);
        }
    }

    public function testLlavesForaneasConservanElEsquema(): void
    {
        // Datasets de las tablas referidas, en este orden: el de dbo.clientes
        // no debe tomarse por el de ventas.clientes.
        $this->make('Aclientes', 'clientes');
        $this->make('Monedas', 'dbo.monedas');

        $source = $this->make('Facturas', 'ventas.facturas');
        $this->assertStringContainsString('--table ventas.clientes', $source, 'sin dataset, la sugerencia lleva el esquema');
        $this->assertStringContainsString("\n        " . $this->search('moneda', 'Monedas'), $source, "encuentra el dataset de 'dbo.monedas'");

        $this->make('Clientes', 'ventas.clientes');
        $source = $this->make('Facturas2', 'ventas.facturas');
        $this->assertStringContainsString("\n        " . $this->search('cliente', 'Clientes'), $source);

        $source = $this->make('Pagos', 'pagos');
        $this->assertStringContainsString("\n        " . $this->search('folio', 'Facturas'), $source);
        $this->assertStringContainsString("\n        " . $this->search('cliente', 'Aclientes'), $source);
    }

    public function testTablaDelEsquemaPorDefecto(): void
    {
        $this->assertStringContainsString("setTableName('monedas')", $this->make('Una', 'monedas'));
        $this->assertStringContainsString("setTableName('dbo.monedas')", $this->make('Dos', 'dbo.monedas'));
    }

    public function testTablaInexistente(): void
    {
        // factura_ y factura%: el nombre se compara literal, no con LIKE.
        foreach (['nada', 'ventas.nada', 'nada.facturas', 'facturas', 'ventas.factura_', 'ventas.factura%'] as $table) {
            $this->assertSame('', $this->make('Nada', $table), $table);
            $this->assertStringContainsString("'{$table}'", $this->getStreamFilterBuffer());
        }
    }

    public function testFromSpecSoloAvisaSiLaTablaNoExiste(): void
    {
        $warning = static fn (string $table): string => \Ragnos\Generators\Msg::t('tableMissingWarn', $table);

        foreach (['ventas.facturas' => false, 'dbo.monedas' => false, 'monedas' => false, 'ventas.nada' => true, 'nada' => true] as $table => $warns) {
            $file = tempnam(sys_get_temp_dir(), 'spec');
            file_put_contents($file, json_encode([
                'ragnosSpec' => 1,
                'controller' => $this->folder . '/Spec',
                'title'      => 'Spec',
                'table'      => $table,
                'primaryKey' => ['name' => 'id', 'autoIncrement' => true],
                'fields'     => [['name' => 'nombre', 'label' => 'Nombre', 'type' => 'text']],
            ]));
            $this->runMake(['--from-spec=' . $file, '--dry-run']);
            unlink($file);

            $output = $this->getStreamFilterBuffer();
            $this->assertStringContainsString("setTableName('{$table}')", $output);
            $this->assertSame($warns, str_contains($output, $warning($table)), $table);
        }
    }

    private function search(string $column, string $controller): string
    {
        return "\$this->addSearch('{$column}', '{$this->folder}\\\\{$controller}');";
    }

    /** Código generado por ragnos:make --table, o '' si no generó nada. */
    private function make(string $name, string $table): string
    {
        $this->runMake([$this->folder . '/' . $name, '--table=' . $table], [$this->folder . '/' . $name]);
        $file = APPPATH . 'Controllers/' . $this->folder . '/' . $name . '.php';

        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    private function runMake(array $argv, array $params = []): void
    {
        $this->resetStreamFilterBuffer();
        $_SERVER['argv'] = ['spark', 'ragnos:make', ...$argv];
        (new MakeDataset(service('logger'), service('commands')))->run($params);
    }
}
