# Ragnos v2.0.0

The biggest Ragnos release so far, published together with **PyroStudio 2.0**. It adds five new database engines (PostgreSQL, SQLite, Oracle, Firebird and SQL Server), AI integration, bulk work on records, finer permissions, two-step verification and declarative dashboards. It also includes everything planned for 1.2, which was never released on its own.

### 🗄️ Five new database engines

- **PostgreSQL 15+**, **SQLite**, **Oracle 19c+**, **Firebird 4.0+** and **Microsoft SQL Server 2017+** join MySQL/MariaDB as supported engines. Grids, API, reports, generators and the demo behave the same on all six.
- Engine installers: `php spark ragnos:sqlite --demo`, `ragnos:oracle --demo`, `ragnos:firebird --demo` and `ragnos:sqlserver --demo` create the Ragnos tables (and optionally the demo). The standalone ZIP already includes a ready-to-use SQLite database so the demo runs with no database server.
- `portableSql()` and `Ragnos\Database\PortableSql` (`year()`, `month()`, `yearMonth()`) help you write one query for all six engines.

### 🤖 AI

- **AI assistant kit:** every project ships `ai/ragnos-guide.md`, `AGENTS.md`, `CLAUDE.md`, a Cursor rule and Copilot instructions, so Claude Code, Cursor, Copilot and others write idiomatic Ragnos code. The site also publishes `llms.txt` and `llms-full.txt`.
- **MCP server:** `php spark ragnos:mcp --no-header --user=<login>` lets AI clients query your app's data over stdio, with that user's permissions and row filters. Read-only by default; `--write` saves and deletes through validation, hooks and audit; `--dev` adds table inspection and dataset proposals. Detail datasets take a `master` argument. Works with native authentication and with CodeIgniter Shield (`--user` is then the Shield username or email). It speaks MCP 2026-07-28 and the earlier `initialize` handshake.

### ⚡ Productivity

- **Import from CSV or Excel:** `setCanImport(true)` adds an import wizard (column mapping, validation of every row, all-or-nothing import). Also `POST <dataset>/import`.
- **Bulk actions:** `setBulkActions()` adds row checkboxes with *Delete selected* and *Export selected*; `addBulkAction()` declares your own, each row in its own transaction. Also `POST <dataset>/bulk`.
- **Declarative dashboards:** `RDashboardController` with `addKpi()`, `addChart()` (bar, hbar, line, area, pie, doughnut, map) and `addTable()`, each one a SQL query or a callable. Per-widget groups and cache, dark theme, JSON in API mode.
- **Generator:** `ragnos:make` turns foreign keys into `addSearch()`, adds the module to the menu with `--menu`, and builds a dataset from a JSON spec with `--from-spec` (`--dry-run` to preview). PyroStudio 2.0 generates that spec from any table. ENUM columns (MySQL and PostgreSQL) become dropdowns.
- **Declarative menu:** `app/Config/RagnosMenu.php`, with per-entry groups.
- **`php spark ragnos:doctor`:** checks the installation (PHP, `.env`, database, permissions, migrations, default password) and explains how to fix each problem. Exits with code 1 on errors.
- New `multiselect` field type.
- **Field groups:** `setFieldGroups()` splits a long form into tabs or titled sections; save errors mark every tab that has one.
- **Grid filters:** a *Filters* button combines conditions per field and saves them as personal filters (table `gen_filtros`), applied with one click. Conditions also work in API mode.
- **Conflict warning:** if two people change the same field of a record, the second one sees both values and chooses: save theirs, keep the saved one or keep editing. Different fields are merged as before. No new columns; on by default, `setConflictCheck(false)` turns it off. API clients that send `Ragnos_value_ant_<field>` get a 409.
- **Master-detail, rebuilt:** several details per master (one tab each), details nested up to three levels (`setMaxDetailDepth()`, with cycle protection), detail forms and `addSearch()` lookups in a side panel with a navigation stack and a breadcrumb back to the master, and the master's `_customFormDataFooter()` shown as a first *Summary* tab (`setFooterTab()`).
- **Accessibility and mobile:** records can be chosen and opened with the keyboard alone (arrows, `Enter`, `Esc`), the focus returns to where it was, controls have names for screen readers in the interface language, errors are read with their field, and contrast meets WCAG AA in both themes. Grids, forms, dialogs and dashboards fit a 360 px phone, and swiping a list no longer opens a record by accident. Your own views get part of it for free from `ragnos-a11y.js`.
- **Fixed:** pressing `Esc` or clicking outside a detail panel discarded unsaved changes without asking.
- **Interface in Spanish, English and Portuguese:** framework, demo and command texts follow `app.defaultLocale` (`es`, `en` or `pt`).
- **Large tables:** measured with a million records on MariaDB and PostgreSQL. Pages of grids with relations or computed fields are fetched in two steps (the last page of a million orders went from 9 s to under 1 s on MariaDB), totals are counted once or not at all, and import time no longer grows faster than the number of rows (5,000 rows: from 35 s to 11 s). On MySQL/MariaDB and PostgreSQL, searching or filtering by a computed total works out all totals in one pass (searching a number in a million orders: 3 to 5 times faster on MariaDB, 2 to 3 times on PostgreSQL). See the new *Performance* page in the docs.
- **Portuguese and other decimal-comma locales:** with `ragnosconfig.locale = pt_BR` (or `es_ES`), typed amounts such as `1.500` are read as one thousand five hundred in forms and `moneyToNumber()`, the Excel export keeps `40.867` as the number 40867, and percentages, decimals, `currency()` and on-screen messages follow the configured language and locale. New `decimalFormat()` and `percentFormat()` helpers and a `'percent'` report format.

