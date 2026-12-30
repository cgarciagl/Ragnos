# Upgrading Ragnos to a New Version

The Ragnos core travels **inside your project** (`src/` and `public/assets/`), not in `vendor/`. That is why `composer update` updates CodeIgniter and the other dependencies, but **not** Ragnos. Upgrading Ragnos is a deliberate step, and this guide describes it.

## What Belongs to Ragnos and What Belongs to You

| Files | Owner | When upgrading |
| :--- | :--- | :--- |
| `src/` | Ragnos | Replaced entirely |
| `public/assets/` (except `js/custom.js` and `css/custom.css`) | Ragnos | Replaced |
| `public/assets/js/custom.js` and `css/custom.css` | You (`custom.js` also ships demo functions) | Not overwritten; step 5 merges what is new |
| Your controllers, views, and models in `app/` | You | Left alone |
| `app/Config/` (`Filters.php`, `Security.php`, `Routes.php`, `RagnosConfig.php`, `RagnosMenu.php`...), `app/Libraries/Passwords.php`, `app/Libraries/MenuBuilder.php`, `app/Services/Admin_aut.php`, `app/Controllers/Admin.php`, `Usuarios.php`, `Gruposdeusuarios.php`, `Searchusuarios.php`, `app/Views/template/`, `app/Views/admin/` (`login.php`, `inicio.php`, `perfil.php`, `busqueda.php`...), `app/Commands/`, `app/Language/*/Ragnos.php`, `app/Language/*/Admin.php` | Shipped with Ragnos but living in your `app/` | Merged: the new changes arrive and yours are kept (step 5) |
| Classicmodels demo: `app/Controllers/Tienda/`, `app/Views/tienda/`, `app/Views/admin/dashboard.php` and `ventas_por_pais.php`, `app/Models/Dashboard.php`, `app/Language/*/Demo.php` | Ragnos (demo) | Merged if you keep the demo; exclude them if you deleted it (step 5) |
| `app/Database/Migrations/` | Ragnos | New ones arrive in step 5 and run in step 7 |
| `ai/ragnos-guide.md`, `.cursor/rules/ragnos.mdc`, `.github/copilot-instructions.md` ([AI assistants](../herramientas/asistentes_ia.md)) | Ragnos | Replaced |
| `AGENTS.md`, `CLAUDE.md` | Both | Replaced; if you added your own rules, add them back at the end |
| `composer.json` | Yours, with the Ragnos dependencies | Not merged; if Ragnos raised a minimum version, you set it with `composer require` |
| `tests/` | Ragnos (framework and demo tests) | Replaced if you run PHPUnit; keep your own tests |

## Procedure

