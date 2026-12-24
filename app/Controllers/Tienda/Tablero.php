<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDashboardController;
use Ragnos\Database\PortableSql;

/**
 * Tablero declarativo de la demo: cada widget es una consulta.
 * Compáralo con app/Views/admin/dashboard.php, hecho a mano.
 *
 * 'cache' => 60: las sumas sobre todas las ventas se calculan una vez por
 * minuto, no una vez por persona que abre el tablero.
 */
class Tablero extends RDashboardController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle(lang('Demo.tb_title'));

        $venta = '`d`.`quantityOrdered` * `d`.`priceEach`';
        $mes   = PortableSql::yearMonth('`o`.`orderDate`');

        // Los alias de columna son los encabezados y nombres de serie que se ven en pantalla.
        $cMes          = lang('Demo.tb_month');
        $cVentas       = lang('Demo.tb_sales');
        $cEstado       = lang('Demo.tb_status');
        $cOrdenes      = lang('Demo.tb_orders_plain');
        $cLinea        = lang('Demo.tb_line_plain');
        $cPais         = lang('Demo.tb_country_plain');
        $cCliente      = lang('Demo.tb_customer');
        $cPaisTabla    = lang('Demo.tb_country');
        $cOrdenesTabla = lang('Demo.tb_orders');
        $cTotal        = lang('Demo.tb_total');


        $this->addKpi('clientes', lang('Demo.tb_customers'), 'SELECT COUNT(*) FROM `customers`', ['icon' => 'bi-people', 'color' => 'primary']);
        $this->addKpi('ordenes', lang('Demo.tb_orders_kpi'), 'SELECT COUNT(*) FROM `orders`', ['icon' => 'bi-send', 'color' => 'info']);
        $this->addKpi('ventas', lang('Demo.tb_total_sales'), "SELECT SUM({$venta}) FROM `orderdetails` `d`", ['icon' => 'bi-currency-dollar', 'color' => 'success', 'format' => 'money', 'cache' => 60]);
        $this->addKpi('enviadas', lang('Demo.tb_shipped_orders'), "SELECT 100.0 * SUM(CASE WHEN `status` = 'Shipped' THEN 1 ELSE 0 END) / COUNT(*) FROM `orders`", ['icon' => 'bi-truck', 'color' => 'warning', 'format' => 'percent']);

        $this->addChart('ventasMes', lang('Demo.tb_sales_by_month'), 'area', "
            SELECT {$mes} AS `{$cMes}`, SUM({$venta}) AS `{$cVentas}`
            FROM `orders` `o` JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY {$mes} ORDER BY 1", ['width' => 8, 'format' => 'money', 'cache' => 60]);
        $this->addChart('estados', lang('Demo.tb_orders_by_status'), 'doughnut', "
            SELECT `status` AS `{$cEstado}`, COUNT(*) AS `{$cOrdenes}` FROM `orders` GROUP BY `status` ORDER BY 2 DESC", ['width' => 4]);
        $this->addChart('lineas', lang('Demo.tb_sales_by_line'), 'hbar', "
            SELECT `p`.`productLine` AS `{$cLinea}`, SUM({$venta}) AS `{$cVentas}`
            FROM `orderdetails` `d` JOIN `products` `p` ON `p`.`productCode` = `d`.`productCode`
            GROUP BY `p`.`productLine` ORDER BY 2", ['format' => 'money', 'cache' => 60]);
        $this->addChart('paises', lang('Demo.tb_sales_by_country'), 'map', "
            SELECT `c`.`country` AS `{$cPais}`, SUM({$venta}) AS `{$cVentas}`
            FROM `customers` `c`
            JOIN `orders` `o` ON `o`.`customerNumber` = `c`.`customerNumber`
            JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY `c`.`country`", ['format' => 'money', 'cache' => 600, 'nameMap' => ['United States' => 'USA', 'United Kingdom' => 'UK']]);

        $this->addTable('topClientes', lang('Demo.tb_top_customers'), "
            SELECT `c`.`customerName` AS `{$cCliente}`, `c`.`country` AS `{$cPaisTabla}`, COUNT(DISTINCT `o`.`orderNumber`) AS `{$cOrdenesTabla}`, SUM({$venta}) AS `{$cTotal}`
            FROM `customers` `c`
            JOIN `orders` `o` ON `o`.`customerNumber` = `c`.`customerNumber`
            JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY `c`.`customerNumber`, `c`.`customerName`, `c`.`country`
            ORDER BY 4 DESC LIMIT 10", ['cache' => 60, 'formats' => [$cOrdenesTabla => 'number', $cTotal => 'money']]);
    }
}
