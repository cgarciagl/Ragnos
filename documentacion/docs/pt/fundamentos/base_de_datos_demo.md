# Banco de dados demo (Classicmodels)

O Ragnos inclui o banco de dados de exemplo **Classicmodels**, uma implementação padrão conhecida no mundo do desenvolvimento para testar funcionalidades de bancos de dados relacionais.

Este banco de dados modela um negócio de **venda de miniaturas em escala de carros clássicos**. Contém as informações típicas de um negócio: clientes, produtos, pedidos, pagamentos, funcionários e escritórios.

## 📥 Instalação

A demo é opcional e é instalada sobre as tabelas do sistema (`ragnos_base.sql`):

```bash
mysql -u root -p ragnos < sampledatabase/demo_classicmodels.sql
```

O Ragnos detecta as tabelas automaticamente: ao recarregar a aplicação aparecem os menus *Catálogos*, *Relatórios* e *Processos* e o painel de vendas. O script inclui as colunas `idPayment` (em `payments`) e `idDetail` (em `orderdetails`), que os controladores da demo usam como chave.

!!! warning "Somente para desenvolvimento"

    O script exclui e recria as tabelas da demo. Não o execute sobre um banco com dados que você queira conservar.

## 📊 Estrutura do banco de dados

O banco de dados é composto por 8 tabelas relacionadas entre si. A seguir, um diagrama Entidade-Relacionamento (ER) que ilustra a estrutura:

```mermaid
erDiagram
    CUSTOMERS ||--o{ ORDERS : realiza
    CUSTOMERS ||--o{ PAYMENTS : efetua
    CUSTOMERS }|--|| EMPLOYEES : "atendido por"
    EMPLOYEES ||--|{ EMPLOYEES : "reporta-se a"
    EMPLOYEES }|--|| OFFICES : "trabalha em"
    ORDERS ||--|{ ORDERDETAILS : "contém"
    PRODUCTS ||--o{ ORDERDETAILS : "incluído em"
    PRODUCTS }|--|| PRODUCTLINES : "categoria"

    CUSTOMERS {
        int customerNumber PK
        string customerName
        string contactLastName
        string contactFirstName
        string phone
        string addressLine1
        string city
        string country
        int salesRepEmployeeNumber FK
        decimal creditLimit
    }

    EMPLOYEES {
        int employeeNumber PK
        string lastName
        string firstName
        string email
        string officeCode FK
        int reportsTo FK
        string jobTitle
    }

    OFFICES {
        string officeCode PK
        string city
        string phone
        string addressLine1
        string country
        string territory
    }

    ORDERDETAILS {
        int orderNumber PK,FK
        string productCode PK,FK
        int quantityOrdered
        decimal priceEach
    }

    ORDERS {
        int orderNumber PK
        date orderDate
        date shippedDate
        string status
        int customerNumber FK
    }

    PAYMENTS {
        int customerNumber PK,FK
        string checkNumber PK
        date paymentDate
        decimal amount
    }

    PRODUCTS {
        string productCode PK
        string productName
        string productLine FK
        string productScale
        string productVendor
        int quantityInStock
        decimal buyPrice
        decimal MSRP
    }

    PRODUCTLINES {
        string productLine PK
        string textDescription
    }
```

## 📝 Descrição das tabelas

A seguir, o propósito de cada tabela:

### 1. Customers (Clientes)

Armazena as informações dos clientes da empresa.

- **Dados principais:** Nome, contato, endereço, telefone, limite de crédito.
- **Relações:** Vincula-se a `Employees` (representante de vendas designado), `Orders` (pedidos feitos) e `Payments` (pagamentos efetuados).

### 2. Products (Produtos)

Cadastro de miniaturas em escala de carros, motos e outros veículos clássicos.

- **Dados principais:** Código, nome, escala, fornecedor, descrição, estoque, preço de compra e preço de venda sugerido (MSRP).
- **Relações:** Pertence a uma `ProductLine` e aparece em `OrderDetails`.

### 3. ProductLines (Linhas de produtos)

Categorias em que os produtos são classificados (ex.: "Classic Cars", "Motorcycles").

- **Dados principais:** Nome da linha, descrição.

### 4. Orders (Pedidos)

Cabeçalho dos pedidos feitos pelos clientes.

- **Dados principais:** Datas (pedido, requerido, enviado), status (Shipped, Cancelled, etc.), comentários.
- **Relações:** Vinculado ao `Customer` que fez o pedido.

### 5. OrderDetails (Detalhes do pedido)

Linhas individuais de cada pedido, que especificam quais produtos foram comprados.

- **Dados principais:** Quantidade pedida, preço unitário real.
- **Relações:** Vincula `Orders` a `Products` (relação muitos para muitos).

### 6. Payments (Pagamentos)

Registro dos pagamentos feitos pelos clientes.

- **Dados principais:** Número do cheque, data do pagamento, valor.
- **Relações:** Vinculado a `Customers`.

### 7. Employees (Funcionários)

Informações do pessoal da empresa.

- **Dados principais:** Nome, e-mail, cargo.
- **Relações:**
  - Pertence a uma `Office`.
  - Reporta-se a outro funcionário (estrutura hierárquica).
  - É representante de vendas de `Customers`.

### 8. Offices (Escritórios)

Localizações físicas dos escritórios de vendas.

- **Dados principais:** Cidade, telefone, endereço, país, território.

---

## 🔐 Acesso à demo

Se você instalou o projeto e carregou estes dados de exemplo, ou se está acessando a nossa demo on-line, pode usar as seguintes credenciais para entrar no painel administrativo:

!!! info "Credenciais de acesso"

    *   **URL da demo:** [https://ragnos.yupii.org/](https://ragnos.yupii.org/){:target="_blank"}
    *   **Usuário:** `admin`
    *   **Senha:** `admin`

Uma vez dentro, você pode explorar os módulos criados sobre esta estrutura de banco de dados para ver o Ragnos em ação (datasets mestre-detalhe, relatórios, gráficos, etc.).
