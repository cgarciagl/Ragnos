# 📊 Geração de relatórios simples (RSimpleLevelReport)

A classe `RSimpleLevelReport` permite gerar relatórios em formato de tabela HTML de maneira rápida e estruturada a partir de um array de dados. É ideal para mostrar listagens, resumos financeiros ou qualquer conjunto de dados que precise de uma apresentação em tabela, com suporte a agrupamento por níveis (quebras de controle).

## Características principais

- Geração automática de tabelas HTML com design profissional.
- Suporte a vários níveis de agrupamento (cabeçalhos por grupo).
- Cálculo automático de totais de registros.
- **Detecção e cálculo de somas em colunas numéricas (subtotais e totais gerais).**
- Fácil integração com as views do Ragnos.

## Fluxo básico de uso

1.  Obter os dados (geralmente de um model).
2.  Instanciar `Ragnos\Controllers\RSimpleLevelReport`.
3.  Configurar o relatório usando `quickSetup`.
4.  Renderizar o relatório e passá-lo para a view.

## API da classe

### `quickSetup($title, $data, $listfields, $groups = [], $desc_filter = '')`

Configura os parâmetros principais do relatório de uma só vez.

- **`$title`** (string): O título principal do relatório.
- **`$data`** (array): O conjunto de dados (array de arrays associativos).
- **`$listfields`** (array): Lista de campos a mostrar.
  - Se é um array simples `['Campo1', 'Campo2']`, essas chaves serão buscadas em `$data`.
  - Recomenda-se que os nomes coincidam com as chaves do array de dados.
- **`$groups`** (array): (Opcional) Configuração de agrupamento.
  - Formato: `['campo_agrupador' => ['label' => 'Rótulo do grupo']]`.
- **`$desc_filter`** (string): (Opcional) Subtítulo ou descrição dos filtros aplicados.

### `setShowTotals(bool $showTotals)`

Habilita ou desabilita a exibição dos totais (contagem de registros e somas financeiras) no final de cada grupo e no final do relatório (por padrão `true`).

### `setSummableFields(array $fields)`

Define explicitamente quais campos devem ser somados nos rodapés da tabela.

- **`$fields`** (array): Lista de nomes de campos (rótulos) que contêm valores numéricos.
- _Nota:_ Se este método não é usado, a classe tenta detectar os campos somáveis comparando o nome exato de cada coluna (respeitando maiúsculas) com uma lista fixa, por exemplo `Total`, `Monto`, `Precio`, `Saldo`, `Deuda`, `amount` ou `MSRP`. Se as suas colunas têm outros nomes, como `Preço` ou `Valor`, indique-os com este método.

### `setFieldFormat(string $field, string|callable $format)` / `setFieldFormats(array $formats)`

Define como são escritos os subtotais e o total geral de uma coluna: `'money'`, `'integer'`, `'decimal'`, `'percent'` ou uma função que recebe o número e devolve o texto. Os números usam os separadores de `RagnosConfig::$locale` (`1.234,50` com `pt_BR`). Sem isso, o Ragnos o deduz do nome da coluna (`total`, `precio`, `monto`... → moeda; `cantidad`, `stock`... → inteiro).

```php
$relatorio->setFieldFormat('margem', fn ($v) => number_format($v, 1, ',', '.') . ' %');
$relatorio->setFieldFormats(['pecas' => 'integer', 'peso' => 'decimal']);
```

### `render($rutadevuelta = 'admin/index')`

Devolve o HTML do relatório renderizado dentro da view padrão de relatórios. Útil para incorporá-lo em layouts existentes.

### `generate()`

Devolve só o HTML da tabela e dos cabeçalhos, sem a view completa em volta. Útil para injeções AJAX ou views personalizadas.

---

## Exemplos de implementação

### 1. Relatório simples (listagem plana)

Este exemplo mostra uma listagem de vendas mensais sem agrupamento.

