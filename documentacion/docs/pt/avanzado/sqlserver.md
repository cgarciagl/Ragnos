# Ragnos com SQL Server

O Ragnos funciona sobre **Microsoft SQL Server 2017 ou superior** (testado no CI com SQL Server 2019 e 2022) com todas as funções da versão 2.0: CRUD, mestre-detalhe, busca sem distinguir maiúsculas nem acentos, filtros da grade, relatórios, importação CSV/Excel, ações em massa, permissões por grupo, verificação em duas etapas, dashboards, auditoria e explorador, API, servidor MCP e geradores (`ragnos:make` e `ragnos:make:query`).

Serve tanto para **aplicações novas** (com as tabelas do Ragnos e a demo Classicmodels) quanto para **bancos existentes de SQL Server**, muito frequentes em ERPs, folhas de pagamento e sistemas administrativos feitos em .NET, com esquemas diferentes de `dbo`, colunas `IDENTITY`, `BIT`, `NVARCHAR`, `DATETIME2` e nomes em `camelCase` ou `PascalCase`.

O CodeIgniter 4 inclui um driver `SQLSRV` sobre a extensão oficial `sqlsrv` da Microsoft, mas faltam nele peças-chave para o Ragnos. Por isso o Ragnos inclui a sua própria subclasse (`Ragnos\Database\SQLSRV`), sem novas dependências do Composer.

## Em resumo

1. Instale o driver **Microsoft ODBC Driver 17 ou 18 for SQL Server** e a extensão **`sqlsrv`** do PHP.
2. Crie o banco de dados no SQL Server (por exemplo `CREATE DATABASE ragnos`).
3. Configure o `.env` com `database.default.DBDriver = Ragnos\Database\SQLSRV`, `hostname`, `port = 1433`, `database`, `username`, `password`, `encrypt` e `trustServerCertificate`.
4. Execute `php spark ragnos:sqlserver` (acrescente `--demo` para carregar também a loja de exemplo).
5. Confira a instalação com `php spark ragnos:doctor`.

---

## 1. Versões suportadas

- **Mínimo suportado:** **SQL Server 2017** (versão interna `14.0`: traz `CONCAT_WS`, `TRANSLATE`, `STRING_AGG`, `OFFSET/FETCH` e roda em Linux/Docker).
- **Testado no CI:** **SQL Server 2019 e 2022** com PHP 8.3, `sqlsrv` e ODBC Driver 18.
- **Azure SQL Database:** usa o mesmo mecanismo T-SQL e deveria funcionar igual (não é testado no CI; lembre-se de usar `encrypt = true` e `trustServerCertificate = false`).
- **Fora do escopo:** SQL Server 2016 e anteriores; conexão por `pdo_sqlsrv` (o CodeIgniter 4 usa a extensão `sqlsrv`, não PDO).

---

## 2. Instalar o SQL Server e a extensão `sqlsrv`

### Um servidor SQL Server para desenvolver (Docker)

A forma mais rápida de subir o SQL Server 2022 localmente:

```bash
docker run -d --name mssql -p 1433:1433 \
  -e ACCEPT_EULA=Y \
  -e MSSQL_SA_PASSWORD='SuaSenha#2026' \
  mcr.microsoft.com/mssql/server:2022-latest
```

Depois crie o banco (com `sqlcmd`, SSMS, Azure Data Studio ou pelo Docker):

```bash
docker exec mssql /opt/mssql-tools18/bin/sqlcmd \
  -S localhost -U sa -P 'SuaSenha#2026' -C \
  -Q "CREATE DATABASE ragnos"
```

### Linux (Ubuntu 24.04 / Debian)

1. Acrescente o repositório da Microsoft e instale o driver ODBC 18 e as ferramentas de compilação:

```bash
curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | sudo gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg
curl -fsSL https://packages.microsoft.com/config/ubuntu/24.04/prod.list | sudo tee /etc/apt/sources.list.d/mssql-release.list
sudo apt-get update
sudo ACCEPT_EULA=Y apt-get install -y msodbcsql18 unixodbc-dev php8.3-dev php-pear
```

2. Instale e ative a extensão `sqlsrv` pelo PECL:

