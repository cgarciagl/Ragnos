# Ragnos com SQLite

O Ragnos funciona com **SQLite** usando exatamente o mesmo código que com MySQL/MariaDB ou PostgreSQL. A diferença é que o SQLite **não é um servidor**: todo o banco de dados vive em um único arquivo (`writable/ragnos.db`) que o PHP abre diretamente. Não há nada para instalar, iniciar nem configurar com usuário e senha.

Este guia explica quando convém usá-lo, como colocá-lo para funcionar em minutos e o que você deve levar em conta **quando escreve o seu próprio SQL**.

```
   MySQL / PostgreSQL                         SQLite

   Navegador                                  Navegador
       │                                          │
   PHP + Ragnos                               PHP + Ragnos
       │  rede (porta 3306 / 5432)                │  lê e escreve o arquivo
   Servidor de banco de dados                 writable/ragnos.db
       │                                      (não há servidor)
   Arquivos de dados
```

!!! info "Qual banco eu escolho?"

    O SQLite é ideal para **aprender Ragnos, fazer demos e protótipos, treinar pessoas e para sistemas pequenos** com poucas pessoas digitando ao mesmo tempo. Se você espera muitos usuários salvando ao mesmo tempo, ou se a aplicação vai crescer muito, comece com MySQL/MariaDB ou PostgreSQL (veja a seção 1). Trocar de banco depois é possível, mas dá trabalho (seção 13).

## Em resumo

```
 1. Extensão PHP sqlite3 ativa               (seção 2)
 2. php spark ragnos:sqlite --demo           (seção 4)
    → cria writable/ragnos.db
    (o pacote standalone já o traz)          (seção 3)
 3. .env com DBDriver = SQLite3              (seção 5)
    e database = ragnos.db
 4. php spark serve → admin / admin          (seção 6)
```

## 1. Quando sim e quando não?

O SQLite permite que muitas pessoas **leiam** ao mesmo tempo, mas só uma **escreve** em cada momento: enquanto alguém salva, o arquivo inteiro fica bloqueado para escrita. Cada gravação do Ragnos leva milissegundos, por isso com poucos usuários ninguém percebe; os demais esperam a vez (até 5 segundos com a configuração recomendada) e seguem.

```
  tiempo ─────────────────────────────────────────────►

  Ana salva      [██ escreve ██]
  Beto salva           espera…  [██ escreve ██]
  Carla consulta [──── lê sem esperar (modo WAL) ─────]
```

| Situação | SQLite? |
| :-- | :-- |
| Aprender Ragnos ou seguir o livro | ✅ O mais rápido para começar |
| Demo para um cliente, protótipo, treinamento | ✅ Você copia o arquivo e pronto |
| Sistema interno de um escritório, poucas pessoas digitando | ✅ Funciona bem |
| Aplicação que roda em um único computador ou em um pen drive | ✅ |
| Dezenas de usuários salvando ao mesmo tempo | ❌ Use MySQL/MariaDB ou PostgreSQL |
| O arquivo `.db` em uma pasta de rede (NFS, SMB, pasta compartilhada do Windows) | ❌ O bloqueio de arquivos em rede não é confiável e o banco pode ser danificado |
| Vários servidores web atendendo a mesma aplicação | ❌ Cada servidor veria o seu próprio arquivo |
| Você precisa de usuários e permissões dentro do banco de dados | ❌ O SQLite não os tem: quem pode ler o arquivo lê tudo |

### Quantos dados ele aguenta?

Mais do que parece. Medimos com um milhão de clientes, um milhão de pedidos, um milhão de pagamentos e dois milhões de itens (um arquivo de 514 MB), em uma máquina de 4 núcleos e na mesma sessão que o MariaDB com 2 GB de memória para dados:

| Operação com um milhão de registros | SQLite | MariaDB |
| :-- | :-- | :-- |
| Primeira página de pedidos | 0,06 s | 0,2 s |
| Última página de pedidos | 1,6 s | 0,3 s |
| Filtrar pedidos por status | 0,1 s | 0,3 s |
| Ordenar pelo texto de uma relação | 0,2 s | 0,6 a 1,2 s |
| Buscar um texto em clientes, em todas as colunas | 1,4 s | 0,5 s |
| Buscar um número em pedidos, com um total calculado | 1,3 s | 1 s |
| Pedidos com total maior que 10.000 | 1,1 s | 1,1 s |

