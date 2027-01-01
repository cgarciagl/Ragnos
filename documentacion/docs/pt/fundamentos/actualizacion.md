# Atualizar o Ragnos para uma versão nova

O núcleo do Ragnos viaja **dentro do seu projeto** (`src/` e `public/assets/`), não em `vendor/`. Por isso, `composer update` atualiza o CodeIgniter e as demais dependências, mas **não** o Ragnos. Atualizar o Ragnos é um passo deliberado, e este guia o descreve.

## O que é do Ragnos e o que é seu

| Arquivos | De quem são | Ao atualizar |
| :--- | :--- | :--- |
| `src/` | Ragnos | É substituída por completo |
| `public/assets/` (exceto `js/custom.js` e `css/custom.css`) | Ragnos | É substituída |
| `public/assets/js/custom.js` e `css/custom.css` | Seus (`custom.js` também traz funções da demo) | Não são sobrescritos; o passo 5 mescla as novidades |
| Seus controladores, views e modelos em `app/` | Seus | Não são tocados |
| `app/Config/` (`Filters.php`, `Security.php`, `Routes.php`, `RagnosConfig.php`, `RagnosMenu.php`...), `app/Libraries/Passwords.php`, `app/Libraries/MenuBuilder.php`, `app/Services/Admin_aut.php`, `app/Controllers/Admin.php`, `Usuarios.php`, `Gruposdeusuarios.php`, `Searchusuarios.php`, `app/Views/template/`, `app/Views/admin/` (`login.php`, `inicio.php`, `perfil.php`, `busqueda.php`...), `app/Commands/`, `app/Language/*/Ragnos.php`, `app/Language/*/Admin.php` | Vêm com o Ragnos, mas vivem no seu `app/` | São mesclados: chegam as mudanças novas e as suas são conservadas (passo 5) |
| Demo Classicmodels: `app/Controllers/Tienda/`, `app/Views/tienda/`, `app/Views/admin/dashboard.php` e `ventas_por_pais.php`, `app/Models/Dashboard.php`, `app/Language/*/Demo.php` | Ragnos (demo) | Se você conserva a demo, são mesclados; se a excluiu, deixe-os de fora (passo 5) |
| `app/Database/Migrations/` | Ragnos | As novas chegam no passo 5 e são executadas no 7 |
| `ai/ragnos-guide.md`, `.cursor/rules/ragnos.mdc`, `.github/copilot-instructions.md` ([assistentes de IA](../herramientas/asistentes_ia.md)) | Ragnos | São substituídos |
| `AGENTS.md`, `CLAUDE.md` | Ambos | São substituídos; se você adicionou regras próprias, coloque-as de novo no final |
| `composer.json` | Seu, com as dependências do Ragnos | Não é mesclado; se o Ragnos subiu uma versão mínima, você a define com `composer require` |
| `tests/` | Ragnos (testes do framework e da demo) | É substituída se você roda o PHPUnit; conserve seus próprios testes |

## Procedimento

