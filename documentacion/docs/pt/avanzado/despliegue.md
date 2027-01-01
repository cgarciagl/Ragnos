# Guia de implantação (produção)

Este guia cobre os passos essenciais para levar a sua aplicação Ragnos de um ambiente de desenvolvimento local a um servidor de produção.

## 1. Configuração do ambiente

!!! danger "Importante"

    Em produção, você **nunca** deve executar a aplicação em modo `development`. Isso exporia informações sensíveis e deixaria a aplicação mais lenta.

1. Edite o arquivo `.env` no seu servidor.
2. Defina a variável de ambiente:

```ini
CI_ENVIRONMENT = production
```

Isso desativará a barra de depuração (debug toolbar), ocultará os erros detalhados do PHP na tela e ativará o cache de configurações.

## 2. Permissões do sistema de arquivos

Garanta que o usuário do servidor web (ex.: `www-data` no Apache/Nginx) tenha permissão de **escrita** na pasta `writable` e em todas as suas subpastas.

```bash
chmod -R 775 writable/
chown -R www-data:www-data writable/
```

As demais pastas (`app`, `src`, `vendor` e a pasta pública `public`) devem ser somente leitura para o servidor web por motivos de segurança, a menos que você tenha necessidades específicas.

## 3. Banco de dados

Atualize as credenciais de conexão no arquivo `.env`, apontando para o seu banco de dados de produção.

Garanta que `app.baseURL` esteja configurado corretamente com o domínio real (HTTPS recomendado).

```ini
app.baseURL = 'https://meu-sistema-producao.com/'
```

!!! note "Produção com Oracle"

    O servidor web precisa da extensão `oci8` com o Oracle Instant Client, que quase nenhuma hospedagem compartilhada oferece: use um servidor próprio, uma máquina virtual ou um contêiner (o guia do Oracle traz um `Dockerfile`). Em `hostname` vai o serviço de produção (`servidor:1521/servico`); com muito tráfego, ative o DRCP no Oracle e acrescente `:POOLED` no final. Dê ao usuário da aplicação só as permissões de que suas telas precisam. Para administrar o banco use o [PyroStudio](../herramientas/pyrostudio.md), que também se conecta ao Oracle, direto ou com seu túnel HTTP `tunnel/pyro_tunnel_oci.php` (usa a mesma extensão `oci8` que o Ragnos). SQL Developer e DBeaver são alternativas. Detalhes em [Ragnos com Oracle](oracle.md).

!!! note "Produção com Firebird"

    O servidor web precisa da extensão `pdo_firebird` (`php-interbase` no Linux; `fbclient.dll` no Windows) e do banco `.fdb` criado com `DEFAULT CHARACTER SET UTF8`. Para administrar o banco, a ferramenta recomendada é o [PyroStudio](../herramientas/pyrostudio.md), que se conecta direto, por SSH ou com o túnel HTTP `tunnel/pyro_tunnel_fb.php`. Como alternativas locais você pode usar `isql`, FlameRobin ou DBeaver. Detalhes em [Ragnos com Firebird](firebird.md).

!!! note "Produção com SQL Server"

    O servidor web precisa do driver **Microsoft ODBC Driver 17/18** e da extensão `sqlsrv` do PHP (`DBDriver = Ragnos\Database\SQLSRV`). Com o ODBC 18 e certificados autoassinados defina `encrypt = true` e `trustServerCertificate = true`; em produção com certificado válido (ou Azure SQL) deixe `trustServerCertificate = false`. Para administrar o banco, o [PyroStudio](../herramientas/pyrostudio.md) inclui o túnel HTTP `tunnel/pyro_tunnel_mssql.php`; você também pode usar SSMS, Azure Data Studio ou `sqlcmd`. Detalhes em [Ragnos com SQL Server](sqlserver.md).

### Migrações e credenciais

Execute as migrações pendentes em cada implantação. Entre outras coisas, elas ampliam a coluna de senhas para usar `password_hash()`:

```bash
php spark migrate
```

Antes de abrir o sistema, troque a senha de `admin` no menu do usuário → *Alterar senha* (pede a atual e pelo menos 8 caracteres).

!!! info "Senhas de versões anteriores"

    Se o seu banco vem de uma versão do Ragnos que guardava as senhas com md5, não é preciso redefini-las: cada usuário continua entrando com a sua senha e o Ragnos atualiza o hash para `password_hash()` nesse primeiro login (é preciso ter executado `php spark migrate`).