Salvar um registro leva uns 5 milissegundos e importar 5.000 linhas, menos de 2 segundos. O que impõe o limite são as pessoas trabalhando ao mesmo tempo sobre essas tabelas (tempo normal, com uma ação a cada 3 segundos por pessoa):

| Pessoas ao mesmo tempo | Primeira página | Salvar | Buscar em todas as colunas |
| :-- | :-- | :-- | :-- |
| 10 | 0,07 s | 0,01 s | 1,5 s |
| 25 | 0,07 s | 0,01 s | 1,6 s |
| 50 | 0,2 s | 0,02 s | 4 s |
| 100 | 1,7 s | 2 s | 8,5 s |

No teste não se perdeu nenhuma gravação nem apareceu *database is locked*. Como regra, o SQLite trabalha com folga com **um milhão de registros e umas 25 pessoas**. Com 50 continua sendo utilizável, exceto nas buscas em todas as colunas. Para mais, use MySQL/MariaDB ou PostgreSQL.

Dois cuidados com tabelas grandes:

- **Os relatórios que somam a tabela inteira são o ponto fraco.** Os resumos de vendas da demo, que percorrem os dois milhões de itens, levaram de 2 a 9 segundos. Além disso, o PHP executa duas vezes cada consulta do SQLite: uma até a primeira linha e outra ao lê-la. O Ragnos evita isso nas suas listagens; nos seus próprios relatórios, guarde o resultado com `getCachedData()`. Cuide também das consultas com `WITH` (seção 9).
- **Uma importação grande para quem quer salvar.** Importar 20.000 linhas levou 6 segundos; quem salvou nesse meio-tempo esperou até 3,6. Se você aumentar o teto com `setImportLimit()`, aumente também `busyTimeout` para que seja suficiente.

## 2. Versões e extensão do PHP

| Componente | Versão | Notas |
| :-- | :-- | :-- |
| SQLite | **3.35 ou superior** recomendada | Vem com o PHP; não se instala à parte. O Ragnos é testado com a 3.45. |
| PHP | 8.2 ou superior | Igual aos outros bancos. |
| Extensão do PHP | `sqlite3` | É a que o driver `SQLite3` do CodeIgniter usa. `pdo_sqlite` **não** serve no lugar dela. |
| CodeIgniter | 4.7 (incluído) | O driver `SQLite3` já vem com o framework. |

Confira se você a tem:

```bash
php -m | grep sqlite3                          # Windows: php -m | findstr sqlite3
php -r "echo SQLite3::version()['versionString'];"   # versão do SQLite
```

Se ela não aparece:

- **Ubuntu / Debian:** `sudo apt install php8.3-sqlite3` (ajuste a versão do PHP) e reinicie o servidor web.
- **macOS (Homebrew):** o PHP do Homebrew já a traz.
- **Windows (Laragon, XAMPP ou PHP avulso):** abra o `php.ini`, tire o `;` da linha `extension=sqlite3` e reinicie o Apache ou o Laragon. No Laragon e no XAMPP ela costuma vir ativa.

!!! tip "O seu SQLite é anterior à versão 3.44?"

    As funções `CONCAT()` e `CONCAT_WS()` chegaram ao SQLite na versão 3.44 (2023), e as distribuições Linux com suporte longo costumam trazer uma versão anterior. Você não precisa fazer nada: se elas faltam, o Ragnos as acrescenta à conexão, por isso a demo e os exemplos do livro que usam `CONCAT()` na opção `'query'` funcionam do mesmo jeito.

## 3. O caminho mais curto: o pacote standalone

