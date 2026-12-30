# Ragnos with SQLite

Ragnos runs on **SQLite** with exactly the same code it uses with MySQL/MariaDB or PostgreSQL. The difference is that SQLite **is not a server**: the whole database lives in a single file (`writable/ragnos.db`) that PHP opens directly. There is nothing to install, start or set up with a user and password.

This guide explains when it makes sense, how to get it running in minutes and what to keep in mind **when you write your own SQL**.

```
   MySQL / PostgreSQL                         SQLite

   Browser                                    Browser
       │                                          │
   PHP + Ragnos                               PHP + Ragnos
       │  network (port 3306 / 5432)              │  reads and writes the file
   Database server                            writable/ragnos.db
       │                                      (no server)
   Data files
```

!!! info "Which engine should I pick?"

    SQLite is ideal for **learning Ragnos, demos and prototypes, training and small systems** with a few people entering data at the same time. If you expect many users saving at once, or the application will grow a lot, start with MySQL/MariaDB or PostgreSQL (see section 1). Switching engines later is possible, but it takes work (section 13).

## In short

```
 1. sqlite3 PHP extension enabled            (section 2)
 2. php spark ragnos:sqlite --demo           (section 4)
    → creates writable/ragnos.db
    (the standalone package already has it) (section 3)
 3. .env with DBDriver = SQLite3             (section 5)
    and database = ragnos.db
 4. php spark serve → admin / admin          (section 6)
```

## 1. When to use it, and when not to

SQLite lets many people **read** at once, but only one **writes** at any moment: while someone saves, the whole file is locked for writing. Each Ragnos save takes milliseconds, so with a few users nobody notices; the others wait their turn (up to 5 seconds with the recommended settings) and carry on.

```
  time ───────────────────────────────────────────────►

  Ana saves      [██ writes ██]
  Bob saves            waits…  [██ writes ██]
  Carla reads    [──── reads without waiting (WAL mode) ────]
```

| Situation | SQLite? |
| :-- | :-- |
| Learning Ragnos or following the book | ✅ The fastest way to start |
| Client demo, prototype, training | ✅ Copy the file and you're done |
| Internal system for an office, a few people entering data | ✅ Works well |
| Application running on a single computer or a USB stick | ✅ |
| Dozens of users saving at the same time | ❌ Use MySQL/MariaDB or PostgreSQL |
| The `.db` file on a network folder (NFS, SMB, Windows shared folder) | ❌ File locking over a network is unreliable and the database can get corrupted |
| Several web servers serving the same application | ❌ Each server would see its own file |
| You need users and permissions inside the database | ❌ SQLite has none: whoever can read the file reads everything |

### How much data can it take?

More than it seems. We measured it with a million customers, a million orders, a million payments and two million order lines (a 514 MB file), on a 4-core machine and in the same session as MariaDB with 2 GB of memory for data:

| Operation with a million records | SQLite | MariaDB |
| :-- | :-- | :-- |
| First page of orders | 0.06 s | 0.2 s |
| Last page of orders | 1.6 s | 0.3 s |
| Filter orders by status | 0.1 s | 0.3 s |
| Sort by the text of a relation | 0.2 s | 0.6 to 1.2 s |
| Search a text in customers, all columns | 1.4 s | 0.5 s |
| Search a number in orders, with a computed total | 1.3 s | 1 s |
| Orders with a total above 10,000 | 1.1 s | 1.1 s |

Saving a record takes about 5 milliseconds and importing 5,000 rows, less than 2 seconds. What sets the limit is how many people work on those tables at once (typical time, with one action every 3 seconds per person):

| People at once | First page | Save | Search all columns |
| :-- | :-- | :-- | :-- |
| 10 | 0.07 s | 0.01 s | 1.5 s |
| 25 | 0.07 s | 0.01 s | 1.6 s |
| 50 | 0.2 s | 0.02 s | 4 s |
| 100 | 1.7 s | 2 s | 8.5 s |

