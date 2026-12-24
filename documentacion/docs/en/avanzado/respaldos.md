# Backup and Recovery

A system built with Ragnos lives in two places: the **database** and the **project folder**. Backing up only the database leaves out the files your users uploaded; backing up with Git leaves out those files and the `.env` too.

![What you back up and what is created again](img/respaldo_partes.jpg)

## What to Back Up

| What | Where it is | Does Git keep it? |
| :--- | :--- | :--- |
| Data, users, permissions, saved filters, and audit log | Database | No |
| Passwords and server configuration | `.env` | No |
| Uploaded public files | `public/assets/uploads/`, `public/assets/img/usuarios/` (user photos), and every `uploadPath` you declare | No |
| [Private](../datasets/campos.md) files (`'private' => true`) | `writable/uploads/` | No |
| Your code, `src/`, and `composer.lock` | The rest of the project | Yes |
| `vendor/`, `writable/cache/`, `writable/session/`, `writable/debugbar/` | | Not needed: they are created again |

The database only stores the **path** of each file. If you restore the database without the files, the screens open normally, `ragnos:doctor` reports no errors, and downloads return 404.

!!! warning "If you use your own `uploadPath`, add it to `.gitignore`"

    The Ragnos `.gitignore` excludes `public/assets/uploads/` and `public/assets/img/usuarios/`. For any other folder (say, `'uploadPath' => 'assets/img/fotos'`), add `public/assets/img/fotos/*`. Otherwise your users' documents end up in the Git history.

    If they are already in Git, don't run `git rm --cached` without a copy: the next `git pull` on the server deletes them there.

## Backing Up

Database first, files second. Ragnos doesn't delete replaced files from disk, so in that order every file the database mentions is in the copy, even if someone uploads one halfway through.

### 1. The Database

**MySQL / MariaDB**

```bash
mysqldump --single-transaction --routines --triggers --no-tablespaces \
    --default-character-set=utf8mb4 -u ragnos -p ragnos > ragnos.sql
```

`--single-transaction` copies one exact moment without stopping the system. `utf8mb4` keeps accents and emojis.

**PostgreSQL**

```bash
pg_dump -h localhost -U ragnos -Fc ragnos > ragnos.dump
```

**SQLite**

```bash
sqlite3 writable/ragnos.db "VACUUM INTO '/path/backups/ragnos.db'"
```

Don't copy the `.db` directly while the system is in use: the latest changes may still be in `ragnos.db-wal`.

**Others**

Use your engine's own tool: `expdp` for Oracle, `gbak` for Firebird, and `BACKUP DATABASE` for SQL Server.

With [PyroStudio](../herramientas/pyrostudio.md) you can also do it without a terminal: *Backup / restore* → *Backup database*.

### 2. The Files

From the project folder:

```bash
tar -czf /path/backups/files.tar.gz \
    --exclude=./vendor --exclude='./writable/cache/*' --exclude='./writable/session/*' \
    --exclude='./writable/debugbar/*' --exclude='./writable/logs/*' --exclude='./writable/*.db*' .
```

It includes the `.env`, the code, and every folder with uploaded files. On a host without a terminal, compress the project folder with the file manager (turn on *show hidden files* so the `.env` is included).

### Doing It Every Day

Keep this script outside the public folder and schedule it with `cron`:

```bash
#!/bin/sh
# backup.sh: database + files, keeps 30 days
set -eu
umask 077                               # only the owner can read the backups
PROJECT=/var/www/ragnos
TARGET=/var/backups/ragnos
DATABASE=ragnos
TODAY=$(date +%Y-%m-%d-%H%M)

mkdir -p "$TARGET"
# /root/ragnos.cnf contains: [client], user=... and password=...
mysqldump --defaults-extra-file=/root/ragnos.cnf --single-transaction --routines --triggers \
    --no-tablespaces --default-character-set=utf8mb4 "$DATABASE" > "$TARGET/database-$TODAY.sql"
gzip "$TARGET/database-$TODAY.sql"
tar -czf "$TARGET/files-$TODAY.tar.gz" -C "$PROJECT" \
    --exclude=./vendor --exclude='./writable/cache/*' --exclude='./writable/session/*' \
    --exclude='./writable/debugbar/*' --exclude='./writable/logs/*' --exclude='./writable/*.db*' .
find "$TARGET" -name '*.gz' -mtime +30 -delete
```

```cron
30 2 * * * /root/backup.sh
```

Copy the backups to **another server or service**: if the disk is lost, so are the ones stored on it. Treat them as confidential data, because they carry the `.env` and all of your users' information. Never leave them inside `public/`.

## Restoring

These steps work for a new server and for replacing a damaged installation. In the second case, close access to the site first and **rename the old folder** instead of extracting over it.

1. **The files**, into an empty folder:

    ```bash
    mkdir /var/www/ragnos
    tar -xzf files.tar.gz -C /var/www/ragnos
    cd /var/www/ragnos
    composer install --no-dev
    ```

2. **The database, always into an empty one.** If it exists, drop it and create it again (make a copy first if it holds anything you want to keep). A backup loaded on top only replaces its own tables; the ones created later stay, including `migrations`, and you end up with a mixed database.

    **MySQL / MariaDB**

    ```bash
    mysql -u root -p -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    mysql -u ragnos -p ragnos < ragnos.sql
    ```

    If you added views, triggers, or functions and the user is a different one, the load stops **halfway** with `ERROR 1227 ... SUPER`. Create the empty database again and load the backup without the original owner:

    ```bash
    sed -E 's/DEFINER=`[^`]+`@`[^`]+`//g' ragnos.sql | mysql -u ragnos -p ragnos
    ```

    **PostgreSQL**

    ```bash
    createdb -h localhost -U postgres -O ragnos ragnos
    pg_restore -h localhost -U ragnos --no-owner --no-privileges -d ragnos ragnos.dump
    ```

    **SQLite**

    ```bash
    rm -f writable/ragnos.db writable/ragnos.db-wal writable/ragnos.db-shm
    cp /path/backups/ragnos.db writable/ragnos.db
    ```

    Always delete the old `-wal` and `-shm`: SQLite would apply them to the restored database and damage it.

3. **The `.env`**: if the server, the domain, or the database password changed, adjust `app.baseURL` and `database.default.*`.
4. **Permissions**: the web server must be able to write to `writable/` and to the upload folders.

    ```bash
    chown -R www-data:www-data writable public/assets/uploads public/assets/img/usuarios
    ```

5. **Restart PHP** (`php-fpm` or Apache) so it doesn't keep using old code from memory.
6. **Check**: run `php spark ragnos:doctor --lang en`, sign in, and open one record with a public file and one with a private file.

Users sign in with the same password and the same authenticator app, and API tokens that were valid at backup time keep working. Anyone who changed their password **after** the backup goes back to the previous one.

!!! tip "Rehearse it before you need it"

    Restore a real backup into another folder and another database, with a different `app.baseURL`. It is the only way to know that it works and how long it takes you.

## Rolling Back a Ragnos Upgrade

The procedure is in [Upgrading Ragnos](../fundamentos/actualizacion.md#going-back-to-the-previous-version).
