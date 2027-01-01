# Ragnos com PostgreSQL

O Ragnos funciona com **PostgreSQL 15 ou superior** usando exatamente o mesmo código que com MySQL/MariaDB. Não existe uma "versão PostgreSQL" do Ragnos: você muda a conexão no `.env`, carrega os scripts do PostgreSQL e pronto.

Este guia explica, passo a passo, como instalá-lo, como configurá-lo e o que você deve levar em conta **quando escreve o seu próprio SQL**, que é a única coisa que muda entre um banco e outro.

```
              Sua aplicação (app/)
                      │
        ┌─────────────┴──────────────┐
        │  SQL que o Ragnos gera     │  ← já funciona nos dois bancos,
        │  (grades, buscas,          │     você não precisa fazer nada
        │   relatórios, CRUD, API)   │
        ├────────────────────────────┤
        │  SQL que você escreve      │  ← aqui se aplicam as regras
        │  ('query', setQuery(),     │     das seções 7 a 9
        │   executeQuery, models)    │
        └─────────────┬──────────────┘
              ┌───────┴────────┐
          MySQL/MariaDB    PostgreSQL 15+
```

!!! info "Qual banco eu escolho?"

    O MySQL/MariaDB continua sendo o banco dos exemplos do livro e da maior parte desta documentação. Escolha o PostgreSQL se a sua organização já o usa ou se você precisa de algo próprio dele. As duas opções têm o mesmo suporte: cada alteração no Ragnos é testada nos dois.

## Em resumo

Se você já conhece o PostgreSQL, estes são os seis passos. Cada um é explicado em detalhe mais abaixo.

```
 1. PostgreSQL 15+ instalado          (seção 2)
 2. Extensão PHP pgsql ativa          (seção 2)
 3. Usuário e banco criados           (seção 3)
 4. .env com DBDriver = Postgre       (seção 4)
    e charset = utf8
 5. Scripts de sampledatabase/        (seção 5)
    postgresql/ carregados
 6. php spark serve → admin / admin   (seção 6)
```

## 1. Versões suportadas

| Componente | Versão | Notas |
| :-- | :-- | :-- |
| PostgreSQL | **15, 16, 17, 18** | O CI do Ragnos testa em cada alteração a mínima (15) e a mais recente (18). A 14 e as anteriores já não têm suporte oficial do PostgreSQL e não são testadas. |
| PHP | 8.2 ou superior | Igual ao MySQL. |
| Extensão do PHP | `pgsql` | É a que o driver `Postgre` do CodeIgniter usa. `pdo_pgsql` **não** serve no lugar dela. |
| CodeIgniter | 4.7 (incluído) | O driver `Postgre` já vem com o framework. |

Para saber qual versão você tem:

```bash
psql --version          # versão do cliente
php -m | grep pgsql     # deve imprimir "pgsql" (no Windows: php -m | findstr pgsql)
```

## 2. Instalar o PostgreSQL e a extensão do PHP

### Linux (Ubuntu / Debian)

```bash
sudo apt update
sudo apt install postgresql php-pgsql
sudo systemctl enable --now postgresql
```

Se você tem várias versões do PHP, instale a extensão da sua (por exemplo `php8.3-pgsql`) e reinicie o servidor web ou o PHP-FPM.