No save was lost in the test and *database is locked* never appeared. As a rule, SQLite is comfortable with **a million records and about 25 people**. With 50 it is still usable, except for searches across all columns. Beyond that, use MySQL/MariaDB or PostgreSQL.

Two things to watch with large tables:

- **Reports that add up the whole table are the weak spot.** The demo's sales summaries, which go through the two million lines, took 2 to 9 seconds. PHP also runs every SQLite query twice: once up to the first row and again when reading it. Ragnos avoids this in its lists; in your own reports, keep the result with `getCachedData()`. Watch your `WITH` queries too (section 9).
- **A large import holds up anyone who wants to save.** Importing 20,000 rows took 6 seconds; people who saved meanwhile waited up to 3.6. If you raise the limit with `setImportLimit()`, raise `busyTimeout` to match.

## 2. Versions and PHP extension

| Component | Version | Notes |
| :-- | :-- | :-- |
| SQLite | **3.35 or later** recommended | Bundled with PHP; nothing to install separately. Ragnos is tested with 3.45. |
| PHP | 8.2 or later | Same as with the other engines. |
| PHP extension | `sqlite3` | Used by CodeIgniter's `SQLite3` driver. `pdo_sqlite` does **not** replace it. |
| CodeIgniter | 4.7 (included) | The `SQLite3` driver ships with the framework. |

Check that you have it:

```bash
php -m | grep sqlite3                          # Windows: php -m | findstr sqlite3
php -r "echo SQLite3::version()['versionString'];"   # SQLite version
```

If it is missing:

- **Ubuntu / Debian:** `sudo apt install php8.3-sqlite3` (adjust the PHP version) and restart the web server.
- **macOS (Homebrew):** Homebrew's PHP already includes it.
- **Windows (Laragon, XAMPP or plain PHP):** open `php.ini`, remove the `;` from the `extension=sqlite3` line and restart Apache or Laragon. Laragon and XAMPP usually have it enabled.

!!! tip "Is your SQLite older than 3.44?"

    `CONCAT()` and `CONCAT_WS()` arrived in SQLite 3.44 (2023), and long-term-support Linux distributions often ship an older version. You don't need to do anything: if they are missing, Ragnos adds them to the connection, so the demo and the book examples that use `CONCAT()` in the `'query'` option work the same.

## 3. The shortest path: the standalone package

