<?php

namespace Tests\Ragnos\Regression;

use App\Models\Dashboard;
use CodeIgniter\Events\Events;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

/** El reporte de ventas por línea de la demo no terminaba en SQLite con 100 000 órdenes. */
class DemoSalesByLineTest extends RagnosTestCase
{
    use RequestSimulator;

    private const TABLES = ['orderdetails', 'orders', 'products'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        cache()->clean();
        $this->createTestTable('products', ['productCode' => ['type' => 'VARCHAR(15)'], 'productLine' => ['type' => 'VARCHAR(50)']]);
        $this->createTestTable('orders', ['orderNumber' => ['type' => 'INTEGER'], 'orderDate' => ['type' => 'DATE'], 'status' => ['type' => 'VARCHAR(15)']]);
        $this->createTestTable('orderdetails', [
            'orderNumber'     => ['type' => 'INTEGER'],
            'productCode'     => ['type' => 'VARCHAR(15)'],
            'quantityOrdered' => ['type' => 'INTEGER'],
            'priceEach'       => ['type' => 'DECIMAL(10,2)'],
        ]);
    }

    protected function tearDown(): void
    {
        Events::removeAllListeners('DBQuery');
        cache()->clean();
        foreach (self::TABLES as $table) {
            $this->dropTestTable($this->db->escapeIdentifiers($table));
        }
        parent::tearDown();
    }

    private function order(int $number, string $date, string $status, string $product, int $quantity): void
    {
        $this->insertTestData('orders', ['orderNumber' => $number, 'orderDate' => $date, 'status' => $status]);
        $this->insertTestData('orderdetails', ['orderNumber' => $number, 'productCode' => $product, 'quantityOrdered' => $quantity, 'priceEach' => 10]);
    }

    public function testSumaLosDoceMesesConOrdenesMasRecientes(): void
    {
        $this->insertTestData('products', ['productCode' => 'A', 'productLine' => 'Autos']);
        $this->insertTestData('products', ['productCode' => 'B', 'productLine' => 'Barcos']);

        // 2025-01 a 2026-02 sin agosto: 13 meses con órdenes; enero de 2025 queda fuera.
        $number = 0;
        foreach ([1, 2, 3, 4, 5, 6, 7, 9, 10, 11, 12] as $month) {
            $this->order(++$number, sprintf('2025-%02d-20', $month), 'Shipped', 'A', $month);
        }
        $this->order(++$number, '2025-02-01', 'Shipped', 'A', 100);  // primer día del periodo
        $this->order(++$number, '2025-01-31', 'Shipped', 'A', 1000); // un día antes
        $this->order(++$number, '2026-01-15', 'Shipped', 'B', 7);
        $this->order(++$number, '2026-02-28', 'Cancelled', 'B', 50); // cuenta como mes, no como venta

        $queries = '';
        Events::on('DBQuery', static function ($query) use (&$queries): void {
            $queries .= $query . "\n";
        });
        $rows = (new Dashboard())->ventasPorLinea();

        $totals = array_map(static fn (array $r): array => [$r['productLine'], (float) $r['Total']], $rows);
        $this->assertSame([
            ['Autos', 120.0], ['Autos', 110.0], ['Autos', 100.0], ['Autos', 90.0], ['Autos', 70.0], ['Autos', 60.0],
            ['Autos', 50.0], ['Autos', 40.0], ['Autos', 30.0], ['Autos', 1020.0], ['Barcos', 70.0],
        ], $totals);
        $this->assertStringEndsWith('/2025', $rows[0]['Mes']);
        $this->assertStringEndsWith('/2026', $rows[10]['Mes']);

        // Unida con JOIN, SQLite recalculaba la CTE por cada renglón vendido.
        $this->assertStringContainsString('Last12Months', $queries);
        $this->assertDoesNotMatchRegularExpression('/JOIN\s+\S?Last12Months/i', $queries);
    }
}