```php
<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\BaseController;
use Ragnos\Controllers\RSimpleLevelReport;

class Relatorios extends BaseController
{
    public function vendaspormes()
    {
        // 1. Obter os dados
        $model = new \App\Models\Dashboard();
        $dados = $model->ventasultimos12meses();
        // Estrutura esperada de $dados:
        // [['Mes' => 'Janeiro', 'Total' => 1000], ['Mes' => 'Fevereiro', 'Total' => 1500], ...]

        // 2. Formatar os dados (opcional, mas recomendado)
        foreach ($dados as $key => $value) {
            $dados[$key]['Total'] = 'R$ ' . number_format($value['Total'], 2, ',', '.');
        }

        // 3. Configurar o relatório
        $relatorio = new RSimpleLevelReport();
        $relatorio->setShowTotals(false); // Ocultar a contagem de registros, porque aqui é irrelevante

        // quickSetup(Título, Dados, Colunas a mostrar)
        $relatorio->quickSetup('Vendas por mês', $dados, ['Mes', 'Total']);

        // 4. Renderizar
        $conteudo = $relatorio->render();
        return view('admin/reporte_view', ['contenido' => $conteudo]);
    }
}
```

### 2. Relatório agrupado (quebra de controle)

Este exemplo gera uma listagem de produtos agrupados por **Categoria**. Cada vez que a categoria muda, é gerado um novo cabeçalho.

**Requisito importante**: Para que o agrupamento funcione corretamente, **os dados de entrada devem estar ordenados** pelo campo de agrupamento.

```php
<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\BaseController;
use Ragnos\Controllers\RSimpleLevelReport;

class Produtos extends BaseController
{
    public function listagemPorCategoria()
    {
        // 1. Obter os dados (ordenados por categoria!)
        $data = [
            ['categoria' => 'Casa', 'produto' => 'Cadeira', 'preco' => 25],
            ['categoria' => 'Casa', 'produto' => 'Mesa', 'preco' => 100],
            ['categoria' => 'Eletrônicos', 'produto' => 'Televisor', 'preco' => 500],
            ['categoria' => 'Eletrônicos', 'produto' => 'Rádio', 'preco' => 50],
        ];

        $relatorio = new RSimpleLevelReport();

        // 2. Definir o agrupamento
        // A chave 'categoria' deve existir em $data.
        $grupos = [
            'categoria' => ['label' => 'Categoria do produto']
        ];

        // 3. Configurar
        $relatorio->quickSetup(
            'Listagem de produtos',
            $data,
            ['produto', 'preco'], // Campos a mostrar nas colunas
            $grupos,              // Configuração dos grupos
            'Filtro: Todos os produtos ativos' // Subtítulo opcional
        );

        return view('admin/reporte_view', ['contenido' => $relatorio->render()]);
    }
}
```

### 3. Relatório de vários níveis

É possível agrupar por vários níveis (ex.: País -> Estado -> Cidade).

```php
$grupos = [
    'pais'   => ['label' => 'País'],
    'estado' => ['label' => 'Estado/Província']
];

// Os dados devem vir ordenados por pais e depois por estado
$relatorio->quickSetup('Relatório geográfico', $data, ['cidade', 'populacao'], $grupos);
```

### 4. Relatório financeiro com totais

Este exemplo mostra como a classe trata automaticamente as somas e os totais gerais.

```php
// Dados de vendas
$data = [
    ['vendedor' => 'João',  'venda' => 100.50, 'comissao' => 10],
    ['vendedor' => 'Maria', 'venda' => 200.00, 'comissao' => 20],
    ['vendedor' => 'Pedro', 'venda' => 150.00, 'comissao' => 15],
];

$relatorio = new RSimpleLevelReport();
$relatorio->quickSetup('Relatório de comissões', $data, ['vendedor', 'venda', 'comissao']);

// 'venda' e 'comissao' não estão entre os nomes detectados automaticamente,
// por isso são indicados explicitamente
$relatorio->setSummableFields(['venda', 'comissao']);

// Ao renderizar, será gerado:
// - Uma tabela com os dados.
// - Um rodapé com o total geral, alinhado.
// - A coluna 'venda' somará 450.50
// - A coluna 'comissao' somará 45
return $relatorio->render();
```

## Aplicações comuns

- **Listagens de estoque**: Agrupadas por depósito ou categoria.
- **Relatórios de vendas**: Diários, mensais ou agrupados por vendedor.
- **Auditoria**: Listagens de logs do sistema.
- **Resumos financeiros**: Listagens simples de receitas/despesas formatadas.
