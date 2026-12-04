# Instalación de Ragnos

Esta guía describe cómo instalar Ragnos Framework para crear aplicaciones. Puedes elegir entre dos métodos oficiales: **Composer create-project** (recomendado para desarrollo con terminal) o la **descarga directa del paquete ZIP listo para usar** (sin necesidad de Composer ni terminal).

## Requisitos del Servidor

Ragnos está basado en **CodeIgniter 4**, por lo que comparte sus requisitos mínimos:

- **PHP**: Versión 8.2 o superior (la exige CodeIgniter 4.7).
- **Composer 2.x** (solo si instalas mediante Composer o planeas gestionar paquetes manualmente).
- **Extensiones PHP obligatorias**:
  - intl
  - mbstring
  - json (en PHP 8 siempre viene incluida)
  - mysqli (el driver `MySQLi` con el que CodeIgniter se conecta a MySQL y MariaDB)
- **Extensiones PHP opcionales**:
  - curl (solo si consumes servicios externos con la clase `CURLRequest` de CodeIgniter)
  - fileinfo (recomendada si usas campos de carga de archivos: mejora la detección del tipo MIME)
  - gd (solo si usas la clase `Image` de CodeIgniter para manipular imágenes)
- **Base de Datos**: MariaDB 10.2.1 o superior, o MySQL 8.0 o superior. Los datasets comunes funcionan con versiones anteriores, pero `RQueryController` usa expresiones de tabla comunes (`WITH`), que esas versiones mínimas fueron las primeras en soportar.

!!! note "¿Usas PostgreSQL?"

    El núcleo de Ragnos funciona con **PostgreSQL 15 o superior** (se prueba con 15 y 18) y toda su suite de pruebas corre también contra ese motor.

    - Instala la extensión PHP `pgsql` y usa `database.default.DBDriver = Postgre` en el `.env`.
    - Pon `database.default.charset = utf8` (el `utf8mb4` de MySQL no existe en PostgreSQL).
    - Los scripts para PostgreSQL están en `sampledatabase/postgresql/`.
    - PostgreSQL pasa a minúsculas los nombres sin comillas. En tu propio SQL escribe los nombres camelCase entre acentos graves (`` `customerName` ``) y Ragnos los adapta al motor.
    - En columnas numéricas, de fecha o booleanas, un campo vacío se guarda como `NULL` (PostgreSQL no acepta `''` en ellas).

    Todo el detalle en [Ragnos con PostgreSQL](../avanzado/postgresql.md).

!!! tip "¿Sin servidor de base de datos? Usa SQLite"

    Para aprender, hacer demos o sistemas pequeños, Ragnos funciona también con **SQLite**: toda la base es un archivo en `writable/` y no hay que instalar MySQL ni PostgreSQL.

    - Necesitas la extensión PHP `sqlite3`.
    - Crea la base con `php spark ragnos:sqlite` (agrega `--demo` para la demo). El paquete standalone ya trae `writable/ragnos.db` lista.
    - En el `.env`: `database.default.DBDriver = SQLite3` y `database.default.database = ragnos.db` (el bloque viene comentado en `.env.example`).
    - Solo una persona escribe a la vez: no es para muchos usuarios guardando al mismo tiempo.

    Todo el detalle en [Ragnos con SQLite](../avanzado/sqlite.md).

## Pasos de Instalación

### 1. Obtener el código

Elige la opción que mejor se adapte a tus necesidades y entorno de trabajo:

#### Opción A: Mediante Composer (Recomendada para nuevos proyectos — ultraligera)

La forma estándar y más rápida de iniciar una nueva aplicación con el mínimo consumo de espacio:

1. Ejecuta el comando `create-project` con `--no-dev` en la terminal dentro del directorio de tu servidor web (por ejemplo, en Laragon `c:\laragon\www` o en Linux `/var/www/html`):

    ```bash
    composer create-project --no-dev cgarciagl/ragnos mi-proyecto
    cd mi-proyecto
    ```

    Este comando descarga la última versión estable de Ragnos (excluyendo automáticamente la documentación y la web del framework), instala únicamente las dependencias de ejecución esenciales en `vendor/` (ocupando apenas ~3.9 MB), genera automáticamente el archivo `.env` a partir de `.env.example` y crea una clave criptográfica de cifrado única (`encryption.key`).

    *(Si deseas incluir herramientas para pruebas unitarias con PHPUnit en tu proyecto, puedes omitir el flag `--no-dev`).*

#### Opción B: Paquete ZIP Standalone (Instalación rápida sin Composer)

Ideal para servidores de hosting compartido (cPanel, Plesk), entornos de prueba rápida o si prefieres no utilizar la terminal ni Composer:

1. Descarga el paquete compilado [ragnos.zip](https://github.com/cgarciagl/Ragnos/releases/download/latest/ragnos.zip) desde la última versión en GitHub Releases.
2. Descomprime su contenido directamente en el directorio de tu servidor web (por ejemplo, `c:\laragon\www\mi-proyecto` o `/var/www/html/mi-proyecto`).

!!! success "Todo incluido"
    Este archivo ZIP ya incluye el núcleo de Ragnos, CodeIgniter 4 y todas las dependencias necesarias dentro de la carpeta `vendor/`, sin incluir archivos de documentación ni sitios web adicionales. No necesitas ejecutar `composer install`.

!!! note "¿Dónde está el núcleo de Ragnos?"

    El código del framework vive en la carpeta `src/` bajo el namespace `Ragnos\` (por ejemplo, `Ragnos\Controllers\RDatasetController`). Tu aplicación sigue en `app/`.

### 2. Configuración del Entorno

1. Si descargaste el **paquete ZIP**, copia la plantilla `.env.example` de la raíz del proyecto a `.env`:

    ```bash
    cp .env.example .env
    ```

    *(Si utilizaste `composer create-project`, este paso ya se realizó automáticamente junto con la generación de la clave de cifrado).*

2. Abre el archivo `.env` y ajusta las siguientes variables:

!!! warning "No subas tu `.env` al repositorio"

    El archivo `.env` contiene credenciales y está excluido en `.gitignore`. Versiona solo `.env.example`, sin contraseñas reales.

**Entorno:**

```ini
CI_ENVIRONMENT = development
```

**URL Base:**
Configura la URL de acceso a tu aplicación, terminando siempre con `/`:

```ini
app.baseURL = 'http://localhost/mi-proyecto/public/'
```

*(Usa `'http://mi-proyecto.test/'` si configuraste un Virtual Host que apunte directo a la carpeta pública, o sustituye `public` por `content` si renombraste la carpeta pública).*

**Base de Datos:**
Descomenta y configura las credenciales de tu base de datos:

```ini
database.default.hostname = localhost
database.default.database = nombre_de_tu_bd
database.default.username = tu_usuario
database.default.password = tu_contraseña
database.default.DBDriver = MySQLi
```

### 3. Crear la Base de Datos

Ragnos separa sus tablas en dos scripts dentro de `sampledatabase/`:

| Script | Contenido | ¿Obligatorio? |
| :----- | :-------- | :-----------: |
| `ragnos_base.sql` | Tablas del sistema: usuarios, grupos, bitácora de auditoría y sesiones. Incluye el usuario `admin`. | ✅ |
| `demo_classicmodels.sql` | Demo de la tienda de modelos a escala (**Classicmodels**): catálogos, reportes y panel de ventas. | Opcional |

1. Crea una base de datos vacía con el mismo nombre que pusiste en `database.default.database` (por defecto, `ragnos`):

    ```sql
    CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
    ```

2. Importa las tablas del sistema:

    ```bash
    mysql -u root -p ragnos < sampledatabase/ragnos_base.sql
    ```

3. (Opcional) Importa la demo para explorar Ragnos con datos reales. Consulta [Base de Datos Demo](base_de_datos_demo.md) para conocer su estructura.

    ```bash
    mysql -u root -p ragnos < sampledatabase/demo_classicmodels.sql
    ```

!!! success "Recomendado: PyroStudio, del mismo autor de Ragnos"

    [**PyroStudio**](https://github.com/cgarciagl/PyroStudio) es el cliente de escritorio para **MariaDB, MySQL, SQLite y PostgreSQL** (PostgreSQL desde la versión 2.0) creado por el autor de Ragnos, pensado para trabajar de la mano con el framework. Es libre (MIT), nativo y ultraligero (Tauri + Rust, sin Electron ni Java) y funciona en Windows, macOS y Linux.

    Para cargar los scripts: haz clic derecho sobre la base `ragnos` → *Respaldar / restaurar* → pestaña *Restaurar base de datos* → *Restaurar en BD Existente*, y elige primero `ragnos_base.sql` y después `demo_classicmodels.sql`.

    Además incluye un **túnel HTTP en PHP** para administrar la base de un hosting compartido que no expone el puerto de MySQL (justo donde suele desplegarse Ragnos), **Safe Mode** que pide confirmación ante sentencias destructivas, y credenciales cifradas.

    Descárgalo desde [Releases](https://github.com/cgarciagl/PyroStudio/releases). La guía completa, con el túnel paso a paso, está en [PyroStudio: el compañero de Ragnos](../herramientas/pyrostudio.md).

!!! tip "¿Usas HeidiSQL o phpMyAdmin?"

    Selecciona la base de datos y usa *Archivo → Cargar archivo SQL* (HeidiSQL) o la pestaña *Importar* (phpMyAdmin). Los scripts no fijan el nombre de la base, así que se importan en la que tengas seleccionada.

!!! tip "¿Usas Laragon en Windows?"

    Abre la terminal desde el botón *Terminal* de Laragon: ya incluye `mysql` en el PATH (el usuario `root` no tiene contraseña; puedes omitir `-p`).

!!! warning "Scripts de instalación"

    Ambos scripts eliminan y vuelven a crear sus tablas. Úsalos para instalar, nunca sobre una base con datos que quieras conservar.

!!! info "Con o sin demo"

    Sin la demo, Ragnos arranca con un panel de inicio del sistema (usuarios, grupos y actividad reciente) y el menú solo muestra *Inicio* y *Administración*. Al importar `demo_classicmodels.sql` aparecen automáticamente los menús *Catálogos*, *Reportes* y *Procesos*, y el panel de ventas de la tienda. No hace falta cambiar ninguna configuración ni reiniciar: puedes cargar la demo en cualquier momento.

### 4. Verificar Permisos

Asegúrate de que la carpeta `writable/` y sus subcarpetas tengan permisos de escritura por parte del servidor web.

### 5. Ejecutar

Accede a tu navegador en la URL configurada (ej. `http://localhost/mi-proyecto/public` o simplemente `http://mi-proyecto.test` si usas Laragon).

!!! note "Cambio de carpeta pública"

    La carpeta pública se llama `public` por defecto. Si tu servidor exige otro nombre (por ejemplo, `content` o `public_html`), puedes cambiarlo; consulta [Carpeta pública](configuracion.md#carpeta-publica-public) para ver los pasos.

Deberías ver la pantalla de inicio de sesión. Inicia sesión con el usuario predeterminado:

- **Usuario:** `admin`
- **Contraseña:** `admin`

### 6. Acceso y Datos Demo

Para conocer más sobre los permisos de usuario predeterminados y explorar los datos de ejemplo incluidos (**Classicmodels**), consulta la sección [Base de Datos Demo](base_de_datos_demo.md).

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