!!! success "Administre o banco de produção com o PyroStudio"

    Em uma hospedagem compartilhada a porta do MySQL quase nunca está aberta. O [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), o cliente de desktop do mesmo autor do Ragnos, se conecta por um **túnel HTTP**: você envia `tunnel/pyro_tunnel.php` junto com a sua aplicação e administra o banco por HTTPS, sem abrir portas. O túnel exige um token secreto de pelo menos 16 caracteres e, por padrão, só se conecta a bancos em `localhost`. Como ele não inicia o CodeIgniter, não lê o seu `.env`: o token vai dentro do arquivo (`$tunnelToken`) ou na variável de ambiente `PYRO_TUNNEL_TOKEN` do servidor. Marque a conexão com o ambiente *Produção* para que o Modo Seguro peça confirmação diante de instruções destrutivas, e use *Backup / restauração* para fazer um backup antes de cada implantação. O passo a passo está em [PyroStudio: o companheiro do Ragnos](../herramientas/pyrostudio.md#4-administrar-o-banco-de-producao-com-o-tunel-http).

    A sua aplicação usa PostgreSQL? O PyroStudio traz um túnel para esse banco: envie `tunnel/pyro_tunnel_pgsql.php` no lugar de `pyro_tunnel.php`. Esse túnel usa a extensão nativa **`pgsql`** do PHP, a mesma que o Ragnos usa, por isso não é preciso ativar mais nada. Outra opção, se você tem acesso SSH, é um túnel SSH (`ssh -L 5432:localhost:5432 usuario@servidor`). Mais detalhes em [Ragnos com PostgreSQL](postgresql.md).

    A sua aplicação usa SQLite? O PyroStudio também traz um túnel para esse banco: envie `tunnel/pyro_tunnel_sqlite.php` e administre o arquivo `.db` do servidor por HTTPS. Ele usa a mesma extensão `sqlite3` que o Ragnos, exige o mesmo token de pelo menos 16 caracteres, e o caminho absoluto do arquivo você digita na conexão do PyroStudio (o arquivo deve existir: o túnel nunca cria um vazio). Defina `PYRO_TUNNEL_SQLITE_DIR` com a pasta `writable/` para que ele só aceite arquivos dentro dela. Lembre-se de que o arquivo deve ficar fora de `public/` (por exemplo em `writable/`) e de que o usuário do servidor web precisa de permissão de escrita no arquivo e na pasta dele. Mais detalhes em [Ragnos com SQLite](sqlite.md).

## 4. Pasta pública e servidor web

Aponte o *Document Root* do servidor para a pasta pública do Ragnos (`public`). Se a sua hospedagem exige outro nome (`content`, `public_html`, `www`), renomeie-a e atualize `$publicDirectory` em `app/Config/Paths.php`; consulte [Configuração](../fundamentos/configuracion.md#pasta-publica-public).

Se você não pode escolher a pasta raiz e descompacta o projeto completo dentro de `public_html`, o `.htaccess` da raiz do projeto impede que o Apache entregue o `.env`, o banco SQLite ou o código. Não o apague. O Nginx não o lê: ali `root` tem que apontar para a pasta pública.

Desative o Auto Routing (`$autoRoute = false`). O Ragnos não precisa dele: ele registrará rotas explícitas só para as suas ações e os métodos que você declarar, com as mesmas URLs. Consulte [Trabalhar sem Auto Routing](../fundamentos/configuracion.md#trabalhar-sem-auto-routing-rotas-explicitas).

## 5. Remover arquivos de desenvolvimento

Recomenda-se não enviar arquivos desnecessários ao servidor de produção:

- Testes (`tests/`)
- Arquivos do git (`.git/`, `.gitignore`)
- Documentação interna (`documentacion/`)
- Arquivos SQL de exemplos (`sampledatabase/`)

## 6. Backups

Agende desde o primeiro dia um backup do banco **e** dos arquivos enviados: [Backups e recuperação](respaldos.md) traz o script e os passos para restaurar.

## 7. Atualizar o Ragnos mais adiante

O núcleo do Ragnos vive no seu projeto (`src/`), por isso o `composer update` não o atualiza. Siga o guia [Atualizar o Ragnos](../fundamentos/actualizacion.md). Antes de ir para produção, confirme também que os filtros `csrf` e `secureheaders` estão ativos em `app/Config/Filters.php` ([Configuração](../fundamentos/configuracion.md#seguranca-csrf-e-cabecalhos-seguros)).

!!! tip "Revisão final com `ragnos:doctor`"

    No servidor, execute `php spark ragnos:doctor`. Em produção não deve restar nenhum ✘. Se `CI_ENVIRONMENT = production` ou `app.baseURL` é um endereço público, o doctor é mais rigoroso e aponta como erro:

    - a senha de exemplo de `admin`;
    - `CI_ENVIRONMENT` diferente de `production` em um endereço público;
    - um `.env`, um `.git`, um `composer.lock` ou um banco SQLite que o servidor web entregue a qualquer pessoa (ele os pede por HTTP para conferir).

    Também avisa se o site não usa `https`, se falta `cookie.secure = true` e se o login não limita as tentativas de senha. O comando sai com código 1 se há erros, por isso você pode usá-lo no seu script de implantação ou no CI; com `--json` entrega o resultado em JSON.

## Solução de problemas comuns

**Erro 404 em todas as páginas, menos na inicial:**
Costuma ser um problema de configuração do servidor web (Apache/Nginx), que não está redirecionando as requisições para `index.php`.
Confira se o arquivo `.htaccess` da pasta pública (`public/.htaccess`) está presente e se o módulo `mod_rewrite` está ativo no Apache.

**Página em branco ou erro 500:**
Verifique os logs em `writable/logs/` para ver o erro real, já que em modo produção eles não são mostrados na tela.
