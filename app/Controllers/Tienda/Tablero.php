<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDashboardController;
use Ragnos\Database\PortableSql;

/**
 * Tablero declarativo de la demo: cada widget es una consulta.
 * Compáralo con app/Views/admin/dashboard.php, hecho a mano.
 */
class Tablero extends RDashboardController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle('Tablero de ventas');

        $venta = '`d`.`quantityOrdered` * `d`.`priceEach`';
        $mes   = PortableSql::yearMonth('`o`.`orderDate`');

        $this->addKpi('clientes', 'Clientes', 'SELECT COUNT(*) FROM `customers`', ['icon' => 'bi-people', 'color' => 'primary']);
        $this->addKpi('ordenes', 'Órdenes', 'SELECT COUNT(*) FROM `orders`', ['icon' => 'bi-send', 'color' => 'info']);
        $this->addKpi('ventas', 'Ventas totales', "SELECT SUM({$venta}) FROM `orderdetails` `d`", ['icon' => 'bi-currency-dollar', 'color' => 'success', 'format' => 'money']);
        $this->addKpi('enviadas', 'Órdenes enviadas', "SELECT 100.0 * SUM(CASE WHEN `status` = 'Shipped' THEN 1 ELSE 0 END) / COUNT(*) FROM `orders`", ['icon' => 'bi-truck', 'color' => 'warning', 'format' => 'percent']);

        $this->addChart('ventasMes', 'Ventas por mes', 'area', "
            SELECT {$mes} AS `Mes`, SUM({$venta}) AS `Ventas`
            FROM `orders` `o` JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY {$mes} ORDER BY 1", ['width' => 8, 'format' => 'money']);
        $this->addChart('estados', 'Órdenes por estado', 'doughnut', '
            SELECT `status` AS `Estado`, COUNT(*) AS `Ordenes` FROM `orders` GROUP BY `status` ORDER BY 2 DESC', ['width' => 4]);
        $this->addChart('lineas', 'Ventas por línea', 'hbar', "
            SELECT `p`.`productLine` AS `Linea`, SUM({$venta}) AS `Ventas`
            FROM `orderdetails` `d` JOIN `products` `p` ON `p`.`productCode` = `d`.`productCode`
            GROUP BY `p`.`productLine` ORDER BY 2", ['format' => 'money']);
        $this->addChart('paises', 'Ventas por país', 'map', "
            SELECT `c`.`country` AS `Pais`, SUM({$venta}) AS `Ventas`
            FROM `customers` `c`
            JOIN `orders` `o` ON `o`.`customerNumber` = `c`.`customerNumber`
            JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY `c`.`country`", ['format' => 'money', 'cache' => 600, 'nameMap' => ['United States' => 'USA', 'United Kingdom' => 'UK']]);

        $this->addTable('topClientes', 'Mejores clientes', "
            SELECT `c`.`customerName` AS `Cliente`, `c`.`country` AS `País`, COUNT(DISTINCT `o`.`orderNumber`) AS `Órdenes`, SUM({$venta}) AS `Total`
            FROM `customers` `c`
            JOIN `orders` `o` ON `o`.`customerNumber` = `c`.`customerNumber`
            JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY `c`.`customerNumber`, `c`.`customerName`, `c`.`country`
            ORDER BY 4 DESC LIMIT 10", ['formats' => ['Órdenes' => 'number', 'Total' => 'money']]);
    }
}