!!! warning "Confira a versão que a sua distribuição instala"

    O Ubuntu 24.04 traz o PostgreSQL 16 e o Debian 12 traz o 15, por isso servem. **O Ubuntu 22.04 traz o 14**, que é antigo demais: nesse caso instale o PostgreSQL a partir do repositório oficial `apt.postgresql.org` (instruções em [postgresql.org/download](https://www.postgresql.org/download/linux/ubuntu/)).

### macOS (Homebrew)

```bash
brew install postgresql@18
brew services start postgresql@18
```

O PHP do Homebrew já inclui a extensão `pgsql`.

### Windows (Laragon, XAMPP ou PHP avulso)

1. Baixe o instalador oficial em [postgresql.org/download/windows](https://www.postgresql.org/download/windows/). Ele inclui o servidor, o console `psql` e o pgAdmin. Durante a instalação ele pede uma senha para o usuário `postgres`: guarde-a.
2. Ative a extensão do PHP:
    - **Laragon:** menu → PHP → Extensões → marque `pgsql`.
    - **XAMPP ou PHP avulso:** abra o `php.ini`, procure a linha `;extension=pgsql`, tire o `;` e salve.
3. Reinicie o Apache (ou todo o Laragon).
4. Confira com `php -m | findstr pgsql`.

!!! tip "Se o PHP não carrega a extensão no Windows"

    A extensão precisa de `libpq.dll`, que vem na pasta do PHP. Se o Apache diz que não consegue carregar `pgsql`, verifique se `libpq.dll` está junto de `php.exe` e se você está editando o `php.ini` correto (o que `php --ini` indica).

## 3. Criar o usuário e o banco de dados

Convém que o Ragnos use o seu próprio usuário, dono do seu banco, em vez do superusuário `postgres`.

```
   postgres (superusuário, só para administrar)
        │
        │ cria
        ▼
   role "ragnos" ──── dona de ────►  banco "ragnos"
   (usada pelo app)                  (tabelas do Ragnos e do seu sistema)
```

Abra o console do PostgreSQL como superusuário:

- **Linux:** `sudo -u postgres psql`
- **macOS (Homebrew):** `psql postgres`
- **Windows:** menu Iniciar → *SQL Shell (psql)*; aceite os valores padrão e digite a senha de `postgres`.

E execute:

```sql
CREATE ROLE ragnos LOGIN PASSWORD 'troque-esta-senha';
CREATE DATABASE ragnos OWNER ragnos ENCODING 'UTF8';
\q
```

Confira se o novo usuário consegue entrar:

```bash
psql -h localhost -U ragnos -d ragnos -c "SELECT version();"
```

!!! note "Se aparece *password authentication failed* ou *Peer authentication failed*"

    O PostgreSQL decide quem pode entrar com o arquivo `pg_hba.conf`. As instalações do Linux costumam usar `peer` para conexões locais por socket, mas `scram-sha-256` (senha) para `localhost`. Por isso convém conectar-se sempre com `-h localhost`, como o PHP fará. Verifique também se a senha é a do `CREATE ROLE`.

## 4. Configurar o `.env`

O `.env.example` traz este bloco comentado (opção 2). No seu `.env`, ponha `#` no início das 7 linhas do MySQL (opção 1), tire o `#` das linhas do PostgreSQL e digite a senha do passo 3, porque só pode haver uma conexão `default`:

```ini
database.default.hostname = localhost
database.default.database = ragnos
database.default.username = ragnos
database.default.password = troque-esta-senha
database.default.DBDriver = Postgre
database.default.DBPrefix =
database.default.port = 5432
database.default.charset = utf8
database.default.DBCollat =
```

| Chave | Valor para PostgreSQL | O que muda em relação ao MySQL |
| :-- | :-- | :-- |
| `DBDriver` | `Postgre` (escrito exatamente assim) | No MySQL é `MySQLi`. |
| `port` | `5432` | No MySQL é `3306`. |
| `charset` | **`utf8`** | O valor padrão do Ragnos é `utf8mb4`, que só existe no MySQL. Com `utf8mb4` a conexão falha com *invalid value for parameter "client_encoding"*. O `utf8` do PostgreSQL já aceita emojis e qualquer caractere. |
| `DBCollat` | vazio | O PostgreSQL usa a collation do banco. |
| `schema` | (opcional) `public` | Só se as suas tabelas estão em outro esquema: `database.default.schema = meu_esquema`. |

!!! warning "Não misture as duas conexões"

    Se você deixa ativas as linhas do MySQL e do PostgreSQL, vale a **primeira** que aparece no arquivo: como o bloco do MySQL vem antes, o Ragnos continuaria tentando se conectar ao MySQL. Se algo "não conecta", verifique primeiro se há um único `DBDriver` sem comentar.

### Tabelas em vários esquemas

Você tem duas formas de trabalhar com esquemas diferentes de `public`:

1. **Um esquema principal para todo o app:** configure `database.default.schema = vendas` no `.env`. As tabelas de `public` continuam sendo encontradas.
2. **Tabelas em vários esquemas ao mesmo tempo:** indique o esquema em cada controlador com `$this->setTableName('vendas.faturas')`.

O gerador aceita o mesmo nome:

```bash
php spark ragnos:make Vendas/Faturas --table vendas.faturas
```

As relações conservam o esquema: uma chave estrangeira para `vendas.clientes` liga o dataset de `vendas.clientes`, mesmo que exista outra tabela `clientes` em `public`.

## 5. Carregar as tabelas do Ragnos e a demo

Os scripts para PostgreSQL estão em `sampledatabase/postgresql/`. São os equivalentes dos do MySQL que estão um nível acima:

| Script | O que cria | Obrigatório? |
| :-- | :-- | :-- |
| `ragnos_base.sql` | Usuários (`gen_usuarios`), grupos (`gen_gruposdeusuarios`), log de auditoria (`gen_audit_logs`) e sessões (`ci_sessions`). Cria o usuário `admin` / `admin`. | **Sim** |
| `demo_classicmodels.sql` | As tabelas da loja de exemplo (clientes, empregados, produtos, pedidos, pagamentos...) com seus dados. | Só se você quer a demo |

A partir da pasta do projeto:

```bash
psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/ragnos_base.sql
# Opcional: a demo Classicmodels
psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/demo_classicmodels.sql
```

No Windows, se `psql` "não é reconhecido como um comando", acrescente `C:\Program Files\PostgreSQL\18\bin` ao `PATH` ou use o caminho completo. Você também pode abrir os arquivos no pgAdmin (*Query Tool* → abrir arquivo → executar).

!!! danger "Os scripts excluem e recriam suas tabelas"

    São scripts de instalação inicial. Se você os executar de novo sobre um banco com dados, **perde os usuários e o log de auditoria** (e os dados da demo). Não os use para atualizar uma instalação existente.

Para conferir se foram carregados:

```bash
psql -h localhost -U ragnos -d ragnos -c "\dt"
```

Você deve ver pelo menos `gen_usuarios`, `gen_gruposdeusuarios`, `gen_audit_logs` e `ci_sessions`.

!!! note "E o `php spark migrate`?"

    As tabelas base são criadas com o script, não com migrações. As migrações que o Ragnos traz servem para atualizar um banco criado com uma versão anterior (colunas e tabelas novas); em uma instalação nova o script já inclui tudo, por isso executá-las não muda nada. As suas próprias migrações funcionam no PostgreSQL, desde que usem o Forge do CodeIgniter e não SQL do MySQL.

## 6. Conferir se tudo funciona

```bash
php spark serve
```

Deixe esse terminal aberto e abra `http://localhost:8080` (para isso, `app.baseURL` deve ser `'http://localhost:8080/'`; com Laragon, XAMPP ou Apache, abra o endereço que você pôs em `app.baseURL`). Entre com `admin` / `admin` e **troque essa senha**. Se você carregou a demo, percorra o dashboard, os cadastros da loja e os relatórios: eles devem aparecer como no MySQL.

Os geradores também funcionam com o PostgreSQL: `php spark ragnos:make` lê a tabela (inclusive a chave primária) e `php spark ragnos:make:query` lê as colunas de uma consulta. Veja [Primeiros passos](../fundamentos/primeros_pasos.md).

## 7. A regra dos nomes

Esta é **a diferença mais importante** e a que mais erros causa.

O PostgreSQL converte para minúsculas todo nome de tabela ou coluna que não esteja entre aspas duplas. O MySQL, ao contrário, respeita o que você escreve. Se uma coluna foi criada como `"customerName"` (com maiúscula), o PostgreSQL só a encontra se você a escrever entre aspas duplas:

```
 A coluna se chama:     "customerName"

 Você escreve:          SELECT customerName FROM customers
 O PostgreSQL entende:  SELECT customername FROM customers
                                ^^^^^^^^^^^^
                        ERROR: column "customername" does not exist

 Com aspas:             SELECT "customerName" FROM customers   ✔
```

Com nomes em minúsculas o problema não existe: `customer_name` é `customer_name` com ou sem aspas.

### O que o Ragnos faz por você

Todo o SQL que **o Ragnos gera** já põe as aspas necessárias. Isto funciona assim nos dois bancos, mesmo que os nomes tenham maiúsculas:

```php
$this->setTableName('customers');
$this->setIdField('customerNumber');
$this->addField('customerName', ['label' => 'Cliente']);
$this->setTableFields(['customerName']);
$this->modelo->builder()->where('salesRepEmployeeNumber', 1370);  // Query Builder: também põe as aspas
```

As grades, as buscas, os formulários, os relatórios, a API, a auditoria e `addSearch()` não precisam de nada especial.

### O que cabe a você cuidar

O SQL que você escreve à mão como texto. O Ragnos não o reescreve por conta própria, exceto as crases (veja abaixo). Estes são os lugares:

```
 'query' => '...'          em addField()           ┐
 setQuery('...')           em RQueryController     │  O Ragnos traduz
 executeQuery('...')                               │  as crases
 queryToAssocArray('...')                          │  automaticamente
 queryToAssocArrayParams('...')                    │
 getCachedData('...')                              ┘

 $this->db->query('...')   nos seus models         ┐  use portableSql()
 where('...', null, false) com SQL escrito à mão   ┘
```

### Qual estilo usar

!!! tip "Projeto novo ou esquema existente?"

    - **Projeto novo:** nomeie tabelas e colunas em **minúsculas com sublinhado** (`customer_name`, `order_date`). Funciona nos dois bancos sem aspas nem tradução, e é a convenção habitual no PostgreSQL.
    - **Esquema existente com maiúsculas** (camelCase, como o Classicmodels): escreva os nomes **entre crases**, como faria no MySQL, e o Ragnos os adapta ao banco.

| Estilo | Exemplo | MySQL | PostgreSQL |
| :-- | :-- | :-: | :-: |
| **Minúsculas com sublinhado** (recomendado em projetos novos) | `concat(last_name, ', ', first_name)` | ✔ | ✔ |
| **Crases** (esquemas camelCase existentes) | ``concat(`lastName`, ', ', `firstName`)`` | ✔ | ✔ (o Ragnos as troca por aspas duplas) |
| Sem aspas com maiúsculas | `concat(lastName, ', ', firstName)` | ✔ | ✘ "column lastname does not exist" |
| Aspas duplas | `concat("lastName", ', ', "firstName")` | ✘ (no MySQL `"..."` é um texto) | ✔ |

### Como funcionam as crases

No MySQL, o SQL chega ao banco sem alterações. No PostgreSQL, o Ragnos troca cada `` `nome` `` por `"nome"` logo antes de executá-lo:

```
 Você escreve (uma única vez):
     SELECT `customerName`, `creditLimit` FROM customers WHERE `country` = 'USA'

 O MySQL recebe:       SELECT `customerName`, `creditLimit` FROM customers WHERE `country` = 'USA'
 O PostgreSQL recebe:  SELECT "customerName", "creditLimit" FROM customers WHERE "country" = 'USA'
```

A tradução **não toca** no que está entre aspas simples (textos como `'USA'`) nem no que já está entre aspas duplas.

### Exemplos antes e depois

**Campo calculado com `'query'`:**

```php
// Antes (só MySQL)
$this->addField('nomeCompleto', [
    'label' => 'Nome completo',
    'query' => "concat(lastName, ', ', firstName)",
]);

// Depois (MySQL e PostgreSQL)
$this->addField('nomeCompleto', [
    'label' => 'Nome completo',
    'query' => "concat(`lastName`, ', ', `firstName`)",
]);
```

**Opções de um dropdown com `queryToAssocArray()`:**

```php
// Antes (só MySQL)
$empregados = queryToAssocArray(
    "SELECT employeeNumber, CONCAT(lastName, ', ', firstName) AS name FROM employees",
    'employeeNumber', 'name'
);

// Depois (MySQL e PostgreSQL)
$empregados = queryToAssocArray(
    "SELECT `employeeNumber`, CONCAT(`lastName`, ', ', `firstName`) AS name FROM employees",
    'employeeNumber', 'name'
);
```

**Consulta de um `RQueryController`:**

```php
// Depois (MySQL e PostgreSQL)
$this->setQuery("
    SELECT c.`customerNumber`, c.`customerName`, SUM(p.amount) AS `totalPago`
    FROM customers c
    JOIN payments p ON p.`customerNumber` = c.`customerNumber`
    GROUP BY c.`customerNumber`, c.`customerName`
");
```

**SQL próprio em um model, com `portableSql()`:**

```php
$sql = 'SELECT o.`orderNumber`, SUM(od.`priceEach` * od.`quantityOrdered`) AS `Total`
        FROM orders o
        JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
        GROUP BY o.`orderNumber`';

return $this->db->query(portableSql($sql))->getResultArray();
```

**Condição escrita à mão em `_filters()`:**

```php
public function _filters()
{
    // Com nome de coluna e valor, o Query Builder põe as aspas sozinho:
    $this->modelo->builder()->where('salesRepEmployeeNumber', 1370);

    // Com SQL escrito à mão (terceiro parâmetro false), use portableSql():
    $this->modelo->builder()->where(portableSql('`creditLimit` > 50000'), null, false);
}
```

!!! tip "Os aliases também contam"

    O PostgreSQL também passa para minúsculas os aliases sem aspas: `AS Total` chega ao PHP como `total`. Se a sua view lê `$linha['Total']`, escreva o alias como `` AS `Total` `` (ou use aliases em minúsculas).

## 8. Diferenças em relação ao MySQL que você deve conhecer

O Ragnos cuida dessas diferenças no SQL que gera. **No seu próprio SQL**, quem precisa levá-las em conta é você.

| Tema | MySQL / MariaDB | PostgreSQL | O que fazer |
| :-- | :-- | :-- | :-- |
| **Maiúsculas ao comparar** | `WHERE name = 'ana'` encontra "Ana" (a collation habitual não distingue maiúsculas) | `=` e `LIKE`, **sim**, distinguem maiúsculas | Compare com `LOWER(col) = LOWER(?)`. A busca da grade e o filtro "contém" do relatório já fazem isso. |
| **Textos entre aspas** | `'texto'` ou `"texto"` | Só `'texto'`; `"texto"` é um nome de coluna | Use sempre aspas simples para textos. |
| **Texto vazio em números ou datas** | `''` vira `0` ou data zero (sem modo estrito) | Erro: *invalid input syntax for type integer: ""* | Use `NULL`. Os formulários do Ragnos já gravam `NULL` nesses casos. |
| **GROUP BY** | Permite colunas que não estão no `GROUP BY` | Exige agrupar por toda coluna que não esteja em uma função de agregação | Acrescente todas as colunas ao `GROUP BY` (o exemplo de `setQuery()` acima faz isso). |
| **Espaços no final** | `'Norway' = 'Norway  '` é verdadeiro | São diferentes | Use `TRIM()` se agrupa ou compara texto com espaços. |
| **Booleanos** | `TINYINT(1)` com 1/0 | Tipo `boolean`; `boolean = 1` é um erro | Um campo `switch` do Ragnos funciona com `boolean` nativo, `SMALLINT` ou `CHAR(1)`. No seu SQL compare com `TRUE`/`FALSE` ou com `'1'`/`'0'` entre aspas. |
| **Concatenar** | `CONCAT(a, b)`; `||` é o "ou" lógico | `CONCAT(a, b)` ou `a || b` | Use `CONCAT()`, que serve nos dois. |
| **Paginação** | `LIMIT 10, 20` | Só `LIMIT 20 OFFSET 10` | Use `LIMIT ... OFFSET ...`, que serve nos dois. |
| **Autoincremento** | `AUTO_INCREMENT` | `SERIAL` ou `GENERATED ... AS IDENTITY` (usam uma sequência) | Se você insere linhas com ID explícito (importações), ajuste a sequência no final (veja a seção 13). |
| **Tipos estritos** | Converte tipos sem avisar (`WHERE id = '12abc'`) | Recusa comparações entre tipos incompatíveis | Compare números com números e textos com textos. |
| **`ENUM`** | Tipo de coluna | Não existe como no MySQL | Use `VARCHAR` com uma restrição `CHECK`, ou um dropdown do Ragnos com suas opções. |
| **Erros em uma transação** | A transação continua | Após um erro, todo o resto falha com *current transaction is aborted* até o `ROLLBACK` | Procure o **primeiro** erro no log: os seguintes são consequência. |

### O que o Ragnos iguala nos seis bancos

Nas telas que o Ragnos gera (grade, formulário, API e relatórios) o resultado é o mesmo no MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird e SQL Server (o guia do [Oracle](oracle.md) explica as particularidades dele):

| Tema | Comportamento nos seis bancos |
| :-- | :-- |
| **Busca** | A grade, o filtro "contém" do relatório e `sFilter` com `like` não distinguem maiúsculas **nem acentos**: "angela" encontra "Ângela". |
| **Ordem** | As colunas de texto são ordenadas sem distinguir maiúsculas. Os vazios (`NULL`) vão primeiro ao ordenar do menor para o maior e no final do maior para o menor, como no MySQL. Se duas linhas empatam, a chave primária desempata, por isso as páginas não repetem nem pulam linhas. |
| **Relações vazias** | Um campo de busca sem valor aparece vazio (antes o PostgreSQL e o SQLite mostravam restos como `", "`). |
| **Números** | Chegam como texto, com os decimais da sua coluna (`21000.00`), igual ao MySQL. |
| **Datas e valores** | Um campo `date`/`datetime` só aceita datas reais e as grava como `AAAA-MM-DD`; um campo de dinheiro só aceita números. Um vazio é gravado como `NULL` se a coluna o aceita. |
| **Erros do banco** | O usuário vê uma mensagem clara ("Já existe um registro com esse valor; ele deve ser único.", "Não é possível excluir: existem outros registros que dependem deste."...). O detalhe técnico fica em `writable/logs/`. |
| **Transações** | Se um hook ou a auditoria falha, a gravação é desfeita ou conservada do mesmo jeito nos seis bancos (antes o PostgreSQL podia perder o registro sem avisar). |

!!! note "Mudanças que você também notará no MySQL"
    Para igualar os bancos, no MySQL um campo vazio em uma coluna de número ou data que aceita `NULL` agora é gravado como `NULL` (antes `0` ou data zero), e os campos de data e dinheiro são validados mesmo que você não lhes ponha regras.

!!! tip "Ordem dos campos calculados"
    A ordem de um campo calculado com o seu próprio SQL (`setQuery()`, `'query'`) é decidida pela collation do banco. Se você criou o banco com `LC_COLLATE = 'C'`, as maiúsculas vêm antes das minúsculas. Para uma ordem natural crie o banco com uma collation de idioma, por exemplo `CREATE DATABASE ragnos ... LC_COLLATE 'pt_BR.UTF-8' LC_CTYPE 'pt_BR.UTF-8' TEMPLATE template0;`.

## 9. Funções que mudam entre bancos

O Ragnos **não traduz funções**, só os nomes entre crases. Se o seu SQL usa funções próprias do MySQL, você tem dois caminhos: usar a forma padrão que serve nos dois, ou fazer um ramo por banco.

| MySQL | PostgreSQL | Há forma comum? |
| :-- | :-- | :-- |
| `IFNULL(a, b)` | `COALESCE(a, b)` | Sim: `COALESCE` serve nos dois |
| `NOW()`, `CURDATE()` | `NOW()`, `CURRENT_DATE` | Sim: `CURRENT_DATE` / `CURRENT_TIMESTAMP` |
| `YEAR(f)` / `MONTH(f)` | `EXTRACT(YEAR FROM f)` / `EXTRACT(MONTH FROM f)` | Sim: `EXTRACT` também existe no MySQL |
| `MONTHNAME(f)` | `TO_CHAR(f, 'FMMonth')` | Não: ramo por banco |
| `DATE_FORMAT(f, '%Y-%m')` | `TO_CHAR(f, 'YYYY-MM')` | Não: ramo por banco |
| `DATE_SUB(f, INTERVAL 6 MONTH)` | `f - INTERVAL '6 months'` | Não: ramo por banco |
| `GROUP_CONCAT(x SEPARATOR ', ')` | `STRING_AGG(x, ', ')` | Não: ramo por banco |
| `IF(c, a, b)` | `CASE WHEN c THEN a ELSE b END` | Sim: `CASE` serve nos dois |

Para fazer um ramo por banco, pergunte ao model com `isPostgres()` (ou à conexão com `getPlatform()`):

```php
private function ano(string $col): string
{
    return $this->db->getPlatform() === 'Postgre'
        ? "EXTRACT(YEAR FROM {$col})"
        : "YEAR({$col})";
}

private function rotuloMes(string $col): string
{
    return $this->db->getPlatform() === 'Postgre'
        ? "TO_CHAR({$col}, 'YYYY-MM')"
        : "DATE_FORMAT({$col}, '%Y-%m')";
}
```

O model `app/Models/Dashboard.php` da demo é um exemplo completo: todos os gráficos do dashboard usam esses ramos.

## 10. Desempenho e índices

Para que a busca da grade não distinga maiúsculas nem acentos, no PostgreSQL o Ragnos busca assim (aqui, `garcía`):

```sql
LOWER(CAST(("customers"."customerName") AS TEXT)) LIKE '%g_r___%'
AND TRANSLATE(LOWER(CAST(("customers"."customerName") AS TEXT)), 'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ', 'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao') LIKE '%garcia%'
```

A primeira linha descarta quase todas as linhas com pouco trabalho: o `_` ocupa o lugar de cada letra que poderia ter acento. Tirar os acentos é o mais caro, e só é feito com as linhas que passam por esse filtro.

### Índices de trigramas (`pg_trgm`), opcionais

Um índice normal não ajuda um `LIKE '%texto%'` (no MySQL também não). O PostgreSQL oferece índices de trigramas, que aceleram esse tipo de busca, e o Ragnos os aproveita se existem:

```sql
CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE INDEX customers_name_trgm
    ON customers USING gin (TRANSLATE(LOWER(CAST(("customerName") AS TEXT)),
        'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ', 'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao') gin_trgm_ops);
```

Foi isto que mudou no teste, na tela de clientes da demo e buscando em todas as colunas:

| Com um milhão de clientes | Sem índices | Com índices |
|---|---|---|
| Buscar um cliente concreto | 0,3 s | 0,05 s |
| Buscar um texto que quase ninguém tem | 0,3 s | 0,02 s |
| Buscar um texto que 142.857 clientes têm | 0,5 s | 0,4 a 0,5 s |
| Espaço em disco (a tabela ocupa 137 MB) | 0 | 63 MB a mais, dois índices |
| Salvar um registro, dentro do banco | 0,3 ms | 0,4 ms |
| Inserir 5.000 linhas de uma vez | 0,06 a 0,08 s | 0,13 s |

**Quando criá-los.** Com menos de algumas centenas de milhares de linhas não fazem falta: com 100.000 clientes, uma busca leva menos de 0,2 s sem eles. Valem a pena em tabelas maiores em que as pessoas buscam o dia todo um registro concreto. Não ajudam com textos que aparecem em muitas linhas, nem com buscas de uma ou duas letras.

**O que devem cobrir.** Se o usuário busca em todas as colunas, o PostgreSQL só usa os índices quando **cada** coluna de texto da grade tem o seu; com uma única sem índice, ele percorre a tabela. Se o usuário escolhe uma coluna no campo de busca, basta o dessa coluna. Além disso:

- O texto de uma relação (`addSearch`) não precisa de um índice de trigramas, só do índice normal da chave estrangeira.
- Em um campo calculado, use `||` em vez de `concat()`: o PostgreSQL não permite `concat()` em um índice. Na demo, `Contacto` ficaria como `` `contactLastName` || ', ' || `contactFirstName` ``. Com `||`, se uma das partes é nula, o resultado é nulo. Faça isso só se a sua aplicação usa sempre o PostgreSQL: no MySQL e no MariaDB, `||` significa "ou".

```sql
CREATE INDEX customers_contact_trgm
    ON customers USING gin (TRANSLATE(LOWER(CAST(("contactLastName" || ', ' || "contactFirstName") AS TEXT)),
        'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ', 'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao') gin_trgm_ops);
```

- Uma data também não pode ser indexada assim. Se a grade mostra uma, o índice só serve ao buscar em uma coluna concreta.

A expressão do índice deve ser igual à que o Ragnos gera. Confira com `EXPLAIN ANALYZE` se a consulta o usa: deve aparecer `Bitmap Index Scan` com o nome do seu índice.

## 11. Ferramentas para administrar o banco

!!! success "Recomendado: PyroStudio, do mesmo autor do Ragnos"

    O [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), o cliente de desktop do autor do Ragnos, também se conecta ao **PostgreSQL**, além de MariaDB, MySQL, SQLite, Oracle, Firebird e SQL Server. Assim você usa a mesma ferramenta com qualquer um dos bancos do Ragnos. Baixe-o em [Releases](https://github.com/cgarciagl/PyroStudio/releases) e consulte o [guia do PyroStudio](../herramientas/pyrostudio.md).

Outras opções:

- **pgAdmin**: vem com o instalador do Windows e existe para macOS e Linux.
- **DBeaver**: gratuito, multiplataforma, serve para MySQL e PostgreSQL.
- **psql**: o console oficial; útil para carregar scripts e para servidores.

Em produção, se a porta 5432 não está aberta (o normal em uma hospedagem compartilhada), o PyroStudio se conecta por um **túnel HTTP**: você envia `tunnel/pyro_tunnel_pgsql.php` junto com a sua aplicação e administra o banco por HTTPS. Esse túnel usa a extensão nativa `pgsql` do PHP, a mesma que o Ragnos usa, por isso não é preciso ativar mais nada. Os detalhes estão no [guia de implantação](despliegue.md). Se você tem acesso SSH, também pode abrir um túnel SSH (`ssh -L 5432:localhost:5432 usuario@servidor`).

## 12. Passar um banco existente do MySQL para o PostgreSQL

O Ragnos não migra dados entre bancos. A ferramenta habitual é o [pgloader](https://pgloader.io/), que copia tabelas, dados e índices:

```bash
pgloader mysql://usuario:senha@localhost/meu_banco \
         postgresql://ragnos:senha@localhost/ragnos
```

Leve em conta três coisas:

1. **Maiúsculas.** Por padrão o pgloader converte os nomes para minúsculas. Se você quer conservar um esquema camelCase, use a opção `quote identifiers` em um arquivo de comandos do pgloader. Se prefere passar para minúsculas, lembre-se de mudar também os nomes nos seus controladores.
2. **Tabelas do Ragnos.** Crie primeiro as tabelas base com `ragnos_base.sql` e migre só as do seu sistema, ou migre também `gen_usuarios` para conservar os usuários.
3. **Sequências.** Verifique se as sequências dos autoincrementos continuam depois do último ID (veja a seção seguinte).

Depois, revise o seu próprio SQL com as seções 7 a 9.

## 13. Solução de problemas

| Mensagem | Causa | Solução |
| :-- | :-- | :-- |
| *Call to undefined function pg_connect()* | A extensão `pgsql` não está ativa | Ative-a (seção 2) e reinicie o servidor web. |
| *invalid value for parameter "client_encoding": "utf8mb4"* | `charset` do MySQL | `database.default.charset = utf8` |
| *Connection refused* / *could not connect to server* | O PostgreSQL não está rodando ou a porta não é a 5432 | Inicie o serviço e confira `port` no `.env`. |
| *password authentication failed for user* / *Peer authentication failed* | Senha incorreta ou `pg_hba.conf` | Confira a senha e conecte-se com `-h localhost` (seção 3). |
| *relation "gen_usuarios" does not exist* | Você não carregou `ragnos_base.sql`, ou está em outro banco ou esquema | Carregue o script (seção 5) e confira `database` e `schema`. |
| *permission denied for table ...* | As tabelas são de outro usuário (você as criou como `postgres`) | Carregue-as com o usuário do app ou execute `ALTER TABLE ... OWNER TO ragnos`. |
| *column "customername" does not exist* (em minúsculas) | Um nome camelCase sem aspas no seu SQL | Escreva-o entre crases (seção 7). |
| *function year(date) does not exist*, *function date_format... does not exist* | Função própria do MySQL | Use a forma comum ou um ramo por banco (seção 9). |
| *invalid input syntax for type integer: ""* | Um `''` em uma coluna numérica no seu SQL | Use `NULL` (seção 8). |
| *column "x" must appear in the GROUP BY clause* | `GROUP BY` incompleto | Acrescente a coluna ao `GROUP BY` (seção 8). |
| *operator does not exist: boolean = integer* | Você compara um `boolean` com `1` | Compare com `TRUE` ou com `'1'` entre aspas. |
| *duplicate key value violates unique constraint "..._pkey"* ao incluir | A sequência ficou para trás depois de uma importação com IDs explícitos | `SELECT setval(pg_get_serial_sequence('tabela', 'id'), (SELECT MAX(id) FROM tabela));` |
| *current transaction is aborted* | Um erro anterior na mesma transação | Procure o primeiro erro em `writable/logs/`. |
| A busca não encontra "Ana" ao digitar "ana" na **sua** consulta | `=` e `LIKE` distinguem maiúsculas | `LOWER(col) LIKE LOWER(...)` (seção 8). |
| Um alias chega em minúsculas (`$linha['total']` em vez de `$linha['Total']`) | Alias sem aspas | `` AS `Total` `` (seção 7). |

Se o erro não está na tabela, veja `writable/logs/`: o CodeIgniter guarda ali a consulta completa que falhou.

## 14. Executar os testes com o PostgreSQL

A suíte do Ragnos roda por padrão com SQLite em memória. Para executá-la com o PostgreSQL:

```bash
RAGNOS_TEST_DB=postgre \
RAGNOS_PG_HOST=127.0.0.1 RAGNOS_PG_PORT=5432 \
RAGNOS_PG_DATABASE=ragnos_tests RAGNOS_PG_USER=ragnos RAGNOS_PG_PASSWORD=ragnos \
vendor/bin/phpunit --no-coverage
```

Use um banco **só para testes**: cada teste o esvazia. Mais detalhes em `tests/README.md`.

No CI do Ragnos, cada alteração executa a suíte completa no PostgreSQL 15 e 18 e percorre a demo no navegador sobre o PostgreSQL 18 (dashboard, cadastros, buscas, formulários e relatórios).

## 15. O que o Ragnos não faz por você

Para que não haja surpresas:

- **Não traduz funções** do MySQL para o PostgreSQL (seção 9).
- **Não traduz nomes sem crases** no seu SQL (seção 7).
- **Não migra dados** entre bancos (seção 12).
- **Não cria índices de busca** de texto (seção 10).

Todo o resto (grades, buscas, formulários, validações, relatórios, API, auditoria, mestre-detalhe e geradores) funciona igual nos dois bancos.
