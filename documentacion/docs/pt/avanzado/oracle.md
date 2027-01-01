# Ragnos com Oracle

O Ragnos funciona com **Oracle Database 19c ou superior** usando o mesmo código que com MySQL/MariaDB, PostgreSQL ou SQLite. Não existe uma "versão Oracle" do Ragnos: você instala a extensão `oci8`, muda a conexão no `.env`, cria as tabelas com `php spark ragnos:oracle` e pronto.

Este guia explica como instalá-lo, como configurá-lo, como trabalhar sobre **esquemas do Oracle que já existem** (por exemplo, o de um sistema universitário como o Banner) e o que você deve levar em conta **quando escreve o seu próprio SQL**.

```
              Sua aplicação (app/)
                      │
        ┌─────────────┴──────────────┐
        │  SQL que o Ragnos gera     │  ← já funciona nos seis bancos,
        │  (grades, buscas,          │     você não precisa fazer nada
        │   relatórios, CRUD, API)   │
        ├────────────────────────────┤
        │  SQL que você escreve      │  ← aqui se aplicam as regras
        │  ('query', setQuery(),     │     das seções 7 a 10
        │   executeQuery, models)    │
        └─────────────┬──────────────┘
                      │
            driver Ragnos\Database\OCI8
            (extensão oci8 + Instant Client)
                      │
              Oracle Database 19c+
```

!!! info "Quando escolher o Oracle?"

    Escolha o Oracle se a sua organização já o tem, se os seus dados estão ali ou se você vai construir telas novas sobre um sistema que roda em Oracle. Para um projeto novo sem essa condição, MySQL/MariaDB, PostgreSQL ou SQLite são mais fáceis de instalar. Os seis bancos têm o mesmo suporte: cada alteração no Ragnos é testada em todos.

## Em resumo

Se você já conhece o Oracle, estes são os passos. Cada um é explicado em detalhe mais abaixo.

```
 1. Oracle 19c+ (ou Oracle Database Free)  (seção 2)
 2. Instant Client + extensão oci8         (seção 2)
 3. Usuário da aplicação                   (seção 3)
 4. .env com DBDriver =                    (seção 4)
    Ragnos\Database\OCI8
 5. php spark ragnos:oracle --demo         (seção 5)
 6. php spark serve → admin / admin        (seção 6)
```

## 1. Versões suportadas

| Componente | Versão | Notas |
| :-- | :-- | :-- |
| Oracle Database | **19c, 21c, 23ai** (e Oracle Database Free) | A 19c é a versão de suporte longo mais usada, por isso o Ragnos não usa nada exclusivo da 23ai. O CI do Ragnos testa cada alteração com o Oracle Database Free 23. |
| PHP | 8.2 ou superior | Igual aos demais bancos. |
| Extensão do PHP | `oci8` 3.4 ou superior | `pdo_oci` **não** serve no lugar dela. |
| Oracle Instant Client | 19 ou superior | É a biblioteca que a `oci8` usa para falar com o Oracle. Um Instant Client 23 também se conecta a um banco 19c. |
| Driver do Ragnos | `Ragnos\Database\OCI8` | Vem com o Ragnos. Estende o driver `OCI8` do CodeIgniter com tudo de que o Ragnos precisa (seção 7). |

Para saber o que você tem:

```bash
php -m | grep oci8                 # deve imprimir "oci8" (no Windows: php -m | findstr oci8)
php --ri oci8                      # versão da oci8 e do Instant Client
```

E no banco, com qualquer cliente:

```sql
SELECT banner_full FROM v$version;
```

## 2. Instalar o Oracle, o Instant Client e a extensão oci8

A `oci8` não fala com o Oracle por si só: ela precisa das bibliotecas do **Oracle Instant Client**. Por isso a instalação tem duas partes, o Instant Client e a extensão.

```
   PHP ── extensão oci8 ── Oracle Instant Client ── rede (porta 1521) ── Oracle Database
          (php.ini)         (bibliotecas da Oracle)
```

### Um banco Oracle para desenvolver: Oracle Database Free no Docker

Se você não tem um servidor Oracle à mão, o Oracle Database Free é gratuito e roda no Docker. A imagem da comunidade `gvenzl/oracle-free` inicia em segundos e cria o usuário da aplicação por você:

```bash
docker run -d --name oracle -p 1521:1521 \
  -e ORACLE_PASSWORD=senha-do-system \
  -e APP_USER=ragnos -e APP_USER_PASSWORD=troque-esta-senha \
  gvenzl/oracle-free:23-slim-faststart
```

Espere que `docker logs oracle` diga *DATABASE IS READY TO USE!*. O banco de testes se chama `FREEPDB1` e o usuário `ragnos` já existe com as permissões necessárias (você pode pular a seção 3). É a mesma imagem que o CI do Ragnos usa.

### Linux (Ubuntu / Debian)

