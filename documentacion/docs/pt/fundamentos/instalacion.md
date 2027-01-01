# Instalação do Ragnos

Este guia leva você do zero até ver a demo do Ragnos funcionando no seu navegador. Foi escrito para ser seguido passo a passo, mesmo que seja a sua primeira vez com PHP ou com CodeIgniter.

Antes de começar, você precisa tomar **duas decisões**: como obter o código e qual banco de dados usar. Qualquer combinação funciona; esta seção ajuda a escolher.

## Escolha seu caminho

```
            Você já tem MariaDB/MySQL ou PostgreSQL instalado,
             ou vai usá-lo em produção?
                              │
            ┌─ não / não sei ─┴────── sim ─────┐
            ▼                                  ▼
   SQLite (sem servidor)          MariaDB/MySQL ou PostgreSQL
            │                                  │
   Você trabalha com Composer?      Você trabalha com Composer?
            │                                  │
      ┌ não ┴─ sim ──┐                   ┌ não ┴─ sim ──┐
      ▼              ▼                   ▼              ▼
 ZIP + SQLite   Composer +          ZIP + banco    Composer +
 (o banco já    SQLite              (você cria o   banco
  vem pronto)   (1 comando           banco e       (você cria o
                 o cria)             importa)       banco e
                                                    importa)
```

| | **SQLite** | **MySQL / MariaDB** | **PostgreSQL 15+** |
| :-- | :-- | :-- | :-- |
| É preciso instalar um servidor de banco de dados? | Não: é um arquivo em `writable/` | Sim (Laragon e XAMPP já o trazem) | Sim |
| Extensão do PHP necessária | `sqlite3` | `mysqli` | `pgsql` |
| **ZIP standalone** | O banco com a demo **já vem** no ZIP | Você cria o banco e importa 2 scripts | Você cria usuário e banco e importa 2 scripts |
| **Composer** | `php spark ragnos:sqlite --demo` | Você cria o banco e importa 2 scripts | Você cria usuário e banco e importa 2 scripts |
| Ideal para | Aprender, demos, sistemas pequenos | A maioria dos projetos; os exemplos do livro | Organizações que já usam PostgreSQL |

!!! note "Oracle, Firebird ou SQL Server?"

    O Ragnos também funciona com **Oracle Database 19c ou superior** (`oci8` + Instant Client, `php spark ragnos:oracle --demo`), **Firebird 4.0 ou superior** (`pdo_firebird`, banco em `UTF8`, `php spark ragnos:firebird --demo`) e **Microsoft SQL Server 2017 ou superior** (`sqlsrv` + ODBC Driver 17/18, `php spark ragnos:sqlserver --demo`). Como exigem passos próprios, cada um tem seu guia: [Ragnos com Oracle](../avanzado/oracle.md), [Ragnos com Firebird](../avanzado/firebird.md) e [Ragnos com SQL Server](../avanzado/sqlserver.md). Nesta página eles aparecem nos pontos 1 e 3.

!!! tip "É a sua primeira vez? ZIP + SQLite"

    É o caminho mais curto: você descompacta, copia um arquivo de configuração, muda quatro linhas e entra. Não instala banco de dados nem executa scripts. Depois pode passar para MySQL/MariaDB ou PostgreSQL sem mudar o seu código.

O guia tem cinco passos. Nos passos 3 e 4 você lê só a parte do **seu** banco:

```
 1. Revisar os requisitos   → PHP 8.2+ e a extensão do seu banco
 2. Obter o código          → Opção A (Composer) ou Opção B (ZIP)
 3. Configurar o .env       → URL + bloco do seu banco
 4. Preparar o banco        → 4A MySQL · 4B PostgreSQL · 4C SQLite
 5. Abrir e entrar          → admin / admin
```

## 1. Requisitos

O Ragnos se baseia no **CodeIgniter 4**, por isso compartilha seus requisitos mínimos:

- **PHP 8.2 ou superior** (exigido pelo CodeIgniter 4.7).
- **As extensões do PHP de sempre:** `intl` e `mbstring` (`json` sempre vem incluída no PHP 8).
- **A extensão do seu banco** (só uma): `mysqli` para MySQL/MariaDB, `pgsql` para PostgreSQL, `sqlite3` para SQLite, `oci8` (com Oracle Instant Client) para Oracle, `pdo_firebird` (`php-interbase` / `fbclient.dll`) para Firebird ou `sqlsrv` (com Microsoft ODBC Driver 17/18) para SQL Server.
- **Composer 2.x**, só se você escolher a Opção A.
- **Seu banco de dados:** MariaDB 10.2.1+ ou MySQL 8.0+ (`RQueryController` usa `WITH`, que chegou nessas versões), PostgreSQL 15+, SQLite 3.35+ (vem dentro do PHP), Oracle 19c+, Firebird 4.0+ ou SQL Server 2017+.
- **Extensões opcionais:** `curl` (se você consome serviços externos com `CURLRequest`), `fileinfo` (recomendada se usa campos de arquivo) e `gd` (se usa a classe `Image`).

Confira o que você tem com:

```bash
php -v
php -m
```

`php -m` lista as extensões ativas: procure `intl`, `mbstring` e a do seu banco. No Windows, se faltar alguma, abra o `php.ini`, tire o `;` do início da linha dela (por exemplo `;extension=intl`) e reinicie o Apache ou o Laragon. No Ubuntu/Debian elas são instaladas com `sudo apt install php-intl php-mbstring php-mysql` (ou `php-pgsql`, `php-sqlite3`).

!!! tip "Você usa Laragon no Windows?"

    O Laragon traz PHP e MySQL/MariaDB, e normalmente as extensões `intl`, `mbstring`, `mysqli` e `sqlite3` já vêm ativas (confira com `php -m`). Abra o terminal dele com o botão *Terminal*: ali `php`, `composer` e `mysql` já funcionam.

## 2. Obter o código

### Opção A: Composer

Se você já usa Composer, abra um terminal na pasta do seu servidor web (no Laragon `C:\laragon\www`, no XAMPP `C:\xampp\htdocs`, no Linux `/var/www/html`) e execute:

```bash
composer create-project --no-dev cgarciagl/ragnos meu-projeto
cd meu-projeto
```

O Composer baixa a última versão estável do Ragnos, instala em `vendor/` só o necessário para executá-la (uns 8 MB, quase tudo CodeIgniter), **cria o `.env`** a partir de `.env.example` e gera uma chave de criptografia (`encryption.key`). Se você vai escrever testes com PHPUnit, omita `--no-dev`.

### Opção B: Pacote ZIP standalone

Sem Composer, sem Git e sem terminal. Ideal para começar em minutos e para hospedagem compartilhada (cPanel, Plesk):

