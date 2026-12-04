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

### Migrations and Credentials

Run pending migrations on every deployment. Among other things, they widen the password column to use `password_hash()`:

```bash
php spark migrate
```

Before opening the system, change the `admin` password from the user menu → *Change password* (it asks for the current one and at least 8 characters).

!!! info "Passwords from earlier versions"

    If your database comes from a Ragnos version that stored md5 passwords, there's no need to reset them: each user keeps logging in with their password, and Ragnos upgrades its hash to `password_hash()` on that first login (requires having run `php spark migrate`).

### Managing the production database

On shared hosting the database port is almost never open to the internet. The usual options are the hosting's phpMyAdmin, an SSH tunnel if you have access (`ssh -L 3306:localhost:3306 user@server`), or a client that connects over HTTP.

!!! tip "With PyroStudio, over an HTTP tunnel"

    [PyroStudio](https://github.com/cgarciagl/PyroStudio), the desktop client by the author of Ragnos, connects through a PHP script you upload next to your application:

    1. In PyroStudio, *Settings & Preferences* (`Ctrl+,`) → *Database & Tables* → *Save pyro_tunnel.php*. You can write the token into the file when saving it.
    2. The token must be at least 16 characters long. It goes in the file (`$tunnelToken`) or in the server's `PYRO_TUNNEL_TOKEN` environment variable. The tunnel does not boot CodeIgniter, so it **does not read your `.env`**.
    3. Upload the file to `public/`; Ragnos' `.htaccess` serves it directly (`https://your-domain/pyro_tunnel.php`).
    4. Create an *HTTP Tunnel* connection with that URL, the token and your application's MySQL user, and tag it with the *Production* environment so its Safe Mode asks for confirmation before destructive statements.

    By default the tunnel only connects to databases on `localhost` (ports 3306 and 3307) and temporarily blocks IPs that fail the token. Use it over HTTPS and remove it when you don't need it. Its variables are listed in [PyroStudio's SECURITY.md](https://github.com/cgarciagl/PyroStudio/blob/main/SECURITY.md).

    - **SQLite:** use `tunnel/pyro_tunnel_sqlite.php`, with the same `sqlite3` extension as Ragnos; the file's absolute path goes in the connection, the file must exist, and `PYRO_TUNNEL_SQLITE_DIR` restricts it to `writable/`. See [Ragnos with SQLite](sqlite.md).
    - **PostgreSQL (PyroStudio 2.0 onwards):** use `tunnel/pyro_tunnel_pgsql.php`, which needs the `pdo_pgsql` extension in addition to Ragnos' `pgsql`. See [Ragnos with PostgreSQL](postgresql.md).

Whatever tool you use, back up the database before running `php spark migrate` in production.

## 4. Public Folder and Web Server

Point the server's *Document Root* to the Ragnos public folder (`public`). If your hosting requires another name (`content`, `public_html`, `www`), rename it and update `$publicDirectory` in `app/Config/Paths.php`; see [Configuration](../fundamentos/configuracion.md#public-folder-public).

For extra security you can disable Auto Routing (`$autoRoute = false`): Ragnos will register explicit routes for its actions only. See [Working Without Auto Routing](../fundamentos/configuracion.md#working-without-auto-routing-explicit-routes).

## 5. Remove Development Files

We recommend not uploading files that are unnecessary in production:

- Tests (`tests/`)
- Git files (`.git/`, `.gitignore`)
- Internal documentation (`documentacion/`)
- SQL sample files (`sampledatabase/`)

## Common Troubleshooting

**404 Error on all pages except Home:**
This is usually because the web server (Apache/Nginx) is not routing requests to `index.php`.
Make sure the public folder's `.htaccess` file (`public/.htaccess`) is present and that `mod_rewrite` is enabled in Apache.

**Blank Page or 500 Error:**
Check the logs in `writable/logs/` for the real error, since production mode hides it.