O pacote [`ragnos.zip`](https://github.com/cgarciagl/Ragnos/releases/download/latest/ragnos.zip) já traz `writable/ragnos.db` com as tabelas do Ragnos, o usuário `admin`/`admin` e a demo Classicmodels. Você não precisa do Composer, do Git nem de um banco de dados:

1. Descompacte o ZIP dentro da pasta do seu projeto (por exemplo `C:\laragon\www\meu-projeto`); `app/`, `public/` e `writable/` devem ficar diretamente nela.
2. Copie `.env.example` como `.env` (`cp .env.example .env`; no Windows, `copy .env.example .env`).
3. No `.env`:
    - Ponha em `app.baseURL` o endereço exato que você usará no navegador: `http://localhost/meu-projeto/public/` com Laragon, XAMPP ou Apache, ou `http://localhost:8080/` se for usar `php spark serve`.
    - Ponha `#` no início das 7 linhas `database.default.*` do MySQL (opção 1) e tire o `#` das 5 linhas do SQLite (opção 3), como na seção 5.
4. Abra a aplicação (seção 6) e faça login com `admin` / `admin`.

Quer começar do zero, sem a demo? Execute `php spark ragnos:sqlite --force` (seção 4).

## 4. Criar o banco com o instalador

O comando `ragnos:sqlite` cria o arquivo com os scripts de `sampledatabase/sqlite/`. Ele só usa a extensão `sqlite3` do PHP: você não precisa do programa `sqlite3`, que quase ninguém tem instalado no Windows.

```bash
php spark ragnos:sqlite              # tabelas do Ragnos e usuário admin
php spark ragnos:sqlite --demo       # e também a demo Classicmodels
```

Em uma instalação nova você não precisa de mais nada. `php spark migrate` só é necessário ao atualizar o Ragnos sobre um banco que você já tinha.

| Opção | O que faz |
| :-- | :-- |
| `--demo` | Carrega também `demo_classicmodels.sql` (cadastros, relatórios e dashboard). |
| `--file <caminho>` | Cria o arquivo em outro caminho. Um nome sem pasta (`meu_app.db`) fica dentro de `writable/`. |
| `--force` | Substitui o arquivo se ele já existe, sem perguntar. **Apaga todos os seus dados.** |

Sem `--file`, o comando usa o arquivo que o seu `.env` indicar (se você já pôs `DBDriver = SQLite3`) ou, se não, `writable/ragnos.db`. Ao terminar, ele mostra as linhas que vão no `.env`.

Se você prefere o programa `sqlite3`, o resultado é o mesmo:

```bash
sqlite3 writable/ragnos.db < sampledatabase/sqlite/ragnos_base.sql
sqlite3 writable/ragnos.db < sampledatabase/sqlite/demo_classicmodels.sql   # opcional
```

!!! warning "Os scripts são de instalação"

    `ragnos_base.sql` e `demo_classicmodels.sql` excluem e recriam suas tabelas. Use-os só para instalar, nunca sobre um banco com dados reais.

## 5. Configurar o `.env`

Comente as linhas do MySQL e descomente as do SQLite que já vêm em `.env.example`:

```ini
# database.default.hostname = localhost
# database.default.database = ragnos
# database.default.username = root
# database.default.password =
# database.default.DBDriver = MySQLi
# database.default.port = 3306

database.default.DBDriver = SQLite3
database.default.database = ragnos.db
database.default.DBPrefix =
database.default.foreignKeys = true
database.default.busyTimeout = 5000
```

| Chave | Valor | Para quê |
| :-- | :-- | :-- |
| `DBDriver` | `SQLite3` | Usa o driver do SQLite do CodeIgniter. |
| `database` | `ragnos.db` | Nome do arquivo. Sem pasta, o CodeIgniter o procura em `writable/`. Também aceita um caminho absoluto (`/var/data/ragnos.db`, `C:\dados\ragnos.db`). |
| `foreignKeys` | `true` | Faz o SQLite respeitar as chaves estrangeiras. Vem desligado no SQLite se você não pede. |
| `busyTimeout` | `5000` | Milissegundos que uma escrita espera se há outra em andamento, antes de falhar com *database is locked*. |

`hostname`, `username`, `password`, `port`, `charset` e `DBCollat` não são usados com SQLite.

!!! note "Sessões"

    O Ragnos guarda as sessões em arquivos (`writable/session/`), e assim deve ficar com SQLite: o gerenciador de sessões em banco de dados do CodeIgniter só existe para MySQL e PostgreSQL. Por isso o script do SQLite não cria a tabela `ci_sessions`.

## 6. Conferir se tudo funciona

```bash
php spark serve
```

Deixe esse terminal aberto, abra `http://localhost:8080`, entre com `admin` / `admin` e **troque a senha**. Se você carregou a demo, o dashboard deve mostrar os gráficos de vendas e os cadastros da loja.

`php spark serve` exige `app.baseURL = 'http://localhost:8080/'` no `.env`; se você o deixa como vem em `.env.example`, o Ragnos redireciona para um endereço que não existe. Com Laragon, XAMPP ou Apache você não precisa do `php spark serve`: abra o endereço que pôs em `app.baseURL`.

## 7. Onde vive o arquivo e suas permissões

```
meu-projeto/
├── public/          ← o que o navegador pode ver. NUNCA ponha o .db aqui
├── writable/
│   ├── ragnos.db        ← o banco completo
│   ├── ragnos.db-wal    ← alterações recentes (modo WAL), parte do banco
│   └── ragnos.db-shm    ← índice compartilhado do WAL
└── .env
```

- **Nunca dentro de `public/`.** Se o arquivo fica ali, qualquer pessoa poderia baixá-lo com todos os seus dados, inclusive as senhas criptografadas.
- **Os três arquivos são o banco.** Enquanto a aplicação está em uso, o `-wal` contém alterações que ainda não passaram para o `.db`. Para copiar ou fazer backup, siga a seção 11.
- **Permissões no Linux:** o usuário do servidor web (por exemplo `www-data`) precisa escrever **no arquivo e na pasta** que o contém, porque o SQLite cria ali os arquivos `-wal` e `-shm`. `writable/` já cumpre essa condição em uma instalação normal do Ragnos.
- `writable/*.db` está no `.gitignore` do Ragnos: o seu banco não vai para o repositório por acidente.

## 8. Concorrência, WAL e `busyTimeout`

Dois ajustes fazem o SQLite se comportar bem com vários usuários:

- **Modo WAL** (*write-ahead log*): as leituras não esperam quem escreve. O script base o ativa com `PRAGMA journal_mode = WAL`, e ele fica gravado no arquivo. Confira com `PRAGMA journal_mode;`, que deve responder `wal`.
- **`busyTimeout`**: se duas pessoas salvam ao mesmo tempo, a segunda espera até esse tempo em vez de falhar na hora.

Se em `writable/logs/` você começar a ver *database is locked* com frequência, mesmo com os dois ajustes, a aplicação já tem mais escritas simultâneas do que o SQLite administra com folga: é hora de passar para MySQL/MariaDB ou PostgreSQL (seção 13).

## 9. SQL próprio: o que muda com o SQLite

Todo o SQL que o Ragnos gera (grades, buscas, formulários, relatórios, API, auditoria, mestre-detalhe) já funciona no SQLite. Isto é o que você deve saber quando escreve o seu:

- **Os nomes não distinguem maiúsculas.** `customerName`, `customername` e `CUSTOMERNAME` são a mesma coluna, como no MySQL. Você pode escrevê-los entre crases (`` `customerName` ``) como para o PostgreSQL: o SQLite os aceita assim. Desse modo o seu SQL serve nos seis bancos.
- **Tipos flexíveis.** O SQLite não impede guardar texto em uma coluna `INTEGER` nem respeita o comprimento de `VARCHAR(50)`. As validações do Ragnos (`rules`) são a sua verdadeira proteção; declare os tipos mesmo assim, porque eles decidem como se ordena e se compara.
- **Campos vazios.** Em colunas numéricas ou de data, o Ragnos grava um campo vazio como `NULL`, igual ao PostgreSQL. Se não fizesse isso, o SQLite gravaria `''` como texto: ordenaria mal e, com chaves estrangeiras, um `''` não aponta para nenhum registro e a escrita falha. No seu próprio SQL use `NULL`, não `''`.
- **Datas como texto.** O SQLite guarda as datas como texto `AAAA-MM-DD` (ou `AAAA-MM-DD HH:MM:SS`). Com esse formato elas são ordenadas e comparadas corretamente; as funções de data mudam (seção 10).
- **`LIKE` só ignora maiúsculas em letras sem acento.** No seu SQL, buscar "ana" encontra "Ana", mas "ângela" não encontra "Ângela". As buscas do Ragnos (grade, relatórios, `sFilter`), sim, ignoram maiúsculas e acentos, com a função `RAGNOS_FOLD()` que o Ragnos registra na conexão; você pode usá-la no seu SQL: `RAGNOS_FOLD(nome) LIKE '%angela%'`.
- **Mesmo resultado que nos demais bancos.** Ordem, vazios, números, datas, valores e mensagens de erro se comportam igual nos seis bancos; o detalhe está em [O que o Ragnos iguala nos seis bancos](postgresql.md#o-que-o-ragnos-iguala-nos-seis-bancos).
- **`RIGHT JOIN` e `FULL JOIN` só a partir do SQLite 3.39**, e `ALTER TABLE ... ALTER COLUMN` não existe. Para alterar uma coluna em uma migração, o CodeIgniter recria a tabela por você.
- **Um `WITH` unido com `JOIN` pode ser calculado uma vez por linha.** Se a subconsulta agrupa ou ordena uma tabela grande e você a une a outra, o SQLite pode repeti-la para cada linha da outra: com 100.000 pedidos, um relatório da demo passava de 100 segundos. Se você só precisa de um dado dela, como a data inicial, peça-o no `WHERE`, que é calculado uma única vez: `WHERE data >= (SELECT MIN(desde) FROM periodo)`. O mesmo relatório caiu para 0,4 segundo, e o SQL serve nos seis bancos. Para revisar uma consulta, ponha `EXPLAIN QUERY PLAN` antes dela: o sinal de alerta é que o `WITH` apareça como `CO-ROUTINE` e mais abaixo como `SCAN` depois de outra tabela; `MATERIALIZE` indica que é calculado uma vez.
- **Decimais.** `DECIMAL(10,2)` é guardado como número de ponto flutuante. Para os valores de uma loja pequena é suficiente; para contabilidade rigorosa, prefira MySQL ou PostgreSQL.

## 10. Funções que mudam entre bancos

| Você precisa de | MySQL/MariaDB | PostgreSQL | SQLite |
| :-- | :-- | :-- | :-- |
| Ano de uma data | `YEAR(f)` | `EXTRACT(YEAR FROM f)` | `CAST(strftime('%Y', f) AS INTEGER)` |
| Mês (número) | `MONTH(f)` | `EXTRACT(MONTH FROM f)` | `CAST(strftime('%m', f) AS INTEGER)` |
| Nome do mês | `MONTHNAME(f)` | `TO_CHAR(f, 'FMMonth')` | Não existe: `CASE` com os 12 nomes |
| Subtrair meses | `DATE_SUB(f, INTERVAL 3 MONTH)` | `f - INTERVAL '3 months'` | `date(f, '-3 months')` (veja a nota) |
| Hoje | `CURDATE()` | `CURRENT_DATE` | `date('now')` |
| Formatar data | `DATE_FORMAT(f, '%d/%m/%Y')` | `TO_CHAR(f, 'DD/MM/YYYY')` | `strftime('%d/%m/%Y', f)` |
| Concatenar | `CONCAT(a, b)` | `CONCAT(a, b)` | `CONCAT(a, b)` (o Ragnos a acrescenta se falta) ou `a \|\| b` |
| Valor se é nulo | `IFNULL(a, b)` | `COALESCE(a, b)` | `IFNULL(a, b)` ou `COALESCE(a, b)` |

O mais portável é `COALESCE`, `CONCAT`, `CASE`, `ROUND`, `SUM`, `COUNT` e `TRIM`, que funcionam nos três.

!!! warning "Subtrair meses no fim do mês"

    `date('2005-05-31', '-3 months')` dá **3 de março** no SQLite, porque ele calcula "31 de fevereiro" e o desloca. MySQL e PostgreSQL dão **28 de fevereiro**. Se o resultado importa, corte no último dia do mês. O dashboard da demo faz assim em `app/Models/Dashboard.php` (método `mesesAntes()`).

Quando uma consulta precisa de uma função diferente em cada banco, pergunte qual é o banco e monte a expressão, como faz o dashboard da demo:

```php
private function anio(string $col): string
{
    return match ($this->db->getPlatform()) {
        'Postgre' => "CAST(EXTRACT(YEAR FROM {$col}) AS INTEGER)",
        'SQLite3' => "CAST(strftime('%Y', {$col}) AS INTEGER)",
        default   => "YEAR({$col})",   // MySQL/MariaDB
    };
}
```

## 11. Backups

Fazer backup de um banco SQLite é copiar um arquivo, com um cuidado: **não copie `ragnos.db` enquanto alguém escreve**, porque as alterações recentes podem ainda estar em `ragnos.db-wal`.

Formas seguras:

```bash
# 1. Com SQL (SQLite 3.27+): gera uma cópia completa e consistente
sqlite3 writable/ragnos.db "VACUUM INTO 'backups/ragnos-2026-12-04.db'"

# 2. Com o comando de backup do cliente sqlite3
sqlite3 writable/ragnos.db ".backup 'backups/ragnos-2026-12-04.db'"

# 3. Com a aplicação parada: copiar o .db (e o -wal, se existe)
```

`VACUUM INTO` também funciona a partir do PHP ou de qualquer ferramenta que execute SQL sobre o arquivo. Guarde os backups **fora de `public/`**. Para restaurar, pare a aplicação, **apague `ragnos.db-wal` e `ragnos.db-shm`** e substitua o arquivo: se ficarem os anteriores, o SQLite os aplica sobre o banco restaurado e o danifica. Para fazer backup também dos arquivos enviados e do `.env`, siga [Backups e recuperação](respaldos.md).

## 12. Ferramentas para administrar o banco

!!! success "Recomendado: PyroStudio, do mesmo autor do Ragnos"

    O [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), o cliente de desktop do autor do Ragnos, abre bancos **SQLite** além de MariaDB, MySQL, PostgreSQL, Oracle, Firebird e SQL Server: você usa a mesma ferramenta com qualquer um dos bancos do Ragnos. No seu computador, abra diretamente `writable/ragnos.db`.

    Para um banco SQLite que está em um **servidor**, o PyroStudio traz um túnel HTTP próprio para ele: envie `tunnel/pyro_tunnel_sqlite.php` junto com a sua aplicação e administre o arquivo por HTTPS, sem baixá-lo. Baixe-o em [Releases](https://github.com/cgarciagl/PyroStudio/releases) e consulte o [guia do PyroStudio](../herramientas/pyrostudio.md).

```
PyroStudio ──POST: token + dbfile=/caminho/writable/ragnos.db──► pyro_tunnel_sqlite.php
                                                                │
                              token válido?  o caminho está dentro de
                              PYRO_TUNNEL_SQLITE_DIR (se foi definido)?
                                                                │
                                         new SQLite3(caminho, READWRITE)
```

- **Extensão:** usa a extensão `sqlite3` do PHP, a mesma que o Ragnos usa. Diferentemente do túnel do PostgreSQL, você não precisa de mais nada no servidor. Se ela falta, o túnel responde *The PHP SQLite3 extension is not available on this server.*
- **Caminho do arquivo:** não é configurado no servidor. Você o digita no PyroStudio, na conexão, e ele viaja em cada requisição (campo `dbfile`). Use o caminho absoluto do arquivo no servidor, por exemplo `/home/usuario/meu-app/writable/ragnos.db`.
- **O arquivo deve existir:** o túnel o abre em modo leitura e escrita e nunca cria um vazio. Se o caminho está errado, você recebe um erro em vez de um banco vazio.
- **Limite a pasta:** defina a variável de ambiente `PYRO_TUNNEL_SQLITE_DIR` com a pasta `writable/` da sua aplicação. Assim o túnel só aceita arquivos dentro dela (a comparação usa `realpath`) e ninguém com o token pode abrir outro arquivo do servidor.
- **Token:** como o túnel do MySQL, exige `PYRO_TUNNEL_TOKEN` (ou a variável `$tunnelToken` do arquivo) com pelo menos 16 caracteres. Como com qualquer túnel, retire-o do servidor quando não o estiver usando.

Outras opções:

- **DB Browser for SQLite**: gratuito e multiplataforma, feito só para SQLite.
- **sqlite3**: o console oficial; útil para scripts e servidores.
- **DBeaver**: gratuito, serve para os seis bancos do Ragnos.

## 13. Quando a aplicação crescer: passar para MySQL ou PostgreSQL

O Ragnos não migra dados entre bancos, mas o seu código quase não muda: a mesma aplicação roda nos seis bancos. O caminho:

1. Crie o banco novo com os scripts dele (`sampledatabase/ragnos_base.sql` ou `sampledatabase/postgresql/ragnos_base.sql`) e as tabelas do seu sistema.
2. Copie os dados. Para PostgreSQL, o [pgloader](https://pgloader.io/) lê o SQLite diretamente (`pgloader sqlite:///caminho/ragnos.db postgresql://...`). Para MySQL, exporte cada tabela para CSV (PyroStudio, DB Browser ou `sqlite3 -csv`) e importe-a.
3. Mude o `.env` para o novo banco.
4. Revise o seu próprio SQL: funções de data (seção 10) e, no PostgreSQL, a [regra dos nomes](postgresql.md#7-a-regra-dos-nomes).

Se desde o começo você escreve os nomes entre crases e usa funções portáveis, a troca se reduz aos passos 1 a 3.

## 14. Solução de problemas

| Mensagem | Causa | Solução |
| :-- | :-- | :-- |
| *Class "SQLite3" not found* | A extensão `sqlite3` não está ativa | Ative-a (seção 2) e reinicie o servidor web. |
| *unable to open database file* | A pasta não existe ou o servidor web não pode escrever nela | Confira o caminho de `database` e as permissões de `writable/` (seção 7). |
| *attempt to write a readonly database* | O arquivo ou sua pasta são de outro usuário | Dê permissão de escrita ao usuário do servidor web sobre o arquivo **e** a pasta. |
| *no such table: gen_usuarios* | Você não criou o banco, ou o `.env` aponta para outro arquivo (o SQLite cria um vazio se não existe) | `php spark ragnos:sqlite` e confira `database` no `.env`. |
| *database is locked* | Outra escrita demorou mais que `busyTimeout`, ou um programa tem o arquivo aberto com uma transação pendente | Ponha `busyTimeout = 5000`, encerre a transação na outra ferramenta. Se é frequente, veja a seção 8. |
| *FOREIGN KEY constraint failed* | O registro aponta para outro que não existe, ou você tenta excluir um que outros usam | Revise os dados; com `foreignKeys = true` o SQLite o impede, como MySQL e PostgreSQL. |
| *no such function: YEAR* (ou `MONTH`, `MONTHNAME`, `DATE_FORMAT`, `NOW`) | Função própria do MySQL no seu SQL | Use a forma do SQLite ou um ramo por banco (seção 10). |
| *Invalid session database handler ... Only "MySQLi" and "Postgre" are supported* | Você configurou sessões em banco de dados | Deixe `FileHandler` em `app/Config/Session.php` (seção 5). |
| *The PHP SQLite3 extension is not available on this server.* (PyroStudio) | O túnel não encontra a extensão `sqlite3` no servidor | Ative-a, como para o Ragnos (seção 2). |
| *Ya existe ... / Already exists* ao executar `ragnos:sqlite` | O arquivo já foi criado | Responda `s` à pergunta ou use `--force` (apaga os dados). |
| Um filtro de data não traz nada | Datas gravadas em outro formato (`04/12/2026`) | Grave-as como `AAAA-MM-DD`; os campos `date` do Ragnos já fazem isso. |

Se o erro não está na tabela, veja `writable/logs/`: o CodeIgniter guarda ali a consulta completa que falhou.

## 15. Testes

A suíte do Ragnos roda por padrão com **SQLite em memória**, por isso cada alteração no framework já é testada neste banco:

```bash
vendor/bin/phpunit --no-coverage
```

Além disso, no CI do Ragnos cada alteração cria o banco com `php spark ragnos:sqlite --demo` e percorre a demo no navegador sobre SQLite (dashboard, cadastros, buscas, formulários e relatórios).

## 16. O que o Ragnos não faz por você

Para que não haja surpresas:

- **Não transforma o SQLite em um servidor:** as escritas continuam indo uma de cada vez (seção 1).
- **Não traduz funções** do MySQL para o SQLite, exceto `CONCAT()`/`CONCAT_WS()` quando faltam (seção 10).
- **Não migra dados** entre bancos (seção 13).
- **Não criptografa o arquivo:** proteja-o com as permissões do sistema e mantenha-o fora de `public/`.
- **Não faz backup por você** (seção 11).

Todo o resto (grades, buscas, formulários, validações, relatórios, API, auditoria, mestre-detalhe e geradores `ragnos:make`) funciona igual aos outros bancos.
