# Ragnos with SQL Server

Ragnos runs on **Microsoft SQL Server 2017 or later** (tested in CI against SQL Server 2019 and 2022) with every Ragnos 2.0 feature: CRUD, master-detail, case- and accent-insensitive search, grid filters, reports, CSV/Excel import, bulk actions, per-group permissions, two-factor authentication, dashboards, audit log and explorer, REST API, MCP server, and code generators (`ragnos:make` and `ragnos:make:query`).

It works both for **new applications** (with Ragnos base tables and the Classicmodels demo) and for **existing SQL Server databases** —common in ERPs, payroll, and .NET administrative systems— with non-`dbo` schemas, `IDENTITY`, `BIT`, `NVARCHAR`, `DATETIME2` columns, and `camelCase` or `PascalCase` names.

CodeIgniter 4 ships a `SQLSRV` driver built on Microsoft's official `sqlsrv` extension, but it lacks several pieces Ragnos needs. Ragnos provides its own subclass (`Ragnos\Database\SQLSRV`) with no extra Composer dependencies.

## In short

1. Install **Microsoft ODBC Driver 17 or 18 for SQL Server** and the PHP **`sqlsrv`** extension.
2. Create the database in SQL Server (for example `CREATE DATABASE ragnos`).
3. Configure `.env` with `database.default.DBDriver = Ragnos\Database\SQLSRV`, `hostname`, `port = 1433`, `database`, `username`, `password`, `encrypt`, and `trustServerCertificate`.
4. Run `php spark ragnos:sqlserver` (add `--demo` to also load the Classicmodels sample store).
5. Verify your setup with `php spark ragnos:doctor`.

---

## 1. Supported versions

- **Minimum supported:** **SQL Server 2017** (internal version `14.0`: adds `CONCAT_WS`, `TRANSLATE`, `STRING_AGG`, `OFFSET/FETCH`, and runs on Linux/Docker).
- **Tested in CI:** **SQL Server 2019 and 2022** with PHP 8.3, `sqlsrv`, and ODBC Driver 18.
- **Azure SQL Database:** shares the same T-SQL engine and should work identically (not tested in CI; set `encrypt = true` and `trustServerCertificate = false`).
- **Out of scope:** SQL Server 2016 and older; `pdo_sqlsrv` connections (CodeIgniter 4 uses the `sqlsrv` extension, not PDO).

---

## 2. Installing SQL Server and the `sqlsrv` extension

### A local SQL Server for development (Docker)

The fastest way to spin up SQL Server 2022 locally:

```bash
docker run -d --name mssql -p 1433:1433 \
  -e ACCEPT_EULA=Y \
  -e MSSQL_SA_PASSWORD='YourPassword#2026' \
  mcr.microsoft.com/mssql/server:2022-latest
```

Then create the database (via `sqlcmd`, SSMS, Azure Data Studio, or Docker):

```bash
docker exec mssql /opt/mssql-tools18/bin/sqlcmd \
  -S localhost -U sa -P 'YourPassword#2026' -C \
  -Q "CREATE DATABASE ragnos"
```

### Linux (Ubuntu 24.04 / Debian)

1. Add Microsoft's apt repository and install ODBC Driver 18 plus build headers:

```bash
curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | sudo gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg
curl -fsSL https://packages.microsoft.com/config/ubuntu/24.04/prod.list | sudo tee /etc/apt/sources.list.d/mssql-release.list
sudo apt-get update
sudo ACCEPT_EULA=Y apt-get install -y msodbcsql18 unixodbc-dev php8.3-dev php-pear
```

2. Install and enable the `sqlsrv` extension from PECL:

```bash
sudo pecl install sqlsrv
echo "extension=sqlsrv.so" | sudo tee /etc/php/8.3/mods-available/sqlsrv.ini
sudo phpenmod sqlsrv
php -m | grep -i sqlsrv
# sqlsrv
```

Restart Apache or PHP-FPM if you use a web server.

### Windows (Laragon, XAMPP, or standalone PHP)

1. Install **Microsoft ODBC Driver 18 for SQL Server** (Microsoft `.msi` installer; version 17 also works).
2. Download the official **Microsoft Drivers for PHP for SQL Server** (*SQLSRV*) DLLs from GitHub (`microsoft/msphpsql`), matching your PHP version, architecture (`x64`/`x86`), and thread safety (`ts` Thread Safe for Apache/Laragon/XAMPP, `nts` Non-Thread Safe for IIS/FastCGI): for example `php_sqlsrv_83_ts_x64.dll`.
3. Copy the DLL into PHP's `ext/` folder and enable it in `php.ini`:
   ```ini
   extension=php_sqlsrv_83_ts_x64.dll
   ```
4. Restart your web server and confirm `sqlsrv` appears in `php -m`.

### Docker (PHP image)

