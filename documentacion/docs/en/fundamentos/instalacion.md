# Installation of Ragnos

This guide takes you from zero to the Ragnos demo running in your browser. It is written so you can follow it step by step even if this is your first time with PHP or CodeIgniter.

Before you start you need to make **two choices**: how you get the code and which database you use. Every combination works; this section helps you choose.

## Choose your path

```
            Do you already have MariaDB/MySQL or PostgreSQL
            installed, or will you use it in production?
                              │
            ┌── no / not sure ┴────── yes ─────┐
            ▼                                  ▼
    SQLite (no server)            MariaDB/MySQL or PostgreSQL
            │                                  │
   Do you use Composer?             Do you use Composer?
            │                                  │
      ┌─ no ┴── yes ┐                    ┌─ no ┴── yes ┐
      ▼             ▼                    ▼             ▼
 ZIP + SQLite   Composer +          ZIP + engine   Composer +
 (database      SQLite              (create the    engine
  included)     (1 command           database      (create the
                 creates it)         and import)    database
                                                    and import)
```

| | **SQLite** | **MySQL / MariaDB** | **PostgreSQL 15+** |
| :-- | :-- | :-- | :-- |
| Do you need to install a database server? | No: it's a file in `writable/` | Yes (Laragon and XAMPP already include it) | Yes |
| PHP extension you need | `sqlite3` | `mysqli` | `pgsql` |
| **Standalone ZIP** | The database with the demo **is already included** | Create the database and import 2 scripts | Create a user and database and import 2 scripts |
| **Composer** | `php spark ragnos:sqlite --demo` | Create the database and import 2 scripts | Create a user and database and import 2 scripts |
| Best for | Learning, demos, small systems | Most projects; the book's examples | Organizations that already use PostgreSQL |

!!! note "Oracle, Firebird or SQL Server?"

    Ragnos also runs on **Oracle Database 19c or later** (`oci8` + Instant Client, `php spark ragnos:oracle --demo`), **Firebird 4.0 or later** (`pdo_firebird`, `UTF8` database, `php spark ragnos:firebird --demo`), and **Microsoft SQL Server 2017 or later** (`sqlsrv` + ODBC Driver 17/18, `php spark ragnos:sqlserver --demo`). Because each requires its own steps, they have dedicated guides: [Ragnos with Oracle](../avanzado/oracle.md), [Ragnos with Firebird](../avanzado/firebird.md), and [Ragnos with SQL Server](../avanzado/sqlserver.md). On this page they appear in steps 1 and 3.

!!! tip "First time? ZIP + SQLite"

    It's the shortest path: unzip, copy one configuration file, change four lines and sign in. No database to install, no scripts to run. Later you can move to MySQL/MariaDB or PostgreSQL without changing your code.

The guide has five steps. In steps 3 and 4 you only read the part for **your** engine:

```
 1. Check requirements      → PHP 8.2+ and your engine's extension
 2. Get the code            → Option A (Composer) or Option B (ZIP)
 3. Configure .env          → URL + your engine's block
 4. Prepare the database    → 4A MySQL · 4B PostgreSQL · 4C SQLite
 5. Open and sign in        → admin / admin
```

## 1. Requirements

Ragnos is based on **CodeIgniter 4**, so it shares its minimum requirements:

- **PHP 8.2 or higher** (required by CodeIgniter 4.7).
- **Always-needed PHP extensions:** `intl` and `mbstring` (`json` is always included in PHP 8).
- **Your engine's extension** (just one): `mysqli` for MySQL/MariaDB, `pgsql` for PostgreSQL, `sqlite3` for SQLite, `oci8` (with Oracle Instant Client) for Oracle, `pdo_firebird` (`php-interbase` / `fbclient.dll`) for Firebird, or `sqlsrv` (with Microsoft ODBC Driver 17/18) for SQL Server.
- **Composer 2.x**, only if you choose Option A.
- **Your database engine:** MariaDB 10.2.1+ or MySQL 8.0+ (`RQueryController` uses `WITH`, which arrived in those versions), PostgreSQL 15+, SQLite 3.35+ (bundled with PHP), Oracle 19c+, Firebird 4.0+, or SQL Server 2017+.
- **Optional extensions:** `curl` (if you call external services with `CURLRequest`), `fileinfo` (recommended if you use file fields) and `gd` (if you use the `Image` class).

