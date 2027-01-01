# 📊 Gerador automático de relatórios

## Introdução

O **Gerador automático de relatórios** (`RDatasetReportGenerator`) é um recurso poderoso do Ragnos que permite criar relatórios complexos e personalizados **sem escrever código adicional**.

Essa funcionalidade está **integrada automaticamente** em todos os datasets baseados em `RDatasetController`, o que significa que qualquer cadastro que você tenha criado já tem recursos avançados de relatórios disponíveis desde o primeiro momento.

## Acesso pela interface gráfica

Cada dataset baseado em `RDatasetController` inclui automaticamente um botão de **"Gerar Relatório Avançado"** (ícone de impressora 🖨️) na barra de ferramentas da visualização em tabela:

```php
// Localizado em: src/Views/rdatasetcontroller/table_view.php
<a href="<?= site_url($clase . '/genericAdvancedReport') ?>"
    class="toolbtn btn btn-outline-secondary btn-lg bg-white shadow-sm"
    title="<?= lang('Ragnos.Ragnos_advanced_report_tooltip') ?>">
    <i class="bi bi-printer"></i>
</a>
```

Ao clicar nesse botão, o usuário acessa uma interface de configuração de relatórios em que pode:

**Gerar relatórios** com totais e subtotais automáticos

## A experiência de quem usa

O gerador tem uma interface moderna e eficiente, que facilita o fluxo de trabalho:

### 1. Design compacto e eficiente

- **Layout otimizado:** Os espaços (paddings e margens) são reduzidos para mostrar mais informação em menos tela, o que é ideal para configurações com muitos filtros.
- **Cabeçalhos e rodapé fixos:** O botão "Gerar Relatório" e a barra de ferramentas dos filtros estão sempre visíveis (sticky), o que elimina a necessidade de rolar a tela sem parar.
- **Barra lateral de agrupamento:** Em telas grandes, a configuração dos grupos fica fixa à direita para um acesso rápido.

### 2. Navegação inteligente e AJAX

- **Limpeza da sessão sem recarregar:** O botão "Limpar" funciona com AJAX. Ele limpa os filtros na hora, sem recarregar a página, o que evita "sujar" o histórico do navegador. Ao apertar o botão **"Voltar"** do navegador, você volta à página anterior com um só clique.
- **Confirmações profissionais:** Usa-se o **SweetAlert2** para as confirmações críticas, com uma estética muito mais integrada e profissional que a das mensagens nativas do navegador.

### 3. Retorno visual dinâmico

- **Animações de destaque:** Ao adicionar um novo filtro, ele aparece com uma suave animação de pulso para indicar onde foi acrescentado.
- **Rolagem automática:** A tela se desloca suavemente até o novo filtro selecionado.
- **Estados de carregamento:** O botão de geração mostra um spinner e fica desabilitado durante o processamento para evitar envios duplicados.

## Funcionalidades avançadas de configuração

### 1. Autoagrupamento inteligente

Quando se adiciona um filtro do tipo **Busca contextual** (campos com `addSearch()`), o sistema tenta automaticamente atribuir esse campo ao primeiro nível de agrupamento disponível. Isso agiliza a criação de relatórios, já que normalmente se quer ver os dados agrupados pela entidade que está sendo filtrada.

### 2. Níveis de agrupamento excludentes

Para evitar erros na lógica do relatório, os níveis de agrupamento (nível 1, 2 e 3) são inteligentes: se você seleciona um campo no nível 1, essa opção é desabilitada automaticamente nos níveis 2 e 3, o que garante uma hierarquia lógica e sem duplicados.

## Características principais

### 1. Geração automática de filtros

O gerador analisa **automaticamente** todos os campos definidos no seu dataset com `addField()` e cria os filtros apropriados de acordo com o tipo de campo:

#### Tipos de filtros detectados automaticamente

| Tipo de campo | Tipo de filtro gerado | Descrição |
| ------------------------------- | ------------------------ | ------------------------------------------------ |
| `date` / `datetime` | **Intervalo de datas** | Permite filtrar de/até uma data específica |
| `money` / `numeric` / `decimal` | **Intervalo numérico** | Filtro mín/máx para valores numéricos |
| `dropdown` / `enum` | **Seletor de opções** | Lista suspensa com as opções definidas |
| `switch` / `boolean` | **Seletor booleano** | Filtro Sim/Não ou Ativo/Inativo |
| **Campos com `addSearch()`** | **Busca contextual** | Permite buscar no dataset relacionado |
| Texto (outros) | **Filtro de texto** | Busca por correspondência de texto |