The [`ragnos.zip`](https://github.com/cgarciagl/Ragnos/releases/download/latest/ragnos.zip) package already includes `writable/ragnos.db` with the Ragnos tables, the `admin`/`admin` user and the Classicmodels demo. No Composer, Git or database server needed:

1. Unzip it inside your project folder (for example `C:\laragon\www\my-project`); `app/`, `public/` and `writable/` must end up directly in it.
2. Copy `.env.example` to `.env` (`cp .env.example .env`; on Windows, `copy .env.example .env`).
3. In `.env`:
    - Set `app.baseURL` to the exact address you'll use in the browser: `http://localhost/my-project/public/` with Laragon, XAMPP or Apache, or `http://localhost:8080/` if you'll use `php spark serve`.
    - Put `#` at the start of the 7 MySQL `database.default.*` lines (option 1) and remove the `#` from the 5 SQLite lines (option 3), as in section 5.
4. Open the application (section 6) and log in with `admin` / `admin`.

Want a clean start without the demo? Run `php spark ragnos:sqlite --force` (section 4).

## 4. Create the database with the installer

The `ragnos:sqlite` command builds the file from the scripts in `sampledatabase/sqlite/`. It only uses PHP's `sqlite3` extension: you don't need the `sqlite3` program, which almost nobody has on Windows.

```bash
php spark ragnos:sqlite              # Ragnos tables and the admin user
php spark ragnos:sqlite --demo       # plus the Classicmodels demo
```

On a new install you need nothing else. `php spark migrate` is only needed when you upgrade Ragnos over a database you already had.

| Option | What it does |
| :-- | :-- |
| `--demo` | Also loads `demo_classicmodels.sql` (catalogs, reports and dashboard). |
| `--file <path>` | Creates the file somewhere else. A bare name (`my_app.db`) goes inside `writable/`. |
| `--force` | Replaces the file if it exists, without asking. **Deletes all its data.** |

Without `--file`, the command uses the file named in your `.env` (if you already set `DBDriver = SQLite3`) or, otherwise, `writable/ragnos.db`. When it finishes, it prints the lines to put in `.env`.

If you prefer the `sqlite3` program, the result is the same:

```bash
sqlite3 writable/ragnos.db < sampledatabase/sqlite/ragnos_base.sql
sqlite3 writable/ragnos.db < sampledatabase/sqlite/demo_classicmodels.sql   # optional
```

!!! warning "The scripts are for installation"

    `ragnos_base.sql` and `demo_classicmodels.sql` drop and recreate their tables. Use them only to install, never on a database with real data.

## 5. Configure `.env`

Comment out the MySQL lines and uncomment the SQLite ones already present in `.env.example`:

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

| Key | Value | Purpose |
| :-- | :-- | :-- |
| `DBDriver` | `SQLite3` | Uses CodeIgniter's SQLite driver. |
| `database` | `ragnos.db` | File name. Without a folder, CodeIgniter looks for it in `writable/`. An absolute path also works (`/var/data/ragnos.db`, `C:\data\ragnos.db`). |
| `foreignKeys` | `true` | Makes SQLite enforce foreign keys. SQLite leaves them off unless you ask. |
| `busyTimeout` | `5000` | Milliseconds a write waits while another one is in progress, before failing with *database is locked*. |

`hostname`, `username`, `password`, `port`, `charset` and `DBCollat` are not used with SQLite.

!!! note "Sessions"

    Ragnos stores sessions in files (`writable/session/`), and that is how it should stay with SQLite: CodeIgniter's database session handler only exists for MySQL and PostgreSQL. That is why the SQLite script doesn't create the `ci_sessions` table.

## 6. Check that everything works

```bash
php spark serve
```

Leave that terminal open, go to `http://localhost:8080`, log in with `admin` / `admin` and **change the password**. If you loaded the demo, the dashboard shows the sales charts and the store catalogs.

`php spark serve` requires `app.baseURL = 'http://localhost:8080/'` in `.env`; if you leave it as it comes in `.env.example`, Ragnos redirects you to an address that doesn't exist. With Laragon, XAMPP or Apache you don't need `php spark serve`: open the address you set in `app.baseURL`.

## 7. Where the file lives and its permissions

```
my-project/
├── public/          ← what the browser can see. NEVER put the .db here
├── writable/
│   ├── ragnos.db        ← the whole database
│   ├── ragnos.db-wal    ← recent changes (WAL mode), part of the database
│   └── ragnos.db-shm    ← shared WAL index
└── .env
```

- **Never inside `public/`.** If the file is there, anyone could download it with all your data, hashed passwords included.
- **All three files are the database.** While the application is running, `-wal` holds changes not yet moved into `.db`. To copy or back up, follow section 11.
- **Permissions on Linux:** the web server user (for example `www-data`) needs write access **to the file and to the folder** that contains it, because SQLite creates the `-wal` and `-shm` files there. `writable/` already meets that requirement in a normal Ragnos install.
- `writable/*.db` is in Ragnos's `.gitignore`: your database won't end up in the repository by accident.

## 8. Concurrency, WAL and `busyTimeout`

Two settings make SQLite behave well with several users:

- **WAL mode** (*write-ahead log*): readers don't wait for the writer. The base script enables it with `PRAGMA journal_mode = WAL`, and it is stored in the file. Check it with `PRAGMA journal_mode;`, which should answer `wal`.
- **`busyTimeout`**: if two people save at once, the second waits up to that long instead of failing right away.

If *database is locked* starts showing up often in `writable/logs/` even with both settings, the application already has more simultaneous writes than SQLite handles comfortably: time to move to MySQL/MariaDB or PostgreSQL (section 13).

## 9. Your own SQL: what changes with SQLite

All the SQL Ragnos generates (grids, searches, forms, reports, API, audit log, master-detail) already works on SQLite. This is what you need to know when you write your own:

- **Names are case-insensitive.** `customerName`, `customername` and `CUSTOMERNAME` are the same column, as in MySQL. You can write them in backticks (`` `customerName` ``) just like for PostgreSQL: SQLite accepts them as they are. That way your SQL works on all six engines.
- **Flexible types.** SQLite doesn't stop you from storing text in an `INTEGER` column and doesn't enforce `VARCHAR(50)` lengths. Ragnos validations (`rules`) are your real protection; declare types anyway, because they decide how values sort and compare.
- **Empty fields.** In numeric or date columns, Ragnos stores an empty field as `NULL`, just like on PostgreSQL. Otherwise SQLite would store `''` as text: it would sort badly and, with foreign keys, a `''` points to no record and the write fails. In your own SQL use `NULL`, not `''`.
- **Dates as text.** SQLite stores dates as `YYYY-MM-DD` text (or `YYYY-MM-DD HH:MM:SS`). In that format they sort and compare correctly; the date functions change (section 10).
- **`LIKE` is case-insensitive only for unaccented letters.** In your SQL, searching "ana" finds "Ana", but "ángel" doesn't find "Ángel". Ragnos searches (grid, reports, `sFilter`) do ignore case and accents, through the `RAGNOS_FOLD()` function Ragnos registers on the connection; you can use it in your SQL: `RAGNOS_FOLD(name) LIKE '%angel%'`.
- **Same result as the other engines.** Sorting, empty values, numbers, dates, money and error messages behave the same on all six engines; details in [What Ragnos makes the same on all six engines](postgresql.md#what-ragnos-makes-the-same-on-all-six-engines).
- **`RIGHT JOIN` and `FULL JOIN` only since SQLite 3.39**, and `ALTER TABLE ... ALTER COLUMN` doesn't exist. To change a column in a migration, CodeIgniter recreates the table for you.
- **A `WITH` joined with `JOIN` may be computed once per row.** If the subquery groups or sorts a large table and you join it to another one, SQLite may repeat it for every row of the other: with 100,000 orders, one of the demo's reports went past 100 seconds. If you only need one value from it, such as the starting date, ask for it in the `WHERE`, which is computed only once: `WHERE date >= (SELECT MIN(since) FROM period)`. The same report came down to 0.4 seconds, and the SQL works on all six engines. To check a query, put `EXPLAIN QUERY PLAN` in front of it: the warning sign is the `WITH` listed as `CO-ROUTINE` and, further down, as a `SCAN` after another table; `MATERIALIZE` means it is computed once.
- **Decimals.** `DECIMAL(10,2)` is stored as a floating-point number. That's enough for a small store's amounts; for strict accounting, prefer MySQL or PostgreSQL.

## 10. Functions that differ between engines

| You need | MySQL/MariaDB | PostgreSQL | SQLite |
| :-- | :-- | :-- | :-- |
| Year of a date | `YEAR(f)` | `EXTRACT(YEAR FROM f)` | `CAST(strftime('%Y', f) AS INTEGER)` |
| Month (number) | `MONTH(f)` | `EXTRACT(MONTH FROM f)` | `CAST(strftime('%m', f) AS INTEGER)` |
| Month name | `MONTHNAME(f)` | `TO_CHAR(f, 'FMMonth')` | Doesn't exist: a `CASE` with the 12 names |
| Subtract months | `DATE_SUB(f, INTERVAL 3 MONTH)` | `f - INTERVAL '3 months'` | `date(f, '-3 months')` (see note) |
| Today | `CURDATE()` | `CURRENT_DATE` | `date('now')` |
| Format a date | `DATE_FORMAT(f, '%d/%m/%Y')` | `TO_CHAR(f, 'DD/MM/YYYY')` | `strftime('%d/%m/%Y', f)` |
| Concatenate | `CONCAT(a, b)` | `CONCAT(a, b)` | `CONCAT(a, b)` (Ragnos adds it if missing) or `a \|\| b` |
| Value if null | `IFNULL(a, b)` | `COALESCE(a, b)` | `IFNULL(a, b)` or `COALESCE(a, b)` |

The most portable are `COALESCE`, `CONCAT`, `CASE`, `ROUND`, `SUM`, `COUNT` and `TRIM`, which work on all three.

!!! warning "Subtracting months at the end of the month"

    `date('2005-05-31', '-3 months')` gives **March 3** on SQLite, because it computes "February 31" and rolls over. MySQL and PostgreSQL give **February 28**. If the result matters, clamp to the last day of the month. The demo dashboard does this in `app/Models/Dashboard.php` (the `mesesAntes()` method).

When a query needs a different function on each engine, ask for the engine and build the expression, as the demo dashboard does:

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

Backing up a SQLite database means copying a file, with one caveat: **don't copy `ragnos.db` while someone is writing**, because recent changes may still be in `ragnos.db-wal`.

Safe ways:

```bash
# 1. From SQL (SQLite 3.27+): writes a complete, consistent copy
sqlite3 writable/ragnos.db "VACUUM INTO 'backups/ragnos-2026-12-04.db'"

# 2. With the sqlite3 client's backup command
sqlite3 writable/ragnos.db ".backup 'backups/ragnos-2026-12-04.db'"

# 3. With the application stopped: copy the .db (and the -wal, if present)
```

`VACUUM INTO` also works from PHP or from any tool that runs SQL on the file. Keep backups **outside `public/`**. To restore, stop the application, **delete `ragnos.db-wal` and `ragnos.db-shm`**, and replace the file: if the old ones stay, SQLite applies them to the restored database and damages it. To back up the uploaded files and the `.env` too, follow [Backup and Recovery](respaldos.md).

## 12. Tools to manage the database

!!! success "Recommended: PyroStudio, by the author of Ragnos"

    [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), the desktop client by the author of Ragnos, opens **SQLite** databases as well as MariaDB, MySQL, PostgreSQL, Oracle, Firebird and SQL Server: one tool for any of Ragnos's engines. On your machine, open `writable/ragnos.db` directly.

    For a SQLite database on a **server**, PyroStudio ships its own HTTP tunnel for this engine: upload `tunnel/pyro_tunnel_sqlite.php` next to your application and manage the file over HTTPS, without downloading it. Download it from [Releases](https://github.com/cgarciagl/PyroStudio/releases) and see the [PyroStudio guide](../herramientas/pyrostudio.md).

```
PyroStudio ──POST: token + dbfile=/path/writable/ragnos.db──► pyro_tunnel_sqlite.php
                                                                │
                              valid token?  is the path inside
                              PYRO_TUNNEL_SQLITE_DIR (if set)?
                                                                │
                                         new SQLite3(path, READWRITE)
```

- **Extension:** it uses PHP's `sqlite3` extension, the same one Ragnos uses. Unlike the PostgreSQL tunnel, the server needs nothing else. If it's missing, the tunnel answers *The PHP SQLite3 extension is not available on this server.*
- **File path:** it isn't configured on the server. You type it in the PyroStudio connection, and it travels with every request (the `dbfile` field). Use the file's absolute path on the server, for example `/home/user/my-app/writable/ragnos.db`.
- **The file must exist:** the tunnel opens it read-write and never creates an empty one. If the path is misspelled, you get an error instead of an empty database.
- **Restrict the folder:** set the `PYRO_TUNNEL_SQLITE_DIR` environment variable to your application's `writable/` folder. The tunnel then only accepts files inside it (compared with `realpath`), so nobody holding the token can open any other file on the server.
- **Token:** like the MySQL tunnel, it requires `PYRO_TUNNEL_TOKEN` (or the file's `$tunnelToken` variable) with at least 16 characters. As with any tunnel, remove it from the server when you don't need it.

Other options:

- **DB Browser for SQLite**: free and cross-platform, built just for SQLite.
- **sqlite3**: the official console; handy for scripts and servers.
- **DBeaver**: free, works with all six Ragnos engines.

## 13. When the application grows: moving to MySQL or PostgreSQL

Ragnos doesn't migrate data between engines, but your code barely changes: the same application runs on all six engines. The path:

1. Create the new database with that engine's scripts (`sampledatabase/ragnos_base.sql` or `sampledatabase/postgresql/ragnos_base.sql`) and your system's tables.
2. Copy the data. For PostgreSQL, [pgloader](https://pgloader.io/) reads SQLite directly (`pgloader sqlite:///path/ragnos.db postgresql://...`). For MySQL, export each table to CSV (PyroStudio, DB Browser or `sqlite3 -csv`) and import it.
3. Switch `.env` to the new engine.
4. Review your own SQL: date functions (section 10) and, on PostgreSQL, the [naming rule](postgresql.md#7-the-naming-rule).

If you write names in backticks and use portable functions from the start, the switch comes down to steps 1 to 3.

## 14. Troubleshooting

| Message | Cause | Fix |
| :-- | :-- | :-- |
| *Class "SQLite3" not found* | The `sqlite3` extension is not enabled | Enable it (section 2) and restart the web server. |
| *unable to open database file* | The folder doesn't exist or the web server can't write to it | Check the `database` path and the permissions of `writable/` (section 7). |
| *attempt to write a readonly database* | The file or its folder belongs to another user | Give the web server user write access to the file **and** the folder. |
| *no such table: gen_usuarios* | You didn't create the database, or `.env` points to another file (SQLite creates an empty one if it doesn't exist) | `php spark ragnos:sqlite` and check `database` in `.env`. |
| *database is locked* | Another write took longer than `busyTimeout`, or a program holds the file with an open transaction | Set `busyTimeout = 5000` and finish the transaction in the other tool. If it's frequent, see section 8. |
| *FOREIGN KEY constraint failed* | The record points to one that doesn't exist, or you're deleting one others use | Check the data; with `foreignKeys = true` SQLite prevents it, like MySQL and PostgreSQL. |
| *no such function: YEAR* (or `MONTH`, `MONTHNAME`, `DATE_FORMAT`, `NOW`) | A MySQL-only function in your SQL | Use the SQLite form or a per-engine branch (section 10). |
| *Invalid session database handler ... Only "MySQLi" and "Postgre" are supported* | You configured database sessions | Keep `FileHandler` in `app/Config/Session.php` (section 5). |
| *The PHP SQLite3 extension is not available on this server.* (PyroStudio) | The tunnel can't find the `sqlite3` extension on the server | Enable it, just as for Ragnos (section 2). |
| *Ya existe ... / Already exists* when running `ragnos:sqlite` | The file is already there | Answer `y` to the prompt or use `--force` (deletes the data). |
| A date filter returns nothing | Dates stored in another format (`04/12/2026`) | Store them as `YYYY-MM-DD`; Ragnos `date` fields already do. |

If the error isn't in the table, check `writable/logs/`: CodeIgniter writes the full failing query there.

## 15. Tests

The Ragnos test suite runs on **in-memory SQLite** by default, so every change to the framework is already tested on this engine:

```bash
vendor/bin/phpunit --no-coverage
```

In addition, Ragnos CI creates the database with `php spark ragnos:sqlite --demo` on every change and walks through the demo in the browser on SQLite (dashboard, catalogs, searches, forms and reports).

## 16. What Ragnos doesn't do for you

So there are no surprises:

- **It doesn't turn SQLite into a server:** writes still go one at a time (section 1).
- **It doesn't translate functions** from MySQL to SQLite, except `CONCAT()`/`CONCAT_WS()` when missing (section 10).
- **It doesn't migrate data** between engines (section 13).
- **It doesn't encrypt the file:** protect it with system permissions and keep it outside `public/`.
- **It doesn't back up for you** (section 11).

Everything else (grids, searches, forms, validations, reports, API, audit log, master-detail and the `ragnos:make` generators) works the same as with the other engines.