Check what you have with:

```bash
php -v
php -m
```

`php -m` lists the active extensions: look for `intl`, `mbstring` and your engine's. On Windows, if one is missing, open `php.ini`, remove the `;` at the start of its line (for example `;extension=intl`) and restart Apache or Laragon. On Ubuntu/Debian install them with `sudo apt install php-intl php-mbstring php-mysql` (or `php-pgsql`, `php-sqlite3`).

!!! tip "Using Laragon on Windows?"

    Laragon ships PHP and MySQL/MariaDB, and the `intl`, `mbstring`, `mysqli` and `sqlite3` extensions are usually already active (check with `php -m`). Open its terminal with the *Terminal* button: `php`, `composer` and `mysql` already work there.

## 2. Get the Code

### Option A: Composer

If you already use Composer, open a terminal in your web server folder (Laragon `C:\laragon\www`, XAMPP `C:\xampp\htdocs`, Linux `/var/www/html`) and run:

```bash
composer create-project --no-dev cgarciagl/ragnos my-project
cd my-project
```

Composer downloads the latest stable Ragnos release, installs in `vendor/` only what it needs to run (about 8 MB, mostly CodeIgniter), **creates `.env`** from `.env.example` and generates an encryption key (`encryption.key`). If you plan to write PHPUnit tests, leave out `--no-dev`.

### Option B: Standalone ZIP Package

No Composer, no Git and no terminal. Ideal to get started in minutes and for shared hosting (cPanel, Plesk):

