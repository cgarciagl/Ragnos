# 📈 Dashboards declarativos (RDashboardController)

Um dashboard com indicadores, gráficos e tabelas é declarado do mesmo jeito que um dataset: um controlador, uma linha por widget e uma consulta SQL para cada um. Não é preciso escrever view, JavaScript nem configuração do ECharts.

![Painel de vendas da demo](img/tablero.jpg)

## Exemplo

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
        $this->setTitle('Painel de vendas');

        $mes = PortableSql::yearMonth('`o`.`orderDate`');

        $this->addKpi('clientes', 'Clientes', 'SELECT COUNT(*) FROM `customers`', ['icon' => 'bi-people']);
        $this->addKpi('ventas', 'Vendas totais', 'SELECT SUM(`quantityOrdered` * `priceEach`) FROM `orderdetails`', [
            'icon' => 'bi-currency-dollar', 'color' => 'success', 'format' => 'money',
        ]);

        $this->addChart('ventasMes', 'Vendas por mês', 'area', "
            SELECT {$mes} AS `Mês`, SUM(`d`.`quantityOrdered` * `d`.`priceEach`) AS `Vendas`
            FROM `orders` `o` JOIN `orderdetails` `d` ON `d`.`orderNumber` = `o`.`orderNumber`
            GROUP BY {$mes} ORDER BY 1", ['width' => 8, 'format' => 'money']);

        $this->addChart('estados', 'Pedidos por status', 'doughnut',
            'SELECT `status`, COUNT(*) AS `Pedidos` FROM `orders` GROUP BY `status`', ['width' => 4]);

        $this->addTable('top', 'Melhores clientes', '
            SELECT `customerName` AS `Cliente`, `creditLimit` AS `Crédito`
            FROM `customers` ORDER BY `creditLimit` DESC LIMIT 10', ['formats' => ['Crédito' => 'money']]);
    }
}
```

O endereço é o do controlador (`tienda/tablero`). Adicione-o ao menu em `app/Config/RagnosMenu.php`. A demo traz este dashboard completo em *Relatórios > Painel de vendas* (`app/Controllers/Tienda/Tablero.php`).

## Tipos de widget

| Método | O que mostra | A consulta devolve |
|---|---|---|
| `addKpi($id, $rotulo, $fonte, $opcoes)` | Um número grande com ícone | Um valor (primeira coluna da primeira linha) |
| `addChart($id, $rotulo, $tipo, $fonte, $opcoes)` | Um gráfico ECharts | Primeira coluna = rótulo; cada coluna numérica seguinte = uma série |
| `addTable($id, $rotulo, $fonte, $opcoes)` | Uma tabela | As colunas e linhas como estão |

Tipos de gráfico: `bar`, `hbar` (barras horizontais), `line`, `area`, `pie`, `doughnut` e `map` (mapa-múndi; o rótulo é o nome do país em inglês).

Os widgets são distribuídos em uma grade de 12 colunas, na ordem em que você os declara.

## Opções

| Opção | Aplica-se a | Valor padrão | Descrição |
|---|---|---|---|
| `width` | todos | KPI 3, gráfico 6, tabela 12 | Colunas que ocupa (1 a 12) |
| `groups` | todos | todos os usuários | Grupos que veem o widget, p. ex. `['Administrador']` |
| `cache` | todos | sem cache | Segundos durante os quais o resultado fica guardado (cache do CodeIgniter) |
| `subtitle` | todos | | Texto abaixo do título |
| `format` | KPI, gráfico | `number` | `number`, `money`, `percent` ou `text` |
| `decimals` | KPI | 0 (2 em `money`) | Casas decimais |
| `icon`, `color` | KPI | `bi-graph-up`, `primary` | Ícone do Bootstrap Icons; `primary`, `success`, `warning`, `danger`, `info`, `secondary` ou uma cor CSS |
| `height` | gráfico | 320 | Altura em pixels |
| `stacked` | `bar`, `area` | `false` | Séries empilhadas |
| `nameMap` | `map` | | Nome no mapa => nome nos seus dados, p. ex. `['United States' => 'USA']` |
| `formats` | tabela | | Formato por coluna: `['Total' => 'money']` |

## Consultas nos seis bancos

As consultas passam por `portableSql()`: escreva os nomes com crases e o Ragnos os adapta a PostgreSQL, Oracle, Firebird e SQL Server. Para datas, use os auxiliares de `Ragnos\Database\PortableSql`, que geram a função correta para MySQL, PostgreSQL, SQLite, Oracle, Firebird e SQL Server:

| Auxiliar | Resultado |
|---|---|
| `PortableSql::year($col)` | Ano como inteiro |
| `PortableSql::month($col)` | Mês de 1 a 12 |
| `PortableSql::yearMonth($col)` | Texto `AAAA-MM` (ordena corretamente) |

Se um dado não sai de uma consulta, passe uma função no lugar do SQL: `$this->addKpi('pendentes', 'Pendentes', fn () => $api->contarPendentes());`. Para gráficos e tabelas, a função devolve um array de linhas.

## Modo API

Com o cabeçalho `Accept: application/json`, o mesmo controlador responde com os dados já calculados, o que é útil para um app móvel ou para outro dashboard:

```json
{
  "title": "Painel de vendas",
  "widgets": [
    { "id": "clientes", "kind": "kpi", "label": "Clientes", "options": { "width": 3, "format": "number" }, "data": 122 },
    { "id": "estados", "kind": "chart", "label": "Pedidos por status", "options": { "chart": "doughnut" },
      "data": { "labels": ["Shipped", "Cancelled"], "series": [{ "name": "Pedidos", "data": [303, 6] }] } }
  ]
}
```

Os widgets que o usuário não pode ver (opção `groups`) não aparecem na resposta.

!!! tip "Tema escuro"
    Os gráficos seguem o tema claro ou escuro da interface e são redesenhados ao mudá-lo.