```bash
sudo pecl install sqlsrv
echo "extension=sqlsrv.so" | sudo tee /etc/php/8.3/mods-available/sqlsrv.ini
sudo phpenmod sqlsrv
php -m | grep -i sqlsrv
# sqlsrv
```

Reinicie o Apache ou o PHP-FPM se você usa um servidor web.

### Windows (Laragon, XAMPP ou PHP avulso)

1. Instale o **Microsoft ODBC Driver 18 for SQL Server** (instalador `.msi` da Microsoft; a versão 17 também serve).
2. Baixe as DLLs oficiais dos **Microsoft Drivers for PHP for SQL Server** (*SQLSRV*) no GitHub (`microsoft/msphpsql`), escolhendo o arquivo que corresponda à sua versão do PHP, arquitetura (`x64`/`x86`) e tipo (`ts` Thread Safe para Apache/Laragon/XAMPP, `nts` Non-Thread Safe para IIS/FastCGI): por exemplo `php_sqlsrv_83_ts_x64.dll`.
3. Copie a DLL para a pasta `ext/` do seu PHP e ative-a no `php.ini`:
   ```ini
   extension=php_sqlsrv_83_ts_x64.dll
   ```
4. Reinicie o servidor web e confira com `php -m` se aparece `sqlsrv`.

### Docker (imagem do PHP)

Em um `Dockerfile` baseado em `php:8.3-fpm` ou `php:8.3-apache` (Debian 12):

```dockerfile
RUN apt-get update && apt-get install -y curl gnupg2 unixodbc-dev \
    && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
    && curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list > /etc/apt/sources.list.d/mssql-release.list \
    && apt-get update && ACCEPT_EULA=Y apt-get install -y msodbcsql18 \
    && pecl install sqlsrv && docker-php-ext-enable sqlsrv \
    && rm -rf /var/lib/apt/lists/*
```

---

## 3. Configurar o `.env`

Ative o bloco do SQL Server no `.env` (e comente os dos outros bancos):

```ini
database.default.DBDriver = Ragnos\Database\SQLSRV
database.default.hostname = localhost
database.default.port = 1433
database.default.database = ragnos
database.default.username = sa
database.default.password = SuaSenha#2026
database.default.DBPrefix =
database.default.charset = utf8
database.default.encrypt = true
database.default.trustServerCertificate = true
```

### Certificados e ODBC Driver 18

A partir do **ODBC Driver 18**, a Microsoft criptografa todas as conexões por padrão e **recusa certificados autoassinados**. O driver `SQLSRV` do CodeIgniter 4 só envia `Encrypt`, sem `TrustServerCertificate`. O driver do Ragnos (`Ragnos\Database\SQLSRV`) acrescenta `database.default.trustServerCertificate`:

- **Desenvolvimento local / Docker (certificado autoassinado):** `encrypt = true` e `trustServerCertificate = true` (ou `encrypt = false`).
- **Produção / Azure SQL (certificado válido):** `encrypt = true` e `trustServerCertificate = false`.

### Autenticação do Windows

Se o seu servidor PHP roda no Windows dentro do mesmo domínio e você quer conectar com a conta do Windows (Integrated Security), deixe `username` e `password` vazios no `.env`: o driver omitirá `UID` e `PWD` automaticamente.

### Use sempre `Ragnos\Database\SQLSRV`

Não use `DBDriver = SQLSRV` puro: o `php spark ragnos:doctor` avisará. A subclasse do Ragnos é que resolve `TrustServerCertificate`, `IDENTITY_INSERT`, a limpeza de colunas `IDENTITY` no `UPDATE`, os esquemas diferentes de `dbo`, as CTEs sem prefixo e os metadados completos para o gerador.

---

## 4. Criar as tabelas do Ragnos e a demo

O instalador usa a conexão do `.env` e **não exige `sqlcmd`**:

```bash
# Só as tabelas base do Ragnos (usuários, grupos, permissões, filtros, auditoria)
php spark ragnos:sqlserver

# Tabelas base + loja de exemplo Classicmodels
php spark ragnos:sqlserver --demo

# Substituir as tabelas se já existem
php spark ragnos:sqlserver --demo --force
```

