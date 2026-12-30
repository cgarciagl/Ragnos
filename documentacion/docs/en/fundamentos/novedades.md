# What's New in Ragnos 2.0

Ragnos 2.0 is the biggest release so far, and it ships together with **PyroStudio 2.0**. It includes everything prepared for 1.2, which was never released on its own. If you come from 1.1, the [Upgrading Ragnos](actualizacion.md#from-11-to-20) guide says what to copy into your project.

## Databases

| Feature | What you get | Read more |
|---|---|---|
| **PostgreSQL** | Ragnos works the same on PostgreSQL 15 or later, with its own install and demo scripts. | [PostgreSQL](../avanzado/postgresql.md) |
| **SQLite** | A single-file database with no server: `php spark ragnos:sqlite` creates it with sample data. | [SQLite](../avanzado/sqlite.md) |
| **Oracle** | Ragnos runs on Oracle 19c or later, also on existing schemas (tables in another schema, sequences, triggers): `php spark ragnos:oracle` creates the tables and the demo. | [Oracle](../avanzado/oracle.md) |
| **Firebird** | Ragnos runs on Firebird 4.0 or later (built-in driver over `pdo_firebird`), also on existing UPPERCASE databases with generator + trigger: `php spark ragnos:firebird` creates the tables and the demo. | [Firebird](../avanzado/firebird.md) |
| **SQL Server** | Ragnos runs on Microsoft SQL Server 2017 or later (`Ragnos\Database\SQLSRV` over `sqlsrv`), also on existing databases with custom schemas, `IDENTITY` and `BIT`: `php spark ragnos:sqlserver` creates the tables and the demo. | [SQL Server](../avanzado/sqlserver.md) |
| **Spanish, English and Portuguese** | The interface, the demo and the commands follow `app.defaultLocale`; with `ragnosconfig.locale = pt_BR` amounts are read with a decimal comma. | [Configuration](configuracion.md#interface-language) |
| **Accessibility and mobile** | Records can be chosen and opened with the keyboard alone, controls have names for screen readers, and screens fit a phone. | [Accessibility](../frontend/accesibilidad.md) |
| **`ragnos:doctor`** | Checks PHP, the `.env`, the connection, the tables, the migrations and the sample password, and tells you how to fix each problem. | [Installation](instalacion.md#if-something-fails) |

## Faster development

| Feature | What you get | Read more |
|---|---|---|
| **Generator with relations** | `ragnos:make` turns foreign keys into `addSearch`, `TINYINT(1)` columns into switches, and with `--menu` adds the menu entry. | [CLI Generator](plantilla.md) |
| **Declarative menu** | The side menu is built from `app/Config/RagnosMenu.php`, with no code changes. | [UI Customization](../frontend/personalizacion_ui.md) |
| **`--from-spec`** | Generates a dataset from a JSON spec; PyroStudio 2.0 uses it to create datasets with a right click. | [CLI Generator](plantilla.md), [PyroStudio](../herramientas/pyrostudio.md) |
| **`multiselect` field** | Several options from a fixed list in a single field. | [Fields](../datasets/campos.md) |

## Working with many records

| Feature | What you get | Read more |
|---|---|---|
| **CSV or Excel import** | `setCanImport()` adds a button to upload a file, review the columns and save all or nothing, with the dataset's validations and hooks. Six modes, the same as PyroStudio: append, update, append or update, append without update, delete and copy. | [Datasets](../datasets/datasets.md#importing-from-csv-or-excel) |
| **Bulk actions** | `setBulkActions()` and `addBulkAction()` let users select rows and delete them, export them or run a custom action on them. | [Datasets](../datasets/datasets.md#bulk-actions) |
| **Conflict warning** | If two people change the same field of a record, the second one sees both values and decides, instead of unknowingly erasing the first one's change. | [Datasets](../datasets/datasets.md#two-people-on-the-same-record) |
| **Grid filters** | A button to combine conditions per field and save them as personal filters applied with one click. | [Datasets](../datasets/datasets.md#grid-filters) |
| **Field groups** | `setFieldGroups()` splits a long form into tabs or titled sections. | [Fields](../datasets/campos.md#field-groups-setfieldgroups) |
| **Master-detail, rebuilt** | Several details per master (one tab each), details nested up to three levels (`setMaxDetailDepth()`), detail forms and lookups in a side panel with a path back to the master, and the form footer as a first *Summary* tab (`setFooterTab()`). | [Master-detail](../datasets/maestro-detalle.md#nested-details-and-cycle-protection) |
| **Declarative dashboards** | `RDashboardController` builds a dashboard with KPIs, charts and tables from queries, with no HTML or JavaScript. | [Dashboards](../frontend/tableros.md) |
| **Large tables** | Lists, searches and imports were measured with a million records and the slow parts were fixed; the advanced report has a configurable row limit (`setReportLimit()`). | [Performance](../avanzado/rendimiento.md) |
| **Many people at once** | Measured with up to 200 simulated people, and the clashes were fixed: inserts with the same consecutive number, simultaneous lines on one order, slow reports that blocked the user's other tabs, and cached queries that everyone repeated on expiry (`releaseSession()` for your own reports). | [Performance](../avanzado/rendimiento.md#many-people-at-the-same-time) |

## Security

| Feature | What you get | Read more |
|---|---|---|
| **Permissions by group and action** | `setPermissions()` decides which group can view, create, edit, delete, import or export in each dataset, in API mode too, and administrators can adjust it per group from the groups screen, also with Shield. | [Datasets](../datasets/datasets.md#permissions-by-group-and-action) |
| **Audit explorer** | Administration > Audit: who changed what and when, with filters and each field's before/after; a discreet icon in every record opens its history. Deleted records can be [restored](../avanzado/auditlog.md#restore-a-deleted-record) with one button. | [Audit Log](../avanzado/auditlog.md#audit-explorer) |
| **Interface color** | `$Ragnos_theme_color` paints buttons, links, tabs and the sign-in screen in your brand color, in the light and dark themes. | [Configuration](configuracion.md#interface-color) |
| **Fields left out of the report** | `'report' => false` in `addField()` removes a field from the filters, groupings and columns of the advanced report. | [Reports](../avanzado/reportes_automaticos.md#which-fields-appear-as-filters) |
| **Two-step verification** | TOTP codes with any authenticator app, recovery codes, required per group, and a lockout after 5 failed attempts. | [Authentication](../avanzado/autenticacion_integrada.md#two-step-verification-totp) |
| **Password attempt limit** | The web and API logins lock for 15 minutes after 5 failures, and nobody can shut out the account's owner from another network. | [Authentication](../avanzado/autenticacion_integrada.md#password-attempt-limit) |
| **Protected internal files** | An `.htaccess` in the root blocks downloads of the `.env` if Apache points to the project, and `ragnos:doctor` checks it over HTTP. | [Configuration](configuracion.md#public-folder-public) |
| **CSRF and secure headers** | Enabled by default in new projects. | [Configuration](configuracion.md#security-csrf-and-secure-headers) |

## Artificial intelligence

| Feature | What you get | Read more |
|---|---|---|
| **AI assistant kit** | Every project ships `AGENTS.md` and a Ragnos guide that Claude Code, Cursor, Copilot and others read on their own, so they generate code that follows the framework's rules. | [AI Assistants](../herramientas/asistentes_ia.md) |
| **Built-in AI chat** | Your users ask about their data inside the application, each with their own permissions. Read-only and off by default; with Claude, Gemini, OpenAI or a model on your network. | [Chat](../herramientas/chat.md) |
| **MCP server** | `php spark ragnos:mcp` lets an assistant query (and, if you allow it, change) your datasets with a user's permissions. | [MCP Server](../herramientas/mcp.md) |