### 🔒 Security

- **CSRF protection and secure headers on by default.**
- **Permissions by group and action:** `setPermissions(['Ventas' => 'read,insert,export'])` with `read`, `insert`, `update`, `delete`, `export`, `import` and `bulk`, combined with `setCan*()`. The server enforces them, not just the buttons.
- **Editable group permissions:** administrators adjust the `setPermissions()` matrix per group from *Grupos de usuarios > Permissions by dataset* (table `gen_permisos`); the administrators group always keeps the code's permissions. With CodeIgniter Shield the same adjustments live under *Administración > Permissions by dataset* as Shield permissions (`ragnos.<dataset>.<action>`), editable on screen or in `AuthGroups.php`.
- **Several details per master:** `setDetailsController([...])` shows one tab per detail under the form; a detail the user can't read is hidden. The demo's customers show their orders and payments.
- **Audit explorer:** *Administration > Audit* (administrators only) shows who changed what and when, with filters and each field's before/after; password and token fields are masked. A discreet icon on every record opens its history.
- **Two-step verification (TOTP, RFC 6238):** QR enrollment in the profile, 10 recovery codes, replay protection, mandatory per group (`$twoFactorRequiredGroups`), a 15-minute lockout after 5 wrong codes in a row, and a `codigo` field for API login. No external dependencies; the QR code is drawn in the browser.
- **Master-detail checks the master:** a detail only answers if the user can see the `Ragnos_master` record in a master that declares it (read permission and its `_filters()`), and saved rows must still belong to that master. Before, the API and MCP trusted the value the client sent.
- **`addSearch` keys are checked on save:** the form, the API and MCP only accept a related record the user can see in the other dataset (read permission and its `_filters()`). A record that already pointed to a hidden one can still be edited; override `_isSearchKeyVisible()` for another rule.
- **Fixed:** in the form, changing an `addSearch` field to another record with the same display text was silently not saved. The keys are compared now, not the texts (`fieldHasChanged()` in hooks too).
- **Fixed:** `fieldHasChanged()` returned `true` for fields that a partial API or MCP update didn't send, so a hook using it could reject valid changes. It returns `false` now, and detects a new or deleted file.
- **Fixed:** saving a form rewrote some fields nobody had touched, silently undoing what another user had saved in them meanwhile: amounts, rich text (`htmltextarea`) and switches with a NULL value. An amount with more than two decimals was also rounded on every save. Untouched fields are no longer written, and the audit log records the previous value of rich text fields.
- **Fixed:** the demo's `/tienda/clientesordenes` and `/tienda/clientespagos` answered 404 on Linux. The controllers are now `Clientesordenes` and `Clientespagos`: with Auto Routing, only the first letter of a controller name can be uppercase.
- **Dependencies updated:** CodeIgniter 4.7.7 is now the minimum (4.7.6 and earlier have 13 published advisories, including SQL injection, session forgery and filter bypasses), Swagger UI 5.36.0 and Apache ECharts 6.1.0 (both fix cross-site scripting). Bundled libraries and their licenses are listed in `THIRD_PARTY_LICENSES.md`.
- **CodeIgniter Shield, checked end to end:** `admin/login` goes to Shield's login (or its Email2FA step) and returns to the requested page; *My profile* and *Change password* use the Shield account instead of the `gen_usuarios` one with the same id; a banned account loses access even with an open session; the menu no longer links to the native users screen. `php spark ragnos:shield` runs `shield:setup` and leaves public registration closed (`$allowRegistration = false`). `ragnos:doctor` checks the package, its routes, tables, `csrfProtection` and open registration (an error in production, a warning otherwise or when `$shieldPublicRegistration = true` in `Config/RagnosConfig.php` marks it as intended).
- **Fixed:** the demo's `Proceso.php` controller hid any `app/Controllers/Proceso/` folder of yours (`/proceso/tareas` answered 404). It is now `Tienda/Proceso.php`, and the unused `Catalogos.php` is gone. `ragnos:make` and `ragnos:make:query` warn when a name would not open at its lowercase URL.
- **Fixed:** an insert that leaves out a field (typical of the API) now uses the field's `default`, or the column's `DEFAULT` in the database, instead of failing or storing NULL. A hook can fill a table column that is not declared as a field (`$data['created_by'] = ...`); it used to be dropped silently.
- **Fixed:** the progress screen of a process whose class name has several capitals stayed at 0 % on Linux.
- **Fixed:** in projects created with Composer, some of the bundled tests failed because `docs/` and `apitest/` are not in the package, or as soon as you added your own menu or API entries.
- **Audit history (`history/{id}`) shows only what the dataset shows:** declared fields and the primary key, secrets masked, and who/IP/browser for administrators only.
- **Hardened import:** `addSearch` lookups only find records the user can see in the related dataset, and an XLSX can't inflate beyond 200 MB whatever its ZIP headers claim.