In a `Dockerfile` based on `php:8.3-fpm` or `php:8.3-apache` (Debian 12):

```dockerfile
RUN apt-get update && apt-get install -y curl gnupg2 unixodbc-dev \
    && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
    && curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list > /etc/apt/sources.list.d/mssql-release.list \
    && apt-get update && ACCEPT_EULA=Y apt-get install -y msodbcsql18 \
    && pecl install sqlsrv && docker-php-ext-enable sqlsrv \
    && rm -rf /var/lib/apt/lists/*
```

---

## 3. Configuring `.env`

Enable the SQL Server block in `.env` (and comment out the other engine blocks):

```ini
database.default.DBDriver = Ragnos\Database\SQLSRV
database.default.hostname = localhost
database.default.port = 1433
database.default.database = ragnos
database.default.username = sa
database.default.password = YourPassword#2026
database.default.DBPrefix =
database.default.charset = utf8
database.default.encrypt = true
database.default.trustServerCertificate = true
```

### Certificates and ODBC Driver 18

Starting with **ODBC Driver 18**, Microsoft encrypts all connections by default and **rejects self-signed certificates**. CodeIgniter 4's built-in `SQLSRV` driver only passes `Encrypt`, without `TrustServerCertificate`. Ragnos's driver (`Ragnos\Database\SQLSRV`) adds `database.default.trustServerCertificate`:

- **Local development / Docker (self-signed certificate):** `encrypt = true` and `trustServerCertificate = true` (or `encrypt = false`).
- **Production / Azure SQL (valid certificate):** `encrypt = true` and `trustServerCertificate = false`.

### Windows Authentication

If PHP runs on Windows in the same domain and you want Integrated Security, leave `username` and `password` empty in `.env`: the driver omits `UID` and `PWD` automatically.

### Always use `Ragnos\Database\SQLSRV`

Do not use plain `DBDriver = SQLSRV`: `php spark ragnos:doctor` will flag it. Ragnos's subclass handles `TrustServerCertificate`, `IDENTITY_INSERT`, stripping `IDENTITY` columns from `UPDATE`, non-`dbo` schemas, unqualified CTEs, and full metadata for the generator.

---

## 4. Creating Ragnos tables and the demo

The installer uses your `.env` connection and **does not require `sqlcmd`**:

```bash
# Ragnos base tables only (users, groups, permissions, filters, audit log)
php spark ragnos:sqlserver

# Base tables + Classicmodels sample store
php spark ragnos:sqlserver --demo

# Replace existing tables
php spark ragnos:sqlserver --demo --force
```

The SQL scripts live in `sampledatabase/sqlserver/ragnos_base.sql` and `sampledatabase/sqlserver/demo_classicmodels.sql` (they can also be run directly in SSMS, Azure Data Studio, or `sqlcmd`).

Verify everything is ready:

```bash
php spark ragnos:doctor
```

---

## 5. How Ragnos works with SQL Server

### Table and column names

Unlike Oracle and Firebird, names in SQL Server **are written as-is**, with no special case-folding rule: standard collations (`*_CI_*`, such as `SQL_Latin1_General_CP1_CI_AS`) are case-insensitive for object and column names, so `gen_usuarios`, `customerNumber`, and `CustomerName` work out of the box.

> If you connect to an existing database created with a case-sensitive collation (`*_CS_*`), write table and column names in your controllers using the exact casing stored in SQL Server.

### Unicode text and accent-insensitive search

- Ragnos scripts use **`NVARCHAR` / `NVARCHAR(MAX)`** and open the connection with `CharacterSet = UTF-8`, storing any Unicode text regardless of server collation.
- The Query Builder sends strings as Unicode literals (`N'...'`), and so do search patterns. Without that prefix, SQL Server converts the text to the database code page and stores `?` for any character that does not fit (for example Greek, Cyrillic, or emoji in a `SQL_Latin1_General_CP1_CI_AS` database).
- In `LIKE`, the bracket `[` is a wildcard in SQL Server; Ragnos escapes it so searching `[A]` finds the literal text.
- In SQL Server, `LIKE` follows the column collation, which is usually accent-sensitive (`*_AS`). Ragnos compares values that have accents or other special characters with `CAST((expression) AS NVARCHAR(MAX)) COLLATE Latin1_General_CI_AI`, and the rest with a lighter comparison, in grid search and "contains" filters, so searching `jose nunez` finds `José Núñez` even on `*_CS_AS` columns.

### `IDENTITY` columns

SQL Server enforces two well-known rules on `IDENTITY` columns:

1. You cannot insert an explicit value without turning `SET IDENTITY_INSERT table ON`.
2. You cannot include an `IDENTITY` column in an `UPDATE ... SET` clause (not even with the same value).

`Ragnos\Database\SQLSRV`'s Query Builder handles both automatically:

- If an `INSERT` (or `insertBatch`) specifies a non-null value for the `IDENTITY` column, it wraps just that statement with `SET IDENTITY_INSERT ... ON` / `OFF`. If the value is `NULL`, it omits the column so SQL Server generates the ID.
- If an `UPDATE` includes the `IDENTITY` column in the payload, it removes it from `SET` before executing. If no other column remains, the `UPDATE` does nothing.
- In `insertBatch`, rows with an explicit ID go inside `IDENTITY_INSERT` and rows with a `NULL` ID go in a separate `INSERT` without that column, so you can mix both in one batch.

### Non-`dbo` schemas

Give the schema in the controller with `$this->setTableName('sales.invoices')`; without one, Ragnos uses `dbo`. One application can use tables from several schemas, and the generator takes the same name: `php spark ragnos:make Sales/Invoices --table sales.invoices`. The driver queries `sys.columns`, foreign keys, and indexes filtered by the table's actual schema.

### Data types in the generator (`ragnos:make`)

`php spark ragnos:make` inspects `sys.columns` and maps SQL Server types automatically:

| SQL Server type | Ragnos field type |
|---|---|
| `INT IDENTITY`, `BIGINT IDENTITY` | Auto-increment primary key (hidden in form) |
| `BIT` | Switch (`switch`) |
| `NVARCHAR(n)`, `VARCHAR(n)`, `UNIQUEIDENTIFIER` | Text (`text`) |
| `NVARCHAR(MAX)`, `VARCHAR(MAX)`, `NTEXT` | Text area (`textarea`) |
| `DATETIME2`, `DATETIME`, `SMALLDATETIME`, `DATETIMEOFFSET` | Date and time (`datetime`) |
| `DATE` | Date (`date`) |
| `DECIMAL`, `NUMERIC`, `MONEY`, `SMALLMONEY` | Currency / decimal number |

Decimals are read with a leading zero (`0.50`, not `.50`), and `DATETIME2` values with no fractional seconds reach the form as `2025-03-15 10:00:00`, as on the other engines.

### Many people at once: `READ_COMMITTED_SNAPSHOT`

On a regular SQL Server installation, whoever reads a row waits for whoever is writing it, and the other way around. With many people in the system, some people's lists and searches delay other people's saves. With this setting, readers see the last saved version and nobody waits for a read, as in Oracle or PostgreSQL:

```sql
ALTER DATABASE ragnos SET READ_COMMITTED_SNAPSHOT ON;
```

- Do it once per database, **with nobody connected**: the statement waits for the other connections to finish.
- Check that it is on (it must return `1`):

```sql
SELECT is_read_committed_snapshot_on FROM sys.databases WHERE name = 'ragnos';
```

- SQL Server keeps the previous row versions in `tempdb`: watch its space on a server with heavy writing.
- On Azure SQL Database it is already on.
- Two people saving the same row still go one at a time, and Ragnos's conflict warning works the same.

### `portableSql()` and hand-written SQL

When you write hand-written SQL (in `RQueryController`, `'query'` fields, or reports) and pass it through `portableSql()`:

- Backticks `` `column` `` become `[column]` (without touching single-quoted string literals).
- `LIMIT n`, `LIMIT n OFFSET m`, and `LIMIT m, n` become `OFFSET m ROWS FETCH NEXT n ROWS ONLY` (adding `ORDER BY (SELECT NULL)` if the query, or the subquery holding the `LIMIT`, has no `ORDER BY`).
- You can use `ORDER BY` in an `RQueryController` base query: Ragnos wraps it in a CTE and adds `OFFSET 0 ROWS`, because SQL Server rejects `ORDER BY` inside a CTE without `TOP` or `OFFSET`. The order the user picks in the grid still wins.
- `CONCAT()` and `CONCAT_WS()` are native since SQL Server 2017 and stay untouched.
- `PortableSql::year()`, `month()`, and `yearMonth()` produce `YEAR()`, `MONTH()`, and `FORMAT(col, 'yyyy-MM')`.

---

## 6. Honest limits

- **SQL Server 2016 or older:** not supported (lacks `CONCAT_WS`, `TRANSLATE`, `STRING_AGG`).
- **`pdo_sqlsrv` extension:** not used; CodeIgniter 4 and Ragnos use the `sqlsrv` extension.
- **Indexes on `NVARCHAR(MAX)`:** SQL Server does not allow indexes or `UNIQUE` constraints on `NVARCHAR(MAX)` columns. Use bounded `NVARCHAR(n)` (up to 450 characters for standard B-tree indexes) on indexed or unique columns.
- **Savepoints:** SQL Server uses `SAVE TRANSACTION` / `ROLLBACK TRANSACTION` without `RELEASE`; Ragnos handles this automatically in the audit trail.
- **Data migration:** Ragnos does not ship a tool to migrate existing data from MySQL/PostgreSQL to SQL Server; use SSMA or CSV export/import.
