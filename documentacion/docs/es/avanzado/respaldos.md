# Respaldos y recuperación

Un sistema hecho con Ragnos vive en dos lugares: la **base de datos** y la **carpeta del proyecto**. Respaldar solo la base deja fuera los archivos que subieron tus usuarios; respaldar con Git deja fuera esos archivos y también el `.env`.

![Qué se respalda y qué se vuelve a crear](img/respaldo_partes.jpg)

## Qué hay que respaldar

| Qué | Dónde está | ¿Lo guarda Git? |
| :--- | :--- | :--- |
| Datos, usuarios, permisos, filtros guardados y bitácora | Base de datos | No |
| Contraseñas y configuración del servidor | `.env` | No |
| Archivos públicos subidos | `public/assets/uploads/`, `public/assets/img/usuarios/` (fotos de usuarios) y cada `uploadPath` que declares | No |
| Archivos [privados](../datasets/campos.md) (`'private' => true`) | `writable/uploads/` | No |
| Tu código, `src/` y `composer.lock` | El resto del proyecto | Sí |
| `vendor/`, `writable/cache/`, `writable/session/`, `writable/debugbar/` | | No hace falta: se vuelven a crear |

La base guarda solo la **ruta** de cada archivo. Si restauras la base sin los archivos, las pantallas abren bien, `ragnos:doctor` no marca errores y las descargas dan 404.

!!! warning "Si usas un `uploadPath` propio, agrégalo a `.gitignore`"

    El `.gitignore` de Ragnos excluye `public/assets/uploads/` y `public/assets/img/usuarios/`. Con otra carpeta (por ejemplo, `'uploadPath' => 'assets/img/fotos'`), agrega `public/assets/img/fotos/*`. Si no, los documentos de tus usuarios terminan en el historial de Git.

    Si ya los habías guardado en Git, no uses `git rm --cached` sin una copia: al hacer `git pull` en el servidor, Git los borra de ahí.

## Respaldar

Primero la base y después los archivos. Ragnos no borra del disco los archivos reemplazados, así que en ese orden todo archivo que menciona la base está en la copia, aunque alguien suba uno a la mitad.

### 1. La base de datos

**MySQL / MariaDB**

```bash
mysqldump --single-transaction --routines --triggers --no-tablespaces \
    --default-character-set=utf8mb4 -u ragnos -p ragnos > ragnos.sql
```

`--single-transaction` copia un momento exacto sin detener el sistema. `utf8mb4` conserva los acentos y los emojis.

**PostgreSQL**

```bash
pg_dump -h localhost -U ragnos -Fc ragnos > ragnos.dump
```

**SQLite**

```bash
sqlite3 writable/ragnos.db "VACUUM INTO '/ruta/respaldos/ragnos.db'"
```

No copies el `.db` directamente con el sistema en uso: los últimos cambios pueden estar todavía en `ragnos.db-wal`.

**Otros**

Usa la herramienta de tu motor: `expdp` en Oracle, `gbak` en Firebird y `BACKUP DATABASE` en SQL Server.

Con [PyroStudio](../herramientas/pyrostudio.md) también puedes hacerlo sin terminal: *Respaldar / restaurar* → *Respaldar base de datos*.

### 2. Los archivos

Desde la carpeta del proyecto:

```bash
tar -czf /ruta/respaldos/archivos.tar.gz \
    --exclude=./vendor --exclude='./writable/cache/*' --exclude='./writable/session/*' \
    --exclude='./writable/debugbar/*' --exclude='./writable/logs/*' --exclude='./writable/*.db*' .
```

Incluye el `.env`, el código y todas las carpetas de archivos subidos. En un hosting sin terminal, comprime la carpeta del proyecto con el administrador de archivos (activa *mostrar archivos ocultos* para que entre el `.env`).

### Hacerlo todos los días

Guarda este script fuera de la carpeta pública y prográmalo con `cron`:

```bash
#!/bin/sh
# respaldo.sh: base de datos + archivos, conserva 30 días
set -eu
umask 077                               # solo el dueño puede leer los respaldos
PROYECTO=/var/www/ragnos
DESTINO=/var/respaldos/ragnos
BASE=ragnos
HOY=$(date +%Y-%m-%d-%H%M)

mkdir -p "$DESTINO"
# /root/ragnos.cnf contiene: [client], user=... y password=...
mysqldump --defaults-extra-file=/root/ragnos.cnf --single-transaction --routines --triggers \
    --no-tablespaces --default-character-set=utf8mb4 "$BASE" > "$DESTINO/base-$HOY.sql"
gzip "$DESTINO/base-$HOY.sql"
tar -czf "$DESTINO/archivos-$HOY.tar.gz" -C "$PROYECTO" \
    --exclude=./vendor --exclude='./writable/cache/*' --exclude='./writable/session/*' \
    --exclude='./writable/debugbar/*' --exclude='./writable/logs/*' --exclude='./writable/*.db*' .
find "$DESTINO" -name '*.gz' -mtime +30 -delete
```

```cron
30 2 * * * /root/respaldo.sh
```

Copia los respaldos a **otro servidor o servicio**: si se pierde el disco, se pierden también los que estén en él. Trátalos como datos confidenciales, porque llevan el `.env` y toda la información de tus usuarios. Nunca los dejes dentro de `public/`.

## Restaurar

Estos pasos sirven para un servidor nuevo y para reemplazar una instalación dañada. En el segundo caso, cierra primero el acceso al sitio y **renombra la carpeta anterior** en lugar de descomprimir encima.

1. **Los archivos**, en una carpeta vacía:

    ```bash
    mkdir /var/www/ragnos
    tar -xzf archivos.tar.gz -C /var/www/ragnos
    cd /var/www/ragnos
    composer install --no-dev
    ```

2. **La base, siempre en una base vacía.** Si existe, bórrala y créala de nuevo (haz antes una copia si tiene algo que quieras conservar). Un respaldo cargado encima solo reemplaza sus propias tablas; las que se crearon después se quedan, incluida `migrations`, y la base queda mezclada.

    **MySQL / MariaDB**

    ```bash
    mysql -u root -p -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    mysql -u ragnos -p ragnos < ragnos.sql
    ```

    Si agregaste vistas, *triggers* o funciones y el usuario es otro, la carga se detiene **a la mitad** con `ERROR 1227 ... SUPER`. Vuelve a crear la base vacía y carga el respaldo sin el dueño original:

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
    cp /ruta/respaldos/ragnos.db writable/ragnos.db
    ```

    Borra siempre el `-wal` y el `-shm` anteriores: SQLite los aplicaría sobre la base restaurada y la dañaría.

3. **El `.env`**: si cambió el servidor, el dominio o la contraseña de la base, ajusta `app.baseURL` y `database.default.*`.
4. **Permisos**: el servidor web debe poder escribir en `writable/` y en las carpetas de archivos subidos.

    ```bash
    chown -R www-data:www-data writable public/assets/uploads public/assets/img/usuarios
    ```

5. **Reinicia PHP** (`php-fpm` o Apache) para que no siga usando código anterior en memoria.
6. **Comprueba**: `php spark ragnos:doctor`, inicia sesión y abre un registro con un archivo público y otro con un archivo privado.

Los usuarios entran con la misma contraseña y la misma app autenticadora, y los tokens de la API que estaban vigentes al respaldar siguen sirviendo. Quien cambió su contraseña **después** del respaldo vuelve a la anterior.

!!! tip "Ensáyalo antes de necesitarlo"

    Restaura un respaldo real en otra carpeta y otra base, con otro `app.baseURL`. Es la única forma de saber que sirve y cuánto tardas.

## Volver atrás una actualización de Ragnos

El procedimiento está en [Actualizar Ragnos](../fundamentos/actualizacion.md#volver-a-la-version-anterior).