1. Baixe de [oracle.com/database/technologies/instant-client](https://www.oracle.com/database/technologies/instant-client/downloads.html) os pacotes ZIP **Basic** (ou *Basic Light*) e **SDK** da sua arquitetura, e descompacte-os em `/opt/oracle`:

    ```bash
    sudo mkdir -p /opt/oracle && cd /opt/oracle
    sudo unzip ~/Downloads/instantclient-basic-linux.x64-23.*.zip
    sudo unzip ~/Downloads/instantclient-sdk-linux.x64-23.*.zip
    echo /opt/oracle/instantclient_23_26 | sudo tee /etc/ld.so.conf.d/oracle-instantclient.conf
    sudo ldconfig
    ```

    Troque `instantclient_23_26` pelo nome da pasta que foi criada.

2. Instale a biblioteca `libaio`, de que o Instant Client precisa:

    ```bash
    sudo apt install libaio1        # Debian 12, Ubuntu 22.04
    ```

    !!! warning "Ubuntu 24.04"

        No Ubuntu 24.04 o pacote se chama `libaio1t64` e o arquivo mudou de nome, por isso o Instant Client não o encontra (*libaio.so.1: cannot open shared object file*). Crie o link:

        ```bash
        sudo apt install libaio1t64
        sudo ln -s /usr/lib/x86_64-linux-gnu/libaio.so.1t64 /usr/lib/x86_64-linux-gnu/libaio.so.1
        ```

3. Compile a extensão com o PECL. Quando ele perguntar pelo Instant Client, responda `instantclient,/opt/oracle/instantclient_23_26`:

    ```bash
    sudo apt install php-dev php-pear build-essential
    sudo pecl install oci8
    echo "extension=oci8.so" | sudo tee /etc/php/8.3/mods-available/oci8.ini
    sudo phpenmod oci8
    ```

    Troque `8.3` pela sua versão do PHP. Para não ter que responder à pergunta: `echo "instantclient,/opt/oracle/instantclient_23_26" | sudo pecl install oci8`.

4. Reinicie o servidor web ou o PHP-FPM e confira com `php -m | grep oci8`.

No Oracle Linux, RHEL ou Rocky, o Instant Client também se instala por RPM (`dnf install oracle-instantclient-release-el9` e depois `oracle-instantclient-basic` e `-devel`), e o repositório Remi traz `php-oci8` já compilado.

### Windows (Laragon, XAMPP ou PHP avulso)

1. Baixe o **Instant Client Basic** para Windows x64 e descompacte-o, por exemplo em `C:\oracle\instantclient_23_26`.
2. Acrescente essa pasta ao `PATH` do Windows (Configurações → Sistema → Sobre → Configurações avançadas do sistema → Variáveis de ambiente → `Path` → Novo). O Instant Client também precisa do *Microsoft Visual C++ Redistributable* mais recente, que quase sempre já está instalado.
3. Baixe a extensão em [pecl.php.net/package/oci8](https://pecl.php.net/package/oci8): entre no link **DLL** da versão mais recente e escolha o ZIP da **sua** versão do PHP, de 64 bits, e *Thread Safe* (TS) ou *Non Thread Safe* (NTS) conforme o seu PHP (`php -i | findstr "Thread"`). Laragon e XAMPP com Apache usam TS.
4. Copie `php_oci8_19.dll` do ZIP para a pasta `ext` do seu PHP. Esse arquivo serve para o Instant Client 19 e posteriores, inclusive o 23.
5. Abra o `php.ini` (o que `php --ini` indica), acrescente a linha `extension=oci8_19` e salve.
6. Reinicie o Apache (ou todo o Laragon) e confira com `php -m | findstr oci8`.

!!! tip "Se o PHP não carrega a extensão no Windows"

    *Unable to load dynamic library 'oci8_19'* quase sempre significa que o Windows não encontra o Instant Client: verifique se a pasta dele está no `PATH` **do sistema** e reinicie o computador (o Apache não lê o `PATH` novo até reiniciar). Se diz *The specified module could not be found*, verifique se a DLL é da mesma versão do seu PHP e do mesmo tipo (TS/NTS).

### macOS

A Oracle publica o Instant Client para macOS (Apple Silicon e Intel) como imagem DMG. Instale os pacotes Basic e SDK seguindo as instruções da página de download e compile com `pecl install oci8`, respondendo com o caminho da pasta do Instant Client. Para o banco, use o Oracle Database Free no Docker (acima).

### Docker (imagem do PHP)

Se a sua aplicação roda em um contêiner baseado na imagem oficial do PHP:

```dockerfile
FROM php:8.3-apache
RUN apt-get update && apt-get install -y unzip libaio1 && rm -rf /var/lib/apt/lists/*
# Download prévio dos ZIP Basic e SDK do Instant Client junto ao Dockerfile
COPY instantclient-*.zip /tmp/
RUN mkdir -p /opt/oracle && cd /opt/oracle \
 && unzip -q '/tmp/instantclient-*.zip' && rm /tmp/instantclient-*.zip \
 && echo /opt/oracle/instantclient_23_26 > /etc/ld.so.conf.d/oracle.conf && ldconfig \
 && docker-php-ext-configure oci8 --with-oci8=instantclient,/opt/oracle/instantclient_23_26 \
 && docker-php-ext-install oci8
```

Se a imagem base é Debian 13 ou Ubuntu 24.04, aplique o link de `libaio.so.1` do aviso do Linux.

## 3. Criar o usuário da aplicação

No Oracle, um **usuário** e seu **esquema** são a mesma coisa: as tabelas que o usuário `ragnos` cria vivem no esquema `RAGNOS`. Convém que o Ragnos tenha o seu próprio usuário, em vez de usar `SYSTEM`.

```
   SYSTEM (administrador, só para criar usuários)
        │
        │ cria
        ▼
   usuário RAGNOS  ════  esquema RAGNOS
   (usado pelo app)      (tabelas do Ragnos e do seu sistema)
```

Conecte-se como `SYSTEM` ao banco (no Oracle Free, o serviço `FREEPDB1`) com SQL\*Plus, SQLcl, SQL Developer ou DBeaver, e execute:

```sql
CREATE USER ragnos IDENTIFIED BY "troque-esta-senha"
  DEFAULT TABLESPACE users QUOTA UNLIMITED ON users;

GRANT CREATE SESSION, CREATE TABLE, CREATE SEQUENCE,
      CREATE VIEW, CREATE TRIGGER, CREATE PROCEDURE TO ragnos;
```

!!! note "Contêiner (CDB) e banco plugável (PDB)"

    Desde a 12c, uma instalação do Oracle é um *contêiner* com um ou mais bancos *plugáveis*. As aplicações se conectam ao banco plugável (`FREEPDB1` no Oracle Free, `ORCLPDB1` em muitas instalações), não ao contêiner (`FREE`, `ORCLCDB`). Se você cria o usuário no contêiner, o Oracle pede que o nome comece com `C##`: é o sinal de que você está no lugar errado.

## 4. Configurar o `.env`

O `.env.example` traz este bloco comentado (opção 4). No seu `.env`, ponha `#` no início das linhas do MySQL (opção 1), tire o `#` das do Oracle e digite a senha do passo 3, porque só pode haver uma conexão `default`:

```ini
database.default.DBDriver = Ragnos\Database\OCI8
database.default.hostname = localhost:1521/FREEPDB1
database.default.username = ragnos
database.default.password = troque-esta-senha
database.default.DBPrefix =
database.default.charset = AL32UTF8
```

| Chave | Valor para Oracle | O que muda em relação ao MySQL |
| :-- | :-- | :-- |
| `DBDriver` | **`Ragnos\Database\OCI8`** (com as barras invertidas) | No MySQL é `MySQLi`. Não use o `OCI8` puro do CodeIgniter: ele não conhece a regra de nomes do Ragnos (seção 7), e o `php spark ragnos:doctor` avisa se você o tem. |
| `hostname` | `servidor:porta/servico` | É uma string *Easy Connect*: servidor, porta (quase sempre `1521`) e **nome do serviço** do banco. Não há chave `database`: o serviço vai aqui. |
| `charset` | `AL32UTF8` | É o UTF-8 completo do Oracle (acentos, cedilhas e emojis). |
| `port`, `database`, `DBCollat` | não são usados | Tudo vai em `hostname`. |

!!! tip "Qual é o nome do serviço?"

    Pergunte ao seu administrador de banco de dados, ou procure-o no seu `tnsnames.ora` (o valor de `SERVICE_NAME`). Se a sua organização usa aliases de `tnsnames.ora`, você também pode pôr em `hostname` a descrição completa `(DESCRIPTION=(ADDRESS=(PROTOCOL=TCP)(HOST=...)(PORT=1521))(CONNECT_DATA=(SERVICE_NAME=...)))`.

## 5. Criar as tabelas do Ragnos e a demo

Você não precisa do SQL\*Plus: o Ragnos traz um comando que executa os scripts de `sampledatabase/oracle/` com a conexão do `.env`.

```bash
php spark ragnos:oracle --demo
```

| Opção | O que faz |
| :-- | :-- |
| (sem opções) | Cria só as tabelas do Ragnos (`ragnos_base.sql`): usuários, grupos, permissões, filtros salvos e auditoria, com o usuário `admin` / `admin`. |
| `--demo` | Além disso, cria a loja de exemplo Classicmodels (`demo_classicmodels.sql`) com seus dados. |
| `--force` | Se as tabelas já existem, **exclui-as** e as cria de novo sem perguntar. Sem esta opção, o comando pergunta antes de substituí-las. |

!!! danger "`--force` apaga dados"

    Use-o só em um banco de testes. Nunca o execute sobre o banco de produção.

Se você prefere SQL\*Plus ou SQLcl, os scripts também funcionam ali: `@sampledatabase/oracle/ragnos_base.sql`.

!!! note "Sessões e migrações"

    O Ragnos guarda as sessões em arquivos (`writable/session/`), e assim deve ficar com o Oracle: o gerenciador de sessões em banco de dados do CodeIgniter não existe para o Oracle. Por isso o script não cria a tabela `ci_sessions`. Em uma instalação nova não é preciso `php spark migrate`: o script já cria as tabelas completas. Executá-lo não faz mal.

## 6. Conferir se tudo funciona

```bash
php spark ragnos:doctor
php spark serve
```

O `ragnos:doctor` verifica a extensão `oci8`, o driver, a versão do Oracle e as tabelas, e diz o que falta se algo não está certo. Depois abra `http://localhost:8080`, entre com `admin` / `admin` e **troque essa senha**. Se você carregou a demo, percorra o dashboard, os cadastros da loja e os relatórios: eles devem aparecer como no MySQL.

Os geradores também funcionam com o Oracle: `php spark ragnos:make` lê a tabela, sua chave primária e suas chaves estrangeiras, e converte os tipos do Oracle em campos do Ragnos (tabela da seção 8).

## 7. A regra dos nomes

Esta é **a diferença mais importante** em relação aos demais bancos.

O Oracle guarda em **MAIÚSCULAS** todo nome criado sem aspas duplas: `CREATE TABLE spriden (spriden_id ...)` cria a tabela `SPRIDEN` com a coluna `SPRIDEN_ID`. Um nome criado entre aspas duplas é guardado como está: `"customerName"`.

O driver do Ragnos aplica uma regra simples para que o seu código se escreva como no MySQL:

```
  No Ragnos você escreve    O Oracle usa             Por quê
  ──────────────────        ──────────────────       ──────────────────────────────
  spriden            ──►    SPRIDEN                  tudo em minúsculas = nome
  spriden_pidm       ──►    SPRIDEN_PIDM             criado sem aspas
  customerNumber     ──►    "customerNumber"         maiúsculas e minúsculas misturadas
                                                     = nome criado com aspas

  O Oracle devolve          O Ragnos lhe entrega
  ──────────────────        ──────────────────
  SPRIDEN_ID, TOTAL  ──►    spriden_id, total        tudo em maiúsculas → minúsculas
  customerNumber     ──►    customerNumber           o resto, como está
```

Com essa regra:

- As tabelas do Ragnos (`gen_usuarios`, `gen_audit_logs`...) e o seu código não mudam.
- Um esquema típico do Oracle, criado sem aspas, é escrito **em minúsculas** no seu controlador: `setTableName('spriden')`, `addField('spriden_last_name', ...)`.
- Os aliases sem aspas (`COUNT(*) AS total`) chegam como `total`, igual ao MySQL.
- A demo Classicmodels, com nomes camelCase, foi criada com aspas (como no PostgreSQL) e funciona sem alterações.

### Campos declarados em MAIÚSCULAS

Se você prefere escrever os nomes como os vê no Oracle, também funciona: um campo declarado como `addField('SPRIDEN_LAST_NAME', ...)` ou `setIdField('SPRIDEN_PIDM')` chega em MAIÚSCULAS nas linhas, porque o driver anota esses nomes ao declará-los. O que não convém é **misturar** os dois estilos em um mesmo dataset. O gerador escreve em minúsculas.

No SQL escrito à mão, uma coluna sem aspas chega em minúsculas; se você quer que ela chegue em maiúsculas, escreva-a entre crases (`` `SPRIDEN_ID` ``) e passe-a por `portableSql()`.

### O que cabe a você cuidar

Todo o SQL que **o Ragnos gera** já segue a regra. No SQL que você escreve à mão:

| Você escreve | Funciona no Oracle | Nota |
| :-- | :-: | :-- |
| `SELECT spriden_id FROM spriden` | ✔ | Sem aspas, o Oracle passa para maiúsculas. É a forma natural em um esquema do Oracle. |
| ``SELECT `customerName` FROM customers`` | ✔ | As crases são traduzidas para `"customerName"` (em `'query'`, `setQuery()`, `executeQuery()`, `queryToAssocArray()`, `getCachedData()` e `portableSql()`). |
| `SELECT customerName FROM customers` | ✘ | Sem aspas, o Oracle procura `CUSTOMERNAME`: *ORA-00904: invalid identifier*. |
| `SELECT "spriden_id" FROM spriden` | ✘ | Entre aspas duplas e em minúsculas, o Oracle procura exatamente `spriden_id`, que não existe. |

## 8. Diferenças em relação ao MySQL que você deve conhecer

O Ragnos cuida dessas diferenças no SQL que gera. **No seu próprio SQL**, quem precisa levá-las em conta é você.

| Tema | MySQL / MariaDB | Oracle | O que fazer |
| :-- | :-- | :-- | :-- |
| **Texto vazio** | `''` é um texto vazio, diferente de `NULL` | **`''` é `NULL`**. `WHERE col = ''` nunca é verdadeiro | Use `IS NULL`. Em uma coluna `NOT NULL`, um texto vazio é um erro: se o campo pode ficar vazio, a coluna deve aceitar `NULL`. |
| **Maiúsculas ao comparar** | `WHERE name = 'ana'` encontra "Ana" | `=` e `LIKE` distinguem maiúsculas | Compare com `LOWER(col) = LOWER(...)`. A busca da grade e o filtro "contém" do relatório já fazem isso. |
| **Booleanos** | `TINYINT(1)` | A 19c não tem `BOOLEAN` em colunas: `NUMBER(1)` com 1/0 | Um campo `switch` funciona com `NUMBER(1)`. O gerador o propõe sozinho. |
| **Datas** | `DATE` (sem hora) e `DATETIME` | `DATE` guarda **data e hora**; `TIMESTAMP` acrescenta frações | O Ragnos define o formato `AAAA-MM-DD HH24:MI:SS` em cada conexão e um campo `date` mostra só a data. No seu SQL use literais `DATE '2024-03-15'` ou `TO_DATE(...)`. |
| **Textos longos** | `TEXT` | `VARCHAR2` até 4000 bytes; mais longo, `CLOB` | O Ragnos lê e grava `CLOB` como texto normal, também com mais de 4000 bytes. Não compare um `CLOB` com `=` nem o use em `GROUP BY` ou `ORDER BY`. |
| **Autonumérico** | `AUTO_INCREMENT` | `GENERATED AS IDENTITY` (12c+) ou uma sequência | Veja a seção 11. |
| **Paginação** | `LIMIT 10, 20` | `OFFSET 10 ROWS FETCH NEXT 20 ROWS ONLY` | Em `portableSql()` e no SQL do Ragnos, `LIMIT n`, `LIMIT n OFFSET m` e `LIMIT m, n` são traduzidos sozinhos. |
| **Concatenar** | `CONCAT(a, b, c)` | `CONCAT` só aceita duas partes; usa-se `a \|\| b \|\| c` | `CONCAT` de três ou mais partes e `CONCAT_WS` são traduzidos sozinhos em `portableSql()`. |
| **Aliases de tabelas** | `FROM orders AS o` | `AS` não é permitido em aliases de tabelas | Escreva `FROM orders o`. `portableSql()` tira esse `AS`. |
| **`SELECT` sem tabela** | `SELECT 1` | Precisa de `FROM DUAL` (antes da 23ai) | `portableSql()` acrescenta `FROM DUAL` quando falta. |
| **Palavras reservadas** | Poucas | `DATE`, `LEVEL`, `COMMENT`, `SIZE`, `USER`, `NUMBER`, `UID`... não podem ser nomes de coluna sem aspas | Em um esquema novo, dê-lhes outro nome (`data_inclusao`, `nivel`). |
| **DDL e transações** | `CREATE`/`ALTER` fazem commit implícito | Igual | Não misture DDL dentro de uma transação com dados. |
| **Ordem dos `NULL`** | Primeiro na ordem crescente | No final na ordem crescente | Nas grades o Ragnos iguala ao MySQL. No seu SQL use `NULLS FIRST` / `NULLS LAST` se isso importa. |
| **Nomes longos** | 64 caracteres | 128 bytes (desde a 12.2) | Sem mudanças na prática. |

### Como o gerador converte os tipos do Oracle

| Tipo do Oracle | Campo do Ragnos | Regra que acrescenta |
| :-- | :-- | :-- |
| `NUMBER(1)` | `switch` | |
| `NUMBER(p)`, `NUMBER(p,0)`, `INTEGER` | `number` | `integer` |
| `NUMBER(p,s)`, `NUMBER` puro, `BINARY_DOUBLE` | `money` | `decimal` |
| `VARCHAR2(n)`, `NVARCHAR2(n)`, `CHAR(n)` | `text` | `max_length[n]` |
| `CLOB`, `NCLOB` | `textarea` | |
| `DATE` | `date` | |
| `TIMESTAMP` | `datetime` | |

Revise o que ele gera: um `NUMBER` puro pode ser na realidade um identificador inteiro (no Banner, por exemplo, muitos são) e um `DATE` pode guardar uma hora que lhe interesse mostrar (troque-o para `datetime`).

### O que o Ragnos iguala nos seis bancos

Nas telas que o Ragnos gera (grade, formulário, API, importação e relatórios) o resultado é o mesmo no MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird e SQL Server:

| Tema | Comportamento nos seis bancos |
| :-- | :-- |
| **Busca** | A grade, o filtro "contém" do relatório e `sFilter` com `like` não distinguem maiúsculas **nem acentos**: "angela" encontra "Ângela". |
| **Ordem** | Os vazios (`NULL`) vão primeiro ao ordenar do menor para o maior e no final do maior para o menor, como no MySQL. Se duas linhas empatam, a chave primária desempata. |
| **Números** | Chegam como texto com os decimais da sua coluna (`21000.00`), e `0.5` chega como `0.5` (o Oracle o entrega como `.5`). |
| **Datas** | Um campo `date` mostra e grava `AAAA-MM-DD`; um `datetime`, `AAAA-MM-DD HH:MM:SS`. |
| **Filtros "vazio" e "não vazio"** | Funcionam mesmo que no Oracle `''` seja `NULL`. |
| **Erros do banco** | O usuário vê uma mensagem clara ("Já existe um registro com esse valor; ele deve ser único.", "Não é possível excluir: existem outros registros que dependem deste.", "Um valor é mais longo do que o campo permite."...) em vez do `ORA-NNNNN`. O detalhe técnico fica em `writable/logs/`. |
| **Transações** | Se um hook ou a auditoria falha, a gravação é desfeita ou conservada do mesmo jeito nos seis bancos. |

## 9. Funções que mudam entre bancos

`portableSql()` traduz nomes, `LIMIT`, `CONCAT` e aliases, mas **não traduz funções** próprias do MySQL. Use a forma comum quando existir, ou um ramo por banco.

| MySQL | Oracle | Há forma comum? |
| :-- | :-- | :-- |
| `IFNULL(a, b)` | `NVL(a, b)` | Sim: `COALESCE(a, b)` |
| `NOW()`, `CURDATE()` | `SYSDATE`, `TRUNC(SYSDATE)` | Sim: `CURRENT_TIMESTAMP`, `CURRENT_DATE` (no Oracle, `CURRENT_DATE` inclui a hora) |
| `YEAR(f)` / `MONTH(f)` | `EXTRACT(YEAR FROM f)` | Sim: `PortableSql::year()` e `PortableSql::month()` |
| `DATE_FORMAT(f, '%Y-%m')` | `TO_CHAR(f, 'YYYY-MM')` | Sim: `PortableSql::yearMonth()` |
| `DATE_SUB(f, INTERVAL 6 MONTH)` | `ADD_MONTHS(f, -6)` | Não: ramo por banco |
| `GROUP_CONCAT(x SEPARATOR ', ')` | `LISTAGG(x, ', ') WITHIN GROUP (ORDER BY x)` | Não: ramo por banco |
| `IF(c, a, b)` | `CASE WHEN c THEN a ELSE b END` | Sim: `CASE` |
| `SUBSTRING(s, 1, 3)` | `SUBSTR(s, 1, 3)` | Sim: `SUBSTR` também existe no MySQL |
| `LENGTH(s)` (bytes) | `LENGTH(s)` (caracteres) | Cuidado: no MySQL use `CHAR_LENGTH` se você quer caracteres |

Para um ramo por banco, pergunte à conexão com `getPlatform()`, que com o driver do Ragnos devolve `'OCI8'`:

```php
$desde = match ($this->db->getPlatform()) {
    'OCI8'    => 'ADD_MONTHS(CURRENT_DATE, -6)',
    'Postgre' => "CURRENT_DATE - INTERVAL '6 months'",
    'SQLite3' => "date('now', '-6 months')",
    default   => 'DATE_SUB(CURDATE(), INTERVAL 6 MONTH)',
};
```

O model `app/Models/Dashboard.php` da demo é um exemplo completo com os seis bancos.

## 10. SQL próprio com `portableSql()`

`portableSql()` é a forma de escrever uma consulta uma única vez para os seis bancos. Isto é o que o Oracle recebe:

```
 Você escreve:
     SELECT o.`orderNumber`, CONCAT(c.`contactFirstName`, ' ', c.`contactLastName`) AS cliente
     FROM orders AS o JOIN customers AS c ON c.`customerNumber` = o.`customerNumber`
     ORDER BY o.`orderDate` DESC LIMIT 10

 O Oracle recebe:
     SELECT o."orderNumber", (c."contactFirstName" || ' ' || c."contactLastName") AS cliente
     FROM orders o JOIN customers c ON c."customerNumber" = o."customerNumber"
     ORDER BY o."orderDate" DESC FETCH NEXT 10 ROWS ONLY
```

A tradução não toca no que está entre aspas simples. Veja [Helpers](helpers.md#portablesql).

## 11. Esquemas existentes: Banner e outros sistemas

O caso mais comum com o Oracle é construir telas novas sobre as tabelas de um sistema que já existe. O Ragnos permite isso sem tocar nesse esquema.

### Nomes

Escreva os nomes em minúsculas, mesmo que no Oracle estejam em maiúsculas:

```php
class Pessoas extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle('Pessoas');
        $this->setTableName('saturn.spriden');   // tabela de outro esquema: dono.tabela
        $this->setIdField('spriden_pidm');
        $this->addField('spriden_id', ['label' => 'ID', 'rules' => 'required|max_length[9]']);
        $this->addField('spriden_last_name', ['label' => 'Sobrenome', 'rules' => 'required']);
        $this->addField('spriden_first_name', ['label' => 'Nome']);
        $this->setTableFields(['spriden_id', 'spriden_last_name', 'spriden_first_name']);
    }
}
```

`php spark ragnos:make Banner/Pessoas --table=saturn.spriden` gera um controlador como este.

### Tabelas de outro esquema

Em sistemas como o Banner, as tabelas são de um esquema dono (`SATURN`, `GENERAL`...) e a aplicação entra com outro usuário. Escreva o dono antes da tabela (`saturn.spriden`): o Ragnos lê as colunas, a chave primária e as chaves estrangeiras desse esquema, e o autonumérico funciona do mesmo jeito. O usuário da aplicação precisa de permissões sobre essas tabelas:

```sql
GRANT SELECT, INSERT, UPDATE, DELETE ON saturn.spriden TO ragnos;
GRANT SELECT ON saturn.spriden_seq TO ragnos;   -- se a tabela usa uma sequência
```

!!! warning "Sinônimos"

    Se o seu usuário vê a tabela por um sinônimo (`spriden` sem dono), as consultas funcionam, mas o Ragnos não encontra as colunas no dicionário (o gerador não as lê e o autonumérico não é detectado). Escreva sempre `dono.tabela`.

### Autonuméricos: IDENTITY, sequências e triggers

| Como o ID é gerado | O Ragnos detecta sozinho? | O que fazer |
| :-- | :-- | :-- |
| `GENERATED ... AS IDENTITY` (12c+) | Sim | Nada. É o que os scripts do Ragnos usam. |
| `DEFAULT minha_sequencia.NEXTVAL` (12c+) | Sim | Nada: o Ragnos lê o `DEFAULT` e pede `CURRVAL` depois da inclusão. |
| Um trigger `BEFORE INSERT` que lê a sequência | Não | Atribua o ID você mesmo em `_beforeInsert()` (abaixo), ou troque o trigger por um `DEFAULT`. |
| A aplicação atribui o ID | Não se aplica | `setAutoIncrement(false)` e atribua o valor em `_beforeInsert()`. |

Com um trigger, a inclusão funciona, mas o Ragnos não tem como saber qual número o Oracle atribuiu e não consegue abrir o registro recém-criado. A solução é pedir o número à sequência antes de salvar:

```php
// no construtor
$this->setAutoIncrement(false);

// na mesma classe
public function _beforeInsert(&$data)
{
    $data['spriden_pidm'] = db_connect()
        ->query('SELECT saturn.spriden_seq.NEXTVAL AS id FROM DUAL')
        ->getRow()->id;
}
```

Se o trigger só atribui o ID quando ele vem vazio (`IF :NEW.id IS NULL THEN ...`, o mais habitual), respeita o valor que você lhe passa.

### O que convém revisar em um esquema legado

- **Colunas `NOT NULL` que aceitam "vazio".** No Oracle não existem: se um campo pode ficar vazio no formulário, a coluna deve aceitar `NULL`.
- **Regras de negócio em triggers e pacotes PL/SQL.** São executadas do mesmo jeito quando o Ragnos salva. Se um trigger recusa um dado com `RAISE_APPLICATION_ERROR`, o usuário vê a mensagem do erro.
- **Campos `DATE` com hora.** Decida se o campo é `date` ou `datetime`.
- **Permissões.** Dê ao usuário do Ragnos só as permissões de que suas telas precisam. Uma tela de consulta só precisa de `SELECT`.

## 12. Desempenho

**O dicionário de dados.** O Ragnos lê as colunas e chaves de cada tabela nas views `USER_*` (ou `ALL_*` para outro esquema) com variáveis vinculadas, para que o Oracle reutilize o plano de execução, e guarda o resultado durante a requisição. Se uma tela demora a abrir **só na primeira vez**, é a análise dessas consultas; as seguintes são rápidas.

**A busca.** Para não distinguir maiúsculas nem acentos, o Ragnos busca assim (aqui, `pérez`):

```sql
LOWER((SPRIDEN_LAST_NAME)) LIKE '%perez%'
OR (LOWER((SPRIDEN_LAST_NAME)) LIKE '%p_r_z%'
    AND TRANSLATE(LOWER((SPRIDEN_LAST_NAME)), 'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ',
                  'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao') LIKE '%perez%')
```

Primeiro o texto é comparado como está, que é o mais rápido. Tirar os acentos é o mais caro, e só é feito com os valores parecidos: o `_` ocupa o lugar de cada letra que poderia ter acento.

Um índice normal não ajuda um `LIKE '%texto%'` (em nenhum banco). Em tabelas pequenas e médias não se nota. Em tabelas de milhões de linhas, como as de um sistema universitário, você tem três opções:

1. Limitar o que se busca: `setTableFields()` só com as colunas úteis, ou um `_filters()` que restrinja as linhas (por exemplo, o período atual).
2. Um índice de texto do **Oracle Text** (`CREATE INDEX ... INDEXTYPE IS CTXSYS.CONTEXT`) com uma busca própria no seu model.
3. Telas de consulta (`RQueryController`) com condições por coluna em vez de busca livre.

**Conexões.** Cada requisição do PHP abre uma conexão. Em produção com muito tráfego, ative o *Database Resident Connection Pooling* (DRCP) no servidor e acrescente `:POOLED` no final do `hostname` (`servidor:1521/servico:POOLED`).

## 13. Ferramentas para administrar o banco

!!! success "Recomendado: PyroStudio, do mesmo autor do Ragnos"

    O [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), o cliente de desktop do autor do Ragnos, também se conecta ao **Oracle**, além de MariaDB, MySQL, PostgreSQL, SQLite, Firebird e SQL Server. Assim você usa a mesma ferramenta com os seis bancos do Ragnos: consultas, estrutura das tabelas e a geração de datasets com um clique direito sobre uma tabela. Em produção, se a porta 1521 não está aberta, ele se conecta por um **túnel HTTP**: você envia `tunnel/pyro_tunnel_oci.php` junto com a sua aplicação e administra o banco por HTTPS. Esse túnel usa a extensão `oci8`, a mesma que o Ragnos usa, e tem as mesmas proteções que o do MySQL (token de pelo menos 16 caracteres, só `localhost` e a porta 1521 por padrão; se o Oracle está em outro servidor, acrescente-o a `PYRO_TUNNEL_ALLOWED_DB_HOSTS`). Baixe-o em [Releases](https://github.com/cgarciagl/PyroStudio/releases) e consulte o [guia do PyroStudio](../herramientas/pyrostudio.md).

Outras opções:

- **SQL Developer** e **SQLcl**: gratuitos, da Oracle. O SQLcl é o console moderno (substitui o SQL\*Plus) e executa os scripts de `sampledatabase/oracle/`.
- **DBeaver**: gratuito, multiplataforma, serve para os seis bancos do Ragnos.
- **SQL\*Plus**: o console clássico; vem com o *Instant Client SQL\*Plus*.


## 14. Solução de problemas

| Mensagem | Causa | Solução |
| :-- | :-- | :-- |
| *Call to undefined function oci_connect()* | A extensão `oci8` não está ativa | Ative-a (seção 2) e reinicie o servidor web. |
| *libclntsh.so: cannot open shared object file* | O PHP não encontra o Instant Client | `ldconfig` com a pasta do Instant Client (Linux) ou acrescente-a ao `PATH` (Windows) e reinicie. |
| *libaio.so.1: cannot open shared object file* | Falta a `libaio` | `apt install libaio1`; no Ubuntu 24.04, o link da seção 2. |
| *ORA-12541: TNS:no listener* / *ORA-12514: listener does not currently know of service* | Servidor ou porta errados, ou nome de serviço incorreto | Confira `hostname`: `servidor:1521/servico` (seção 4). |
| *ORA-01017: invalid username/password* | Usuário ou senha incorretos | Confira o `.env`. No Oracle as senhas distinguem maiúsculas. |
| *ORA-28000: the account is locked* | A conta foi bloqueada após várias tentativas com erro | `ALTER USER ragnos ACCOUNT UNLOCK;` como `SYSTEM`. |
| *ORA-00942: table or view does not exist* | Você não criou as tabelas, a tabela é de outro esquema ou faltam permissões | `php spark ragnos:oracle` (seção 5), escreva `dono.tabela` e confira os `GRANT` (seção 11). |
| *ORA-00904: invalid identifier* | Um nome camelCase sem crases, ou em minúsculas entre aspas duplas | Seção 7. |
| *ORA-01400: cannot insert NULL* ao salvar um texto vazio | `''` é `NULL` no Oracle | Faça a coluna `NULL` ou o campo `required` (seção 8). |
| *ORA-01704: string literal too long* no seu SQL | Um texto de mais de 4000 bytes escrito no SQL | Passe-o como parâmetro (`?`). As inclusões do Ragnos já fazem isso. |
| *ORA-00933: SQL command not properly ended* | `LIMIT`, `AS` em um alias de tabela ou um `;` final no seu SQL | Passe a consulta por `portableSql()` (seção 10). |
| *ORA-00923: FROM keyword not found* | `SELECT` sem tabela | Acrescente `FROM DUAL` ou use `portableSql()`. |
| *ORA-00932: inconsistent datatypes: expected - got CLOB* | Você compara, agrupa ou ordena por um `CLOB` | Use `DBMS_LOB.SUBSTR(col, 4000, 1)` ou um `VARCHAR2`. |
| O `ragnos:doctor` diz que o driver é `OCI8` | Você usa o driver puro do CodeIgniter | `DBDriver = Ragnos\Database\OCI8` (seção 4). |
| Um registro novo não abre depois de ser salvo | Quem põe o ID é um trigger | `_beforeInsert()` com a sequência (seção 11). |

Se o erro não está na tabela, veja `writable/logs/`: o CodeIgniter guarda ali a consulta completa que falhou e o código `ORA-` do Oracle.

## 15. Executar os testes com o Oracle

A suíte do Ragnos roda por padrão com SQLite em memória. Para executá-la com o Oracle (por exemplo, a imagem do Docker da seção 2):

```bash
RAGNOS_TEST_DB=oracle \
RAGNOS_ORACLE_HOST=127.0.0.1 RAGNOS_ORACLE_PORT=1521 RAGNOS_ORACLE_SERVICE=FREEPDB1 \
RAGNOS_ORACLE_USER=ragnos_testes RAGNOS_ORACLE_PASSWORD=senha \
vendor/bin/phpunit --no-coverage
```

Use um usuário **só para testes**: cada teste exclui suas tabelas e sequências. Com `RAGNOS_ORACLE_SYSTEM_PASSWORD` também é testada uma tabela de outro esquema, como no Banner. Mais detalhes em `tests/README.md`.

No CI do Ragnos, cada alteração executa a suíte completa no Oracle Database Free 23 e percorre a demo no navegador sobre o Oracle (dashboard, cadastros, buscas, formulários, relatórios e API).

## 16. O que o Ragnos não faz por você

Para que não haja surpresas:

- **Não traduz funções** do MySQL para o Oracle (seção 9).
- **Não traduz nomes camelCase sem crases** no seu SQL (seção 7).
- **Não migra dados** entre bancos. Para passar dados ao Oracle use o SQL Developer (*Migration Workbench*), o Data Pump ou as suas próprias ferramentas de carga.
- **Não resolve sinônimos** ao ler o dicionário (seção 11).
- **Não guarda sessões no Oracle** (seção 5).
- **Não substitui o PL/SQL.** Os seus pacotes, triggers e procedimentos continuam funcionando; você pode chamá-los a partir de um hook com `db_connect()->query('BEGIN meu_pacote.meu_proc(?); END;', [$valor])`.

Todo o resto (grades, buscas, formulários, validações, relatórios, importação, ações em massa, permissões, 2FA, dashboards, auditoria, API, servidor MCP, mestre-detalhe e geradores) funciona igual nos seis bancos.
