# 📈 Declarative dashboards (RDashboardController)

A dashboard with KPIs, charts and tables is declared just like a dataset: one controller, one line per widget and one SQL query for each. You don't write a view, JavaScript or ECharts configuration.

![Sales dashboard from the demo](img/tablero.jpg)

## Example

```php
<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDashboardController;
use Ragnos\Database\PortableSql;

class Tablero extends RDashboardController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle('Sales dashboard');

        $month = PortableSql::yearMonth('`o`.`orderDate`');

        $this->addKpi('customers', 'Customers', 'SELECT COUNT(*) FROM `customers`', ['icon' => 'bi-people']);
        $this->addKpi('sales', 'Total sales', 'SELECT SUM(`quantityOrdered` * `priceEach`) FROM `orderdetails`', [
            'icon' => 'bi-currency-dollar', 'color' => 'success', 'format' => 'money',
        ]);

        $this->addChart('salesByMonth', 'Sales by month', 'area', "
            SELECT {$month} AS `Month`, SUM(`d`.`quantityOrdered` * `d`.`priceEach`) AS `Sales`
            FROM `orders` `o` JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY {$month} ORDER BY 1", ['width' => 8, 'format' => 'money']);

        $this->addChart('statuses', 'Orders by status', 'doughnut',
            'SELECT `status`, COUNT(*) AS `Orders` FROM `orders` GROUP BY `status`', ['width' => 4]);

        $this->addTable('top', 'Top customers', '
            SELECT `customerName` AS `Customer`, `creditLimit` AS `Credit`
            FROM `customers` ORDER BY `creditLimit` DESC LIMIT 10', ['formats' => ['Credit' => 'money']]);
    }
}
```

The URL is the controller's (`tienda/tablero`). Add it to the menu in `app/Config/RagnosMenu.php`. The demo ships this full dashboard under *Reports > Sales dashboard* (`app/Controllers/Tienda/Tablero.php`).

## Widget types

| Method | What it shows | The query returns |
|---|---|---|
| `addKpi($id, $label, $source, $options)` | A big number with an icon | One value (first column of the first row) |
| `addChart($id, $label, $type, $source, $options)` | An ECharts chart | First column = label; each following numeric column = one series |
| `addTable($id, $label, $source, $options)` | A table | The columns and rows as they are |

Chart types: `bar`, `hbar` (horizontal bars), `line`, `area`, `pie`, `doughnut` and `map` (world map; the label is the country name in English).

Widgets are laid out on a 12-column grid, in the order you declare them.

## Options

| Option | Applies to | Default | Description |
|---|---|---|---|
| `width` | all | KPI 3, chart 6, table 12 | Columns it takes (1 to 12) |
| `groups` | all | every user | Groups that see the widget, e.g. `['Administrador']` |
| `cache` | all | no cache | Seconds the result is kept (CodeIgniter cache) |
| `subtitle` | all | | Text under the title |
| `format` | KPI, chart | `number` | `number`, `money`, `percent` or `text` |
| `decimals` | KPI | 0 (2 for `money`) | Decimal places |
| `icon`, `color` | KPI | `bi-graph-up`, `primary` | Bootstrap Icons name; `primary`, `success`, `warning`, `danger`, `info`, `secondary` or a CSS color |
| `height` | chart | 320 | Height in pixels |
| `stacked` | `bar`, `area` | `false` | Stacked series |
| `nameMap` | `map` | | Name on the map => name in your data, e.g. `['United States' => 'USA']` |
| `formats` | table | | Per-column format: `['Total' => 'money']` |

## Queries on all six engines

Queries go through `portableSql()`: write names between backticks and Ragnos adapts them to PostgreSQL, Oracle, Firebird and SQL Server. For dates, use the helpers in `Ragnos\Database\PortableSql`, which produce the right function for MySQL, PostgreSQL, SQLite, Oracle, Firebird and SQL Server:

| Helper | Result |
|---|---|
| `PortableSql::year($col)` | Year as an integer |
| `PortableSql::month($col)` | Month from 1 to 12 |
| `PortableSql::yearMonth($col)` | `YYYY-MM` text (sorts correctly) |

When a value doesn't come from a query, pass a function instead of the SQL: `$this->addKpi('pending', 'Pending', fn () => $api->countPending());`. For charts and tables, the function returns an array of rows.

## API mode

With the `Accept: application/json` header, the same controller returns the computed data, handy for a mobile app or another dashboard:

```json
{
  "title": "Sales dashboard",
  "widgets": [
    { "id": "customers", "kind": "kpi", "label": "Customers", "options": { "width": 3, "format": "number" }, "data": 122 },
    { "id": "statuses", "kind": "chart", "label": "Orders by status", "options": { "chart": "doughnut" },
      "data": { "labels": ["Shipped", "Cancelled"], "series": [{ "name": "Orders", "data": [303, 6] }] } }
  ]
}
```

Widgets the user can't see (`groups` option) are left out of the response.

!!! tip "Dark theme"
    Charts follow the light or dark theme of the interface and are redrawn when it changes.