1. Download [ragnos.zip](https://github.com/cgarciagl/Ragnos/releases/download/latest/ragnos.zip).
2. Create a folder for your project inside your web server folder, for example `C:\laragon\www\my-project` or `/var/www/html/my-project`.
3. Unzip the file **inside** that folder. When done you should see `app/`, `public/`, `vendor/`, `writable/` and the `.env.example` file directly in `my-project/`, not in a subfolder.

!!! success "All-inclusive"

    The ZIP already includes the Ragnos core, CodeIgniter 4 and every dependency in `vendor/`, the SQL scripts for all six engines in `sampledatabase/` and a **ready SQLite database with the demo** in `writable/ragnos.db`. You don't need to run `composer install`.

!!! warning "Don't use GitHub's «Code → Download ZIP» button"

    That button downloads only the source code, without the `vendor/` folder, and the application fails with «class not found» errors. Always download `ragnos.zip` from the link above.

!!! note "Where is the Ragnos core?"

    The framework code lives in `src/` under the `Ragnos\` namespace (for example, `Ragnos\Controllers\RDatasetController`). Your application lives in `app/`.

## 3. Configure `.env`

The `.env` file tells Ragnos the address your application lives at and which database it talks to.

**Create `.env`.** With Composer it already exists: skip to the next instruction. With the ZIP, copy the template from the project folder:

```bash
cp .env.example .env          # Linux / macOS / Laragon
copy .env.example .env        # Windows (cmd)
```

(You can also copy and rename the file in your file manager; it must be named exactly `.env`, with no `.txt` at the end.)

Open it with any text editor and adjust two things.

!!! warning "Don't commit your `.env`"

    It holds credentials. The ZIP and Composer both ship a `.gitignore` that excludes it (along with `writable/ragnos.db` and `vendor/`), so if you turn your project into a Git repository it won't be pushed by accident. Commit only `.env.example`, without real passwords.

### 3.1 The base URL

`app.baseURL` must be **exactly the address you type in the browser**, ending in `/`. It depends on how you open the application:

| How you open the application | `app.baseURL` |
| :-- | :-- |
| Laragon, XAMPP or Apache, with the `my-project` folder | `'http://localhost/my-project/public/'` |
| Laragon with its automatic domain | `'http://my-project.test/'` |
| `php spark serve` (PHP's server, no Apache) | `'http://localhost:8080/'` |

```ini
app.baseURL = 'http://localhost/my-project/public/'
```

!!! danger "The most common first-time mistake"

    `.env.example` ships `http://localhost/ragnos/public/`. If your folder has another name, or you use `php spark serve`, and you don't change this line, Ragnos redirects you to an address that doesn't exist (page not found or «this site can't be reached»). Check this line before anything else.

### 3.2 The database

`.env.example` has **six blocks**, one per engine. The MySQL/MariaDB block is active; the PostgreSQL, SQLite, Oracle, Firebird and SQL Server blocks are commented out (each line starts with `#`). Leave **only** your engine's block active:

```
 MySQL/MariaDB  → don't change the blocks; just set user and password
 PostgreSQL     → put # before the 7 MySQL lines and remove the # from the PostgreSQL ones
 SQLite         → put # before the 7 MySQL lines and remove the # from the SQLite ones
 Oracle         → put # before the 7 MySQL lines and remove the # from the Oracle ones
 Firebird       → put # before the 7 MySQL lines and remove the # from the Firebird ones
 SQL Server     → put # before the 7 MySQL lines and remove the # from the SQL Server ones
```

This is how the section looks for each engine (lines not shown stay with `#`):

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

On Laragon and XAMPP, `root` with no password works as is. On Linux, use the user you'll create in step 4A.

**PostgreSQL**

```ini
database.default.hostname = localhost
database.default.database = ragnos
database.default.username = ragnos
database.default.password = change-this-password
database.default.DBDriver = Postgre
database.default.DBPrefix =
database.default.port = 5432
database.default.charset = utf8
database.default.DBCollat =
```

`charset = utf8` is required: with MySQL's `utf8mb4` the connection fails.

**SQLite**

```ini
database.default.DBDriver = SQLite3
database.default.database = ragnos.db
database.default.DBPrefix =
database.default.foreignKeys = true
database.default.busyTimeout = 5000
```

`ragnos.db` with no folder means `writable/ragnos.db`. There is no user or password.

**Oracle**

```ini
database.default.DBDriver = Ragnos\Database\OCI8
database.default.hostname = localhost:1521/FREEPDB1
database.default.username = ragnos
database.default.password = change-this-password
database.default.DBPrefix =
database.default.charset = AL32UTF8
```

`hostname` holds the server, port and service name. Then create the tables with `php spark ragnos:oracle --demo`. All the steps are in [Ragnos with Oracle](../avanzado/oracle.md).

**Firebird**

```ini
database.default.DBDriver = Ragnos\Database\Firebird
database.default.hostname = localhost
database.default.port = 3050
database.default.database = /var/lib/firebird/data/ragnos.fdb
database.default.username = ragnos
database.default.password = change-this-password
database.default.DBPrefix =
database.default.charset = UTF8
```

The `.fdb` database must be created with `DEFAULT CHARACTER SET UTF8`. Then create the tables with `php spark ragnos:firebird --demo`. All the steps are in [Ragnos with Firebird](../avanzado/firebird.md).

**SQL Server**

```ini
database.default.DBDriver = Ragnos\Database\SQLSRV
database.default.hostname = localhost
database.default.port = 1433
database.default.database = ragnos
database.default.username = sa
database.default.password = change-this-password
database.default.DBPrefix =
database.default.charset = utf8
database.default.encrypt = true
database.default.trustServerCertificate = true
```

Requires Microsoft ODBC Driver 17/18 and the `sqlsrv` extension. Then create the tables with `php spark ragnos:sqlserver --demo`. All the steps are in [Ragnos with SQL Server](../avanzado/sqlserver.md).

!!! warning "Only one active `DBDriver`"

    If lines from two engines stay active, **the first one in the file wins** (CodeIgniter doesn't replace a value it already read). Since the MySQL block comes first, if you forget to comment it out Ragnos keeps trying to reach MySQL even though you enabled SQLite or PostgreSQL, and the connection fails in confusing ways. If something «won't connect», first check that there's a single `database.default.DBDriver` without `#`.

**Encryption key (optional for the demo).** With Composer it's already generated. With the ZIP, you can create it with `php spark key:generate`; the demo works without it, but you should have one before building your own application.

## 4. Prepare the Database

Ragnos splits its tables into two scripts per engine:

| Script | Contents | Required? |
| :----- | :------- | :-------: |
| `ragnos_base.sql` | System tables: users, groups, audit log and sessions. Includes the `admin` user. | ✅ |
| `demo_classicmodels.sql` | Scale-model store demo (**Classicmodels**): catalogs, reports and sales dashboard. | Optional |

```
 sampledatabase/
 ├── ragnos_base.sql            ← MySQL / MariaDB
 ├── demo_classicmodels.sql     ← MySQL / MariaDB
 ├── postgresql/                ← the same two scripts for PostgreSQL
 ├── sqlite/                    ← the same two scripts for SQLite
 ├── oracle/                    ← the same two scripts for Oracle (php spark ragnos:oracle)
 ├── firebird/                  ← the same two scripts for Firebird (php spark ragnos:firebird)
 └── sqlserver/                 ← the same two scripts for SQL Server (php spark ragnos:sqlserver)
```

Follow only your engine's section. Run every command **from the project folder** (`my-project/`).

!!! warning "Installation scripts"

    The scripts drop and recreate their tables. Use them to install, never on a database with data you want to keep.

### 4A. MySQL / MariaDB

1. Create an empty database named as in your `.env` (`ragnos`):

    ```bash
    mysql -u root -p -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    ```

    `-p` makes it ask for the `root` password. On Laragon and XAMPP `root` has no password: drop `-p` or just press Enter.

2. Import the system tables:

    ```bash
    mysql -u root -p ragnos < sampledatabase/ragnos_base.sql
    ```

3. Import the demo (optional, but recommended to explore):

    ```bash
    mysql -u root -p ragnos < sampledatabase/demo_classicmodels.sql
    ```

!!! note "On Linux (Ubuntu, Debian): create a user for Ragnos"

    On these distributions the MariaDB/MySQL `root` user can only sign in from the system's `root` account (`sudo`), so PHP gets *Access denied for user 'root'@'localhost'* even with an empty password. Create your own user:

    ```bash
    sudo mysql -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    sudo mysql -e "CREATE USER 'ragnos'@'localhost' IDENTIFIED BY 'change-this-password'"
    sudo mysql -e "GRANT ALL PRIVILEGES ON ragnos.* TO 'ragnos'@'localhost'"
    mysql -u ragnos -p ragnos < sampledatabase/ragnos_base.sql
    mysql -u ragnos -p ragnos < sampledatabase/demo_classicmodels.sql
    ```

    And in `.env` set `username = ragnos` and `password = change-this-password`.

!!! success "Recommended: PyroStudio, by the author of Ragnos"

    [**PyroStudio**](https://github.com/cgarciagl/PyroStudio) is the desktop client for **MariaDB, MySQL, SQLite, PostgreSQL, Oracle, Firebird and SQL Server** built by the author of Ragnos, designed to work hand in hand with the framework. It's free (MIT), native and ultra-light (Tauri + Rust, no Electron or Java) and runs on Windows, macOS and Linux.

    If you'd rather not use the terminal: create the `ragnos` database, pick it in the explorer → *Tools* → *Backup / restore* → *Restore* tab → *Existing database*, and pick `ragnos_base.sql` first and then `demo_classicmodels.sql`.

    It also includes a **PHP HTTP tunnel** to manage the database of a shared host that doesn't expose the MySQL port (exactly where Ragnos is often deployed), **Safe Mode** that asks for confirmation before destructive statements, and encrypted credentials.

    Download it from [Releases](https://github.com/cgarciagl/PyroStudio/releases). The full guide, with the tunnel step by step, is in [PyroStudio: the Ragnos companion](../herramientas/pyrostudio.md).

!!! tip "Using HeidiSQL or phpMyAdmin?"

    Select the database and use *File → Load SQL file* (HeidiSQL) or the *Import* tab (phpMyAdmin). The scripts don't hard-code the database name, so they import into whichever one is selected.

### 4B. PostgreSQL

You need PostgreSQL 15 or later installed and the `pgsql` PHP extension enabled. If you don't have them yet, the [PostgreSQL guide](../avanzado/postgresql.md#2-install-postgresql-and-the-php-extension) explains how to install them on Windows, Linux and macOS.

1. Open the PostgreSQL console as superuser: on Linux `sudo -u postgres psql`, on macOS `psql postgres`, on Windows *SQL Shell (psql)* from the Start menu. Create the Ragnos user and database (use the same password you put in `.env`):

    ```sql
    CREATE ROLE ragnos LOGIN PASSWORD 'change-this-password';
    CREATE DATABASE ragnos OWNER ragnos ENCODING 'UTF8';
    \q
    ```

2. Back in your regular terminal, in the project folder, import the system tables and the demo (it asks for the `ragnos` user's password):

    ```bash
    psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/ragnos_base.sql
    psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/demo_classicmodels.sql
    ```

    You'll see lines like `CREATE TABLE` or `INSERT 0 1`: that's normal.

For the camelCase naming rule and what changes in your own SQL, see [Ragnos with PostgreSQL](../avanzado/postgresql.md).

### 4C. SQLite

- **With the ZIP:** do nothing. `writable/ragnos.db` already has the Ragnos tables, the `admin` user and the demo.
- **With Composer:** create the database with one command. You don't need the `sqlite3` program, only the PHP extension:

    ```bash
    php spark ragnos:sqlite --demo
    ```

    Without `--demo` it creates only the system tables. If the file already exists, it asks before replacing it.

Details, permissions and backups in [Ragnos with SQLite](../avanzado/sqlite.md).

## 5. Open the Application and Sign In

On Linux, make sure the web server can write to `writable/` and its subfolders (with SQLite, also to `writable/ragnos.db`). On Windows and macOS you usually don't need to do anything.

Open the application the same way you set `app.baseURL`:

- **Laragon, XAMPP or Apache:** make sure it's running and open `http://localhost/my-project/public/` (or `http://my-project.test/`).
- **Without Apache:** in the project folder run `php spark serve`, leave that terminal open and go to `http://localhost:8080/`.

You should see the login screen. Sign in with:

- **Username:** `admin`
- **Password:** `admin`

Change it as soon as you're in. If you loaded the demo, you'll see the sales dashboard and the *Catalogs*, *Reports* and *Processes* menus.

!!! info "With or without the demo"

    Without the demo, Ragnos starts with a system home dashboard (users, groups and recent activity) and the menu only shows *Home* and *Administration*. Loading the demo automatically adds the *Catalogs*, *Reports* and *Processes* menus and the store's sales dashboard. No configuration change or restart is needed: you can load the demo at any time.

!!! note "Renaming the public folder"

    The public folder is called `public` by default. If your server requires another name (for example, `content` or `public_html`), you can change it; see [Public folder](configuracion.md#public-folder-public) for the steps.

To learn about the default user permissions and explore the sample data (**Classicmodels**), see [Demo Database](demo_database.md).

!!! tip "Recommended: Ragnos DevTools"

    If you are going to develop with Ragnos, install [Ragnos DevTools](https://chromewebstore.google.com/detail/ragnos-devtools/ddngcmnjkbaoioajkidjdbkgcafnliga), its free Chrome extension. With F12 you see what each request did: which field failed, which permission was missing and which SQL ran. The [extension's guide](../herramientas/devtools.md) explains how to use it.

## If Something Fails

First run the Ragnos doctor in the project folder. It checks the PHP version and extensions, the `.env` (including that **only one** database block is active), `app.baseURL`, `writable/` permissions, the connection, the base tables, migrations, and whether `admin` still has the sample password. Every problem comes with how to fix it:

```bash
php spark ragnos:doctor --lang en   # Spanish by default
```

```
 ✔ PHP 8.3.6
 ✔ PHP extensions: intl, mbstring, json, sqlite3
 ✘ More than one database.default.DBDriver is active in .env: MySQLi (line 40), SQLite3 (line 63). Only the first one counts, so the app uses MySQLi.
     → Keep only your engine's block active and put # in front of the other blocks' lines.
```

If the doctor finds nothing, look for the symptom in this table:

| What you see | Likely cause | Fix |
| :-- | :-- | :-- |
| The browser jumps to another address and says «not found» or «can't be reached» | `app.baseURL` doesn't match the address you use | Fix it (step 3.1). With `php spark serve` it's `http://localhost:8080/`. |
| Blank page or error 500 | A PHP extension is missing (usually `intl`) | `php -m`, enable the missing one and restart (step 1). Check `writable/logs/`. |
| *Class "…" not found* from the first page | `vendor/` is missing: you downloaded GitHub's source code | Download `ragnos.zip` (step 2) or run `composer install`. |
| *Access denied for user 'root'@'localhost'* | On Linux, MySQL's `root` can't sign in from PHP; or the `.env` password doesn't match | Create your own user (note in step 4A) or fix the password. |
| *Unknown database 'ragnos'* | You didn't create the database, or it has another name | Step 4A, or adjust `database` in `.env`. |
| *Table 'ragnos.gen_usuarios' doesn't exist* / *no such table: gen_usuarios* | You didn't import `ragnos_base.sql`, or `.env` points to another database or file | Step 4 for your engine; check `database` in `.env`. |
| *invalid value for parameter "client_encoding"* | PostgreSQL with `charset = utf8mb4` | Set `charset = utf8` (step 3.2). |
| *password authentication failed* / *Peer authentication failed* (PostgreSQL) | Different password or missing `-h localhost` | Use the `CREATE ROLE` password and connect with `-h localhost`. |
| *Class "SQLite3" not found* | The `sqlite3` extension is missing | Enable it in `php.ini` and restart. |
| Signing in with `admin`/`admin` says the credentials are wrong | The database belongs to another install, or you already changed the password | Re-import `ragnos_base.sql` (deletes the users) or use your password. |

If the error isn't in the table, check the newest file in `writable/logs/`: CodeIgniter saves the full details there.

## Migrating from Earlier Versions (`app/ThirdParty/Ragnos`)

If your project was created with an earlier Ragnos version, the core lived in `app/ThirdParty/Ragnos` under the `App\ThirdParty\Ragnos` namespace, and CodeIgniter was copied into `system/`. To upgrade:

1. Replace the `app/ThirdParty/Ragnos` folder with the new `src/` folder and delete `system/`.
2. Copy the changes from `composer.json` (the `codeigniter4/framework` dependency and the `"Ragnos\\": "src/"` autoload), `app/Config/Paths.php` and `app/Config/Autoload.php`, then run `composer install`.
3. Search and replace `App\ThirdParty\Ragnos\` with `Ragnos\` in your code.
4. Run `php spark migrate` (it widens the password column; existing md5 passwords are upgraded automatically on the next login).
5. If your `.env` was committed, remove it from the repository with `git rm --cached .env` and rotate any password that was ever pushed.

!!! info "Temporary compatibility"

    Ragnos ships an alias loader (`src/Compat/legacy_namespace.php`) so existing `use App\ThirdParty\Ragnos\...` statements keep working while you migrate. It is deprecated and will be removed in a future major version.

---

## Contributing to Ragnos

If your goal is not building an application but contributing to the framework core, improving the documentation, or updating the official website, clone the full repository from GitHub:

```bash
git clone https://github.com/cgarciagl/Ragnos.git
cd Ragnos
composer install
```

*(Note: Cloning via Git downloads the entire repository, including internal documentation, the official website, and test suites).*
