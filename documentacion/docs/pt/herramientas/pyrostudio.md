# PyroStudio: o companheiro do Ragnos

O [**PyroStudio**](https://github.com/cgarciagl/PyroStudio) é o cliente de bancos de dados para desktop criado pelo mesmo autor do Ragnos. O Ragnos gera a aplicação; o PyroStudio deixa você ver e cuidar do banco que há por trás, do seu computador de desenvolvimento até o servidor de produção.

Juntos são o começo de um **ecossistema de desenvolvimento** do mesmo autor: o Ragnos para construir a aplicação e o PyroStudio para projetar, consultar, proteger e implantar seu banco de dados. Hoje são dois projetos independentes que se usam lado a lado, e a ideia é que se integrem cada vez mais.

É software livre (licença MIT), nativo e leve: é feito com Tauri v2 (Rust) e React, sem Electron nem Java, e funciona no Windows, macOS e Linux. Sua interface está em espanhol, inglês e português.

![Editor SQL do PyroStudio com os resultados de uma consulta](img/editor-sql.jpg)

## 1. Por que combina com o Ragnos

```
   Seu computador                            Servidor (hospedagem compartilhada)

   PyroStudio ───── HTTPS ─────────────────► public/pyro_tunnel.php
       │                                          │  só localhost (por padrão)
       │ TCP direto / SSH                         ▼
       ▼                                     MariaDB / MySQL do seu app Ragnos
   MariaDB local (desenvolvimento)
```

- **Os mesmos bancos que o Ragnos.** MariaDB, MySQL, SQLite, **PostgreSQL**, **Oracle**, **Firebird** e **SQL Server**.
- **Produção sem abrir portas.** Em uma hospedagem compartilhada a porta do MySQL quase nunca está aberta. O PyroStudio se conecta por um **túnel HTTP em PHP**: você envia um arquivo junto com a sua aplicação e administra o banco por HTTPS.
- **Cuida do banco de produção.** Seu **Modo Seguro** intercepta instruções destrutivas, e as conexões marcadas como *Produção* mostram alertas reforçados.
- **Backups em dois cliques.** Útil para carregar os scripts do Ragnos e para fazer um backup antes de cada implantação.

## 2. Bancos e formas de conexão

| Banco | Conexão direta | Túnel SSH | Túnel HTTP (PHP) |
| :--- | :--- | :--- | :--- |
| MariaDB / MySQL | Sim (TCP) | Sim | `tunnel/pyro_tunnel.php` (extensão `mysqli`) |
| SQLite | Sim (arquivo local) | Não se aplica | `tunnel/pyro_tunnel_sqlite.php` (extensão `sqlite3`) |
| PostgreSQL | Sim (TCP) | Sim | `tunnel/pyro_tunnel_pgsql.php` (extensão `pgsql`) |
| Oracle | Sim (TCP) | Sim | `tunnel/pyro_tunnel_oci.php` (extensão `oci8`) |
| Firebird | Sim (TCP) | Sim | `tunnel/pyro_tunnel_fb.php` (extensão `pdo_firebird`) |
| SQL Server | Sim (TCP) | Sim | `tunnel/pyro_tunnel_mssql.php` |

- **Conexão direta:** servidor, porta, usuário, senha e banco. É a que você usa em desenvolvimento, com o seu MariaDB local ou com `writable/ragnos.db` se trabalha com SQLite.
- **Túnel SSH:** encaminha a porta através de um servidor SSH usando o OpenSSH instalado no seu sistema.
- **Túnel HTTP:** para servidores aos quais você só chega pela web. Nós o vemos na seção 4.

**Oracle.** O PyroStudio também se conecta ao Oracle, direto ou por seu túnel `pyro_tunnel_oci.php`, por isso você administra com a mesma ferramenta os bancos do Ragnos no Oracle, inclusive os esquemas de sistemas que já existem. O que o Ragnos precisa do seu lado (Instant Client, `oci8`, `.env`) está em [Ragnos com Oracle](../avanzado/oracle.md).

**Firebird.** O PyroStudio também se conecta ao Firebird 4.0 e 5.0 (dialeto 3), direto, por SSH ou por seu túnel HTTP `tunnel/pyro_tunnel_fb.php`. A conexão direta não precisa de `fbclient`, e os backups usam `gbak`. O que o Ragnos precisa do seu lado (`pdo_firebird`, banco em `UTF8`, `.env`) está em [Ragnos com Firebird](../avanzado/firebird.md).

**SQL Server.** O PyroStudio também se conecta ao SQL Server, direto ou por seu túnel HTTP `tunnel/pyro_tunnel_mssql.php`. O que o Ragnos precisa do seu lado (`sqlsrv`, ODBC Driver 17/18, `.env`) está em [Ragnos com SQL Server](../avanzado/sqlserver.md).

Versões de banco que o PyroStudio declara compatíveis: MariaDB 10.3 ou superior, MySQL 5.7 ou superior, PostgreSQL 13 ou superior, Oracle 12.2 ou superior, Firebird 4.0 e 5.0, e arquivos SQLite 3 (`.db`, `.sqlite`, `.sqlite3`, `.db3`).

## 3. Instalação

Baixe o instalador do seu sistema em [Releases](https://github.com/cgarciagl/PyroStudio/releases):

- **Windows 10 (1809+) e 11:** instalador `.exe`, instalador `.msi` ou executável portátil. Exige o Microsoft Edge WebView2, que já vem no Windows 11 e quase sempre no Windows 10; os instaladores o acrescentam se falta.
- **macOS 11 ou superior:** `.dmg` universal (Apple Silicon e Intel).
- **Linux:** `AppImage` ou `.deb` (precisa do WebKitGTK 4.1).

!!! warning "Primeira execução: binários sem assinatura comercial"

    Os binários são gerados no GitHub Actions sem certificado comercial de assinatura, por isso o sistema pode advertir você na primeira vez.

    - **macOS:** se ele diz que o app “está danificado”, execute `xattr -cr "/Applications/Pyro Studio.app"` ou use *Ajustes do Sistema → Privacidade e Segurança → Abrir Mesmo Assim*.
    - **Windows:** no SmartScreen clique em *Mais informações → Executar assim mesmo*.
    - **Linux:** à AppImage só é preciso dar permissão de execução (`chmod +x`).

Quer vê-lo antes de conectar o seu banco? Na tela inicial, o botão **Testar a demo** cria um banco SQLite de exemplo (uma loja) na pasta de dados do app.

## 4. Administrar o banco de produção com o túnel HTTP

O túnel é um único arquivo PHP que é executado no seu servidor, junto com a sua aplicação Ragnos. O PyroStudio lhe envia as consultas por HTTPS e o script as executa no banco local do servidor.

```
PyroStudio ── HTTPS + token ──► https://seu-dominio/pyro_tunnel.php
                                    │ token válido? servidor e porta permitidos?
                                    ▼
                               mysqli ──► MariaDB/MySQL (localhost:3306)
```

### Passo a passo (MariaDB / MySQL)

1. **Obtenha o script.** No PyroStudio abra *Configurações* (`Ctrl+,`) → *Túnel HTTP* → *Scripts PHP para o seu servidor* e clique em *Salvar…* ao lado de `pyro_tunnel.php`. Ele salva a versão incluída no seu PyroStudio e deixa você escrever o token dentro do arquivo. Também está na pasta `tunnel/` do repositório, e o formulário de conexão tem um botão para salvar o script.
2. **Defina o token.** O túnel recusa tudo se não tem um token de pelo menos 16 caracteres. Clique em *Gerar token* na conexão e ponha-o no servidor de uma de duas formas: dentro do arquivo (`$tunnelToken = '...';`, o que faz o passo anterior) ou como variável de ambiente `PYRO_TUNNEL_TOKEN` do servidor web.
3. **Envie-o para a pasta pública** da sua aplicação (`public/`, ou o nome que a sua hospedagem use). O `.htaccess` do Ragnos serve diretamente os arquivos que existem, por isso a URL fica como `https://seu-dominio/pyro_tunnel.php`.
4. **Crie a conexão** no PyroStudio: tipo *Túnel HTTP*, a URL do script, o token, e o usuário e a senha do MySQL da sua aplicação (os mesmos do seu `.env`). Marque-a com o ambiente *Produção*.
5. **Teste e conecte.** A senha é guardada criptografada (AES-256-GCM) no seu computador, nunca em texto puro.

!!! warning "O `.env` do Ragnos não configura o túnel"

    O túnel é um script independente: não inicia o CodeIgniter, por isso não lê o `.env` da sua aplicação. É por isso que o token vai dentro do arquivo ou em uma variável de ambiente real do servidor (por exemplo, a que você configurar no painel da sua hospedagem).

### Segurança por padrão

- **Token obrigatório.** Sem token válido, nenhuma requisição passa. Após 5 tokens incorretos de um IP em 5 minutos, ele é bloqueado temporariamente (HTTP 429).
- **Só `localhost` por padrão**, que é justamente o caso de uma hospedagem compartilhada. Se o banco está em outro servidor, acrescente-o a `PYRO_TUNNEL_ALLOWED_DB_HOSTS`. Só são permitidas as portas 3306 e 3307, a menos que você defina `PYRO_TUNNEL_ALLOWED_DB_PORTS`.
- **Use HTTPS** e **retire o arquivo** do servidor quando não precisar dele.

A tabela completa de variáveis `PYRO_TUNNEL_*` está no [SECURITY.md do PyroStudio](https://github.com/cgarciagl/PyroStudio/blob/main/SECURITY.md).

### SQLite, PostgreSQL, Oracle, Firebird e SQL Server

- **SQLite:** envie `tunnel/pyro_tunnel_sqlite.php`. Usa a mesma extensão `sqlite3` que o Ragnos; o caminho absoluto do arquivo você digita na conexão e o arquivo deve existir (o túnel nunca cria um vazio). Com `PYRO_TUNNEL_SQLITE_DIR` você limita os arquivos à pasta `writable/`. Detalhes em [Ragnos com SQLite](../avanzado/sqlite.md).
- **PostgreSQL:** envie `tunnel/pyro_tunnel_pgsql.php`. Usa a extensão nativa `pgsql` do PHP, a mesma que o Ragnos usa, por isso não é preciso ativar mais nada. Detalhes em [Ragnos com PostgreSQL](../avanzado/postgresql.md).
- **Oracle:** envie `tunnel/pyro_tunnel_oci.php`. Usa a extensão `oci8` do PHP, a mesma que o Ragnos usa, por isso se a sua aplicação já funciona no servidor não é preciso instalar mais nada. Tem as mesmas proteções que `pyro_tunnel.php` (token de pelo menos 16 caracteres, só `localhost` por padrão, bloqueio de IP após falhas repetidas) e responde no mesmo formato. Por padrão só permite a porta 1521, a habitual do Oracle; como o banco Oracle quase nunca está no mesmo servidor, acrescente o servidor dele a `PYRO_TUNNEL_ALLOWED_DB_HOSTS`. Detalhes em [Ragnos com Oracle](../avanzado/oracle.md).
- **Firebird:** envie `tunnel/pyro_tunnel_fb.php`. Usa a extensão `pdo_firebird`, a mesma que o Ragnos usa, e tem as mesmas proteções que os outros túneis. Por padrão só permite a porta 3050, a habitual do Firebird. Detalhes em [Ragnos com Firebird](../avanzado/firebird.md).
- **SQL Server:** envie `tunnel/pyro_tunnel_mssql.php`. Segue o mesmo esquema de token e proteções que os demais túneis HTTP do PyroStudio para administrar instâncias de SQL Server atrás de um firewall (porta 1433). Detalhes de configuração em [Ragnos com SQL Server](../avanzado/sqlserver.md).

## 5. Modo Seguro e ambiente de produção

![Modo Seguro do PyroStudio barrando um DELETE sem WHERE](img/modo-seguro.jpg)

O Modo Seguro analisa cada instrução antes de enviá-la. Detecta `DELETE` ou `UPDATE` sem `WHERE`, `DROP`, `TRUNCATE` e instruções destrutivas escondidas depois de um ponto e vírgula; calcula quantas linhas seriam afetadas e pede confirmação explícita. Em uma conexão marcada como *Produção* a interface reforça os alertas.

É uma rede de segurança contra distrações, não um substituto das permissões: o usuário do banco de dados da sua aplicação deve ter só os privilégios de que precisa (veja [Implantação](../avanzado/despliegue.md)).

## 6. Gere os seus datasets no PyroStudio

É o ponto em que as duas ferramentas se dão as mãos. No PyroStudio, um clique direito sobre qualquer tabela abre **Gerar dataset Ragnos...**: o PyroStudio lê a tabela e escreve uma *spec de dataset* (um arquivo JSON), e o Ragnos a converte no controlador com `php spark ragnos:make --from-spec`. Funciona com MariaDB/MySQL, PostgreSQL e SQLite, por conexão direta, SSH ou túnel HTTP.

O PyroStudio nunca escreve PHP: só descreve o dataset. Por isso o controlador sempre sai com as convenções da versão do Ragnos que você tem instalada, e o arquivo JSON nunca leva dados da conexão (servidor, usuário, senha nem túnel).

![Menu de contexto de uma tabela no PyroStudio com a opção Gerar dataset Ragnos](img/ragnos-dataset-menu.jpg)

O diálogo abre já preenchido a partir do esquema da tabela, com a mesma tradução de colunas que `ragnos:make` usa (veja [Mapeamento inteligente de tipos](../fundamentos/plantilla.md#mapeo-inteligente-de-tipos)). Você ajusta o que quiser:

- **Dataset:** caminho do controlador (por exemplo `Loja/Produtos`), título e chave primária.
- **Campos do formulário:** quais colunas entram, com seu rótulo, tipo e regras do CodeIgniter. As chaves estrangeiras viram uma *busca* (`addSearch()`), e você pode indicar o dataset da outra tabela (`Loja/Linhas`).
- **Grade, ordem inicial, permissões e menu:** as colunas da tabela, o campo de ordenação, quem pode inserir, editar, excluir ou importar, e uma entrada opcional no menu.

![Diálogo Gerar dataset Ragnos com os campos de products](img/ragnos-dataset-dialogo.jpg)

Enquanto você edita, o PyroStudio valida a spec com o JSON Schema do Ragnos. Cada problema aparece com seu caminho (`controller`, `fields[2].rules`) e você não pode salvar nem copiar até que a spec seja válida, por isso ao Ragnos só chegam arquivos corretos.

![Erros de validação com seu caminho na spec](img/ragnos-dataset-validacion.jpg)

Quando ela está pronta, clique em **Salvar .json** (ou **Copiar JSON**) e execute na pasta do seu projeto o comando que o diálogo mostra:

```bash
php spark ragnos:make --from-spec=produtos.json --dry-run   # valida e mostra o PHP sem escrever nada
php spark ragnos:make --from-spec=produtos.json             # cria o controlador (e a entrada do menu)
```

Se você escolhe no diálogo a pasta do seu projeto Ragnos (a que tem `spark`), **Pré-visualizar** executa o comando com `--dry-run` e **Criar** o executa de verdade, sem sair do PyroStudio. Você precisa do PHP instalado.

![O dataset Produtos gerado, funcionando no Ragnos](img/ragnos-dataset-resultado.jpg)

Conferimos com todas as tabelas da demo `classicmodels`: cada spec que o PyroStudio gera passa na validação do Ragnos e produz um dataset que lista, abre e salva registros. O formato da spec está documentado em [A partir de uma spec JSON](../fundamentos/plantilla.md#4-a-partir-de-uma-spec-json-from-spec) e no [guia do PyroStudio](https://github.com/cgarciagl/PyroStudio/blob/main/docs/RAGNOS.es.md) (em espanhol).

## 7. Fluxos de trabalho com o Ragnos

**Carregar os scripts do Ragnos.** Crie o banco vazio, escolha-o no explorador → *Ferramentas* → *Backup / restauração* → aba *Restaurar* → *Banco existente*, e escolha primeiro `sampledatabase/ragnos_base.sql` e depois `sampledatabase/demo_classicmodels.sql` (veja [Instalação](../fundamentos/instalacion.md)).

**Fazer backup antes de implantar.** Com a conexão de produção aberta, use *Backup / restauração* → *Backup* para obter um dump `.sql` antes de executar `php spark migrate`.

**Entender a estrutura.** O *Diagrama ER* desenha as tabelas e relações do banco, útil para decidir os campos de busca e as relações dos seus datasets.

**Diagnosticar consultas lentas.** O plano *EXPLAIN* visual e o *Assistente de índices* ajudam você com os cadastros grandes; o assistente só propõe o `ALTER TABLE`, nunca o executa sozinho.

**Passar dados entre bancos.** O assistente de *Migração e transferência* copia tabelas e dados entre conexões, com tradução de tipos entre MariaDB/MySQL e SQLite.

## 8. Outras funções

- Grade de dados com edição direta, filtros e exportação e importação com o Excel.
- Editor SQL com histórico, consultas salvas, autocompletar e gráficos a partir dos resultados.
- Desenho de tabelas com pré-visualização do DDL.
- Paleta de comandos (`Ctrl+P`) e busca no esquema (`Ctrl+K`).
- Em MariaDB/MySQL: painel de controle com métricas do servidor ao vivo, inspetor de bloqueios, visor do `slow_log`, diferenças de esquema e comparação de dados entre tabelas.
- Assistentes de IA opcionais (Gemini, OpenAI, Anthropic, OpenRouter, Ollama ou um endpoint compatível), com um *Modo privado* que os restringe a modelos locais.

Algumas funções dependem do banco: no SQLite não há usuários, rotinas nem lista de processos, e a interface oculta o que o banco não aceita. A lista completa e atualizada está no [README do PyroStudio](https://github.com/cgarciagl/PyroStudio/blob/main/README.md) (em inglês).
