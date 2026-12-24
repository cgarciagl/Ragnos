# Deployment Guide (Production)

This guide covers the essential steps to take your Ragnos application from local development to a production server.

## 1. Environment Configuration

!!! danger "Important"

    In production, **never** run the application in `development` mode. It exposes sensitive information and slows the application down.

1. Edit the `.env` file on the server.
2. Set the environment variable:

```ini
CI_ENVIRONMENT = production
```

This disables the debug toolbar, hides detailed PHP errors, and enables configuration caching.

## 2. File System Permissions

Make sure the web server user (e.g. `www-data` on Apache/Nginx) has **write** permission on the `writable` folder and its subfolders.

```bash
chmod -R 775 writable/
chown -R www-data:www-data writable/
```

For security, the other folders (`app`, `src`, `vendor`, and the public folder `public`) should be read-only for the web server, unless you have specific needs.

## 3. Database

Update the connection credentials in `.env` so they point to the production database.

Make sure `app.baseURL` is set correctly to your real domain (HTTPS is recommended).

```ini
app.baseURL = 'https://my-production-system.com/'
```

!!! note "Production with Oracle"

    The web server needs the `oci8` extension with Oracle Instant Client, which almost no shared hosting offers: use your own server, a virtual machine or a container (the Oracle guide includes a `Dockerfile`). `hostname` holds the production service (`server:1521/service`); with heavy traffic, enable DRCP in Oracle and add `:POOLED` at the end. Give the application user only the privileges its screens need. To manage the database use [PyroStudio](../herramientas/pyrostudio.md), which also connects to Oracle, directly or through its `tunnel/pyro_tunnel_oci.php` HTTP tunnel (it uses the same `oci8` extension as Ragnos). SQL Developer and DBeaver are alternatives. Details in [Ragnos with Oracle](oracle.md).

!!! note "Production with Firebird"

    The web server needs the `pdo_firebird` extension (`php-interbase` on Linux; `fbclient.dll` on Windows) and the `.fdb` database created with `DEFAULT CHARACTER SET UTF8`. The recommended administration tool is [PyroStudio](../herramientas/pyrostudio.md), which connects directly, over SSH or through the HTTP tunnel `tunnel/pyro_tunnel_fb.php`. Local alternatives include `isql`, FlameRobin and DBeaver. Details in [Ragnos with Firebird](firebird.md).

!!! note "Production with SQL Server"

    The web server needs **Microsoft ODBC Driver 17/18** and the PHP `sqlsrv` extension (`DBDriver = Ragnos\Database\SQLSRV`). With ODBC 18 and self-signed certificates set `encrypt = true` and `trustServerCertificate = true`; in production with a valid certificate (or Azure SQL) keep `trustServerCertificate = false`. To manage the database, [PyroStudio](../herramientas/pyrostudio.md) includes the `tunnel/pyro_tunnel_mssql.php` HTTP tunnel; local alternatives include SSMS, Azure Data Studio and `sqlcmd`. Details in [Ragnos with SQL Server](sqlserver.md).

### Migrations and Credentials

Run pending migrations on every deployment. Among other things, they widen the password column to use `password_hash()`:

```bash
php spark migrate
```

Before opening the system, change the `admin` password from the user menu → *Change password* (it asks for the current one and at least 8 characters).

!!! info "Passwords from earlier versions"

    If your database comes from a Ragnos version that stored md5 passwords, there's no need to reset them: each user keeps logging in with their password, and Ragnos upgrades its hash to `password_hash()` on that first login (requires having run `php spark migrate`).