Os scripts estão em `sampledatabase/sqlserver/ragnos_base.sql` e `sampledatabase/sqlserver/demo_classicmodels.sql` (também podem ser executados diretamente no SSMS, Azure Data Studio ou `sqlcmd`).

Confira se tudo ficou certo:

```bash
php spark ragnos:doctor
```

---

## 5. Como o Ragnos trabalha com o SQL Server

### Nomes de tabelas e colunas

Diferentemente do Oracle e do Firebird, no SQL Server os nomes **são escritos como são**, sem nenhuma regra especial de maiúsculas: as collations habituais (`*_CI_*`, como `SQL_Latin1_General_CP1_CI_AS`) não distinguem maiúsculas em nomes de tabelas nem de colunas, por isso `gen_usuarios`, `customerNumber` e `NomeCliente` funcionam sem atrito.

> Se você trabalha contra um banco existente criado com uma collation sensível a maiúsculas (`*_CS_*`), escreva nos seus controladores o nome de cada tabela e coluna com exatamente as mesmas maiúsculas que tem no SQL Server.

### Texto Unicode e busca sem acentos

- Os scripts do Ragnos usam **`NVARCHAR` / `NVARCHAR(MAX)`** e a conexão é aberta com `CharacterSet = UTF-8`, para armazenar qualquer caractere Unicode sem depender da collation do servidor.
- O Query Builder envia as strings como literais Unicode (`N'...'`), assim como os padrões de busca. Sem esse prefixo, o SQL Server converte o texto para a página de códigos do banco e grava `?` no lugar dos caracteres que não cabem (por exemplo, grego, cirílico ou emoji em um banco `SQL_Latin1_General_CP1_CI_AS`).
- No `LIKE`, o colchete `[` é curinga no SQL Server; o Ragnos o escapa para que buscar `[A]` encontre o texto literal.
- No SQL Server, o `LIKE` segue a collation da coluna, que costuma distinguir acentos (`*_AS`). O Ragnos compara com `CAST((expressão) AS NVARCHAR(MAX)) COLLATE Latin1_General_CI_AI` os valores que têm acentos ou outros caracteres especiais, e com uma comparação mais leve os demais, no campo de busca da grade e nos filtros «contém», para que buscar `jose nunez` encontre `José Núñez` mesmo que a coluna tenha collation `*_CS_AS`.

### Colunas `IDENTITY`

O SQL Server tem duas restrições conhecidas com colunas `IDENTITY`:

1. Não permite inserir um valor explícito sem ativar `SET IDENTITY_INSERT tabela ON`.
2. Não permite incluir a coluna `IDENTITY` no `SET` de um `UPDATE` (nem mesmo com o mesmo valor).

O Query Builder de `Ragnos\Database\SQLSRV` trata os dois casos automaticamente:

- Se um `INSERT` (ou `insertBatch`) inclui um valor explícito na coluna `IDENTITY`, envolve só essa instrução com `SET IDENTITY_INSERT ... ON` / `OFF`. Se o valor é `NULL`, omite a coluna para que o SQL Server gere o id.
- Se um `UPDATE` traz a coluna `IDENTITY` nos dados, tira-a do `SET` antes de executar. Se não resta nenhuma outra coluna, o `UPDATE` não faz nada.
- No `insertBatch`, as linhas com id explícito vão dentro de `IDENTITY_INSERT` e as linhas com id `NULL` vão em outro `INSERT` sem essa coluna, por isso você pode misturá-las no mesmo lote.

### Esquemas diferentes de `dbo`

Indique o esquema no controlador com `$this->setTableName('vendas.faturas')`; sem esquema, o Ragnos usa `dbo`. Uma mesma aplicação pode usar tabelas de vários esquemas, e o gerador aceita o mesmo nome: `php spark ragnos:make Vendas/Faturas --table vendas.faturas`. O driver consulta `sys.columns`, chaves estrangeiras e índices filtrando pelo esquema real da tabela.

### Tipos de dados no gerador (`ragnos:make`)

`php spark ragnos:make` examina `sys.columns` e traduz os tipos próprios do SQL Server:

