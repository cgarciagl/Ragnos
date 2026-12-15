# 📈 Tableros declarativos (RDashboardController)

Un tablero con indicadores, gráficas y tablas se declara igual que un dataset: un controlador, una línea por widget y una consulta SQL por cada uno. No hay que escribir vista, JavaScript ni configuración de ECharts.

![Tablero de ventas de la demo](img/tablero.jpg)

## Ejemplo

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
        $this->setTitle('Tablero de ventas');

        $mes = PortableSql::yearMonth('`o`.`orderDate`');

        $this->addKpi('clientes', 'Clientes', 'SELECT COUNT(*) FROM `customers`', ['icon' => 'bi-people']);
        $this->addKpi('ventas', 'Ventas totales', 'SELECT SUM(`quantityOrdered` * `priceEach`) FROM `orderdetails`', [
            'icon' => 'bi-currency-dollar', 'color' => 'success', 'format' => 'money',
        ]);

        $this->addChart('ventasMes', 'Ventas por mes', 'area', "
            SELECT {$mes} AS `Mes`, SUM(`d`.`quantityOrdered` * `d`.`priceEach`) AS `Ventas`
            FROM `orders` `o` JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY {$mes} ORDER BY 1", ['width' => 8, 'format' => 'money']);

        $this->addChart('estados', 'Órdenes por estado', 'doughnut',
            'SELECT `status`, COUNT(*) AS `Ordenes` FROM `orders` GROUP BY `status`', ['width' => 4]);

        $this->addTable('top', 'Mejores clientes', '
            SELECT `customerName` AS `Cliente`, `creditLimit` AS `Crédito`
            FROM `customers` ORDER BY `creditLimit` DESC LIMIT 10', ['formats' => ['Crédito' => 'money']]);
    }
}
```

La dirección es la del controlador (`tienda/tablero`). Agrégala al menú en `app/Config/RagnosMenu.php`. La demo trae este tablero completo en *Reportes > Tablero de ventas* (`app/Controllers/Tienda/Tablero.php`).

## Tipos de widget

| Método | Qué muestra | La consulta devuelve |
|---|---|---|
| `addKpi($id, $etiqueta, $fuente, $opciones)` | Un número grande con ícono | Un valor (primera columna de la primera fila) |
| `addChart($id, $etiqueta, $tipo, $fuente, $opciones)` | Una gráfica ECharts | Primera columna = etiqueta; cada columna numérica siguiente = una serie |
| `addTable($id, $etiqueta, $fuente, $opciones)` | Una tabla | Las columnas y filas tal cual |

Tipos de gráfica: `bar`, `hbar` (barras horizontales), `line`, `area`, `pie`, `doughnut` y `map` (mapa mundial; la etiqueta es el nombre del país en inglés).

Los widgets se acomodan en una cuadrícula de 12 columnas, en el orden en que los declaras.

## Opciones

| Opción | Aplica a | Valor por defecto | Descripción |
|---|---|---|---|
| `width` | todos | KPI 3, gráfica 6, tabla 12 | Columnas que ocupa (1 a 12) |
| `groups` | todos | todos los usuarios | Grupos que ven el widget, p. ej. `['Administrador']` |
| `cache` | todos | sin caché | Segundos que se guarda el resultado (caché de CodeIgniter) |
| `subtitle` | todos | | Texto bajo el título |
| `format` | KPI, gráfica | `number` | `number`, `money`, `percent` o `text` |
| `decimals` | KPI | 0 (2 en `money`) | Decimales |
| `icon`, `color` | KPI | `bi-graph-up`, `primary` | Ícono de Bootstrap Icons; `primary`, `success`, `warning`, `danger`, `info`, `secondary` o un color CSS |
| `height` | gráfica | 320 | Alto en píxeles |
| `stacked` | `bar`, `area` | `false` | Series apiladas |
| `nameMap` | `map` | | Nombre en el mapa => nombre en tus datos, p. ej. `['United States' => 'USA']` |
| `formats` | tabla | | Formato por columna: `['Total' => 'money']` |

## Consultas en los seis motores

Las consultas pasan por `portableSql()`: escribe los nombres con acentos graves y Ragnos los adapta a PostgreSQL, Oracle, Firebird y SQL Server. Para fechas usa los ayudantes de `Ragnos\Database\PortableSql`, que generan la función correcta para MySQL, PostgreSQL, SQLite, Oracle, Firebird y SQL Server:

| Ayudante | Resultado |
|---|---|
| `PortableSql::year($col)` | Año como entero |
| `PortableSql::month($col)` | Mes del 1 al 12 |
| `PortableSql::yearMonth($col)` | Texto `AAAA-MM` (ordena bien) |

Si un dato no sale de una consulta, pasa una función en lugar del SQL: `$this->addKpi('pendientes', 'Pendientes', fn () => $api->contarPendientes());`. Para gráficas y tablas, la función devuelve un arreglo de filas.

## Modo API

Con el encabezado `Accept: application/json`, el mismo controlador responde los datos ya calculados, útil para una app móvil o para otro tablero:

```json
{
  "title": "Tablero de ventas",
  "widgets": [
    { "id": "clientes", "kind": "kpi", "label": "Clientes", "options": { "width": 3, "format": "number" }, "data": 122 },
    { "id": "estados", "kind": "chart", "label": "Órdenes por estado", "options": { "chart": "doughnut" },
      "data": { "labels": ["Shipped", "Cancelled"], "series": [{ "name": "Ordenes", "data": [303, 6] }] } }
  ]
}
```

Los widgets que el usuario no puede ver (opción `groups`) no aparecen en la respuesta.

!!! tip "Tema oscuro"
    Las gráficas siguen el tema claro u oscuro de la interfaz y se redibujan al cambiarlo.