1. Baixe o [ragnos.zip](https://github.com/cgarciagl/Ragnos/releases/download/latest/ragnos.zip).
2. Crie uma pasta para o seu projeto dentro da pasta do seu servidor web, por exemplo `C:\laragon\www\meu-projeto` ou `/var/www/html/meu-projeto`.
3. Descompacte o ZIP **dentro** dessa pasta. Ao terminar, você deve ver `app/`, `public/`, `vendor/`, `writable/` e o arquivo `.env.example` diretamente em `meu-projeto/`, não em uma subpasta.

!!! success "Tudo incluído"

    O ZIP já traz o núcleo do Ragnos, o CodeIgniter 4 e todas as dependências em `vendor/`, os scripts SQL dos seis bancos em `sampledatabase/` e um banco **SQLite com a demo pronta** em `writable/ragnos.db`. Você não precisa executar `composer install`.

!!! warning "Não use o botão “Code → Download ZIP” do GitHub"

    Esse botão baixa só o código-fonte, sem a pasta `vendor/`, e a aplicação falha com erros de “classe não encontrada”. Baixe sempre o `ragnos.zip` do link acima.

!!! note "Onde está o núcleo do Ragnos?"

    O código do framework vive em `src/` sob o namespace `Ragnos\` (por exemplo, `Ragnos\Controllers\RDatasetController`). A sua aplicação vive em `app/`.

## 3. Configurar o `.env`

O arquivo `.env` diz ao Ragnos em que endereço a sua aplicação vive e com qual banco de dados ela conversa.

**Crie o `.env`.** Com Composer ele já existe: pule para a próxima instrução. Com o ZIP, copie o modelo a partir da pasta do projeto:

```bash
cp .env.example .env          # Linux / macOS / Laragon
copy .env.example .env        # Windows (cmd)
```

(Você também pode copiar e renomear o arquivo pelo gerenciador de arquivos; ele deve se chamar exatamente `.env`, sem `.txt` no final.)

Abra-o com qualquer editor de texto e ajuste duas coisas.

!!! warning "Não envie seu `.env` para o repositório"

    Ele contém credenciais. O ZIP e o Composer já trazem um `.gitignore` que o exclui (e também `writable/ragnos.db` e `vendor/`), então, se você transformar o projeto em um repositório Git, ele não é enviado por acidente. Versione só `.env.example`, sem senhas reais.

### 3.1 A URL base

`app.baseURL` deve ser **exatamente o endereço que você digita no navegador**, terminado em `/`. Depende de como você abre a aplicação:

| Como você abre a aplicação | `app.baseURL` |
| :-- | :-- |
| Laragon, XAMPP ou Apache, com a pasta `meu-projeto` | `'http://localhost/meu-projeto/public/'` |
| Laragon com seu domínio automático | `'http://meu-projeto.test/'` |
| `php spark serve` (servidor do PHP, sem Apache) | `'http://localhost:8080/'` |

```ini
app.baseURL = 'http://localhost/meu-projeto/public/'
```

!!! danger "O erro mais comum da primeira vez"

    O `.env.example` traz `http://localhost/ragnos/public/`. Se a sua pasta tem outro nome, ou se você usa `php spark serve`, e não muda esta linha, o Ragnos redireciona para um endereço que não existe (página não encontrada ou “não é possível acessar este site”). Revise esta linha antes de qualquer outra coisa.

### 3.2 O banco de dados

O `.env.example` traz **seis blocos**, um por banco. O de MySQL/MariaDB está ativo; os de PostgreSQL, SQLite, Oracle, Firebird e SQL Server estão comentados (cada linha começa com `#`). Deixe ativo **somente** o bloco do seu banco:

```
 MySQL/MariaDB  → não mude nada nos blocos; só ajuste usuário e senha
 PostgreSQL     → ponha # na frente das 7 linhas do MySQL e tire o # das do PostgreSQL
 SQLite         → ponha # na frente das 7 linhas do MySQL e tire o # das do SQLite
 Oracle         → ponha # na frente das 7 linhas do MySQL e tire o # das do Oracle
 Firebird       → ponha # na frente das 7 linhas do MySQL e tire o # das do Firebird
 SQL Server     → ponha # na frente das 7 linhas do MySQL e tire o # das do SQL Server
```

Assim fica a seção para cada banco (as linhas que não aparecem continuam com `#`):

**MySQL / MariaDB**

```ini
database.default.hostname = localhost
database.default.database = ragnos
database.default.username = root
database.default.password =
database.default.DBDriver = MySQLi
database.default.DBPrefix =
database.default.port = 3306
```

No Laragon e no XAMPP, `root` sem senha funciona assim mesmo. No Linux, use o usuário que você vai criar no passo 4A.

**PostgreSQL**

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

`charset = utf8` é obrigatório: com o `utf8mb4` do MySQL a conexão falha.

**SQLite**

```ini
database.default.DBDriver = SQLite3
database.default.database = ragnos.db
database.default.DBPrefix =
database.default.foreignKeys = true
database.default.busyTimeout = 5000
```

`ragnos.db` sem pasta significa `writable/ragnos.db`. Não há usuário nem senha.

**Oracle**

```ini
database.default.DBDriver = Ragnos\Database\OCI8
database.default.hostname = localhost:1521/FREEPDB1
database.default.username = ragnos
database.default.password = troque-esta-senha
database.default.DBPrefix =
database.default.charset = AL32UTF8
```

`hostname` leva servidor, porta e nome do serviço. Depois, crie as tabelas com `php spark ragnos:oracle --demo`. Todos os passos em [Ragnos com Oracle](../avanzado/oracle.md).

**Firebird**

```ini
database.default.DBDriver = Ragnos\Database\Firebird
database.default.hostname = localhost
database.default.port = 3050
database.default.database = /var/lib/firebird/data/ragnos.fdb
database.default.username = ragnos
database.default.password = troque-esta-senha
database.default.DBPrefix =
database.default.charset = UTF8
```

O banco `.fdb` deve ter sido criado com `DEFAULT CHARACTER SET UTF8`. Depois, crie as tabelas com `php spark ragnos:firebird --demo`. Todos os passos em [Ragnos com Firebird](../avanzado/firebird.md).

**SQL Server**

```ini
database.default.DBDriver = Ragnos\Database\SQLSRV
database.default.hostname = localhost
database.default.port = 1433
database.default.database = ragnos
database.default.username = sa
database.default.password = troque-esta-senha
database.default.DBPrefix =
database.default.charset = utf8
database.default.encrypt = true
database.default.trustServerCertificate = true
```

Exige o driver ODBC 17/18 da Microsoft e a extensão `sqlsrv`. Depois, crie as tabelas com `php spark ragnos:sqlserver --demo`. Todos os passos em [Ragnos com SQL Server](../avanzado/sqlserver.md).

!!! warning "Só um `DBDriver` ativo"

    Se ficarem ativas linhas de dois bancos, **vale a primeira do arquivo** (o CodeIgniter não substitui um valor que já leu). Como o bloco do MySQL vem primeiro, se você esquecer de comentá-lo o Ragnos continua tentando se conectar ao MySQL mesmo que você tenha ativado SQLite ou PostgreSQL, e a conexão falha de formas confusas. Se algo “não conecta”, verifique primeiro se há um único `database.default.DBDriver` sem `#`.

**Chave de criptografia (opcional para a demo).** Com Composer ela já foi gerada. Com o ZIP, você pode criá-la com `php spark key:generate`; a demo funciona sem ela, mas convém tê-la antes de construir a sua própria aplicação.

## 4. Preparar o banco de dados

O Ragnos separa suas tabelas em dois scripts por banco:

| Script | Conteúdo | Obrigatório? |
| :----- | :-------- | :-----------: |
| `ragnos_base.sql` | Tabelas do sistema: usuários, grupos, log de auditoria e sessões. Inclui o usuário `admin`. | ✅ |
| `demo_classicmodels.sql` | Demo da loja de miniaturas em escala (**Classicmodels**): cadastros, relatórios e painel de vendas. | Opcional |

```
 sampledatabase/
 ├── ragnos_base.sql            ← MySQL / MariaDB
 ├── demo_classicmodels.sql     ← MySQL / MariaDB
 ├── postgresql/                ← os mesmos dois scripts para PostgreSQL
 ├── sqlite/                    ← os mesmos dois scripts para SQLite
 ├── oracle/                    ← os mesmos dois scripts para Oracle (php spark ragnos:oracle)
 ├── firebird/                  ← os mesmos dois scripts para Firebird (php spark ragnos:firebird)
 └── sqlserver/                 ← os mesmos dois scripts para SQL Server (php spark ragnos:sqlserver)
```

Siga só a seção do seu banco. Todos os comandos são executados **a partir da pasta do projeto** (`meu-projeto/`).

!!! warning "Scripts de instalação"

    Os scripts excluem e recriam suas tabelas. Use-os para instalar, nunca sobre um banco com dados que você queira conservar.

### 4A. MySQL / MariaDB

1. Crie um banco vazio com o nome que está no seu `.env` (`ragnos`):

    ```bash
    mysql -u root -p -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    ```

    `-p` faz com que seja pedida a senha do `root`. No Laragon e no XAMPP o `root` não tem senha: tire o `-p` ou apenas pressione Enter.

2. Importe as tabelas do sistema:

    ```bash
    mysql -u root -p ragnos < sampledatabase/ragnos_base.sql
    ```

3. Importe a demo (opcional, mas recomendada para explorar):

    ```bash
    mysql -u root -p ragnos < sampledatabase/demo_classicmodels.sql
    ```

!!! note "No Linux (Ubuntu, Debian): crie um usuário para o Ragnos"

    Nessas distribuições o usuário `root` do MariaDB/MySQL só entra a partir da conta `root` do sistema (`sudo`), então o PHP recebe *Access denied for user 'root'@'localhost'* mesmo que a senha esteja vazia. Crie um usuário próprio:

    ```bash
    sudo mysql -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    sudo mysql -e "CREATE USER 'ragnos'@'localhost' IDENTIFIED BY 'troque-esta-senha'"
    sudo mysql -e "GRANT ALL PRIVILEGES ON ragnos.* TO 'ragnos'@'localhost'"
    mysql -u ragnos -p ragnos < sampledatabase/ragnos_base.sql
    mysql -u ragnos -p ragnos < sampledatabase/demo_classicmodels.sql
    ```

    E no `.env` coloque `username = ragnos` e `password = troque-esta-senha`.

!!! success "Recomendado: PyroStudio, do mesmo autor do Ragnos"

    O [**PyroStudio**](https://github.com/cgarciagl/PyroStudio) é o cliente desktop para **MariaDB, MySQL, SQLite, PostgreSQL, Oracle, Firebird e SQL Server** criado pelo autor do Ragnos, pensado para trabalhar lado a lado com o framework. É livre (MIT), nativo e ultraleve (Tauri + Rust, sem Electron nem Java) e funciona no Windows, macOS e Linux.

    Se você prefere não usar o terminal: crie o banco `ragnos`, escolha-o no explorador → *Ferramentas* → *Backup / restauração* → aba *Restaurar* → *Banco existente*, e escolha primeiro `ragnos_base.sql` e depois `demo_classicmodels.sql`.

    Além disso, ele inclui um **túnel HTTP em PHP** para administrar o banco de uma hospedagem compartilhada que não expõe a porta do MySQL (justamente onde o Ragnos costuma ser implantado), **Modo Seguro**, que pede confirmação diante de instruções destrutivas, e credenciais criptografadas.

    Baixe-o em [Releases](https://github.com/cgarciagl/PyroStudio/releases). O guia completo, com o túnel passo a passo, está em [PyroStudio: o companheiro do Ragnos](../herramientas/pyrostudio.md).

!!! tip "Você usa HeidiSQL ou phpMyAdmin?"

    Selecione o banco de dados e use *Arquivo → Carregar arquivo SQL* (HeidiSQL) ou a aba *Importar* (phpMyAdmin). Os scripts não fixam o nome do banco, então são importados no que estiver selecionado.

### 4B. PostgreSQL

Você precisa do PostgreSQL 15 ou superior instalado e da extensão `pgsql` do PHP ativa. Se ainda não os tem, o [guia do PostgreSQL](../avanzado/postgresql.md#2-instalar-o-postgresql-e-a-extensao-do-php) explica como instalá-los no Windows, Linux e macOS.

1. Abra o console do PostgreSQL como superusuário: no Linux `sudo -u postgres psql`, no macOS `psql postgres`, no Windows *SQL Shell (psql)* pelo menu Iniciar. Crie o usuário e o banco do Ragnos (use a mesma senha que colocou no `.env`):

    ```sql
    CREATE ROLE ragnos LOGIN PASSWORD 'troque-esta-senha';
    CREATE DATABASE ragnos OWNER ragnos ENCODING 'UTF8';
    \q
    ```

2. De volta ao terminal normal, na pasta do projeto, importe as tabelas do sistema e a demo (será pedida a senha do usuário `ragnos`):

    ```bash
    psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/ragnos_base.sql
    psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/demo_classicmodels.sql
    ```

    Você verá linhas como `CREATE TABLE` ou `INSERT 0 1`: é normal.

Para a regra dos nomes camelCase e o que muda no seu próprio SQL, consulte [Ragnos com PostgreSQL](../avanzado/postgresql.md).

### 4C. SQLite

- **Com o ZIP:** não faça nada. `writable/ragnos.db` já traz as tabelas do Ragnos, o usuário `admin` e a demo.
- **Com Composer:** crie o banco com um comando. Você não precisa do programa `sqlite3`, só da extensão do PHP:

    ```bash
    php spark ragnos:sqlite --demo
    ```

    Sem `--demo` ele cria só as tabelas do sistema. Se o arquivo já existir, pergunta antes de substituí-lo.

Detalhes, permissões e backups em [Ragnos com SQLite](../avanzado/sqlite.md).

## 5. Abrir a aplicação e entrar

No Linux, certifique-se de que o servidor web possa escrever em `writable/` e suas subpastas (com SQLite, também em `writable/ragnos.db`). No Windows e no macOS normalmente não é preciso fazer nada.

Abra a aplicação da mesma forma que você colocou em `app.baseURL`:

- **Laragon, XAMPP ou Apache:** certifique-se de que esteja ligado e abra `http://localhost/meu-projeto/public/` (ou `http://meu-projeto.test/`).
- **Sem Apache:** na pasta do projeto execute `php spark serve`, deixe esse terminal aberto e abra `http://localhost:8080/`.

Você deve ver a tela de login. Entre com:

- **Usuário:** `admin`
- **Senha:** `admin`

Troque a senha assim que entrar. Se você carregou a demo, verá o painel de vendas e os menus *Catálogos*, *Relatórios* e *Processos*.

!!! info "Com ou sem demo"

    Sem a demo, o Ragnos começa com um painel inicial do sistema (usuários, grupos e atividade recente) e o menu mostra só *Início* e *Administração*. Ao carregar a demo aparecem automaticamente os menus *Catálogos*, *Relatórios* e *Processos*, e o painel de vendas da loja. Não é preciso mudar nenhuma configuração nem reiniciar: você pode carregar a demo a qualquer momento.

!!! note "Mudança da pasta pública"

    A pasta pública se chama `public` por padrão. Se o seu servidor exige outro nome (por exemplo, `content` ou `public_html`), você pode mudá-lo; consulte [Pasta pública](configuracion.md#pasta-publica-public) para ver os passos.

Para conhecer as permissões de usuário padrão e explorar os dados de exemplo (**Classicmodels**), consulte [Banco de dados demo](base_de_datos_demo.md).

!!! tip "Recomendado: Ragnos DevTools"

    Se você vai programar com o Ragnos, instale o [Ragnos DevTools](https://chromewebstore.google.com/detail/ragnos-devtools/ddngcmnjkbaoioajkidjdbkgcafnliga), sua extensão gratuita para Chrome. Com F12 você vê o que cada requisição fez: qual campo falhou, qual permissão faltou e qual SQL foi executado. O [guia da extensão](../herramientas/devtools.md) explica como usá-la.

## Se algo falhar

Primeiro execute o doctor do Ragnos na pasta do projeto. Ele revisa a versão do PHP e suas extensões, o `.env` (inclusive se há **um único** bloco de banco de dados ativo), `app.baseURL`, as permissões de `writable/`, a conexão, as tabelas básicas, as migrações e se `admin` continua com a senha de exemplo. Cada problema vem com a forma de resolvê-lo:

```bash
php spark ragnos:doctor            # em português: php spark ragnos:doctor --lang pt
```

```
 ✔ PHP 8.3.6
 ✔ Extensões do PHP: intl, mbstring, json, sqlite3
 ✘ Há mais de um database.default.DBDriver ativo no .env: MySQLi (linha 40), SQLite3 (linha 63). Apenas o primeiro conta, portanto a aplicação usa MySQLi.
     → Deixe ativo apenas o bloco do seu SGBD e coloque # no início das linhas dos outros.
```

Se o doctor não encontrar nada, procure o sintoma nesta tabela:

| O que você vê | Causa provável | Solução |
| :-- | :-- | :-- |
| O navegador leva você a outro endereço e diz “não encontrado” ou “não é possível acessar” | `app.baseURL` não coincide com o endereço que você usa | Corrija-o (passo 3.1). Com `php spark serve` é `http://localhost:8080/`. |
| Página em branco ou erro 500 | Falta uma extensão do PHP (quase sempre `intl`) | `php -m`, ative a que faltar e reinicie (passo 1). Revise `writable/logs/`. |
| *Class "…" not found* desde a primeira página | Falta `vendor/`: você baixou o código-fonte do GitHub | Baixe o `ragnos.zip` (passo 2) ou execute `composer install`. |
| *Access denied for user 'root'@'localhost'* | No Linux, o `root` do MySQL não entra a partir do PHP; ou a senha do `.env` não coincide | Crie um usuário próprio (nota do passo 4A) ou corrija a senha. |
| *Unknown database 'ragnos'* | Você não criou o banco, ou ele tem outro nome | Passo 4A, ou ajuste `database` no `.env`. |
| *Table 'ragnos.gen_usuarios' doesn't exist* / *no such table: gen_usuarios* | Você não importou `ragnos_base.sql`, ou o `.env` aponta para outro banco ou outro arquivo | Passo 4 do seu banco; revise `database` no `.env`. |
| *invalid value for parameter "client_encoding"* | PostgreSQL com `charset = utf8mb4` | Coloque `charset = utf8` (passo 3.2). |
| *password authentication failed* / *Peer authentication failed* (PostgreSQL) | Senha diferente ou falta `-h localhost` | Use a senha do `CREATE ROLE` e conecte-se com `-h localhost`. |
| *Class "SQLite3" not found* | Falta a extensão `sqlite3` | Ative-a no `php.ini` e reinicie. |
| Ao entrar com `admin`/`admin`, diz que os dados estão incorretos | O banco é de outra instalação, ou você já trocou a senha | Importe de novo `ragnos_base.sql` (apaga os usuários) ou use a sua senha. |

Se o erro não está na tabela, revise o arquivo mais recente de `writable/logs/`: o CodeIgniter salva ali o detalhe completo.

## Migrar de versões anteriores (`app/ThirdParty/Ragnos`)

Se o seu projeto foi criado com uma versão anterior do Ragnos, o núcleo vivia em `app/ThirdParty/Ragnos` com o namespace `App\ThirdParty\Ragnos`, e o CodeIgniter vinha copiado em `system/`. Para atualizar:

1. Substitua a pasta `app/ThirdParty/Ragnos` pela nova pasta `src/` e exclua `system/`.
2. Copie as mudanças de `composer.json` (dependência `codeigniter4/framework` e autoload `"Ragnos\\": "src/"`), de `app/Config/Paths.php` e de `app/Config/Autoload.php`, e execute `composer install`.
3. Localize e substitua no seu código `App\ThirdParty\Ragnos\` por `Ragnos\`.
4. Execute `php spark migrate` (amplia a coluna de senhas; as senhas md5 existentes se atualizam sozinhas no próximo login).
5. Se você tinha o `.env` versionado, tire-o do repositório com `git rm --cached .env` e troque qualquer senha que tenha chegado a ser enviada.

!!! info "Compatibilidade temporária"

    O Ragnos inclui um carregador de aliases (`src/Compat/legacy_namespace.php`) para que os `use App\ThirdParty\Ragnos\...` existentes continuem funcionando enquanto você migra. Ele está marcado como obsoleto e será removido em uma versão maior futura.

---

## Quer colaborar no desenvolvimento do Ragnos?

Se o seu objetivo não é criar uma aplicação, e sim colaborar no desenvolvimento do núcleo do framework, melhorar a documentação ou o site oficial, clone o repositório completo do GitHub:

```bash
git clone https://github.com/cgarciagl/Ragnos.git
cd Ragnos
composer install
```

*(Nota: ao clonar diretamente com o Git também são baixados a documentação interna, o site oficial e a suíte completa de testes).*