!!! success "Manage the production database with PyroStudio"

    On shared hosting, the MySQL port is almost never open. [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), the desktop client by the author of Ragnos, connects through an **HTTP tunnel**: upload `tunnel/pyro_tunnel.php` next to your application and manage the database over HTTPS, without opening ports. The tunnel requires a secret token of at least 16 characters and, by default, only connects to databases on `localhost`. Since it does not boot CodeIgniter, it does not read your `.env`: the token goes inside the file (`$tunnelToken`) or in the server's `PYRO_TUNNEL_TOKEN` environment variable. Tag the connection with the *Production* environment so its Safe Mode asks for confirmation before destructive statements, and use *Backup / restore* to back up before each deployment. The step by step is in [PyroStudio: Ragnos' companion](../herramientas/pyrostudio.md#4-managing-the-production-database-with-the-http-tunnel).

    Does your application use PostgreSQL? PyroStudio includes a tunnel for that engine: upload `tunnel/pyro_tunnel_pgsql.php` instead of `pyro_tunnel.php`. This tunnel uses PHP's native **`pgsql`** extension, the same one Ragnos uses, so nothing else needs to be enabled. Another option, if you have SSH access, is an SSH tunnel (`ssh -L 5432:localhost:5432 user@server`). More details in [Ragnos with PostgreSQL](postgresql.md).

    Does your application use SQLite? PyroStudio also includes a tunnel for that engine: upload `tunnel/pyro_tunnel_sqlite.php` and manage the server's `.db` file over HTTPS. It uses the same `sqlite3` extension as Ragnos, requires the same token of at least 16 characters, and you type the file's absolute path in the PyroStudio connection (the file must exist: the tunnel never creates an empty one). Set `PYRO_TUNNEL_SQLITE_DIR` to the `writable/` folder so it only accepts files inside it. Remember that the file must stay outside `public/` (for example in `writable/`) and that the web server user needs write access to the file and its folder. More details in [Ragnos with SQLite](sqlite.md).

## 4. Public Folder and Web Server

Point the server's *Document Root* to the Ragnos public folder (`public`). If your hosting requires another name (`content`, `public_html`, `www`), rename it and update `$publicDirectory` in `app/Config/Paths.php`; see [Configuration](../fundamentos/configuracion.md#public-folder-public).

If you can't choose the root folder and you unzip the whole project inside `public_html`, the `.htaccess` in the project root keeps Apache from serving the `.env`, the SQLite database or the code. Don't delete it. Nginx doesn't read it: there, `root` has to point to the public folder.

Turn off Auto Routing (`$autoRoute = false`). Ragnos does not need it: it will register explicit routes only for its actions and the methods you declare, with the same URLs. See [Working Without Auto Routing](../fundamentos/configuracion.md#working-without-auto-routing-explicit-routes).

## 5. Remove Development Files

We recommend not uploading files that are unnecessary in production:

- Tests (`tests/`)
- Git files (`.git/`, `.gitignore`)
- Internal documentation (`documentacion/`)
- SQL sample files (`sampledatabase/`)

## 6. Backups

From day one, schedule a backup of the database **and** the uploaded files: [Backup and Recovery](respaldos.md) has the script and the steps to restore.

## 7. Upgrading Ragnos Later

The Ragnos core lives in your project (`src/`), so `composer update` does not upgrade it. Follow the [Upgrading Ragnos](../fundamentos/actualizacion.md) guide. Before going to production, also confirm that the `csrf` and `secureheaders` filters are enabled in `app/Config/Filters.php` ([Configuration](../fundamentos/configuracion.md#security-csrf-and-secure-headers)).

!!! tip "Final check with `ragnos:doctor`"

    On the server, run `php spark ragnos:doctor --lang en`. In production there should be no ✘. If `CI_ENVIRONMENT = production` or `app.baseURL` is a public address, the doctor is stricter and reports as an error:

    - `admin`'s sample password;
    - `CI_ENVIRONMENT` other than `production` on a public address;
    - a `.env`, `.git`, `composer.lock` or SQLite database that the web server hands to anyone (it requests them over HTTP to find out).

    It also warns if the site doesn't use `https`, if `cookie.secure = true` is missing and if the login doesn't limit password attempts. The command exits with code 1 when there are errors, so you can use it in your deployment script or in CI; `--json` prints the result as JSON.

## Common Troubleshooting

**404 Error on all pages except Home:**
This is usually because the web server (Apache/Nginx) is not routing requests to `index.php`.
Make sure the public folder's `.htaccess` file (`public/.htaccess`) is present and that `mod_rewrite` is enabled in Apache.

**Blank Page or 500 Error:**
Check the logs in `writable/logs/` for the real error, since production mode hides it.