#### Exemplo de detecção automática

```php
// No seu dataset de Clientes
$this->addField('customerName', [
    'label' => 'Nome do cliente',
    'rules' => 'required'
]);
// → Será gerado um filtro de TEXTO

$this->addField('creditLimit', [
    'label' => 'Limite de crédito',
    'rules' => 'required|money'
]);
// → Será gerado um filtro de INTERVALO NUMÉRICO (mín/máx)

$this->addField('status', [
    'label' => 'Status',
    'type' => 'dropdown',
    'options' => [
        'active' => 'Ativo',
        'inactive' => 'Inativo',
        'suspended' => 'Suspenso'
    ]
]);
// → Será gerado um filtro de SELEÇÃO com as opções definidas

$this->addSearch('salesRepEmployeeNumber', 'Tienda\\Empleados');
// → Será gerado um filtro de BUSCA que reutiliza o dataset de Empregados
```

### 2. Geração automática de agrupamentos

Os critérios de agrupamento também são gerados automaticamente com base na configuração dos campos:

#### Tipos de agrupamento detectados

| Tipo de campo | Agrupamentos gerados |
| ---------------------------- | ------------------------------------------------ |
| `date` / `datetime` | • **Por mês** (Ano-Mês)<br>• **Por ano** |
| **Campos com `addSearch()`** | • **Por valor exato** do campo relacionado |
| `dropdown` / `enum` | • **Por valor exato** da opção selecionada |

#### Exemplo de agrupamentos automáticos

```php
// Campo de data no dataset de Pedidos
$this->addField('orderDate', [
    'label' => 'Data do pedido',
    'type' => 'date',
    'rules' => 'required'
]);
// → Gera duas opções de agrupamento:
//   1. "Data do pedido (Por Mês)"
//   2. "Data do pedido (Por Ano)"

// Campo relacionado no dataset de Pagamentos
$this->addSearch('customerNumber', 'Tienda\\Clientes');
// → Gera o agrupamento:
//   "customerNumber (Valor exato)" - agrupa por cliente
```

### 3. Agrupamento em vários níveis

O gerador suporta **até 3 níveis de agrupamento hierárquico**, o que permite relatórios complexos como:

- **Vendas por ano → mês → vendedor**
- **Pagamentos por cliente → ano → forma de pagamento**
- **Produtos por linha → ano → mês**

Cada nível de agrupamento gera automaticamente **subtotais** e o relatório inclui um **total geral**.

### 4. Busca contextual nos filtros

Quando um campo está vinculado a outro dataset com `addSearch()`, o filtro do relatório herda toda a funcionalidade da busca contextual:

**Exemplo prático:**

No dataset de **Pagamentos**, você tem:

```php
$this->addSearch('customerNumber', 'Tienda\\Clientes');
```

E no dataset de **Clientes**, definiu:

```php
$this->setTableFields([
    'customerName',
    'Contacto', // Campo calculado
    'salesRepEmployeeNumber' // Vendedor responsável
]);
```

**Resultado no gerador de relatórios:**

Ao filtrar pagamentos por cliente, o usuário pode buscar digitando:

- O nome da empresa
- O nome do contato
- O nome do vendedor responsável

O sistema buscará automaticamente em todos os campos visíveis do dataset de Clientes.

## Arquitetura e funcionamento

### Classe `RDatasetReportGenerator`

Esta classe é o motor por trás da geração automática de relatórios. Suas responsabilidades incluem:

1. **Introspecção dos campos** (`detectCapabilities()`)
   - Analisa todos os campos do dataset
   - Identifica os tipos de filtros aplicáveis
   - Detecta critérios de agrupamento viáveis
   - Ignora campos não aptos (chaves primárias, campos únicos, arquivos)

2. **Processamento das requisições** (`processRequest()`)
   - Lê os filtros e agrupamentos enviados pelo formulário
   - Valida e normaliza os valores
   - Constrói as condições da consulta

3. **Geração das consultas SQL**
   - Aplica filtros simples (`WHERE campo = valor`)
   - Aplica intervalos de datas (`WHERE data >= inicio AND data <= fim`)
   - Aplica intervalos numéricos (`WHERE campo >= min AND campo <= max`)
   - Trata corretamente os JOINs dos campos relacionados

