# PyroStudio: Ragnos' companion

[**PyroStudio**](https://github.com/cgarciagl/PyroStudio) is the desktop database client built by the author of Ragnos. Ragnos generates the application; PyroStudio lets you see and look after the database behind it, from your development machine to the production server.

Together they are the beginning of a **development ecosystem** by the same author: Ragnos to build the application and PyroStudio to design, query, protect and deploy its database. Today they are two independent projects used hand in hand, and the plan is for them to integrate more and more.

It is free software (MIT license), native and lightweight: it is built with Tauri v2 (Rust) and React, with no Electron or Java, and runs on Windows, macOS and Linux. Its interface is available in English, Spanish and Portuguese.

![PyroStudio SQL editor with query results](img/sql-editor.png)

## 1. Why it fits Ragnos

```
   Your computer                             Server (shared hosting)

   PyroStudio ───── HTTPS ─────────────────► public/pyro_tunnel.php
       │                                          │  localhost only (default)
       │ direct TCP / SSH                         ▼
       ▼                                     MariaDB / MySQL of your Ragnos app
   Local MariaDB (development)
```

- **The same engines as Ragnos.** MariaDB, MySQL, SQLite, **PostgreSQL**, **Oracle**, **Firebird** and **SQL Server**.
- **Production without opening ports.** On shared hosting the MySQL port is almost never open. PyroStudio connects through a **PHP HTTP tunnel**: you upload one file next to your application and manage the database over HTTPS.
- **Protects the production database.** Its **Safe Mode** intercepts destructive statements, and connections tagged as *Production* show reinforced alerts.
- **Two-click backups.** Handy for loading the Ragnos scripts and for backing up before each deployment.

## 2. Engines and connection types

| Engine | Direct connection | SSH tunnel | HTTP tunnel (PHP) |
| :--- | :--- | :--- | :--- |
| MariaDB / MySQL | Yes (TCP) | Yes | `tunnel/pyro_tunnel.php` (`mysqli` extension) |
| SQLite | Yes (local file) | Not applicable | `tunnel/pyro_tunnel_sqlite.php` (`sqlite3` extension) |
| PostgreSQL | Yes (TCP) | Yes | `tunnel/pyro_tunnel_pgsql.php` (`pgsql` extension) |
| Oracle | Yes (TCP) | Yes | `tunnel/pyro_tunnel_oci.php` (`oci8` extension) |
| Firebird | Yes (TCP) | Yes | `tunnel/pyro_tunnel_fb.php` (`pdo_firebird` extension) |
| SQL Server | Yes (TCP) | Yes | `tunnel/pyro_tunnel_mssql.php` |

- **Direct connection:** host, port, user, password and database. This is what you use in development, against your local MariaDB or against `writable/ragnos.db` if you work with SQLite.
- **SSH tunnel:** forwards the port through an SSH server using the OpenSSH installed on your system.
- **HTTP tunnel:** for servers you can only reach over the web. See section 4.

**Oracle.** PyroStudio also connects to Oracle, directly or through its `pyro_tunnel_oci.php` tunnel, so you manage the Ragnos databases on those engines with the same tool, including the schemas of existing systems. What Ragnos needs on its side (Instant Client, `oci8`, `.env`) is in [Ragnos with Oracle](../avanzado/oracle.md).

**Firebird.** PyroStudio also connects to Firebird 4.0 and 5.0 (dialect 3), directly, over SSH or through its HTTP tunnel `tunnel/pyro_tunnel_fb.php`. Direct connections don't need `fbclient`, and backups use `gbak`. What Ragnos needs on its side (`pdo_firebird`, `UTF8` database, `.env`) is in [Ragnos with Firebird](../avanzado/firebird.md).

**SQL Server.** PyroStudio also connects to SQL Server, directly or through its `tunnel/pyro_tunnel_mssql.php` HTTP tunnel. What Ragnos needs on its side (`sqlsrv`, ODBC Driver 17/18, `.env`) is in [Ragnos with SQL Server](../avanzado/sqlserver.md).

Engine versions PyroStudio declares as supported: MariaDB 10.3 or later, MySQL 5.7 or later, PostgreSQL 13 or later, Oracle 12.2 or later, Firebird 4.0 and 5.0, and SQLite 3 files (`.db`, `.sqlite`, `.sqlite3`, `.db3`).

## 3. Installation

Download the installer for your system from [Releases](https://github.com/cgarciagl/PyroStudio/releases):

- **Windows 10 (1809+) and 11:** `.exe` installer, `.msi` installer or portable executable. It needs Microsoft Edge WebView2, which ships with Windows 11 and is almost always present on Windows 10; the installers add it if missing.
- **macOS 11 or later:** universal `.dmg` (Apple Silicon and Intel).
- **Linux:** `AppImage` or `.deb` (needs WebKitGTK 4.1).

!!! warning "First run: binaries without a commercial signature"

    The binaries are built on GitHub Actions without a commercial code-signing certificate, so your system may warn you the first time.

    - **macOS:** if it says the app "is damaged", run `xattr -cr "/Applications/Pyro Studio.app"` or use *System Settings → Privacy & Security → Open Anyway*.
    - **Windows:** in SmartScreen click *More info → Run anyway*.
    - **Linux:** the AppImage only needs execute permission (`chmod +x`).

Want to look around before connecting your database? On the start screen, the **Try the demo** button creates a sample SQLite database (a shop) in the app's data folder.

## 4. Managing the production database with the HTTP tunnel

The tunnel is a single PHP file that runs on your server, next to your Ragnos application. PyroStudio sends it queries over HTTPS and the script runs them against the server's local database.

```
PyroStudio ── HTTPS + token ──► https://your-domain/pyro_tunnel.php
                                    │ valid token? allowed host and port?
                                    ▼
                               mysqli ──► MariaDB/MySQL (localhost:3306)
```

### Step by step (MariaDB / MySQL)

1. **Get the script.** In PyroStudio open *Settings* (`Ctrl+,`) → *HTTP tunnel* → *PHP scripts for your server* and click *Save…* next to `pyro_tunnel.php`. It saves the version bundled with your PyroStudio and lets you write the token into the file. It is also in the repository's `tunnel/` folder, and the connection form has a *Save script* button.
2. **Set the token.** The tunnel rejects everything unless it has a token of at least 16 characters. Click *Generate token* in the connection and put it on the server in one of two ways: inside the file (`$tunnelToken = '...';`, which the previous step does for you) or as the web server's `PYRO_TUNNEL_TOKEN` environment variable.
3. **Upload it to the public folder** of your application (`public/`, or whatever name your hosting uses). Ragnos' `.htaccess` serves existing files directly, so the URL becomes `https://your-domain/pyro_tunnel.php`.
4. **Create the connection** in PyroStudio: *HTTP Tunnel* type, the script URL, the token, and your application's MySQL user and password (the same ones as in your `.env`). Tag it with the *Production* environment.
5. **Test and connect.** The password is stored encrypted (AES-256-GCM) on your computer, never in plain text.

!!! warning "Ragnos' `.env` does not configure the tunnel"

    The tunnel is a standalone script: it does not boot CodeIgniter, so it does not read your application's `.env`. That is why the token goes inside the file or in a real server environment variable (for example, one set in your hosting control panel).

### Secure by default

- **Token required.** Without a valid token no request gets through. After 5 wrong tokens from one IP in 5 minutes, it blocks that IP temporarily (HTTP 429).
- **Only `localhost` by default**, which is exactly the shared hosting case. If the database lives on another server, add it to `PYRO_TUNNEL_ALLOWED_DB_HOSTS`. Only ports 3306 and 3307 are allowed unless you set `PYRO_TUNNEL_ALLOWED_DB_PORTS`.
- **Use HTTPS** and **remove the file** from the server when you don't need it.

The full table of `PYRO_TUNNEL_*` variables is in [PyroStudio's SECURITY.md](https://github.com/cgarciagl/PyroStudio/blob/main/SECURITY.md).

### SQLite, PostgreSQL and Oracle

- **SQLite:** upload `tunnel/pyro_tunnel_sqlite.php`. It uses the same `sqlite3` extension as Ragnos; you type the file's absolute path in the connection, and the file must exist (the tunnel never creates an empty one). `PYRO_TUNNEL_SQLITE_DIR` limits the reachable files to the `writable/` folder. Details in [Ragnos with SQLite](../avanzado/sqlite.md).
- **PostgreSQL:** upload `tunnel/pyro_tunnel_pgsql.php`. It uses PHP's native `pgsql` extension, the same one Ragnos uses, so nothing else needs to be enabled. Details in [Ragnos with PostgreSQL](../avanzado/postgresql.md).
- **Oracle:** upload `tunnel/pyro_tunnel_oci.php`. It uses PHP's `oci8` extension, the same one Ragnos uses, so if your application already runs on the server there is nothing else to install. It has the same protections as `pyro_tunnel.php` (a token of at least 16 characters, `localhost` only by default, IP blocking after repeated failures) and answers in the same format. By default it only allows port 1521, Oracle's usual port; since the Oracle database is rarely on the same server, add its host to `PYRO_TUNNEL_ALLOWED_DB_HOSTS`. Details in [Ragnos with Oracle](../avanzado/oracle.md).
- **Firebird:** upload `tunnel/pyro_tunnel_fb.php`. It uses the `pdo_firebird` extension, the same one Ragnos uses, and has the same protections as the other tunnels. By default it only allows port 3050, Firebird's usual port. Details in [Ragnos with Firebird](../avanzado/firebird.md).
- **SQL Server:** upload `tunnel/pyro_tunnel_mssql.php`. It follows the same token and security model as PyroStudio's other HTTP tunnels to manage SQL Server instances behind a firewall (port 1433). Configuration details in [Ragnos with SQL Server](../avanzado/sqlserver.md).

## 5. Safe Mode and the production environment

![PyroStudio Safe Mode stopping a DELETE without WHERE](img/safe-mode.png)

Safe Mode analyzes each statement before sending it. It detects `DELETE` or `UPDATE` without `WHERE`, `DROP`, `TRUNCATE` and destructive statements hidden after a semicolon; it estimates how many rows would be affected and asks for explicit confirmation. On a connection tagged as *Production* the interface reinforces the alerts.

It is a safety net against slips, not a replacement for permissions: your application's database user should have only the privileges it needs (see [Deployment](../avanzado/despliegue.md)).

## 6. Generate your datasets from PyroStudio

This is where the two tools meet. In PyroStudio, a right click on any table opens **Generate Ragnos dataset...**: PyroStudio reads the table and writes a *dataset spec* (a JSON file), and Ragnos turns it into the controller with `php spark ragnos:make --from-spec`. It works with MariaDB/MySQL, PostgreSQL and SQLite, over a direct, SSH or HTTP tunnel connection.

PyroStudio never writes PHP: it only describes the dataset. That is why the controller always follows the conventions of the Ragnos version you have installed, and the JSON file never contains connection data (host, user, password or tunnel).

![PyroStudio table context menu with Generate Ragnos dataset](img/ragnos-dataset-menu.jpg)

The dialog opens prefilled from the table's schema, with the same column translation `ragnos:make` uses (see [Intelligent type mapping](../fundamentos/plantilla.md#intelligent-type-mapping)). Adjust what you need:

- **Dataset:** controller path (for example `Tienda/Productos`), title and primary key.
- **Form fields:** which columns go in, with their label, type and CodeIgniter rules. Foreign keys become a *search* (`addSearch()`), and you can name the dataset of the other table (`Tienda/Lineas`).
- **Grid, initial sorting, permissions and menu:** the table columns, the sort field, who can insert, edit, delete or import, and an optional menu entry.

![Generate Ragnos dataset dialog with the fields of products](img/ragnos-dataset-dialog.jpg)

While you edit, PyroStudio validates the spec against Ragnos' JSON Schema. Each problem is listed with its path (`controller`, `fields[2].rules`) and you cannot save or copy until the spec is valid, so only correct files reach Ragnos.

![Validation errors with their path in the spec](img/ragnos-dataset-validation.jpg)

When it is ready, click **Save .json** (or **Copy JSON**) and run the command the dialog shows in your project folder:

```bash
php spark ragnos:make --from-spec=productos.json --dry-run   # validates and prints the PHP without writing
php spark ragnos:make --from-spec=productos.json             # creates the controller (and the menu entry)
```

If you choose your Ragnos project folder (the one with `spark`) in the dialog, **Preview** runs the command with `--dry-run` and **Create** runs it for real, without leaving PyroStudio. PHP must be installed.

![The generated Productos dataset running in Ragnos](img/ragnos-dataset-result.jpg)

We checked it with every table of the `classicmodels` demo: each spec PyroStudio generates passes Ragnos' validation and produces a dataset that lists, opens and saves records. The spec format is documented in [From a JSON spec](../fundamentos/plantilla.md#4-from-a-json-spec-from-spec) and in the [PyroStudio guide](https://github.com/cgarciagl/PyroStudio/blob/main/docs/RAGNOS.md).

## 7. Workflows with Ragnos

**Load the Ragnos scripts.** Create the empty database, pick it in the explorer → *Tools* → *Backup / restore* → *Restore* tab → *Existing database*, and choose `sampledatabase/ragnos_base.sql` first and then `sampledatabase/demo_classicmodels.sql` (see [Installation](../fundamentos/instalacion.md)).

**Back up before deploying.** With the production connection open, use *Backup / restore* → *Backup database* to get a `.sql` dump before running `php spark migrate`.

**Understand the structure.** The *ER Diagram* draws the database's tables and relationships, useful when choosing search fields and relationships for your datasets.

**Diagnose slow queries.** The visual *EXPLAIN* plan and the *Index advisor* help with large catalogs; the advisor only proposes the `ALTER TABLE`, it never runs it on its own.

**Move data between engines.** The *Migration & transfer* wizard copies tables and data between connections, translating types between MariaDB/MySQL and SQLite.

## 8. Other features

- Data grid with inline editing, filters, and Excel import and export.
- SQL editor with history, saved queries, autocompletion and charts from results.
- Table designer with a DDL preview.
- Command palette (`Ctrl+P`) and schema search (`Ctrl+K`).
- On MariaDB/MySQL: a dashboard with live server metrics, a locks inspector, a `slow_log` viewer, schema diff and data comparison between tables.
- Optional AI assistants (Gemini, OpenAI, Anthropic, OpenRouter, Ollama or a compatible endpoint), with a *Private Mode* that restricts them to local models.

Some features depend on the engine: SQLite has no users, routines or process list, and the interface hides what the engine does not support. The full, up-to-date list is in [PyroStudio's README](https://github.com/cgarciagl/PyroStudio/blob/main/README.md).