| Tipo no SQL Server | Tipo no Ragnos |
|---|---|
| `INT IDENTITY`, `BIGINT IDENTITY` | Chave primária autonumérica (oculta no formulário) |
| `BIT` | Interruptor (`switch`) |
| `NVARCHAR(n)`, `VARCHAR(n)`, `UNIQUEIDENTIFIER` | Texto (`text`) |
| `NVARCHAR(MAX)`, `VARCHAR(MAX)`, `NTEXT` | Área de texto (`textarea`) |
| `DATETIME2`, `DATETIME`, `SMALLDATETIME`, `DATETIMEOFFSET` | Data e hora (`datetime`) |
| `DATE` | Data (`date`) |
| `DECIMAL`, `NUMERIC`, `MONEY`, `SMALLMONEY` | Moeda / número decimal |

Os decimais são lidos com o zero inicial (`0.50`, não `.50`) e as datas `DATETIME2` sem fração de segundo chegam ao formulário como `2025-03-15 10:00:00`, igual aos demais bancos.

### Muitas pessoas ao mesmo tempo: `READ_COMMITTED_SNAPSHOT`

Em uma instalação normal do SQL Server, quem lê uma linha espera quem a está escrevendo, e vice-versa. Com muitas pessoas no sistema, as listagens e as buscas de umas atrasam as gravações de outras. Com este ajuste, quem lê vê a última versão gravada e ninguém espera por uma leitura, como no Oracle ou no PostgreSQL:

```sql
ALTER DATABASE ragnos SET READ_COMMITTED_SNAPSHOT ON;
```

- Faça-o uma única vez por banco de dados, **sem ninguém conectado**: a instrução espera que terminem as demais conexões.
- Confira se ficou ativo (deve dar `1`):

```sql
SELECT is_read_committed_snapshot_on FROM sys.databases WHERE name = 'ragnos';
```

- O SQL Server guarda as versões anteriores das linhas em `tempdb`: vigie o espaço dele em um servidor com muita escrita.
- No Azure SQL Database já vem ativado.
- Duas pessoas que salvam a mesma linha continuam passando uma de cada vez, e o aviso de conflito do Ragnos funciona igual.

### `portableSql()` e consultas escritas à mão

Quando você escreve SQL à mão (em `RQueryController`, campos com `'query'` ou relatórios) e o passa por `portableSql()`:

- As crases `` `coluna` `` são convertidas em `[coluna]` (sem tocar nas strings entre aspas simples).
- `LIMIT n`, `LIMIT n OFFSET m` e `LIMIT m, n` são traduzidos para `OFFSET m ROWS FETCH NEXT n ROWS ONLY` (acrescentando `ORDER BY (SELECT NULL)` se a consulta, ou a subconsulta em que está o `LIMIT`, não tinha `ORDER BY`).
- Você pode usar `ORDER BY` na consulta base de um `RQueryController`: o Ragnos a envolve em uma CTE e lhe acrescenta `OFFSET 0 ROWS`, porque o SQL Server não aceita `ORDER BY` dentro de uma CTE sem `TOP` ou `OFFSET`. A ordem que o usuário escolhe na grade continua mandando.
- `CONCAT()` e `CONCAT_WS()` são nativas desde o SQL Server 2017 e são conservadas como estão.
- `PortableSql::year()`, `month()` e `yearMonth()` geram `YEAR()`, `MONTH()` e `FORMAT(col, 'yyyy-MM')`.

---

## 6. Limites honestos

- **SQL Server 2016 ou anterior:** não suportado (faltam `CONCAT_WS`, `TRANSLATE`, `STRING_AGG`).
- **Extensão `pdo_sqlsrv`:** não é usada; o CodeIgniter 4 e o Ragnos usam a extensão `sqlsrv`.
- **Índices sobre `NVARCHAR(MAX)`:** o SQL Server não permite criar índices nem restrições `UNIQUE` sobre colunas `NVARCHAR(MAX)`. Para colunas indexadas ou únicas use `NVARCHAR(n)` com comprimento limitado (até 450 caracteres para índices B-tree padrão).
- **Savepoints:** o SQL Server usa `SAVE TRANSACTION` / `ROLLBACK TRANSACTION` sem `RELEASE`; o Ragnos já usa essa sintaxe na auditoria.
- **Migração de dados:** o Ragnos não inclui uma ferramenta para migrar dados de MySQL/PostgreSQL para SQL Server; use ferramentas próprias como o SSMA ou exportação/importação CSV.
