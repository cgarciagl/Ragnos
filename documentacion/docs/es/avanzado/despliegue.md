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

!!! note "Producción con Oracle"

    El servidor web necesita la extensión `oci8` con Oracle Instant Client, que casi ningún hosting compartido ofrece: usa un servidor propio, una máquina virtual o un contenedor (la guía de Oracle trae un `Dockerfile`). En `hostname` va el servicio de producción (`servidor:1521/servicio`); con mucho tráfico, activa DRCP en Oracle y agrega `:POOLED` al final. Dale al usuario de la aplicación solo los permisos que necesitan sus pantallas. Para administrar la base usa [PyroStudio](../herramientas/pyrostudio.md), que también se conecta a Oracle, directo o con su túnel HTTP `tunnel/pyro_tunnel_oci.php` (usa la misma extensión `oci8` que Ragnos). SQL Developer y DBeaver son alternativas. Detalles en [Ragnos con Oracle](oracle.md).

!!! note "Producción con Firebird"

    El servidor web necesita la extensión `pdo_firebird` (`php-interbase` en Linux; `fbclient.dll` en Windows) y la base `.fdb` creada con `DEFAULT CHARACTER SET UTF8`. Para administrar la base la herramienta recomendada es [PyroStudio](../herramientas/pyrostudio.md), que se conecta directo, por SSH o con el túnel HTTP `tunnel/pyro_tunnel_fb.php`. Como alternativas locales puedes usar `isql`, FlameRobin o DBeaver. Detalles en [Ragnos con Firebird](firebird.md).

!!! note "Producción con SQL Server"

    El servidor web necesita el driver **Microsoft ODBC Driver 17/18** y la extensión `sqlsrv` de PHP (`DBDriver = Ragnos\Database\SQLSRV`). Con ODBC 18 y certificados autofirmados fija `encrypt = true` y `trustServerCertificate = true`; en producción con certificado válido (o Azure SQL) deja `trustServerCertificate = false`. Para administrar la base, [PyroStudio](../herramientas/pyrostudio.md) incluye el túnel HTTP `tunnel/pyro_tunnel_mssql.php`; también puedes usar SSMS, Azure Data Studio o `sqlcmd`. Detalles en [Ragnos con SQL Server](sqlserver.md).

### Migraciones y credenciales

Ejecuta las migraciones pendientes en cada despliegue. Entre otras cosas, amplían la columna de contraseñas para usar `password_hash()`:

```bash
php spark migrate
```

Antes de abrir el sistema, cambia la contraseña de `admin` desde el menú de usuario → *Cambiar contraseña* (pide la actual y al menos 8 caracteres).

!!! info "Contraseñas de versiones anteriores"

    Si tu base viene de una versión de Ragnos que guardaba contraseñas con md5, no hace falta restablecerlas: cada usuario sigue entrando con su clave y Ragnos actualiza su hash a `password_hash()` en ese primer inicio de sesión (requiere haber ejecutado `php spark migrate`).