4. **Formatação e agrupamento** (`generateHTML()`)
   - Executa a consulta com todos os filtros aplicados
   - Enriquece os dados com chaves de agrupamento formatadas
   - Ordena hierarquicamente pelos níveis de agrupamento
   - Delega a formatação dos valores ao model (moeda, datas, relações)

5. **Geração do relatório em HTML**
   - Usa `RSimpleLevelReport` para gerar HTML estruturado
   - Inclui totais e subtotais automáticos
   - Mostra a descrição dos filtros aplicados

### Fluxo de execução

```mermaid
graph TD
    A[O usuário clica no botão Relatório] --> B[método genericAdvancedReport]
    B --> C{É POST?}
    C -->|Não| D[Mostrar o formulário de configuração]
    C -->|Sim| E[Processar filtros e agrupamentos]
    E --> F[Executar a consulta SQL com filtros]
    F --> G[Formatar os dados e agrupar]
    G --> H[Gerar HTML com totais]
    H --> I[Mostrar o relatório ao usuário]

    D --> J[O usuário configura filtros/grupos]
    J --> K[O usuário envia o formulário]
    K --> C
```

## Uso prático: exemplo completo

### Dataset de pedidos

```php
namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Ordenes extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();
        $this->setTitle('Pedidos');

        $this->setTableName('orders');
        $this->setIdField('orderNumber');

        // Campo de data → gerará filtro de intervalo + agrupamento por mês/ano
        $this->addField('orderDate', [
            'label' => 'Data do pedido',
            'type'  => 'date',
            'rules' => 'required'
        ]);

        // Campo relacionado → gerará filtro de busca + agrupamento por cliente
        $this->addSearch('customerNumber', 'Tienda\\Clientes');

        // Campo enum → gerará filtro de seleção + agrupamento por status
        $this->addField('status', [
            'label'   => 'Status',
            'type'    => 'dropdown',
            'options' => [
                'Shipped'   => 'Enviado',
                'Pending'   => 'Pendente',
                'Cancelled' => 'Cancelado'
            ],
            'rules' => 'required'
        ]);

        // Campo calculado (valor total)
        $this->addField('Total', [
            'label' => 'Total',
            'query' => '(SELECT SUM(quantityOrdered * priceEach)
                         FROM orderdetails
                         WHERE orderdetails.orderNumber = orders.orderNumber)',
            'rules' => 'readonly|money'
        ]);

        $this->setTableFields([
            'orderNumber',
            'orderDate',
            'customerNumber',
            'status',
            'Total'
        ]);
    }
}
```

### Relatórios gerados automaticamente

Com essa configuração, o usuário pode gerar relatórios como:

**Exemplo 1: Vendas por cliente em um intervalo de datas**

- **Filtro:** Data de 2024-01-01 até 2024-12-31
- **Agrupamento:** Por cliente
- **Resultado:** Lista de clientes com o total vendido a cada um em 2024

**Exemplo 2: Pedidos cancelados por mês**

- **Filtro:** Status = "Cancelado"
- **Agrupamento nível 1:** Por mês
- **Resultado:** Total de pedidos cancelados agrupados por mês, com subtotais

**Exemplo 3: Análise hierárquica anual**

- **Agrupamento nível 1:** Por ano
- **Agrupamento nível 2:** Por mês
- **Agrupamento nível 3:** Por status
- **Resultado:** Relatório hierárquico: ano → mês → status com todos os seus subtotais

## Vantagens do sistema

### 1. **Nenhuma configuração adicional**

Você não precisa escrever controladores especiais, views ou queries para os relatórios. Tudo é gerado automaticamente a partir da definição do dataset.

### 2. **Reutilização da lógica**

Os filtros e agrupamentos reutilizam:

- As validações definidas em `addField()`
- As relações definidas com `addSearch()`
- A formatação definida no model

### 3. **Consistência da interface**

Todos os datasets têm exatamente a mesma interface de relatórios, o que reduz a curva de aprendizado dos usuários.

### 4. **Flexibilidade**

Os usuários finais podem combinar qualquer filtro com qualquer agrupamento e gerar relatórios sob medida sem precisar de desenvolvimento.

### 5. **Escalabilidade**

À medida que você adiciona mais campos ao seu dataset, as opções de filtros e agrupamentos disponíveis se ampliam automaticamente.

## Limitações e considerações

### Campos excluídos automaticamente

O sistema **ignora** automaticamente certos tipos de campos para filtros e agrupamentos:

- **Chaves primárias**: Não costumam ser úteis para filtros gerais
- **Campos com `is_unique`**: Pensados para identificadores únicos
- **Arquivos e imagens** (`fileupload`, `imageupload`)
- **Senhas** (`password`)
- **Campos ocultos** (`hidden`) e os que levam `'report' => false` ([detalhe](#quais-campos-aparecem-como-filtro))

### Campos calculados e agrupamentos

Os campos com `query` (calculados) podem aparecer no relatório, mas **não podem ser usados como critério de agrupamento**, já que são expressões SQL derivadas.

### Desempenho com grandes volumes

O relatório é montado inteiro na memória. Se os filtros deixam mais de 20.000 linhas, no lugar do relatório aparece um aviso que pede para restringi-los. Mude o teto com `setReportLimit()` no construtor do dataset (0 = sem teto):

```php
$this->setReportLimit(50000);
```

Acrescente índices nos campos pelos quais se filtra com frequência. Mais detalhes e medições em [Desempenho](rendimiento.md).

## Personalização avançada

Embora o gerador seja automático, você pode influir no seu comportamento:

### Quais campos aparecem como filtro

O gerador oferece como filtro todos os campos do dataset, também os calculados (`query`). Só deixa de fora:

- A chave primária.
- Os campos com a regra `is_unique`.
- Os do tipo `fileupload`, `imageupload` e `password`.
- Os do tipo `hidden`, que também não são vistos no formulário.

A opção `report` de `addField()` muda essa regra campo a campo:

```php
// Fora do relatório: nem filtro, nem agrupamento, nem coluna
$this->addField('salary', ['label' => 'Salário', 'rules' => 'money', 'report' => false]);

// Oculto no formulário, mas útil para filtrar
$this->addField('region', ['label' => 'Região', 'type' => 'hidden', 'report' => true]);
```

![A lista de filtros de Clientes, antes e depois de excluir o campo Limite de crédito](img/reporte_campo_excluido.jpg)

O servidor também a respeita: uma requisição alterada que peça para filtrar ou agrupar por um campo excluído é ignorada. A opção só vale para o relatório; a grade, o formulário e a API continuam mostrando o campo. Um campo `hidden` que esteja em `setTableFields()` continua saindo como coluna, exceto com `'report' => false`.

### Métodos programáticos

Você também pode usar o gerador a partir do código:

```php
public function relatorioPersonalizado()
{
    $generator = new RDatasetReportGenerator($this);

    // Adicionar filtros manualmente
    $generator->addDateRangeFilter('orderDate', '2024-01-01', '2024-12-31');
    $generator->addFilter('status', 'Shipped');

    // Configurar o agrupamento
    $generator->setGrouping('customerNumber', 'raw', 'Cliente');
    $generator->setGrouping('orderDate', 'date_month', 'Mês');

    // Gerar o HTML
    $html = $generator->generateHTML();

    return view('meu_modelo_relatorio', ['contenido' => $html]);
}
```

## Integração com o ecossistema Ragnos

### Relação com `addSearch()`

Como foi dito no [guia de Datasets](../datasets/datasets.md#relacoes-entre-datasets-addsearch), os campos definidos com `addSearch()` não só criam seletores nos formulários, como também:

1. **Nos filtros dos relatórios:** Permitem uma busca contextual avançada
2. **Nos agrupamentos:** Tornam-se automaticamente critérios de agrupamento

Essa sinergia faz com que definir relações renda em dobro.

### Relação com `setTableFields()`

Os campos incluídos em `setTableFields()` são os que aparecerão no relatório gerado. Isso lhe dá controle sobre quais colunas são mostradas sem afetar a disponibilidade dos filtros e agrupamentos.

## Conclusão

O **Gerador automático de relatórios** é um dos recursos mais potentes do Ragnos: transforma cada dataset simples em uma ferramenta de análise avançada sem esforço adicional de desenvolvimento.

Ao aproveitar todos os metadados declarativos que você define no seu dataset (`addField`, `addSearch`, `setTableFields`), o sistema constrói automaticamente uma interface completa de relatórios com:

- ✅ Filtros inteligentes de acordo com o tipo de campo
- ✅ Agrupamentos hierárquicos em vários níveis
- ✅ Busca contextual nas relações
- ✅ Totais e subtotais automáticos
- ✅ Interface consistente em todos os módulos

**Resultado:** Relatórios empresariais de qualidade profissional, disponíveis em minutos, não em semanas.