Funciona igual a partir da 1.0 e da 1.1. Para saber qual você tem, olhe `require` no seu `composer.json`: a 1.0 pede `"php": "^8.1"` e a 1.1, `"^8.2"`. Se você vem da 1.0, leia também [Se você vem da 1.0](#se-voce-vem-da-10).

!!! warning "No Windows, use o Git Bash"

    Execute os comandos deste guia no **Git Bash** (instalado com o Git para Windows). No PowerShell e no `cmd`, o Composer não recebe o `^`: `^4.7.7` vira `4.7.7` e o seu projeto fica preso nessa versão, sem as correções de segurança seguintes. A única diferença é o passo 4, porque o Git Bash não traz o `rsync`: ali estão os comandos para Windows.

1. **Faça backup**: *commit* de todo o projeto no Git e cópia do banco de dados e dos arquivos enviados ([Backups e recuperação](../avanzado/respaldos.md)). O passo 5 exige que não haja mudanças sem *commit*.

    O pacote da 1.1 não trazia `.gitignore`. Se o seu projeto não tem um, crie-o **antes** desse *commit* para não guardar suas senhas nem `vendor/`, usando o do Ragnos:

    ```bash
    curl -o .gitignore https://raw.githubusercontent.com/cgarciagl/Ragnos/main/.gitignore
    ```

    Se você já tem um, acrescente `public/assets/uploads/*` e as demais pastas para onde seus usuários enviam arquivos: assim nem o *commit* nem a volta à versão anterior mexem neles.

2. **Leia as notas da versão** em [GitHub Releases](https://github.com/cgarciagl/Ragnos/releases): elas indicam quais arquivos de `app/` mudaram e se há migrações.
3. **Baixe a versão nova em outra pasta** (nunca por cima do seu projeto):

    ```bash
    composer create-project --no-dev cgarciagl/ragnos:^2.0 /tmp/ragnos-novo
    ```

    Coloque a versão para a qual você está atualizando (aqui, `^2.0`): sem ela, o Composer baixa a última publicada no Packagist, que pode não ser a que você procura. No Windows use outra pasta, por exemplo `C:\temp\ragnos-novo`.

    Ou descompacte o ZIP da versão em outra pasta.

4. **Substitua o núcleo** a partir da raiz do seu projeto:

    ```bash
    rsync -a --delete /tmp/ragnos-novo/src/ src/
    rsync -a --exclude js/custom.js --exclude css/custom.css \
          /tmp/ragnos-novo/public/assets/ public/assets/
    ```

    No Windows, pelo PowerShell ou `cmd`, na raiz do seu projeto:

    ```bat
    robocopy C:\temp\ragnos-novo\src src /MIR
    robocopy C:\temp\ragnos-novo\public\assets public\assets /E /XF custom.js custom.css
    ```

    `/MIR` apaga de `src/` os arquivos que não existem mais na versão nova; copiar pelo Explorador os deixaria ali. Não use `/MIR` em `public/assets`: apagaria os arquivos que seus usuários enviaram.

    Copie também o `.htaccess` da raiz da versão nova. Se você já tinha um próprio, acrescente as regras dele ao seu.

5. **Mescle os arquivos compartilhados.** O Git consegue aplicar ao seu projeto só o que mudou entre a sua versão do Ragnos e a nova, sem perder o que você modificou.

    ![Mesclagem de três vias: o Git conserva as suas mudanças e acrescenta as do Ragnos](img/fusion_tres_vias.jpg)

    Coloque na primeira linha a versão que você tem e na segunda a nova:

    ```bash
    git fetch --no-tags --depth 1 https://github.com/cgarciagl/Ragnos \
        refs/tags/v1.1.0:refs/ragnos/anterior \
        refs/tags/v2.0.0:refs/ragnos/nova

    git diff --output=../ragnos.patch refs/ragnos/anterior refs/ragnos/nova -- \
        app public/assets/js/custom.js public/assets/css/custom.css

    git apply --3way --whitespace=nowarn ../ragnos.patch
    ```

    Inclui as migrações, os comandos, os idiomas e as telas novas. Onde você e a versão nova mudaram as mesmas linhas, o Git deixa um conflito. Para vê-los e resolvê-los:

    ```bash
    git diff --name-only --diff-filter=U               # arquivos com conflito
    git checkout --theirs app/Libraries/MenuBuilder.php  # ficar com o do Ragnos
    ```

    Ou abra o arquivo e decida entre as marcas `<<<<<<<` e `>>>>>>>`: em cima está o seu e embaixo o do Ragnos. Ao terminar, faça `git add` de cada arquivo resolvido. Os conflitos mais comuns são `app/Libraries/MenuBuilder.php` (se você adicionou entradas ao menu) e `app/Views/admin/login.php` (se colocou o seu logo ou os seus textos).

    `--theirs` troca **todo** o arquivo pelo do Ragnos. Não o use em `app/Config/`: você perderia a sua configuração. Resolva esses arquivos à mão.

    Confira se não resta nenhuma marca; este comando não deve mostrar nada:

    ```bash
    grep -rnE '^(<<<<<<<|>>>>>>>)' app public/assets/js/custom.js public/assets/css/custom.css
    ```

    !!! note "Se você excluiu arquivos do Ragnos (por exemplo, a demo)"

        `git apply` para com `does not exist in index` e não muda nada. Exclua esses caminhos no final do `git diff` e repita:

        ```bash
        git diff --output=../ragnos.patch refs/ragnos/anterior refs/ragnos/nova -- \
            app public/assets/js/custom.js public/assets/css/custom.css \
            ':!app/Controllers/Tienda' ':!app/Views/tienda'
        ```

    **Sem Git**, compare pasta por pasta com a versão nova e leve as mudanças à mão, seguindo as [notas por versão](#notas-por-versao). Você verá misturadas as suas mudanças e as do Ragnos:

    ```bash
    git diff --no-index app/Config /tmp/ragnos-novo/app/Config
    ```

    Repita com o resto da tabela e copie as migrações que você não tiver.

6. **Dependências**: da 1.1 para a 2.0, o mínimo do CodeIgniter subiu para a 4.7.7:

    ```bash
    composer require codeigniter4/framework:^4.7.7 -W
    composer update
    composer audit
    composer check-platform-reqs
    ```

    `composer update` põe em dia as demais bibliotecas e `composer audit` avisa se alguma tem falhas de segurança conhecidas. Não omita esses dois: um projeto instalado há tempos pode conservar versões com falhas, como a do `symfony/yaml` que a 1.0.0 trazia. `composer check-platform-reqs` confirma que o que foi instalado funciona com a sua versão do PHP: execute-o também no servidor, porque o `composer.json` do Ragnos escolhe os pacotes como se você tivesse PHP 8.4.

    Os dois primeiros comandos instalam também o PHPUnit e as demais ferramentas de desenvolvimento, mesmo que o seu projeto não as tivesse. Se você não as quer (em um servidor, por exemplo), use `composer require codeigniter4/framework:^4.7.7 -W --update-no-dev` e `composer update --no-dev`.

    O `composer.json` não entra na mesclagem do passo 5 de propósito: o Composer reordena a lista cada vez que você adiciona um pacote (Shield, por exemplo) e o Git marca isso como conflito. Não o substitua pelo do Ragnos, porque você perderia os seus pacotes. Para ver o que mudou entre outras duas versões: `git diff refs/ragnos/anterior refs/ragnos/nova -- composer.json`.
7. **Banco de dados**: `php spark migrate`.
8. **Teste**: `php spark ragnos:doctor` (revisa o `.env`, o banco de dados, as permissões de `writable/` e as migrações pendentes) e um percurso pelas telas críticas, procurando textos que apareçam como chave (`Admin.menu_home`, `Ragnos.Ragnos_...`) no lugar do texto. Se quiser rodar os testes, instale as dependências de desenvolvimento (`composer install`, sem `--no-dev`), copie `tests/` da versão nova e execute `vendor/bin/phpunit`. Teste também os seus próprios formulários, chamadas `POST` e integrações. Depois, *commit* e implantação ([Implantação](../avanzado/despliegue.md)).

## Voltar à versão anterior

**Antes do *commit* final**, a partir da raiz do projeto:

```bash
git reset --hard            # arquivos como no passo 1
git clean -fd app src       # remove os que a versão nova adicionou
composer install --no-dev   # volta o CodeIgniter à versão do seu composer.lock
```

`git clean` apaga também qualquer arquivo seu sem *commit* em `app/` e `src/`. **Não o use sobre `public/`**: ali estão os arquivos que seus usuários enviam, e ele os apagaria. Os arquivos novos que ficarem em `public/assets/` não atrapalham.

**Depois do *commit***, desfaça-o com outro, e o Composer volta as dependências:

```bash
git revert --no-edit HEAD   # ou o identificador do commit da atualização
composer install --no-dev
```

Nos dois casos, reinicie o PHP (`php-fpm` ou Apache): ele pode dar erro 500 enquanto conservar na memória o código novo. Os clientes da API precisam fazer login de novo.

**O banco de dados**, conforme o que tenha acontecido desde a atualização:

- **Já há dados novos que você quer conservar**: deixe-o como está. O Ragnos 1.1 funciona sobre um banco migrado para a 2.0, porque as migrações só adicionam colunas e tabelas. Leve em conta que a 1.1 não pede a verificação em duas etapas nem aplica as permissões editadas na tela.
- **Você quer o banco de antes**: carregue a sua cópia em um banco **vazio**, não por cima do atual ([como restaurá-la](../avanzado/respaldos.md#restaurar)). Por cima, a tabela `migrations` permanece e, quando você atualizar de novo, `php spark migrate` vai achar que não há nada a fazer. `ragnos:doctor` detecta esse caso.

## Notas por versão

### Da 1.1 para a 2.0

A versão 1.2 não foi publicada separadamente: tudo o que ela trazia vem na 2.0.

Se você fez a mesclagem do passo 5, os arquivos de `app/` desta lista já estão no seu projeto (o kit para assistentes de IA, esse sim, é copiado à parte): revise os avisos de CSRF, o menu e a demo, e leia o resto como resumo do que chegou. Se compara à mão, copie-os um por um.

- **CSRF e cabeçalhos seguros ativos por padrão.** Leve para o seu `app/Config/Filters.php` o alias `'csrf' => \Ragnos\Filters\RagnosCsrf::class`, `'csrf' => ['except' => ['admin/login']]` em `globals['before']` e `'secureheaders'` em `globals['after']`; em `app/Config/Security.php`, `$regenerate = false` e `$expires = 0`. Detalhes em [Configuração](configuracion.md#seguranca-csrf-e-cabecalhos-seguros). **Revise os seus próprios envios `POST`, porque sem token eles respondem 403**:
    - Formulários HTML escritos à mão: acrescente `<?= csrf_field() ?>` dentro de cada `<form method="post">` (`form_open()` o coloca sozinho).
    - `fetch()` ou `XMLHttpRequest` próprios: acrescente os cabeçalhos de `Ragnos.Http.csrfHeaders()`. `getObject()` e `getValue()` já os enviam.
    - Rotas que outro sistema chama sem sessão (*webhooks*, avisos de pagamento): acrescente-as à exceção, por exemplo `'csrf' => ['except' => ['admin/login', 'hooks/*']]`, e valide a assinatura ou a chave no controlador.
    - Para encontrá-los: `grep -rnE '<form|fetch\(|XMLHttpRequest' app/Views public/assets/js/custom.js`.
- **CodeIgniter 4.7.7 no mínimo.** As versões anteriores têm 13 avisos de segurança publicados (injeção de SQL, falsificação de sessões e filtros que podiam ser contornados, entre outros). Se a sua aplicação está atrás de um proxy reverso ou balanceador, acrescente em `$proxyIPs` (`app/Config/App.php`) **todos** os proxies de confiança: o CodeIgniter não aceita mais o IP declarado por um proxy que não esteja na lista, e a auditoria registraria o do proxy. As demais mudanças estão nas [notas do CodeIgniter 4.7.7](https://codeigniter4.github.io/userguide/changelogs/v4.7.7.html). Para verificar suas dependências a qualquer momento: `composer audit`.
- Suporte a PostgreSQL, SQLite, Oracle, Firebird e SQL Server (comandos `ragnos:sqlite`, `ragnos:oracle`, `ragnos:firebird` e `ragnos:sqlserver`, em `app/Commands/`).
- **As chaves de `addSearch` são verificadas ao salvar.** O formulário, a API e o MCP recusam uma chave que não existe ou que o usuário não pode ver no dataset relacionado (permissão de leitura e `_filters()`). Os registros que já tinham uma chave assim podem continuar sendo editados. Revise as integrações que enviam um valor como `0` para dizer "nenhum": agora elas devem enviá-lo vazio. Se você precisa de outra regra, redefina `_isSearchKeyVisible()` ([detalhe](../datasets/datasets.md#a-chave-e-verificada-ao-salvar)).
- **O relatório avançado tem um limite de 20.000 linhas.** Com mais, mostra um aviso que pede para restringir os filtros, no lugar do relatório. Se algum dos seus relatórios passa disso, aumente o limite no dataset dele com `$this->setReportLimit(50000)` (0 = sem limite, como antes). Também se aplica a `RDatasetReportGenerator::generateHTML()`. O aviso usa a chave `Ragnos_report_too_many` de `Language/{es,en}/Ragnos.php` ([detalhe](../avanzado/rendimiento.md#teto-do-relatorio-avancado)).
- Novo tipo de campo `multiselect`.
- **Banco de dados**: `php spark migrate` adiciona as colunas da verificação em duas etapas e as tabelas `gen_permisos` (permissões editáveis), `gen_filtros` (filtros salvos da grade) e `gen_chat_log` (uso do chat com IA) (as migrações não falham se elas já existem).
- **Textos de administração**: copie `app/Language/{es,en}/Admin.php` por completo (ou acrescente todas as chaves que faltarem; são mais de 160). O menu, a barra superior, o login, a tela inicial, o perfil e as telas novas abaixo tiram dali seus textos: sem elas, o menu mostra `Admin.menu_home` em todas as telas.
- **Interface traduzível**: compare `Views/template/` (`template_lte.php`, `template_lte_simple.php`, `topbar.php`), `Views/admin/login.php`, `inicio.php`, `busqueda.php` e `Controllers/Searchusuarios.php`: agora eles usam as chaves de `Admin.php` e o idioma da interface.
- **Permissões editáveis por grupo**: para a tela *Permissões por dataset*, copie `Controllers/Gruposdeusuarios.php`, `Views/admin/permisos.php` e as chaves `perm_*` de `Language/{es,en}/Admin.php`. Com CodeIgniter Shield, copie também `Controllers/Permisos.php`, `Views/admin/permisos_shield.php` e `$shieldAdminGroups` de `Config/RagnosConfig.php`.
- **Projetos com CodeIgniter Shield**: a mesclagem do passo 5 conserva a sua configuração do Shield (`Auth.php`, `AuthGroups.php`, suas rotas e `$csrfProtection = 'session'`). Se você copia `Config/Security.php` à mão, não perca esse `'session'`: sem ele, a tela de entrada do Shield para com um erro. Além disso:
    - `admin/login` agora leva à tela do Shield. Se para isso você tinha adicionado uma rota própria ou alterado `Controllers/Admin.php`, pode removê-la; se o passo 5 deixar um conflito em `login()`, fique com o do Ragnos.
    - *Meu perfil* e *Alterar senha* usam a conta do Shield. Antes mostravam, e alteravam, a de `gen_usuarios` que tivesse o mesmo número.
    - Uma conta suspensa ou não ativada perde o acesso mesmo com a sessão aberta.
    - O menu *Administração* não tem mais link para *Usuários*, que edita `gen_usuarios`. Se você ainda usa essa tela, ela continua em `/usuarios` e você pode adicioná-la em `Config/RagnosMenu.php`.
    - Revise `$allowRegistration` em `Config/Auth.php`: o Shield o traz como `true` e qualquer pessoa pode se cadastrar. Se você o quer aberto, acrescente `public bool $shieldPublicRegistration = true;` a `Config/RagnosConfig.php` para que `ragnos:doctor` não o marque como erro em produção ([detalhe](../avanzado/autenticacion_integrada.md#instalar-e-configurar-o-shield)).
    - Se compara à mão, os arquivos são `Controllers/Admin.php`, `Models/SystemSummary.php`, `Libraries/MenuBuilder.php`, `Views/admin/inicio.php` e a chave `shield_api_login` de `Language/{es,en}/Admin.php`.
- **Textos novos do framework**: leve para o seu `app/Language/{es,en}/Ragnos.php` as chaves novas (filtros, importação, ações em massa, grupos de campos, detalhes, acessibilidade `a11y_*` e `editor`). Se faltarem, essas telas mostram a chave no lugar do texto.
- **Os campos `hidden` não são mais oferecidos como filtro do relatório avançado.** Se você usava algum, acrescente a ele `'report' => true` ([detalhe](../avanzado/reportes_automaticos.md#quais-campos-aparecem-como-filtro)).
- **`$Ragnos_theme_color` agora pinta a interface.** Se você tinha colocado outro valor, verá a mudança; com `'primary'` tudo continua igual ([detalhe](configuracion.md#cor-da-interface)). Se compara à mão, leve as duas linhas de `Views/template/template_lte.php` que usam `ThemeColor::hex()`.
- **Restaurar registros excluídos** ([detalhe](../avanzado/auditlog.md#restaurar-um-registro-excluido)): além dos arquivos do explorador, copie as chaves `Ragnos_restore_*` de `Language/{es,en}/Ragnos.php`. Se o seu `_afterDelete()` recalcula algo, acrescente `_afterRestore()`. Se compara à mão, leve também os `_afterRestore()` de `Controllers/Usuarios.php` e `Controllers/Gruposdeusuarios.php`, e o `_afterDelete()` deste último: sem eles, um grupo restaurado perde as permissões que você ajustou.
- **Explorador de auditoria**: copie `Controllers/Auditoria.php`, `Views/admin/auditoria.php`, as chaves `audit_*` de `Language/{es,en}/Admin.php` e a entrada *Auditoria* de `Libraries/MenuBuilder.php`.
- **Português**: copie `app/Language/pt/` e acrescente `'pt'` a `$supportedLocales` em `app/Config/App.php`.
- **Limite de tentativas de senha**: está em `login()` de `Controllers/Admin.php`. Se compara à mão, leve também `Libraries/Passwords.php`, a chave `login_locked` de `Language/{es,en}/Admin.php` e as propriedades `$login*` de `Config/RagnosConfig.php` (sem elas valem os limites de fábrica). Um cliente da API agora pode receber um **429** ao fazer login.
- **Salvar, excluir, importar e as ações em massa não aceitam mais `GET`** (respondem 405). As telas e a API já usavam `POST`; revise só os seus próprios links para `/delete/<id>`.
- **Os campos `disabled` são protegidos no servidor, como os `readonly`.** Se o seu JavaScript habilita um campo com essa regra para que seja preenchido, tire a regra e desabilite o controle pelo JavaScript ([detalhe](../datasets/campos.md#7-campo-readonly)).
- **`oldValue()` em `_beforeUpdate()` e `_afterUpdate()` sai sempre do banco**, não do formulário. Em um campo `addSearch` é a chave (o formulário dava o texto) e um campo vazio é `null`: compare com `empty()`, não com `=== ''`.
- **`newValue()` em um campo `addSearch` é a chave**, também ao salvar pelo formulário (antes dava o texto visível, por exemplo `Jennings, Leslie` em vez de `1165`). Uma regra que consultava o banco com esse valor não encontrava nada e agora é aplicada. Se um hook seu compara `newValue()` com um texto, compare-o com a chave ou consulte o nome na tabela dele. Um hook que buscava a chave por conta própria com `getInputValue('Ragnos_id_campo')` continua funcionando.
- **Os métodos de `addBulkAction()` e os herdados do Ragnos dão 404 por URL.** Declare-os `protected`, a menos que também os use a partir de outra classe.
- **Trocar a senha encerra as demais sessões e anula o token da API.** Se compara à mão, leve as mudanças de `completeLogin()`, `sess()` e `cambiar_password()` de `Controllers/Admin.php` e as de `Controllers/Usuarios.php`.
- **O token da API expira em 30 dias e os que já existem deixam de valer ao atualizar.** As suas integrações devem fazer login de novo, e repetir isso quando a API responder 401. O prazo é `$apiTokenLifetime` de `Config/RagnosConfig.php` (0 = não expira; sem a propriedade valem os 30 dias). O banco guarda só a impressão digital do token: se você escrevia um à mão em `usu_token`, use `\Ragnos\Auth\ApiToken::issue($usuarioId)`; se o lia da sessão, ele não está mais ali ([detalhe](../avanzado/guia_modo_api.md#validade-do-token)). Se compara à mão, leve `login()` e `completeLogin()` de `Controllers/Admin.php`: sem essa mudança a API não aceita nenhum token.
- **O log de auditoria não guarda mais senhas, tokens nem segredos.** Os anteriores continuam ali até que você os limpe: copie `app/Commands/AuditRedact.php`, faça backup de `gen_audit_logs` e execute `php spark ragnos:audit-redact` ([detalhe](../avanzado/auditlog.md#senhas-tokens-e-segredos)).
- **As sessões abertas continuam abertas depois de atualizar.** Se você quer que todos entrem de novo, apague os arquivos `ci_session*` de `writable/session/` (ou esvazie a tabela `ci_sessions`, se guarda ali as sessões). As senhas não mudam, nem as antigas em MD5: elas são convertidas sozinhas no próximo login.
- **Os envios recusam arquivos SVG, HTML e XML**, porque o navegador poderia executar o conteúdo deles. Os que seus usuários já enviaram são conservados e seus registros podem ser editados, mas **continuam sendo abertos no navegador**: revise os que você não reconhecer com `find public -type f \( -name '*.svg' -o -name '*.htm*' -o -name '*.xml' \)`. Se um campo precisa de XML (notas fiscais eletrônicas, por exemplo), acrescente `'downloadExtensions' => ['xml']` à sua definição ([detalhe](../datasets/campos.md)).
- **A inclusão de usuários não propõe mais uma senha**: é preciso digitá-la, também pela API e pela importação. Se compara à mão, tire o `default` de `usu_pword` em `Controllers/Usuarios.php` e peça que a troquem aos usuários que tenham ficado com a proposta.
- **`.htaccess` na raiz do projeto**: copie-o da versão nova. No Apache ele impede baixar o `.env` e o código se o servidor apontar para o projeto e não para `public/`. Se você publica de propósito outra pasta do projeto, coloque nela seu próprio `.htaccess` com `RewriteEngine On`.
- **`arrayToCSVFile()`** antepõe um apóstrofo aos textos que começam como fórmula. Se um programa lê esse arquivo, acrescente `escapeFormulas: false` ([detalhe](../avanzado/helpers.md#arraytocsvfile)).
- **Verificação em duas etapas**: se você quer a tela e o login em duas etapas, leve para o seu `app/` as mudanças de `Controllers/Admin.php` (login, `verificar()` e `tfa_*()`), `Views/admin/verificar.php`, o cartão de `Views/admin/perfil.php`, as chaves `tfa_*` de `Language/{es,en}/Admin.php`, `$twoFactorRequiredGroups` em `Config/RagnosConfig.php` e, se quiser a ação para desativá-la, `Controllers/Usuarios.php`. (`public/assets/js/qrcode.js` já chega com o passo 4).
- **Comandos**: copie da versão nova `app/Commands/Doctor.php` (`ragnos:doctor`), `app/Commands/Mcp.php` (`ragnos:mcp`), `app/Commands/ShieldInstall.php` (`ragnos:shield`, configura o Shield com o cadastro fechado) e `app/Commands/MakeDataset.php` (chaves estrangeiras, `--menu` e `--from-spec`).
- **Chat com IA** (opcional, desligado): copie `Controllers/Chat.php`, `Commands/Chat.php`, as propriedades `$chat*` de `Config/RagnosConfig.php` e as duas linhas `view('Ragnos\Views\chat/...')` de `Views/template/topbar.php` e `template_lte.php` ([guia](../herramientas/chat.md)).
- **Menu declarativo**: copie `app/Config/RagnosMenu.php` e leve para o seu `app/Libraries/MenuBuilder.php` a leitura dessa configuração (se você não o personalizou, substitua-o). Se tinha adicionado entradas próprias, o mais simples é substituí-lo e passar as suas entradas para `RagnosMenu.php` (com `parent` para colocá-las em um submenu).
- **Demo Classicmodels**: se você a conserva, copie `Controllers/Tienda/` (inclui os novos `Tablero.php`, `Clientesordenes.php`, `Clientespagos.php` e `Proceso.php`), `Views/tienda/`, `Views/admin/dashboard.php` e `ventas_por_pais.php`, `Models/Dashboard.php`, `Language/{es,en}/Demo.php` e as entradas `clientesordenes` e `clientespagos` de `$Ragnos_openapi_controllers` em `Config/RagnosConfig.php`. O `MenuBuilder.php` novo tira de `Demo.php` os textos do menu da demo e tem link para o painel de vendas (`tienda/tablero`): sem esses arquivos você verá `Demo.menu_catalogs` e um erro 404. Atualize também `_productCodeOnSearch()` e `_OrdenesdetallesOnChange()` em `public/assets/js/custom.js`: com as anteriores, escolher um produto no detalhe de um pedido dá um erro de JavaScript e não preenche o preço.
- **Arquivos que não existem mais**: exclua `Controllers/Proceso.php` (a demo o moveu para `Controllers/Tienda/Proceso.php`) e `Controllers/Catalogos.php` (não era usado), a menos que você os tenha personalizado. Um controlador com o mesmo nome de uma pasta a encobre: com `Proceso.php` presente, `/proceso/tareas` dá 404 mesmo que `Proceso/Tareas.php` exista.
- **PostgreSQL e `database.default.schema`**: esta linha do `.env` não tinha efeito e a conexão usava sempre `public`. Com o `app/Config/Database.php` da 2.0 ela é aplicada: o Ragnos procura cada tabela primeiro nesse esquema e depois em `public`. Se você a tem escrita, confira se o valor está correto ou apague-a antes de atualizar.
- **Se você vai trocar de banco** (PostgreSQL, SQLite, Oracle, Firebird ou SQL Server): leve também `Libraries/Passwords.php`, as chaves novas de `Config/Database.php` (`foreignKeys`, `busyTimeout`, `trustServerCertificate`) e a versão nova da migração `WidenPasswordColumn`.
- **Kit para assistentes de IA**: copie `ai/`, `AGENTS.md`, `CLAUDE.md`, `.cursor/rules/ragnos.mdc` e `.github/copilot-instructions.md` (se você já tem um `AGENTS.md` próprio, acrescente suas regras no final do novo).
- Novidades que não exigem mudanças, porque vivem em `src/`: importar CSV/Excel (`setCanImport`), ações em massa (`setBulkActions`, `addBulkAction`), permissões por grupo e ação (`setPermissions`) e dashboards declarativos (`RDashboardController`).

#### Se você vem da 1.0

O procedimento é o mesmo; no passo 5 escreva `refs/tags/v1.0.2` como versão anterior (a 1.0.0, a 1.0.1 e a 1.0.2 têm o mesmo código em `app/` e `src/`). Além do que foi dito acima:

- **PHP 8.2 no mínimo**, porque a 1.0 aceitava 8.1. Confira com `php -v` no servidor antes de começar e troque `"php": "^8.1"` por `"^8.2"` no seu `composer.json`.
- **Se a sua API respondia `Undefined property: Config\Format::$jsonEncodeDepth`**, isso acontecia na 1.0 com o CodeIgniter 4.7. O passo 5 corrige; se compara à mão, acrescente `public int $jsonEncodeDepth = 512;` a `app/Config/Format.php`.