!!! success "Administra la base de producción con PyroStudio"

    En un hosting compartido el puerto de MySQL casi nunca está abierto. [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), el cliente de escritorio del mismo autor de Ragnos, se conecta mediante un **túnel HTTP**: subes `tunnel/pyro_tunnel.php` junto a tu aplicación y administras la base por HTTPS, sin abrir puertos. El túnel exige un token secreto de al menos 16 caracteres y, por defecto, solo se conecta a bases en `localhost`. Como no arranca CodeIgniter, no lee tu `.env`: el token va dentro del archivo (`$tunnelToken`) o en la variable de entorno `PYRO_TUNNEL_TOKEN` del servidor. Marca la conexión con el entorno *Producción* para que su Modo Seguro pida confirmación ante sentencias destructivas, y usa *Respaldar / restaurar* para respaldar antes de cada despliegue. El paso a paso está en [PyroStudio: el compañero de Ragnos](../herramientas/pyrostudio.md#4-administrar-la-base-de-produccion-con-el-tunel-http).

    ¿Tu aplicación usa PostgreSQL? PyroStudio trae un túnel para ese motor: sube `tunnel/pyro_tunnel_pgsql.php` en lugar de `pyro_tunnel.php`. Este túnel usa la extensión nativa **`pgsql`** de PHP, la misma que usa Ragnos, así que no hace falta activar nada más. Otra opción, si tienes acceso SSH, es un túnel SSH (`ssh -L 5432:localhost:5432 usuario@servidor`). Más detalles en [Ragnos con PostgreSQL](postgresql.md).

    ¿Tu aplicación usa SQLite? PyroStudio trae también un túnel para ese motor: sube `tunnel/pyro_tunnel_sqlite.php` y administras el archivo `.db` del servidor por HTTPS. Usa la misma extensión `sqlite3` que Ragnos, exige el mismo token de al menos 16 caracteres y la ruta absoluta del archivo la escribes en la conexión de PyroStudio (el archivo debe existir: el túnel nunca crea uno vacío). Define `PYRO_TUNNEL_SQLITE_DIR` con la carpeta `writable/` para que solo acepte archivos dentro de ella. Recuerda que el archivo debe quedar fuera de `public/` (por ejemplo en `writable/`) y que el usuario del servidor web necesita permiso de escritura en el archivo y en su carpeta. Más detalles en [Ragnos con SQLite](sqlite.md).

## 4. Carpeta pública y servidor web

Apunta el *Document Root* del servidor a la carpeta pública de Ragnos (`public`). Si tu hosting exige otro nombre (`content`, `public_html`, `www`), renómbrala y actualiza `$publicDirectory` en `app/Config/Paths.php`; consulta [Configuración](../fundamentos/configuracion.md#carpeta-publica-public).

Si no puedes elegir la carpeta raíz y descomprimes el proyecto completo dentro de `public_html`, el `.htaccess` de la raíz del proyecto impide que Apache entregue el `.env`, la base SQLite o el código. No lo borres. Nginx no lo lee: ahí `root` tiene que apuntar a la carpeta pública.

Desactiva el Auto Routing (`$autoRoute = false`). Ragnos no lo necesita: registrará rutas explícitas solo para sus acciones y los métodos que declares, con las mismas URLs. Consulta [Trabajar sin Auto Routing](../fundamentos/configuracion.md#trabajar-sin-auto-routing-rutas-explicitas).

## 5. Eliminar archivos de desarrollo

Se recomienda no subir archivos innecesarios al servidor de producción:

- Tests (`tests/`)
- Archivos de git (`.git/`, `.gitignore`)
- Documentación interna (`documentacion/`)
- Archivos SQL de ejemplos (`sampledatabase/`)

## 6. Respaldos

Programa desde el primer día un respaldo de la base **y** de los archivos subidos: [Respaldos y recuperación](respaldos.md) trae el script y los pasos para restaurar.

## 7. Actualizar Ragnos más adelante

El núcleo de Ragnos vive en tu proyecto (`src/`), así que `composer update` no lo actualiza. Sigue la guía [Actualizar Ragnos](../fundamentos/actualizacion.md). Antes de salir a producción, confirma también que los filtros `csrf` y `secureheaders` están activos en `app/Config/Filters.php` ([Configuración](../fundamentos/configuracion.md#seguridad-csrf-y-cabeceras-seguras)).

!!! tip "Revisión final con `ragnos:doctor`"

    En el servidor, ejecuta `php spark ragnos:doctor`. En producción no debe quedar ningún ✘. Si `CI_ENVIRONMENT = production` o `app.baseURL` es una dirección pública, el doctor es más estricto y marca como error:

    - la contraseña de ejemplo de `admin`;
    - `CI_ENVIRONMENT` distinto de `production` en una dirección pública;
    - un `.env`, un `.git`, un `composer.lock` o una base SQLite que el servidor web entregue a cualquiera (los pide por HTTP para comprobarlo).

    También avisa si el sitio no usa `https`, si falta `cookie.secure = true` y si el login no limita los intentos de contraseña. El comando sale con código 1 si hay errores, así que puedes usarlo en tu script de despliegue o en CI; con `--json` entrega el resultado en JSON.

## Solución de Problemas Comunes

**Error 404 en todas las páginas excepto el Home:**
Esto suele ser un problema de configuración del servidor web (Apache/Nginx) que no está redirigiendo las peticiones a `index.php`.
Asegúrate de que el archivo `.htaccess` de la carpeta pública (`public/.htaccess`) esté presente y que el módulo `mod_rewrite` esté activo en Apache.

**Página en blanco o Error 500:**
Verifica los logs en `writable/logs/` para ver el error real, ya que en modo producción no se muestran en pantalla.