It works the same from 1.0 and from 1.1. To find out which one you have, look at `require` in your `composer.json`: 1.0 asks for `"php": "^8.1"` and 1.1 for `"^8.2"`. If you come from 1.0, also read [If you come from 1.0](#if-you-come-from-10).

!!! warning "On Windows, use Git Bash"

    Run the commands in this guide in **Git Bash** (it is installed with Git for Windows). In PowerShell and `cmd`, Composer does not receive the `^`: `^4.7.7` becomes `4.7.7` and your project stays pinned to that version, without the security patches that follow. The only difference is step 4, because Git Bash does not include `rsync`: the Windows commands are there.

1. **Back up**: commit the whole project to Git and copy the database and the uploaded files ([Backup and Recovery](../avanzado/respaldos.md)). Step 5 needs a project with no uncommitted changes.

    The 1.1 package did not include a `.gitignore`. If your project doesn't have one, create it **before** that commit so you don't store your passwords or `vendor/` using the one from Ragnos:

    ```bash
    curl -o .gitignore https://raw.githubusercontent.com/cgarciagl/Ragnos/main/.gitignore
    ```

    If you already have one, add `public/assets/uploads/*` and any other folder your users upload files to: that way neither the commit nor going back touches them.

2. **Read the release notes** on [GitHub Releases](https://github.com/cgarciagl/Ragnos/releases): they list which `app/` files changed and whether there are migrations.
3. **Download the new version into another folder** (never on top of your project):

    ```bash
    composer create-project --no-dev cgarciagl/ragnos:^2.0 /tmp/ragnos-new
    ```

    Put the version you are upgrading to (here, `^2.0`): without it, Composer downloads the latest one published on Packagist, which may not be the one you want. On Windows use another folder, for example `C:\temp\ragnos-new`.

    Or unzip the release ZIP into another folder.

4. **Replace the core** from the root of your project:

    ```bash
    rsync -a --delete /tmp/ragnos-new/src/ src/
    rsync -a --exclude js/custom.js --exclude css/custom.css \
          /tmp/ragnos-new/public/assets/ public/assets/
    ```

    On Windows, from PowerShell or `cmd`, in the root of your project:

    ```bat
    robocopy C:\temp\ragnos-new\src src /MIR
    robocopy C:\temp\ragnos-new\public\assets public\assets /E /XF custom.js custom.css
    ```

    `/MIR` deletes from `src/` the files that no longer exist in the new version; copying with Explorer would leave them there. Do not use `/MIR` on `public/assets`: it would delete the files your users uploaded.

    Also copy the new version's root `.htaccess`. If you already had your own, add its rules to yours.

5. **Merge the shared files.** Git can apply to your project only what changed between your Ragnos version and the new one, without losing what you modified.

    ![Three-way merge: Git keeps your changes and adds those of Ragnos](img/fusion_tres_vias.jpg)

    Put the version you have in the first line and the new one in the second:

    ```bash
    git fetch --no-tags --depth 1 https://github.com/cgarciagl/Ragnos \
        refs/tags/v1.1.0:refs/ragnos/old \
        refs/tags/v2.0.0:refs/ragnos/new

    git diff --output=../ragnos.patch refs/ragnos/old refs/ragnos/new -- \
        app public/assets/js/custom.js public/assets/css/custom.css

    git apply --3way --whitespace=nowarn ../ragnos.patch
    ```

    This includes the new migrations, commands, languages and screens. Where you and the new version changed the same lines, Git leaves a conflict. To see and resolve them:

    ```bash
    git diff --name-only --diff-filter=U               # files with conflicts
    git checkout --theirs app/Libraries/MenuBuilder.php  # keep the Ragnos one
    ```

    Or open the file and decide between the `<<<<<<<` and `>>>>>>>` marks: yours is above and the Ragnos one below. When you finish, `git add` each resolved file. The most common conflicts are `app/Libraries/MenuBuilder.php` (if you added menu entries) and `app/Views/admin/login.php` (if you put in your logo or your texts).

    `--theirs` replaces the **whole** file with the Ragnos one. Don't use it in `app/Config/`: you would lose your settings. Resolve those files by hand.

    Check that no marks are left; this command must show nothing:

    ```bash
    grep -rnE '^(<<<<<<<|>>>>>>>)' app public/assets/js/custom.js public/assets/css/custom.css
    ```

    !!! note "If you deleted Ragnos files (for example, the demo)"

        `git apply` stops with `does not exist in index` and changes nothing. Exclude those paths at the end of `git diff` and repeat:

        ```bash
        git diff --output=../ragnos.patch refs/ragnos/old refs/ragnos/new -- \
            app public/assets/js/custom.js public/assets/css/custom.css \
            ':!app/Controllers/Tienda' ':!app/Views/tienda'
        ```

    **Without Git**, compare folder by folder against the new version and bring the changes over by hand, following the [version notes](#version-notes). You will see your changes mixed with those of Ragnos:

    ```bash
    git diff --no-index app/Config /tmp/ragnos-new/app/Config
    ```

    Repeat for the rest of the table and copy any migrations you don't have.

6. **Dependencies**: from 1.1 to 2.0, the minimum CodeIgniter version went up to 4.7.7:

    ```bash
    composer require codeigniter4/framework:^4.7.7 -W
    composer update
    composer audit
    composer check-platform-reqs
    ```

    `composer update` brings the other libraries up to date and `composer audit` warns you if any has known security flaws. Do not skip these two: a project installed a while ago may keep flawed versions, such as the `symfony/yaml` that came with 1.0.0. `composer check-platform-reqs` confirms that what was installed works with your PHP version: run it on the server too, because Ragnos's `composer.json` picks packages as if you had PHP 8.4.

    The first two commands also install PHPUnit and the other development tools, even if your project didn't have them. If you don't want them (on a server, for instance), use `composer require codeigniter4/framework:^4.7.7 -W --update-no-dev` and `composer update --no-dev`.

    `composer.json` is left out of the merge in step 5 on purpose: Composer reorders the list every time you add a package (Shield, for instance) and Git reports it as a conflict. Don't replace it with the Ragnos one, because you would lose your packages. To see what changed between two other versions: `git diff refs/ragnos/old refs/ragnos/new -- composer.json`.
7. **Database**: `php spark migrate`.
8. **Test**: `php spark ragnos:doctor` (checks `.env`, the database, `writable/` permissions and pending migrations) and a walk through the critical screens, looking for texts that show up as a key (`Admin.menu_home`, `Ragnos.Ragnos_...`) instead of the text. To run the tests, install the development dependencies (`composer install`, without `--no-dev`), copy `tests/` from the new version and run `vendor/bin/phpunit`. Also test your own forms, `POST` calls and integrations. Then commit and deploy ([Deployment](../avanzado/despliegue.md)).

## Going Back to the Previous Version

**Before the final commit**, from the project root:

```bash
git reset --hard            # files as they were in step 1
git clean -fd app src       # removes the ones the new version added
composer install --no-dev   # returns CodeIgniter to the version in your composer.lock
```

`git clean` also deletes any uncommitted file of yours in `app/` and `src/`. **Don't run it on `public/`**: that is where your users' uploaded files are, and it would delete them. New files left in `public/assets/` do no harm.

**After the commit**, undo it with another one, and Composer brings the dependencies back:

```bash
git revert --no-edit HEAD   # or the id of the upgrade commit
composer install --no-dev
```

In both cases, restart PHP (`php-fpm` or Apache): it may return error 500 while it keeps the new code in memory. API clients have to sign in again.

**The database**, depending on what happened since the upgrade:

- **There is new data you want to keep**: leave it as it is. Ragnos 1.1 works on a database migrated to 2.0, because the migrations only add columns and tables. Keep in mind that 1.1 doesn't ask for two-step verification or apply the permissions edited on screen.
- **You want the database from before**: load your copy into an **empty** database, not over the current one ([how to restore it](../avanzado/respaldos.md#restoring)). Loaded on top, the `migrations` table stays, and the next time you upgrade `php spark migrate` will think there is nothing to do. `ragnos:doctor` detects that case.

## Version Notes

### From 1.1 to 2.0

Version 1.2 was never released on its own: everything it had ships in 2.0.

If you did the merge in step 5, the `app/` files in this list are already in your project (the AI assistant kit is still copied separately): check the CSRF, menu and demo notes, and read the rest as a summary of what arrived. If you compare by hand, copy them one by one.

- **CSRF and secure headers enabled by default.** Bring into your `app/Config/Filters.php` the alias `'csrf' => \Ragnos\Filters\RagnosCsrf::class`, `'csrf' => ['except' => ['admin/login']]` in `globals['before']`, and `'secureheaders'` in `globals['after']`; in `app/Config/Security.php`, `$regenerate = false` and `$expires = 0`. Details in [Configuration](configuracion.md#security-csrf-and-secure-headers). **Check your own `POST` requests, because without a token they answer 403**:
    - Handwritten HTML forms: add `<?= csrf_field() ?>` inside each `<form method="post">` (`form_open()` adds it by itself).
    - Your own `fetch()` or `XMLHttpRequest`: add the headers from `Ragnos.Http.csrfHeaders()`. `getObject()` and `getValue()` already send them.
    - Routes that another system calls without a session (webhooks, payment notices): add them to the exception, for example `'csrf' => ['except' => ['admin/login', 'hooks/*']]`, and validate their signature or key in the controller.
    - To find them: `grep -rnE '<form|fetch\(|XMLHttpRequest' app/Views public/assets/js/custom.js`.
- **CodeIgniter 4.7.7 is the minimum.** Earlier versions have 13 published security advisories (SQL injection, session forgery and filters that could be bypassed, among others). If your application runs behind a reverse proxy or load balancer, add **every** trusted proxy to `$proxyIPs` (`app/Config/App.php`): CodeIgniter no longer accepts the IP reported by a proxy that isn't listed, and the audit log would record the proxy's. The other changes are in the [CodeIgniter 4.7.7 notes](https://codeigniter4.github.io/userguide/changelogs/v4.7.7.html). To check your dependencies at any time: `composer audit`.
- PostgreSQL, SQLite, Oracle, Firebird and SQL Server support (the `ragnos:sqlite`, `ragnos:oracle`, `ragnos:firebird` and `ragnos:sqlserver` commands, in `app/Commands/`).
- **`addSearch` keys are checked on save.** The form, the API and MCP reject a key that doesn't exist or that the user can't see in the related dataset (read permission and `_filters()`). Records that already had such a key can still be edited. Check integrations that send a value such as `0` to mean "none": they must now send it empty. If you need another rule, override `_isSearchKeyVisible()` ([details](../datasets/datasets.md#the-key-is-checked-on-save)).
- **The advanced report has a limit of 20,000 rows.** Above it, a notice asking for narrower filters appears instead of the report. If any of your reports goes over, raise the limit in its dataset with `$this->setReportLimit(50000)` (0 = no limit, as before). It also applies to `RDatasetReportGenerator::generateHTML()`. The notice uses the `Ragnos_report_too_many` key of `Language/{es,en}/Ragnos.php` ([details](../avanzado/rendimiento.md#advanced-report-limit)).
- New `multiselect` field type.
- **Database**: `php spark migrate` adds the two-step verification columns and the `gen_permisos` (editable permissions), `gen_filtros` (saved grid filters) and `gen_chat_log` (AI chat usage) tables (the migrations don't fail if they already exist).
- **Administration texts**: copy the whole `app/Language/{es,en}/Admin.php` (or add every key you are missing; there are more than 160). The menu, the top bar, the login, the home page, the profile and the new screens below take their texts from it: without them, the menu shows `Admin.menu_home` on every screen.
- **Translatable interface**: compare `Views/template/` (`template_lte.php`, `template_lte_simple.php`, `topbar.php`), `Views/admin/login.php`, `inicio.php`, `busqueda.php` and `Controllers/Searchusuarios.php`: they now use the `Admin.php` keys and the interface language.
- **Editable group permissions**: for the *Permissions by dataset* screen, copy `Controllers/Gruposdeusuarios.php`, `Views/admin/permisos.php` and the `perm_*` keys in `Language/{es,en}/Admin.php`. With CodeIgniter Shield, also copy `Controllers/Permisos.php`, `Views/admin/permisos_shield.php` and `$shieldAdminGroups` from `Config/RagnosConfig.php`.
- **Projects with CodeIgniter Shield**: the merge in step 5 keeps your Shield configuration (`Auth.php`, `AuthGroups.php`, its routes and `$csrfProtection = 'session'`). If you copy `Config/Security.php` by hand, don't lose that `'session'`: without it, Shield's login screen stops with an error. Also:
    - `admin/login` now goes to Shield's screen. If you had added your own route or changed `Controllers/Admin.php` for that, you can remove it; if step 5 leaves a conflict in `login()`, keep the Ragnos version.
    - *My profile* and *Change password* use the Shield account. They used to show, and change, the `gen_usuarios` account with the same number.
    - A banned or unactivated account loses access even with an open session.
    - The *Administration* menu no longer links to *Users*, which edits `gen_usuarios`. If you still use that screen, it remains at `/usuarios` and you can add it in `Config/RagnosMenu.php`.
    - Check `$allowRegistration` in `Config/Auth.php`: Shield ships it as `true` and anyone can register. If you want it open, add `public bool $shieldPublicRegistration = true;` to `Config/RagnosConfig.php` so `ragnos:doctor` doesn't flag it as an error in production ([details](../avanzado/autenticacion_integrada.md#installing-and-configuring-shield)).
    - If you compare by hand, the files are `Controllers/Admin.php`, `Models/SystemSummary.php`, `Libraries/MenuBuilder.php`, `Views/admin/inicio.php` and the `shield_api_login` key in `Language/{es,en}/Admin.php`.
- **New framework texts**: bring the new keys into your `app/Language/{es,en}/Ragnos.php` (filters, import, bulk actions, field groups, details, accessibility `a11y_*` and `editor`). If they are missing, those screens show the key instead of the text.
- **`hidden` fields are no longer offered as advanced report filters.** If you used one, add `'report' => true` to it ([details](../avanzado/reportes_automaticos.md#which-fields-appear-as-filters)).
- **`$Ragnos_theme_color` now paints the interface.** If you had set another value, you will see the change; with `'primary'` everything stays the same ([details](configuracion.md#interface-color)). If you compare by hand, bring the two lines of `Views/template/template_lte.php` that use `ThemeColor::hex()`.
- **Restoring deleted records** ([details](../avanzado/auditlog.md#restore-a-deleted-record)): besides the explorer files, copy the `Ragnos_restore_*` keys of `Language/{es,en}/Ragnos.php`. If your `_afterDelete()` recalculates something, add `_afterRestore()`. If you compare by hand, also bring the `_afterRestore()` methods of `Controllers/Usuarios.php` and `Controllers/Gruposdeusuarios.php`, and the `_afterDelete()` of the latter: without them, a restored group loses the permissions you had set.
- **Audit explorer**: copy `Controllers/Auditoria.php`, `Views/admin/auditoria.php`, the `audit_*` keys in `Language/{es,en}/Admin.php` and the *Audit* entry in `Libraries/MenuBuilder.php`.
- **Portuguese**: copy `app/Language/pt/` and add `'pt'` to `$supportedLocales` in `app/Config/App.php`.
- **Password attempt limit**: it lives in `login()` in `Controllers/Admin.php`. If you compare by hand, also bring `Libraries/Passwords.php`, the `login_locked` key of `Language/{es,en}/Admin.php` and the `$login*` properties of `Config/RagnosConfig.php` (without them the built-in limits apply). An API client may now get a **429** when signing in.
- **Save, delete, import and bulk actions no longer accept `GET`** (they answer 405). Screens and the API already used `POST`; only check your own links to `/delete/<id>`.
- **`disabled` fields are enforced on the server, like `readonly` ones.** If your JavaScript enables a field with that rule so it can be filled in, remove the rule and disable the control from JavaScript ([details](../datasets/campos.md#7-readonly-field)).
- **`oldValue()` in `_beforeUpdate()` and `_afterUpdate()` always comes from the database**, not from the form. In an `addSearch` field it is the key (the form gave the text), and an empty field is `null`: compare with `empty()`, not with `=== ''`.
- **`newValue()` in an `addSearch` field is the key**, also when saving from the form (it used to give the visible text, for example `Jennings, Leslie` instead of `1165`). A rule that queried the database with that value found nothing, and now it applies. If one of your hooks compares `newValue()` with a text, compare it with the key or look the name up in its table. A hook that read the key itself with `getInputValue('Ragnos_id_field')` keeps working.
- **`addBulkAction()` methods and those inherited from Ragnos answer 404 by URL.** Declare them `protected`, unless another class also uses them.
- **Changing the password closes the other sessions and revokes the API token.** If you compare by hand, bring the changes to `completeLogin()`, `sess()` and `cambiar_password()` in `Controllers/Admin.php` and those in `Controllers/Usuarios.php`.
- **API tokens expire after 30 days, and existing ones stop working when you upgrade.** Your integrations must sign in again, and do so whenever the API answers 401. The lifetime is `$apiTokenLifetime` in `Config/RagnosConfig.php` (0 = never expires; without the property, 30 days apply). The database only stores the token's fingerprint: if you used to write one by hand in `usu_token`, use `\Ragnos\Auth\ApiToken::issue($userId)`; if you read it from the session, it is no longer there ([details](../avanzado/guia_modo_api.md#token-expiration)). If you compare by hand, bring `login()` and `completeLogin()` of `Controllers/Admin.php`: without that change the API accepts no token.
- **The audit log no longer stores passwords, tokens or secrets.** Older ones stay until you clean them: copy `app/Commands/AuditRedact.php`, back up `gen_audit_logs` and run `php spark ragnos:audit-redact` ([details](../avanzado/auditlog.md#passwords-tokens-and-secrets)).
- **Open sessions stay open after the upgrade.** If you want everyone to sign in again, delete the `ci_session*` files in `writable/session/` (or empty the `ci_sessions` table, if you store sessions there). Passwords do not change, not even the old MD5 ones: they are converted at the next sign-in.
- **Uploads reject SVG, HTML and XML files**, because the browser could run their contents. Those your users already uploaded are kept and their records can be edited, but they **still open in the browser**: review the ones you don't recognize with `find public -type f \( -name '*.svg' -o -name '*.htm*' -o -name '*.xml' \)`. If a field needs XML (e-invoices, for example), add `'downloadExtensions' => ['xml']` to its definition ([details](../datasets/campos.md)).
- **The new user form no longer proposes a password**: it must be typed, through the API and the import too. If you compare by hand, remove the `default` of `usu_pword` in `Controllers/Usuarios.php`, and ask users who kept the proposed one to change it.
- **`.htaccess` in the project root**: copy it from the new version. On Apache it blocks downloads of the `.env` and the code when the server points to the project instead of `public/`. If you publish another project folder on purpose, give it its own `.htaccess` with `RewriteEngine On`.
- **`arrayToCSVFile()`** puts an apostrophe before texts that start like a formula. If a program reads that file, add `escapeFormulas: false` ([details](../avanzado/helpers.md#arraytocsvfile)).
- **Two-step verification**: if you want the screen and the two-step login, bring into your `app/` the changes in `Controllers/Admin.php` (login, `verificar()` and `tfa_*()`), `Views/admin/verificar.php`, the card in `Views/admin/perfil.php`, the `tfa_*` keys in `Language/{es,en}/Admin.php`, `$twoFactorRequiredGroups` in `Config/RagnosConfig.php` and, if you want the action to remove it, `Controllers/Usuarios.php`. (`public/assets/js/qrcode.js` already arrives with step 4).
- **Commands**: copy `app/Commands/Doctor.php` (`ragnos:doctor`), `app/Commands/Mcp.php` (`ragnos:mcp`), `app/Commands/ShieldInstall.php` (`ragnos:shield`, sets up Shield with registration closed) and `app/Commands/MakeDataset.php` (foreign keys, `--menu` and `--from-spec`) from the new version.
- **AI chat** (optional, off): copy `Controllers/Chat.php`, `Commands/Chat.php`, the `$chat*` properties of `Config/RagnosConfig.php` and the two `view('Ragnos\Views\chat/...')` lines of `Views/template/topbar.php` and `template_lte.php` ([guide](../herramientas/chat.md)).
- **Declarative menu**: copy `app/Config/RagnosMenu.php` and bring into your `app/Libraries/MenuBuilder.php` the code that reads it (if you didn't customize it, replace it). If you had added your own entries, the simplest way is to replace it and move your entries to `RagnosMenu.php` (with `parent` to put them in a dropdown).
- **Classicmodels demo**: if you keep it, copy `Controllers/Tienda/` (including the new `Tablero.php`, `Clientesordenes.php`, `Clientespagos.php` and `Proceso.php`), `Views/tienda/`, `Views/admin/dashboard.php` and `ventas_por_pais.php`, `Models/Dashboard.php`, `Language/{es,en}/Demo.php` and the `clientesordenes` and `clientespagos` entries of `$Ragnos_openapi_controllers` in `Config/RagnosConfig.php`. The new `MenuBuilder.php` takes the demo menu texts from `Demo.php` and links to the sales dashboard (`tienda/tablero`): without those files you will see `Demo.menu_catalogs` and a 404 error. Also update `_productCodeOnSearch()` and `_OrdenesdetallesOnChange()` in `public/assets/js/custom.js`: with the old ones, choosing a product in an order's details raises a JavaScript error and doesn't fill in the price.
- **Files that no longer exist**: delete `Controllers/Proceso.php` (the demo moved it to `Controllers/Tienda/Proceso.php`) and `Controllers/Catalogos.php` (it was unused), unless you customized them. A controller with the same name as a folder hides it: with `Proceso.php` present, `/proceso/tareas` answers 404 even though `Proceso/Tareas.php` exists.
- **PostgreSQL and `database.default.schema`**: this `.env` line had no effect and the connection always used `public`. With the 2.0 `app/Config/Database.php` it does apply: Ragnos looks for each table in that schema first and then in `public`. If you have it set, check that the value is right or delete it before upgrading.
- **If you are switching engines** (PostgreSQL, SQLite, Oracle, Firebird or SQL Server): also bring over `Libraries/Passwords.php`, the new keys in `Config/Database.php` (`foreignKeys`, `busyTimeout`, `trustServerCertificate`) and the new version of the `WidenPasswordColumn` migration.
- **AI assistant kit**: copy `ai/`, `AGENTS.md`, `CLAUDE.md`, `.cursor/rules/ragnos.mdc` and `.github/copilot-instructions.md` (if you already have your own `AGENTS.md`, add your rules at the end of the new one).
- New features that need no changes, because they live in `src/`: CSV/Excel import (`setCanImport`), bulk actions (`setBulkActions`, `addBulkAction`), permissions by group and action (`setPermissions`) and declarative dashboards (`RDashboardController`).

#### If you come from 1.0

The procedure is the same; in step 5 write `refs/tags/v1.0.2` as the old version (1.0.0, 1.0.1 and 1.0.2 have the same code in `app/` and `src/`). On top of the above:

- **PHP 8.2 as a minimum**, because 1.0 accepted 8.1. Check it with `php -v` on the server before you start and change `"php": "^8.1"` to `"^8.2"` in your `composer.json`.
- **If your API answered `Undefined property: Config\Format::$jsonEncodeDepth`**, that happened to 1.0 with CodeIgniter 4.7. Step 5 fixes it; if you compare by hand, add `public int $jsonEncodeDepth = 512;` to `app/Config/Format.php`.