### ⚠️ Breaking changes and migration

1. **Run `php spark migrate`.** It adds the two-step verification columns to `gen_usuarios` and the `gen_permisos` (permissions) and `gen_filtros` (saved grid filters) tables (safe if they already exist).
2. **CSRF is on by default.** Bring the `csrf` and `secureheaders` filters into your `app/Config/Filters.php` and the settings into `app/Config/Security.php`. Your own `POST` requests answer 403 without a token: add `<?= csrf_field() ?>` to handwritten forms, `Ragnos.Http.csrfHeaders()` to your `fetch()` calls, and webhook routes to the filter's `except` list.
3. **Files in `app/` to merge, copy or compare** (the upgrade guide shows how to merge them all with `git apply --3way`, keeping your own changes; the list is for those who compare by hand)**:** `app/Commands/` (`Doctor.php`, `Mcp.php`, `MakeDataset.php`, `ShieldInstall.php`, `SqliteInstall.php`, `OracleInstall.php`, `FirebirdInstall.php`, `SqlsrvInstall.php`), `app/Config/RagnosMenu.php` and `app/Libraries/MenuBuilder.php`, and the whole `app/Language/{es,en}/Admin.php` (the menu, top bar, login and new screens use its keys; without them the menu shows `Admin.menu_home`), `app/Views/template/` and `Views/admin/login.php`, `inicio.php` and `busqueda.php`; for two-step verification `Controllers/Admin.php`, `Views/admin/verificar.php` and `Views/admin/perfil.php`; for editable permissions `Controllers/Gruposdeusuarios.php`, `Controllers/Permisos.php` (Shield), `Views/admin/permisos.php`, `Views/admin/permisos_shield.php`, the `perm_*` keys and `$shieldAdminGroups` in `Config/RagnosConfig.php`; for the audit explorer `Controllers/Auditoria.php`, `Views/admin/auditoria.php`, its entry in `Libraries/MenuBuilder.php` and the `audit_*` keys. Bring the new keys of `app/Language/{es,en}/Ragnos.php` (filters, import, bulk actions, field groups, details, accessibility `a11y_*` and `editor`) or those screens show raw keys; copy `app/Language/pt/` and add `'pt'` to `$supportedLocales` for Portuguese. If you keep the Classicmodels demo, also copy `app/Controllers/Tienda/`, `app/Views/tienda/` and `app/Language/{es,en}/Demo.php` (the new menu links to `tienda/tablero`), and bring the new `_productCodeOnSearch()` and `_OrdenesdetallesOnChange()` into `public/assets/js/custom.js`.
4. **API login:** accounts with two-step verification turned on must also send `codigo`, and users of a `$twoFactorRequiredGroups` group get no token until they turn it on from their profile.
5. **`addSearch` keys:** saving a key that doesn't exist or that the user can't see in the related dataset is now a validation error. Integrations that send `0` to mean "none" must send an empty value.
6. **CodeIgniter 4.7.7:** run `composer require codeigniter4/framework:^4.7.7 -W`. Behind a reverse proxy, list every trusted proxy in `$proxyIPs` (`app/Config/App.php`) or the audit log records the proxy's IP. See the [CodeIgniter 4.7.7 changelog](https://codeigniter4.github.io/userguide/changelogs/v4.7.7.html).
7. **Advanced report limit:** above 20,000 rows the advanced report (and `RDatasetReportGenerator::generateHTML()`) shows a notice asking for narrower filters. Raise it per dataset with `setReportLimit()`; 0 means no limit, as before.

The full list is in the upgrade guide: https://ragnos.build/docs/en/fundamentos/actualizacion/

### Installation

- **Composer:** `composer create-project --no-dev cgarciagl/ragnos my-project`
- **Standalone ZIP:** `ragnos.zip`, attached to this release (includes a SQLite database with the demo).

Documentation: https://ragnos.build/docs/en/ · PyroStudio 2.0: https://github.com/cgarciagl/PyroStudio
