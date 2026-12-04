# Guía de Despliegue (Production)

Esta guía cubre los pasos esenciales para llevar tu aplicación Ragnos de un entorno de desarrollo local a un servidor de producción.

## 1. Configuración de Entorno

!!! danger "Importante"

    En producción, **nunca** debes ejecutar la aplicación en modo `development`. Esto expondría información sensible y ralentizaría la aplicación.

1. Edita el archivo `.env` en tu servidor.
2. Establece la variable de entorno:

```ini
CI_ENVIRONMENT = production
```

Esto desactivará la barra de depuración (debug toolbar), ocultará los errores detallados de PHP en pantalla y activará el caché de configuraciones.

## 2. Permisos del Sistema de Archivos

Asegúrate de que el usuario del servidor web (ej. `www-data` en Apache/Nginx) tenga permisos de **escritura** en la carpeta `writable` y todas sus subcarpetas.

```bash
chmod -R 775 writable/
chown -R www-data:www-data writable/
```

Las demás carpetas (`app`, `src`, `vendor` y la carpeta pública `public`) deben ser de solo lectura para el servidor web por motivos de seguridad, a menos que tengas necesidades específicas.

## 3. Base de Datos

Actualiza las credenciales de conexión en el archivo `.env` apuntando a tu base de datos de producción.

Asegúrate de que `app.baseURL` esté configurado correctamente con el dominio real (HTTPS recomendado).

```ini
app.baseURL = 'https://mi-sistema-produccion.com/'
```

### Migraciones y credenciales

Ejecuta las migraciones pendientes en cada despliegue. Entre otras cosas, amplían la columna de contraseñas para usar `password_hash()`:

```bash
php spark migrate
```

Antes de abrir el sistema, cambia la contraseña de `admin` desde el menú de usuario → *Cambiar contraseña* (pide la actual y al menos 8 caracteres).

!!! info "Contraseñas de versiones anteriores"

    Si tu base viene de una versión de Ragnos que guardaba contraseñas con md5, no hace falta restablecerlas: cada usuario sigue entrando con su clave y Ragnos actualiza su hash a `password_hash()` en ese primer inicio de sesión (requiere haber ejecutado `php spark migrate`).

### Administrar la base en producción

En un hosting compartido el puerto de la base casi nunca está abierto a internet. Las opciones habituales son el phpMyAdmin del hosting, un túnel SSH si tienes acceso (`ssh -L 3306:localhost:3306 usuario@servidor`) o un cliente que se conecte por HTTP.

!!! tip "Con PyroStudio, por túnel HTTP"

    [PyroStudio](https://github.com/cgarciagl/PyroStudio), el cliente de escritorio del autor de Ragnos, se conecta mediante un script PHP que subes junto a tu aplicación:

    1. En PyroStudio, *Configuración y Preferencias* (`Ctrl+,`) → *Base de Datos & Tablas* → *Guardar pyro_tunnel.php*. Puedes escribir el token dentro del archivo al guardarlo.
    2. El token debe tener al menos 16 caracteres. Va en el archivo (`$tunnelToken`) o en la variable de entorno `PYRO_TUNNEL_TOKEN` del servidor. El túnel no arranca CodeIgniter, así que **no lee tu `.env`**.
    3. Sube el archivo a `public/`; el `.htaccess` de Ragnos lo sirve directamente (`https://tu-dominio/pyro_tunnel.php`).
    4. Crea una conexión de tipo *Túnel HTTP* con esa URL, el token y el usuario de MySQL de tu aplicación, y márcala con el entorno *Producción* para que su Modo Seguro pida confirmación ante sentencias destructivas.

    Por defecto el túnel solo se conecta a bases en `localhost` (puertos 3306 y 3307) y bloquea temporalmente las IP que fallan el token. Úsalo con HTTPS y retíralo cuando no lo necesites. Sus variables están en el [SECURITY.md de PyroStudio](https://github.com/cgarciagl/PyroStudio/blob/main/SECURITY.md).

    - **SQLite:** usa `tunnel/pyro_tunnel_sqlite.php`, con la misma extensión `sqlite3` que Ragnos; la ruta absoluta del archivo va en la conexión, el archivo debe existir y `PYRO_TUNNEL_SQLITE_DIR` lo limita a `writable/`. Ver [Ragnos con SQLite](sqlite.md).
    - **PostgreSQL (PyroStudio 2.0 en adelante):** usa `tunnel/pyro_tunnel_pgsql.php`, que necesita la extensión `pdo_pgsql` además de la `pgsql` de Ragnos. Ver [Ragnos con PostgreSQL](postgresql.md).

Con cualquier herramienta, respalda la base antes de ejecutar `php spark migrate` en producción.

## 4. Carpeta pública y servidor web

Apunta el *Document Root* del servidor a la carpeta pública de Ragnos (`public`). Si tu hosting exige otro nombre (`content`, `public_html`, `www`), renómbrala y actualiza `$publicDirectory` en `app/Config/Paths.php`; consulta [Configuración](../fundamentos/configuracion.md#carpeta-publica-public).

Para mayor seguridad puedes desactivar el Auto Routing (`$autoRoute = false`): Ragnos registrará rutas explícitas solo para sus acciones. Consulta [Trabajar sin Auto Routing](../fundamentos/configuracion.md#trabajar-sin-auto-routing-rutas-explicitas).

## 5. Eliminar archivos de desarrollo

Se recomienda no subir archivos innecesarios al servidor de producción:

- Tests (`tests/`)
- Archivos de git (`.git/`, `.gitignore`)
- Documentación interna (`documentacion/`)
- Archivos SQL de ejemplos (`sampledatabase/`)

## Solución de Problemas Comunes

**Error 404 en todas las páginas excepto el Home:**
Esto suele ser un problema de configuración del servidor web (Apache/Nginx) que no está redirigiendo las peticiones a `index.php`.
Asegúrate de que el archivo `.htaccess` de la carpeta pública (`public/.htaccess`) esté presente y que el módulo `mod_rewrite` esté activo en Apache.

**Página en blanco o Error 500:**
Verifica los logs en `writable/logs/` para ver el error real, ya que en modo producción no se muestran en pantalla.
