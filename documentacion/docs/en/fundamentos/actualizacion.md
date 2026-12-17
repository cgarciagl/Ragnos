# Upgrading Ragnos to a New Version

The Ragnos core travels **inside your project** (`src/` and `public/assets/`), not in `vendor/`. That is why `composer update` updates CodeIgniter and the other dependencies, but **not** Ragnos. Upgrading Ragnos is a deliberate step, and this guide describes it.

## What Belongs to Ragnos and What Belongs to You

| Files | Owner | When upgrading |
| :--- | :--- | :--- |
| `src/` | Ragnos | Replaced entirely |
| `public/assets/` (except `js/custom.js` and `css/custom.css`) | Ragnos | Replaced |
| `public/assets/js/custom.js` and `css/custom.css` | You | Left alone |
| Your controllers, views, and models in `app/` | You | Left alone |
| `app/Config/` (`Filters.php`, `Security.php`, `Routes.php`, `RagnosConfig.php`, `RagnosMenu.php`...), `app/Libraries/Passwords.php`, `app/Libraries/MenuBuilder.php`, `app/Services/Admin_aut.php`, `app/Controllers/Admin.php`, `Usuarios.php`, `Gruposdeusuarios.php`, `app/Views/template/`, `app/Views/admin/login.php`, `app/Commands/`, `app/Language/*/Ragnos.php` | Shipped with Ragnos but living in your `app/` | Compared, and new changes are brought over by hand |
| `app/Database/Migrations/` | Ragnos | New ones are copied and run |
| `ai/ragnos-guide.md`, `.cursor/rules/ragnos.mdc`, `.github/copilot-instructions.md` ([AI assistants](../herramientas/asistentes_ia.md)) | Ragnos | Replaced |
| `AGENTS.md`, `CLAUDE.md` | Both | Replaced; if you added your own rules, add them back at the end |
| `composer.json` | Both | The `require` section is compared |

## Procedure

1. **Back up**: commit the whole project to Git and copy the database.
2. **Read the release notes** on [GitHub Releases](https://github.com/cgarciagl/Ragnos/releases): they list which `app/` files changed and whether there are migrations.
3. **Download the new version into another folder** (never on top of your project):

    ```bash
    composer create-project --no-dev cgarciagl/ragnos /tmp/ragnos-new
    ```

    Or unzip the release ZIP into another folder.

4. **Replace the core** from the root of your project:

    ```bash
    rsync -a --delete /tmp/ragnos-new/src/ src/
    rsync -a --exclude js/custom.js --exclude css/custom.css \
          /tmp/ragnos-new/public/assets/ public/assets/
    ```

    On Windows, copy the folders with Explorer without overwriting `custom.js` or `custom.css`.

5. **Compare the shared files** and bring over only the new changes:

    ```bash
    git diff --no-index app/Config /tmp/ragnos-new/app/Config
    ```

    Repeat for the rest of the table and copy any migrations you don't have.

6. **Dependencies**: if the `require` section of `composer.json` changed, copy it and run `composer update`.
7. **Database**: `php spark migrate`.
8. **Test**: `vendor/bin/phpunit` and a walk through the critical screens. Then commit and deploy ([Deployment](../avanzado/despliegue.md)).

## Version Notes

### From 1.1 to 2.0

Version 1.2 was never released on its own: everything it had ships in 2.0.

- **CSRF and secure headers enabled by default.** Bring into your `app/Config/Filters.php` the alias `'csrf' => \Ragnos\Filters\RagnosCsrf::class`, `'csrf' => ['except' => ['admin/login']]` in `globals['before']`, and `'secureheaders'` in `globals['after']`; in `app/Config/Security.php`, `$regenerate = false` and `$expires = 0`. If you have your own `fetch()` calls with `POST`, add `Ragnos.Http.csrfHeaders()`. Details in [Configuration](configuracion.md#security-csrf-and-secure-headers).
- PostgreSQL, SQLite, Oracle, Firebird and SQL Server support (the `ragnos:sqlite`, `ragnos:oracle`, `ragnos:firebird` and `ragnos:sqlserver` commands, in `app/Commands/`).
- New `multiselect` field type.
- **Database**: `php spark migrate` adds the two-step verification columns and the `gen_permisos` (editable permissions) and `gen_filtros` (saved grid filters) tables (the migrations don't fail if they already exist).
- **Editable group permissions**: for the *Permissions by dataset* screen, copy `Controllers/Gruposdeusuarios.php`, `Views/admin/permisos.php` and the `perm_*` keys in `Language/{es,en}/Admin.php`.
- **New framework texts**: bring the new keys into your `app/Language/{es,en}/Ragnos.php` (filters, import, bulk actions, field groups, details). If they are missing, those screens show the key instead of the text.
- **Audit explorer**: copy `Controllers/Auditoria.php`, `Views/admin/auditoria.php`, the `audit_*` keys in `Language/{es,en}/Admin.php` and the *Audit* entry in `Libraries/MenuBuilder.php`.
- **Portuguese**: copy `app/Language/pt/` and add `'pt'` to `$supportedLocales` in `app/Config/App.php`.
- **Two-step verification**: if you want the screen and the two-step login, bring into your `app/` the changes in `Controllers/Admin.php` (login, `verificar()` and `tfa_*()`), `Views/admin/verificar.php`, the card in `Views/admin/perfil.php`, the `tfa_*` keys in `Language/{es,en}/Admin.php`, `$twoFactorRequiredGroups` in `Config/RagnosConfig.php` and, if you want the action to remove it, `Controllers/Usuarios.php`. Also copy `public/assets/js/qrcode.js`.
- **Commands**: copy `app/Commands/Doctor.php` (`ragnos:doctor`), `app/Commands/Mcp.php` (`ragnos:mcp`) and `app/Commands/MakeDataset.php` (foreign keys, `--menu` and `--from-spec`) from the new version.
- **Declarative menu**: copy `app/Config/RagnosMenu.php` and bring into your `app/Libraries/MenuBuilder.php` the code that reads it (if you didn't customize it, replace it).
- **AI assistant kit**: copy `ai/`, `AGENTS.md`, `CLAUDE.md`, `.cursor/rules/ragnos.mdc` and `.github/copilot-instructions.md` (if you already have your own `AGENTS.md`, add your rules at the end of the new one).
- New features that need no changes, because they live in `src/`: CSV/Excel import (`setCanImport`), bulk actions (`setBulkActions`, `addBulkAction`), permissions by group and action (`setPermissions`) and declarative dashboards (`RDashboardController`).

