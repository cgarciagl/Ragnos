# Instalación de Ragnos

Esta guía te lleva desde cero hasta ver la demo de Ragnos funcionando en tu navegador. Está escrita para que la sigas paso a paso aunque sea tu primera vez con PHP o con CodeIgniter.

Antes de empezar tienes que tomar **dos decisiones**: cómo obtienes el código y qué base de datos usas. Cualquier combinación funciona; esta sección te ayuda a elegir.

## Elige tu camino

```
            ¿Ya tienes MariaDB/MySQL o PostgreSQL instalado,
             o lo vas a usar en producción?
                              │
            ┌── no / no sé ───┴────── sí ──────┐
            ▼                                  ▼
   SQLite (sin servidor)          MariaDB/MySQL o PostgreSQL
            │                                  │
   ¿Trabajas con Composer?          ¿Trabajas con Composer?
            │                                  │
      ┌─ no ┴── sí ─┐                    ┌─ no ┴── sí ─┐
      ▼             ▼                    ▼             ▼
 ZIP + SQLite   Composer +          ZIP + motor    Composer +
 (la base ya    SQLite              (creas la      motor
  viene lista)  (1 comando           base e        (creas la
                 la crea)            importas)      base e
                                                    importas)
```

| | **SQLite** | **MySQL / MariaDB** | **PostgreSQL 15+** |
| :-- | :-- | :-- | :-- |
| ¿Hay que instalar un servidor de base de datos? | No: es un archivo en `writable/` | Sí (Laragon y XAMPP ya lo traen) | Sí |
| Extensión de PHP que necesitas | `sqlite3` | `mysqli` | `pgsql` |
| **ZIP standalone** | La base con la demo **ya viene** en el ZIP | Creas la base e importas 2 scripts | Creas usuario y base e importas 2 scripts |
| **Composer** | `php spark ragnos:sqlite --demo` | Creas la base e importas 2 scripts | Creas usuario y base e importas 2 scripts |
| Ideal para | Aprender, demos, sistemas pequeños | La mayoría de los proyectos; los ejemplos del libro | Organizaciones que ya usan PostgreSQL |

!!! note "¿Oracle, Firebird o SQL Server?"

    Ragnos también funciona con **Oracle Database 19c o superior** (`oci8` + Instant Client, `php spark ragnos:oracle --demo`), **Firebird 4.0 o superior** (`pdo_firebird`, base en `UTF8`, `php spark ragnos:firebird --demo`) y **Microsoft SQL Server 2017 o superior** (`sqlsrv` + ODBC Driver 17/18, `php spark ragnos:sqlserver --demo`). Como requieren pasos propios, cada uno tiene su guía: [Ragnos con Oracle](../avanzado/oracle.md), [Ragnos con Firebird](../avanzado/firebird.md) y [Ragnos con SQL Server](../avanzado/sqlserver.md). En esta página aparecen en los puntos 1 y 3.

!!! tip "¿Es tu primera vez? ZIP + SQLite"

    Es el camino más corto: descomprimes, copias un archivo de configuración, cambias cuatro líneas y entras. No instalas base de datos ni ejecutas scripts. Después puedes pasar a MySQL/MariaDB o PostgreSQL sin cambiar tu código.

La guía tiene cinco pasos. En los pasos 3 y 4 solo lees la parte de **tu** motor:

```
 1. Revisar requisitos      → PHP 8.2+ y la extensión de tu motor
 2. Obtener el código       → Opción A (Composer) u Opción B (ZIP)
 3. Configurar el .env      → URL + bloque de tu motor
 4. Preparar la base        → 4A MySQL · 4B PostgreSQL · 4C SQLite
 5. Abrir y entrar          → admin / admin
```

## 1. Requisitos

Ragnos está basado en **CodeIgniter 4**, por lo que comparte sus requisitos mínimos:

- **PHP 8.2 o superior** (la exige CodeIgniter 4.7).
- **Extensiones de PHP de siempre:** `intl` y `mbstring` (`json` siempre viene incluida en PHP 8).
- **La extensión de tu motor** (solo una): `mysqli` para MySQL/MariaDB, `pgsql` para PostgreSQL, `sqlite3` para SQLite, `oci8` (con Oracle Instant Client) para Oracle, `pdo_firebird` (`php-interbase` / `fbclient.dll`) para Firebird o `sqlsrv` (con Microsoft ODBC Driver 17/18) para SQL Server.
- **Composer 2.x**, solo si eliges la Opción A.
- **Tu motor de base de datos:** MariaDB 10.2.1+ o MySQL 8.0+ (`RQueryController` usa `WITH`, que llegó en esas versiones), PostgreSQL 15+, SQLite 3.35+ (viene dentro de PHP), Oracle 19c+, Firebird 4.0+ o SQL Server 2017+.
- **Extensiones opcionales:** `curl` (si consumes servicios externos con `CURLRequest`), `fileinfo` (recomendada si usas campos de archivo) y `gd` (si usas la clase `Image`).

Comprueba lo que tienes con:

```bash
php -v
php -m
```

`php -m` lista las extensiones activas: busca `intl`, `mbstring` y la de tu motor. En Windows, si falta alguna, abre `php.ini`, quita el `;` del inicio de su línea (por ejemplo `;extension=intl`) y reinicia Apache o Laragon. En Ubuntu/Debian se instalan con `sudo apt install php-intl php-mbstring php-mysql` (o `php-pgsql`, `php-sqlite3`).

!!! tip "¿Usas Laragon en Windows?"

    Laragon trae PHP y MySQL/MariaDB, y normalmente las extensiones `intl`, `mbstring`, `mysqli` y `sqlite3` ya vienen activas (compruébalo con `php -m`). Abre su terminal con el botón *Terminal*: ahí ya funcionan `php`, `composer` y `mysql`.

## 2. Obtener el código

### Opción A: Composer

Si ya usas Composer, abre una terminal en la carpeta de tu servidor web (en Laragon `C:\laragon\www`, en XAMPP `C:\xampp\htdocs`, en Linux `/var/www/html`) y ejecuta:

```bash
composer create-project --no-dev cgarciagl/ragnos mi-proyecto
cd mi-proyecto
```

Composer descarga la última versión estable de Ragnos, instala en `vendor/` solo lo necesario para ejecutarla (unos 8 MB, casi todo CodeIgniter), **crea el `.env`** a partir de `.env.example` y genera una llave de cifrado (`encryption.key`). Si vas a escribir pruebas con PHPUnit, omite `--no-dev`.

### Opción B: Paquete ZIP standalone

Sin Composer, sin Git y sin terminal. Ideal para empezar en minutos y para hosting compartido (cPanel, Plesk):

1. Descarga [ragnos.zip](https://github.com/cgarciagl/Ragnos/releases/download/latest/ragnos.zip).
2. Crea una carpeta para tu proyecto dentro de la de tu servidor web, por ejemplo `C:\laragon\www\mi-proyecto` o `/var/www/html/mi-proyecto`.
3. Descomprime el ZIP **dentro** de esa carpeta. Al terminar debes ver `app/`, `public/`, `vendor/`, `writable/` y el archivo `.env.example` directamente en `mi-proyecto/`, no en una subcarpeta.

!!! success "Todo incluido"

    El ZIP ya trae el núcleo de Ragnos, CodeIgniter 4 y todas las dependencias en `vendor/`, los scripts SQL de los seis motores en `sampledatabase/` y una base **SQLite con la demo lista** en `writable/ragnos.db`. No necesitas ejecutar `composer install`.

!!! warning "No uses el botón «Code → Download ZIP» de GitHub"

    Ese botón descarga solo el código fuente, sin la carpeta `vendor/`, y la aplicación falla con errores de «clase no encontrada». Descarga siempre `ragnos.zip` del enlace de arriba.

!!! note "¿Dónde está el núcleo de Ragnos?"

    El código del framework vive en `src/` bajo el namespace `Ragnos\` (por ejemplo, `Ragnos\Controllers\RDatasetController`). Tu aplicación vive en `app/`.

## 3. Configurar el `.env`

El archivo `.env` le dice a Ragnos en qué dirección vive tu aplicación y con qué base de datos habla.

**Crea el `.env`.** Con Composer ya existe: salta a la siguiente instrucción. Con el ZIP, copia la plantilla desde la carpeta del proyecto:

```bash
cp .env.example .env          # Linux / macOS / Laragon
copy .env.example .env        # Windows (cmd)
```

(También puedes copiar y renombrar el archivo con el explorador; debe llamarse exactamente `.env`, sin `.txt` al final.)

Ábrelo con cualquier editor de texto y ajusta dos cosas.

!!! warning "No subas tu `.env` al repositorio"

    Contiene credenciales. El ZIP y Composer ya traen un `.gitignore` que lo excluye (y también `writable/ragnos.db` y `vendor/`), así que si conviertes tu proyecto en un repositorio Git no se sube por accidente. Versiona solo `.env.example`, sin contraseñas reales.

### 3.1 La URL base

`app.baseURL` debe ser **exactamente la dirección que escribes en el navegador**, terminada en `/`. Depende de cómo abras la aplicación:

| Cómo abres la aplicación | `app.baseURL` |
| :-- | :-- |
| Laragon, XAMPP o Apache, con la carpeta `mi-proyecto` | `'http://localhost/mi-proyecto/public/'` |
| Laragon con su dominio automático | `'http://mi-proyecto.test/'` |
| `php spark serve` (servidor de PHP, sin Apache) | `'http://localhost:8080/'` |

```ini
app.baseURL = 'http://localhost/mi-proyecto/public/'
```

!!! danger "El error más común de la primera vez"

    `.env.example` trae `http://localhost/ragnos/public/`. Si tu carpeta se llama distinto, o si usas `php spark serve`, y no cambias esta línea, Ragnos te redirige a una dirección que no existe (página no encontrada o «no se puede acceder a este sitio»). Revisa esta línea antes que cualquier otra cosa.

### 3.2 La base de datos

`.env.example` trae **seis bloques**, uno por motor. El de MySQL/MariaDB está activo; los de PostgreSQL, SQLite, Oracle, Firebird y SQL Server están comentados (cada línea empieza con `#`). Deja activo **solo** el bloque de tu motor:

```
 MySQL/MariaDB  → no cambies nada en los bloques; solo ajusta usuario y contraseña
 PostgreSQL     → pon # delante de las 7 líneas de MySQL y quita el # de las de PostgreSQL
 SQLite         → pon # delante de las 7 líneas de MySQL y quita el # de las de SQLite
 Oracle         → pon # delante de las 7 líneas de MySQL y quita el # de las de Oracle
 Firebird       → pon # delante de las 7 líneas de MySQL y quita el # de las de Firebird
 SQL Server     → pon # delante de las 7 líneas de MySQL y quita el # de las de SQL Server
```

Así queda la sección para cada motor (las líneas que no aparecen se quedan con `#`):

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

En Laragon y XAMPP, `root` sin contraseña funciona tal cual. En Linux, usa el usuario que crearás en el paso 4A.

**PostgreSQL**

```ini
database.default.hostname = localhost
database.default.database = ragnos
database.default.username = ragnos
database.default.password = cambia-esta-clave
database.default.DBDriver = Postgre
database.default.DBPrefix =
database.default.port = 5432
database.default.charset = utf8
database.default.DBCollat =
```

`charset = utf8` es obligatorio: con el `utf8mb4` de MySQL la conexión falla.

**SQLite**

```ini
database.default.DBDriver = SQLite3
database.default.database = ragnos.db
database.default.DBPrefix =
database.default.foreignKeys = true
database.default.busyTimeout = 5000
```

`ragnos.db` sin carpeta significa `writable/ragnos.db`. No hay usuario ni contraseña.

**Oracle**

```ini
database.default.DBDriver = Ragnos\Database\OCI8
database.default.hostname = localhost:1521/FREEPDB1
database.default.username = ragnos
database.default.password = cambia-esta-clave
database.default.DBPrefix =
database.default.charset = AL32UTF8
```

`hostname` lleva servidor, puerto y nombre del servicio. Después crea las tablas con `php spark ragnos:oracle --demo`. Todos los pasos, en [Ragnos con Oracle](../avanzado/oracle.md).

**Firebird**

```ini
database.default.DBDriver = Ragnos\Database\Firebird
database.default.hostname = localhost
database.default.port = 3050
database.default.database = /var/lib/firebird/data/ragnos.fdb
database.default.username = ragnos
database.default.password = cambia-esta-clave
database.default.DBPrefix =
database.default.charset = UTF8
```

La base `.fdb` debe estar creada con `DEFAULT CHARACTER SET UTF8`. Después crea las tablas con `php spark ragnos:firebird --demo`. Todos los pasos, en [Ragnos con Firebird](../avanzado/firebird.md).

**SQL Server**

```ini
database.default.DBDriver = Ragnos\Database\SQLSRV
database.default.hostname = localhost
database.default.port = 1433
database.default.database = ragnos
database.default.username = sa
database.default.password = cambia-esta-clave
database.default.DBPrefix =
database.default.charset = utf8
database.default.encrypt = true
database.default.trustServerCertificate = true
```

Requiere el driver ODBC 17/18 de Microsoft y la extensión `sqlsrv`. Después crea las tablas con `php spark ragnos:sqlserver --demo`. Todos los pasos, en [Ragnos con SQL Server](../avanzado/sqlserver.md).

!!! warning "Solo un `DBDriver` activo"

    Si quedan activas líneas de dos motores, **gana la primera del archivo** (CodeIgniter no reemplaza un valor que ya leyó). Como el bloque de MySQL va primero, si olvidas comentarlo Ragnos sigue intentando conectarse a MySQL aunque hayas activado SQLite o PostgreSQL, y la conexión falla de formas confusas. Si algo «no se conecta», busca primero que haya un solo `database.default.DBDriver` sin `#`.

**Llave de cifrado (opcional para la demo).** Con Composer ya está generada. Con el ZIP, puedes crearla con `php spark key:generate`; la demo funciona sin ella, pero conviene tenerla antes de construir tu propia aplicación.

## 4. Preparar la base de datos

Ragnos separa sus tablas en dos scripts por motor:

| Script | Contenido | ¿Obligatorio? |
| :----- | :-------- | :-----------: |
| `ragnos_base.sql` | Tablas del sistema: usuarios, grupos, bitácora de auditoría y sesiones. Incluye el usuario `admin`. | ✅ |
| `demo_classicmodels.sql` | Demo de la tienda de modelos a escala (**Classicmodels**): catálogos, reportes y panel de ventas. | Opcional |

```
 sampledatabase/
 ├── ragnos_base.sql            ← MySQL / MariaDB
 ├── demo_classicmodels.sql     ← MySQL / MariaDB
 ├── postgresql/                ← los mismos dos scripts para PostgreSQL
 ├── sqlite/                    ← los mismos dos scripts para SQLite
 ├── oracle/                    ← los mismos dos scripts para Oracle (php spark ragnos:oracle)
 ├── firebird/                  ← los mismos dos scripts para Firebird (php spark ragnos:firebird)
 └── sqlserver/                 ← los mismos dos scripts para SQL Server (php spark ragnos:sqlserver)
```

Sigue solo la sección de tu motor. Todos los comandos se ejecutan **desde la carpeta del proyecto** (`mi-proyecto/`).

!!! warning "Scripts de instalación"

    Los scripts eliminan y vuelven a crear sus tablas. Úsalos para instalar, nunca sobre una base con datos que quieras conservar.

### 4A. MySQL / MariaDB

1. Crea una base vacía llamada como en tu `.env` (`ragnos`):

    ```bash
    mysql -u root -p -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    ```

    `-p` hace que te pida la contraseña de `root`. En Laragon y XAMPP `root` no tiene contraseña: quita `-p` o solo presiona Enter.

2. Importa las tablas del sistema:

    ```bash
    mysql -u root -p ragnos < sampledatabase/ragnos_base.sql
    ```

3. Importa la demo (opcional, pero recomendada para explorar):

    ```bash
    mysql -u root -p ragnos < sampledatabase/demo_classicmodels.sql
    ```

!!! note "En Linux (Ubuntu, Debian): crea un usuario para Ragnos"

    En estas distribuciones el usuario `root` de MariaDB/MySQL solo entra desde la cuenta `root` del sistema (`sudo`), así que PHP recibe *Access denied for user 'root'@'localhost'* aunque la contraseña esté vacía. Crea un usuario propio:

    ```bash
    sudo mysql -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    sudo mysql -e "CREATE USER 'ragnos'@'localhost' IDENTIFIED BY 'cambia-esta-clave'"
    sudo mysql -e "GRANT ALL PRIVILEGES ON ragnos.* TO 'ragnos'@'localhost'"
    mysql -u ragnos -p ragnos < sampledatabase/ragnos_base.sql
    mysql -u ragnos -p ragnos < sampledatabase/demo_classicmodels.sql
    ```

    Y en el `.env` pon `username = ragnos` y `password = cambia-esta-clave`.

!!! success "Recomendado: PyroStudio, del mismo autor de Ragnos"

    [**PyroStudio**](https://github.com/cgarciagl/PyroStudio) es el cliente de escritorio para **MariaDB, MySQL, SQLite, PostgreSQL, Oracle, Firebird y SQL Server** creado por el autor de Ragnos, pensado para trabajar de la mano con el framework. Es libre (MIT), nativo y ultraligero (Tauri + Rust, sin Electron ni Java) y funciona en Windows, macOS y Linux.

    Si prefieres no usar la terminal: crea la base `ragnos`, elígela en el explorador → *Herramientas* → *Respaldar / restaurar* → pestaña *Restaurar* → *Base existente*, y elige primero `ragnos_base.sql` y después `demo_classicmodels.sql`.

    Además incluye un **túnel HTTP en PHP** para administrar la base de un hosting compartido que no expone el puerto de MySQL (justo donde suele desplegarse Ragnos), **Safe Mode** que pide confirmación ante sentencias destructivas, y credenciales cifradas.

    Descárgalo desde [Releases](https://github.com/cgarciagl/PyroStudio/releases). La guía completa, con el túnel paso a paso, está en [PyroStudio: el compañero de Ragnos](../herramientas/pyrostudio.md).

!!! tip "¿Usas HeidiSQL o phpMyAdmin?"

    Selecciona la base de datos y usa *Archivo → Cargar archivo SQL* (HeidiSQL) o la pestaña *Importar* (phpMyAdmin). Los scripts no fijan el nombre de la base, así que se importan en la que tengas seleccionada.

### 4B. PostgreSQL

Necesitas PostgreSQL 15 o superior instalado y la extensión `pgsql` de PHP activa. Si aún no los tienes, la [guía de PostgreSQL](../avanzado/postgresql.md#2-instalar-postgresql-y-la-extension-de-php) explica cómo instalarlos en Windows, Linux y macOS.

1. Abre la consola de PostgreSQL como superusuario: en Linux `sudo -u postgres psql`, en macOS `psql postgres`, en Windows *SQL Shell (psql)* desde el menú Inicio. Crea el usuario y la base de Ragnos (usa la misma contraseña que pusiste en el `.env`):

    ```sql
    CREATE ROLE ragnos LOGIN PASSWORD 'cambia-esta-clave';
    CREATE DATABASE ragnos OWNER ragnos ENCODING 'UTF8';
    \q
    ```

2. De vuelta en la terminal normal, en la carpeta del proyecto, importa las tablas del sistema y la demo (te pide la contraseña del usuario `ragnos`):

    ```bash
    psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/ragnos_base.sql
    psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/demo_classicmodels.sql
    ```

    Verás líneas como `CREATE TABLE` o `INSERT 0 1`: es normal.

Para la regla de los nombres camelCase y lo que cambia en tu propio SQL, consulta [Ragnos con PostgreSQL](../avanzado/postgresql.md).

### 4C. SQLite

- **Con el ZIP:** no hagas nada. `writable/ragnos.db` ya trae las tablas de Ragnos, el usuario `admin` y la demo.
- **Con Composer:** crea la base con un comando. No necesitas el programa `sqlite3`, solo la extensión de PHP:

    ```bash
    php spark ragnos:sqlite --demo
    ```

    Sin `--demo` crea solo las tablas del sistema. Si el archivo ya existe, te pregunta antes de reemplazarlo.

Detalles, permisos y respaldos en [Ragnos con SQLite](../avanzado/sqlite.md).

## 5. Abrir la aplicación y entrar

En Linux, asegúrate de que el servidor web pueda escribir en `writable/` y sus subcarpetas (con SQLite, también en `writable/ragnos.db`). En Windows y macOS no suele hacer falta nada.

Abre la aplicación de la misma forma que pusiste en `app.baseURL`:

- **Laragon, XAMPP o Apache:** asegúrate de que esté encendido y abre `http://localhost/mi-proyecto/public/` (o `http://mi-proyecto.test/`).
- **Sin Apache:** en la carpeta del proyecto ejecuta `php spark serve`, deja esa terminal abierta y abre `http://localhost:8080/`.

Deberías ver la pantalla de inicio de sesión. Entra con:

- **Usuario:** `admin`
- **Contraseña:** `admin`

Cámbiala en cuanto entres. Si cargaste la demo, verás el panel de ventas y los menús *Catálogos*, *Reportes* y *Procesos*.

!!! info "Con o sin demo"

    Sin la demo, Ragnos arranca con un panel de inicio del sistema (usuarios, grupos y actividad reciente) y el menú solo muestra *Inicio* y *Administración*. Al cargar la demo aparecen automáticamente los menús *Catálogos*, *Reportes* y *Procesos*, y el panel de ventas de la tienda. No hace falta cambiar ninguna configuración ni reiniciar: puedes cargar la demo en cualquier momento.

!!! note "Cambio de carpeta pública"

    La carpeta pública se llama `public` por defecto. Si tu servidor exige otro nombre (por ejemplo, `content` o `public_html`), puedes cambiarlo; consulta [Carpeta pública](configuracion.md#carpeta-publica-public) para ver los pasos.

Para conocer los permisos de usuario predeterminados y explorar los datos de ejemplo (**Classicmodels**), consulta [Base de Datos Demo](base_de_datos_demo.md).

!!! tip "Recomendado: Ragnos DevTools"

    Si vas a programar con Ragnos, instala [Ragnos DevTools](https://chromewebstore.google.com/detail/ragnos-devtools/ddngcmnjkbaoioajkidjdbkgcafnliga), su extensión gratuita para Chrome. Con F12 ves qué hizo cada petición: qué campo falló, qué permiso faltó y qué SQL se ejecutó. La [guía de la extensión](../herramientas/devtools.md) explica cómo usarla.

## Si algo falla

Primero ejecuta el doctor de Ragnos en la carpeta del proyecto. Revisa la versión de PHP y sus extensiones, el `.env` (incluido que haya **un solo** bloque de base de datos activo), `app.baseURL`, los permisos de `writable/`, la conexión, las tablas base, las migraciones y si `admin` sigue con la contraseña de ejemplo. Cada problema viene con la forma de resolverlo:

```bash
php spark ragnos:doctor            # en inglés: php spark ragnos:doctor --lang en
```

```
 ✔ PHP 8.3.6
 ✔ Extensiones de PHP: intl, mbstring, json, sqlite3
 ✘ Hay más de un database.default.DBDriver activo en .env: MySQLi (línea 40), SQLite3 (línea 63). Solo cuenta el primero, así que la aplicación usa MySQLi.
     → Deja activo solo el bloque de tu motor y pon # al inicio de las líneas de los otros.
```

Si el doctor no encuentra nada, busca el síntoma en esta tabla:

| Lo que ves | Causa probable | Solución |
| :-- | :-- | :-- |
| El navegador te lleva a otra dirección y dice «no encontrado» o «no se puede acceder» | `app.baseURL` no coincide con la dirección que usas | Corrígela (paso 3.1). Con `php spark serve` es `http://localhost:8080/`. |
| Página en blanco o error 500 | Falta una extensión de PHP (casi siempre `intl`) | `php -m`, activa la que falte y reinicia (paso 1). Revisa `writable/logs/`. |
| *Class "…" not found* desde la primera página | Falta `vendor/`: descargaste el código fuente de GitHub | Descarga `ragnos.zip` (paso 2) o ejecuta `composer install`. |
| *Access denied for user 'root'@'localhost'* | En Linux, `root` de MySQL no entra desde PHP; o la contraseña del `.env` no coincide | Crea un usuario propio (nota del paso 4A) o corrige la contraseña. |
| *Unknown database 'ragnos'* | No creaste la base, o tiene otro nombre | Paso 4A, o ajusta `database` en el `.env`. |
| *Table 'ragnos.gen_usuarios' doesn't exist* / *no such table: gen_usuarios* | No importaste `ragnos_base.sql`, o el `.env` apunta a otra base u otro archivo | Paso 4 de tu motor; revisa `database` en el `.env`. |
| *invalid value for parameter "client_encoding"* | PostgreSQL con `charset = utf8mb4` | Pon `charset = utf8` (paso 3.2). |
| *password authentication failed* / *Peer authentication failed* (PostgreSQL) | Contraseña distinta o falta `-h localhost` | Usa la contraseña del `CREATE ROLE` y conéctate con `-h localhost`. |
| *Class "SQLite3" not found* | Falta la extensión `sqlite3` | Actívala en `php.ini` y reinicia. |
| Al entrar con `admin`/`admin` dice que los datos son incorrectos | La base es de otra instalación, o ya cambiaste la contraseña | Vuelve a importar `ragnos_base.sql` (borra los usuarios) o usa tu contraseña. |

Si el error no está en la tabla, revisa el archivo más reciente de `writable/logs/`: CodeIgniter guarda ahí el detalle completo.

## Migrar desde versiones anteriores (`app/ThirdParty/Ragnos`)

Si tu proyecto se creó con una versión anterior de Ragnos, el núcleo vivía en `app/ThirdParty/Ragnos` con el namespace `App\ThirdParty\Ragnos`, y CodeIgniter venía copiado en `system/`. Para actualizar:

1. Reemplaza la carpeta `app/ThirdParty/Ragnos` por la nueva carpeta `src/` y elimina `system/`.
2. Copia los cambios de `composer.json` (dependencia `codeigniter4/framework` y autoload `"Ragnos\\": "src/"`), de `app/Config/Paths.php` y de `app/Config/Autoload.php`, y ejecuta `composer install`.
3. Busca y reemplaza en tu código `App\ThirdParty\Ragnos\` por `Ragnos\`.
4. Ejecuta `php spark migrate` (amplía la columna de contraseñas; las claves md5 existentes se actualizan solas en el siguiente inicio de sesión).
5. Si tenías `.env` versionado, quítalo del repositorio con `git rm --cached .env` y cambia cualquier contraseña que haya llegado a subirse.

!!! info "Compatibilidad temporal"

    Ragnos incluye un cargador de alias (`src/Compat/legacy_namespace.php`) para que los `use App\ThirdParty\Ragnos\...` existentes sigan funcionando mientras migras. Está marcado como obsoleto y se eliminará en una versión mayor futura.

---

## ¿Deseas colaborar en el desarrollo de Ragnos?

Si tu objetivo no es crear una aplicación sino colaborar en el desarrollo del núcleo del framework, mejorar la documentación o la web oficial, clona el repositorio completo de GitHub:

```bash
git clone https://github.com/cgarciagl/Ragnos.git
cd Ragnos
composer install
```

*(Nota: Al clonar directamente con Git se descargan también la documentación interna, el sitio web oficial y el suite completo de pruebas).*
