# Ragnos con Oracle

Ragnos funciona con **Oracle Database 19c o superior** usando el mismo código que con MySQL/MariaDB, PostgreSQL o SQLite. No hay una "versión Oracle" de Ragnos: instalas la extensión `oci8`, cambias la conexión en el `.env`, creas las tablas con `php spark ragnos:oracle` y listo.

Esta guía explica cómo instalarlo, cómo configurarlo, cómo trabajar sobre **esquemas de Oracle que ya existen** (por ejemplo, el de un sistema universitario como Banner) y qué debes tener en cuenta **cuando escribes tu propio SQL**.

```
              Tu aplicación (app/)
                      │
        ┌─────────────┴──────────────┐
        │  SQL que genera Ragnos     │  ← ya funciona en los seis motores,
        │  (grillas, búsquedas,      │     no tienes que hacer nada
        │   reportes, altas, API)    │
        ├────────────────────────────┤
        │  SQL que escribes tú       │  ← aquí aplican las reglas
        │  ('query', setQuery(),     │     de las secciones 7 a 10
        │   executeQuery, modelos)   │
        └─────────────┬──────────────┘
                      │
            driver Ragnos\Database\OCI8
            (extensión oci8 + Instant Client)
                      │
              Oracle Database 19c+
```

!!! info "¿Cuándo elegir Oracle?"

    Elige Oracle si tu organización ya lo tiene, si tus datos viven ahí o si vas a construir pantallas nuevas sobre un sistema que corre en Oracle. Para un proyecto nuevo sin esa condición, MySQL/MariaDB, PostgreSQL o SQLite son más fáciles de instalar. Los seis motores tienen el mismo soporte: cada cambio a Ragnos se prueba en todos.

## En resumen

Si ya conoces Oracle, estos son los pasos. Cada uno se explica en detalle más abajo.

```
 1. Oracle 19c+ (o Oracle Database Free)   (sección 2)
 2. Instant Client + extensión oci8        (sección 2)
 3. Usuario de la aplicación               (sección 3)
 4. .env con DBDriver =                    (sección 4)
    Ragnos\Database\OCI8
 5. php spark ragnos:oracle --demo         (sección 5)
 6. php spark serve → admin / admin        (sección 6)
```

## 1. Versiones soportadas

| Componente | Versión | Notas |
| :-- | :-- | :-- |
| Oracle Database | **19c, 21c, 23ai** (y Oracle Database Free) | 19c es la versión de soporte largo más usada, así que Ragnos no usa nada exclusivo de 23ai. El CI de Ragnos prueba cada cambio con Oracle Database Free 23. |
| PHP | 8.2 o superior | Igual que con los demás motores. |
| Extensión de PHP | `oci8` 3.4 o superior | `pdo_oci` **no** sirve en su lugar. |
| Oracle Instant Client | 19 o superior | Es la biblioteca que usa `oci8` para hablar con Oracle. Un Instant Client 23 se conecta también a una base 19c. |
| Driver de Ragnos | `Ragnos\Database\OCI8` | Viene con Ragnos. Extiende el driver `OCI8` de CodeIgniter con todo lo que Ragnos necesita (sección 7). |

Para saber qué tienes:

```bash
php -m | grep oci8                 # debe imprimir "oci8" (en Windows: php -m | findstr oci8)
php --ri oci8                      # versión de oci8 y del Instant Client
```

Y en la base, con cualquier cliente:

```sql
SELECT banner_full FROM v$version;
```

## 2. Instalar Oracle, el Instant Client y la extensión oci8

`oci8` no habla con Oracle por sí misma: necesita las bibliotecas de **Oracle Instant Client**. Por eso la instalación tiene dos partes, el Instant Client y la extensión.

```
   PHP ── extensión oci8 ── Oracle Instant Client ── red (puerto 1521) ── Oracle Database
          (php.ini)         (bibliotecas de Oracle)
```

### Una base Oracle para desarrollar: Oracle Database Free en Docker

Si no tienes un servidor Oracle a mano, Oracle Database Free es gratuita y corre en Docker. La imagen de la comunidad `gvenzl/oracle-free` arranca en segundos y crea el usuario de la aplicación por ti:

```bash
docker run -d --name oracle -p 1521:1521 \
  -e ORACLE_PASSWORD=clave-de-system \
  -e APP_USER=ragnos -e APP_USER_PASSWORD=cambia-esta-clave \
  gvenzl/oracle-free:23-slim-faststart
```

Espera a que `docker logs oracle` diga *DATABASE IS READY TO USE!*. La base de pruebas se llama `FREEPDB1` y el usuario `ragnos` ya existe con los permisos necesarios (puedes saltarte la sección 3). Es la misma imagen que usa el CI de Ragnos.

### Linux (Ubuntu / Debian)

1. Descarga de [oracle.com/database/technologies/instant-client](https://www.oracle.com/database/technologies/instant-client/downloads.html) los paquetes ZIP **Basic** (o *Basic Light*) y **SDK** de tu arquitectura, y descomprímelos en `/opt/oracle`:

    ```bash
    sudo mkdir -p /opt/oracle && cd /opt/oracle
    sudo unzip ~/Descargas/instantclient-basic-linux.x64-23.*.zip
    sudo unzip ~/Descargas/instantclient-sdk-linux.x64-23.*.zip
    echo /opt/oracle/instantclient_23_26 | sudo tee /etc/ld.so.conf.d/oracle-instantclient.conf
    sudo ldconfig
    ```

    Cambia `instantclient_23_26` por el nombre de la carpeta que se creó.

2. Instala la biblioteca `libaio`, que el Instant Client necesita:

    ```bash
    sudo apt install libaio1        # Debian 12, Ubuntu 22.04
    ```

    !!! warning "Ubuntu 24.04"

        En Ubuntu 24.04 el paquete se llama `libaio1t64` y el archivo cambió de nombre, así que el Instant Client no lo encuentra (*libaio.so.1: cannot open shared object file*). Crea el enlace:

        ```bash
        sudo apt install libaio1t64
        sudo ln -s /usr/lib/x86_64-linux-gnu/libaio.so.1t64 /usr/lib/x86_64-linux-gnu/libaio.so.1
        ```

3. Compila la extensión con PECL. Cuando pregunte por el Instant Client, responde `instantclient,/opt/oracle/instantclient_23_26`:

    ```bash
    sudo apt install php-dev php-pear build-essential
    sudo pecl install oci8
    echo "extension=oci8.so" | sudo tee /etc/php/8.3/mods-available/oci8.ini
    sudo phpenmod oci8
    ```

    Cambia `8.3` por tu versión de PHP. Para no contestar la pregunta: `echo "instantclient,/opt/oracle/instantclient_23_26" | sudo pecl install oci8`.

4. Reinicia el servidor web o PHP-FPM y comprueba con `php -m | grep oci8`.

En Oracle Linux, RHEL o Rocky, el Instant Client también se instala por RPM (`dnf install oracle-instantclient-release-el9` y luego `oracle-instantclient-basic` y `-devel`), y el repositorio de Remi trae `php-oci8` ya compilado.

### Windows (Laragon, XAMPP o PHP suelto)

1. Descarga el **Instant Client Basic** para Windows x64 y descomprímelo, por ejemplo en `C:\oracle\instantclient_23_26`.
2. Agrega esa carpeta al `PATH` de Windows (Configuración → Sistema → Información → Configuración avanzada → Variables de entorno → `Path` → Nuevo). El Instant Client necesita además el *Microsoft Visual C++ Redistributable* más reciente, que casi siempre ya está instalado.
3. Descarga la extensión desde [pecl.php.net/package/oci8](https://pecl.php.net/package/oci8): entra en el enlace **DLL** de la versión más reciente y elige el ZIP de **tu** versión de PHP, de 64 bits, y *Thread Safe* (TS) o *Non Thread Safe* (NTS) según tu PHP (`php -i | findstr "Thread"`). Laragon y XAMPP con Apache usan TS.
4. Copia `php_oci8_19.dll` del ZIP a la carpeta `ext` de tu PHP. Ese archivo sirve para el Instant Client 19 y posteriores, incluido el 23.
5. Abre `php.ini` (el que indica `php --ini`), agrega la línea `extension=oci8_19` y guarda.
6. Reinicia Apache (o todo Laragon) y comprueba con `php -m | findstr oci8`.

!!! tip "Si PHP no carga la extensión en Windows"

    *Unable to load dynamic library 'oci8_19'* casi siempre significa que Windows no encuentra el Instant Client: revisa que su carpeta esté en el `PATH` **del sistema** y reinicia la computadora (Apache no lee el `PATH` nuevo hasta reiniciar). Si dice *The specified module could not be found*, revisa que la DLL sea de tu misma versión de PHP y del mismo tipo (TS/NTS).

### macOS

Oracle publica el Instant Client para macOS (Apple Silicon e Intel) como imagen DMG. Instala los paquetes Basic y SDK siguiendo las instrucciones de la página de descarga y compila con `pecl install oci8`, respondiendo con la ruta de la carpeta del Instant Client. Para la base, usa Oracle Database Free en Docker (arriba).

### Docker (imagen de PHP)

Si tu aplicación corre en un contenedor basado en la imagen oficial de PHP:

```dockerfile
FROM php:8.3-apache
RUN apt-get update && apt-get install -y unzip libaio1 && rm -rf /var/lib/apt/lists/*
# Descarga previa de los ZIP Basic y SDK del Instant Client junto al Dockerfile
COPY instantclient-*.zip /tmp/
RUN mkdir -p /opt/oracle && cd /opt/oracle \
 && unzip -q '/tmp/instantclient-*.zip' && rm /tmp/instantclient-*.zip \
 && echo /opt/oracle/instantclient_23_26 > /etc/ld.so.conf.d/oracle.conf && ldconfig \
 && docker-php-ext-configure oci8 --with-oci8=instantclient,/opt/oracle/instantclient_23_26 \
 && docker-php-ext-install oci8
```

Si la imagen base es Debian 13 o Ubuntu 24.04, aplica el enlace de `libaio.so.1` del aviso de Linux.

## 3. Crear el usuario de la aplicación

En Oracle, un **usuario** y su **esquema** son lo mismo: las tablas que crea el usuario `ragnos` viven en el esquema `RAGNOS`. Conviene que Ragnos tenga su propio usuario, en lugar de usar `SYSTEM`.

```
   SYSTEM (administrador, solo para crear usuarios)
        │
        │ crea
        ▼
   usuario RAGNOS  ════  esquema RAGNOS
   (lo usa la app)       (tablas de Ragnos y de tu sistema)
```

Conéctate como `SYSTEM` a la base (en Oracle Free, el servicio `FREEPDB1`) con SQL\*Plus, SQLcl, SQL Developer o DBeaver, y ejecuta:

```sql
CREATE USER ragnos IDENTIFIED BY "cambia-esta-clave"
  DEFAULT TABLESPACE users QUOTA UNLIMITED ON users;

GRANT CREATE SESSION, CREATE TABLE, CREATE SEQUENCE,
      CREATE VIEW, CREATE TRIGGER, CREATE PROCEDURE TO ragnos;
```

!!! note "Contenedor (CDB) y base enchufable (PDB)"

    Desde 12c, una instalación de Oracle es un *contenedor* con una o más bases *enchufables*. Las aplicaciones se conectan a la base enchufable (`FREEPDB1` en Oracle Free, `ORCLPDB1` en muchas instalaciones), no al contenedor (`FREE`, `ORCLCDB`). Si creas el usuario en el contenedor, Oracle te pide que empiece con `C##`: es la señal de que estás en el lugar equivocado.

## 4. Configurar el `.env`

El `.env.example` trae este bloque comentado (opción 4). En tu `.env`, pon `#` al inicio de las líneas de MySQL (opción 1), quita el `#` de las de Oracle y escribe la contraseña del paso 3, porque solo puede haber una conexión `default`:

```ini
database.default.DBDriver = Ragnos\Database\OCI8
database.default.hostname = localhost:1521/FREEPDB1
database.default.username = ragnos
database.default.password = cambia-esta-clave
database.default.DBPrefix =
database.default.charset = AL32UTF8
```

| Clave | Valor para Oracle | Qué cambia respecto a MySQL |
| :-- | :-- | :-- |
| `DBDriver` | **`Ragnos\Database\OCI8`** (con las diagonales invertidas) | En MySQL es `MySQLi`. No uses el `OCI8` de CodeIgniter a secas: no conoce la regla de nombres de Ragnos (sección 7) y `php spark ragnos:doctor` te avisa si lo tienes. |
| `hostname` | `servidor:puerto/servicio` | Es una cadena *Easy Connect*: servidor, puerto (casi siempre `1521`) y **nombre del servicio** de la base. No hay clave `database`: el servicio va aquí. |
| `charset` | `AL32UTF8` | Es el UTF-8 completo de Oracle (acentos, eñes y emojis). |
| `port`, `database`, `DBCollat` | no se usan | Todo va en `hostname`. |

!!! tip "¿Cuál es el nombre del servicio?"

    Pregúntalo a tu administrador de base de datos, o búscalo en tu `tnsnames.ora` (el valor de `SERVICE_NAME`). Si tu organización usa alias de `tnsnames.ora`, también puedes poner en `hostname` la descripción completa `(DESCRIPTION=(ADDRESS=(PROTOCOL=TCP)(HOST=...)(PORT=1521))(CONNECT_DATA=(SERVICE_NAME=...)))`.

## 5. Crear las tablas de Ragnos y la demo

No necesitas SQL\*Plus: Ragnos trae un comando que ejecuta los scripts de `sampledatabase/oracle/` con la conexión del `.env`.

```bash
php spark ragnos:oracle --demo
```

| Opción | Qué hace |
| :-- | :-- |
| (sin opciones) | Crea solo las tablas de Ragnos (`ragnos_base.sql`): usuarios, grupos, permisos, filtros guardados y auditoría, con el usuario `admin` / `admin`. |
| `--demo` | Además crea la tienda de ejemplo Classicmodels (`demo_classicmodels.sql`) con sus datos. |
| `--force` | Si las tablas ya existen, las **borra** y las vuelve a crear sin preguntar. Sin esta opción, el comando te pregunta antes de reemplazarlas. |

!!! danger "`--force` borra datos"

    Úsalo solo en una base de pruebas. Nunca lo corras sobre la base de producción.

Si prefieres SQL\*Plus o SQLcl, los scripts también funcionan ahí: `@sampledatabase/oracle/ragnos_base.sql`.

!!! note "Sesiones y migraciones"

    Ragnos guarda las sesiones en archivos (`writable/session/`), y así debe quedar con Oracle: el manejador de sesiones en base de datos de CodeIgniter no existe para Oracle. Por eso el script no crea la tabla `ci_sessions`. En una instalación nueva no hace falta `php spark migrate`: el script ya crea las tablas completas. Correrlo no hace daño.

## 6. Comprobar que todo funciona

```bash
php spark ragnos:doctor
php spark serve
```

`ragnos:doctor` revisa la extensión `oci8`, el driver, la versión de Oracle y las tablas, y te dice qué falta si algo no está bien. Luego abre `http://localhost:8080`, entra con `admin` / `admin` y **cambia esa contraseña**. Si cargaste la demo, recorre el tablero, los catálogos de la tienda y los reportes: deben verse igual que en MySQL.

Los generadores también funcionan contra Oracle: `php spark ragnos:make` lee la tabla, su llave primaria y sus llaves foráneas, y convierte los tipos de Oracle en campos de Ragnos (tabla de la sección 8).

## 7. La regla de los nombres

Esta es **la diferencia más importante** con los demás motores.

Oracle guarda en **MAYÚSCULAS** todo nombre que se crea sin comillas dobles: `CREATE TABLE spriden (spriden_id ...)` crea la tabla `SPRIDEN` con la columna `SPRIDEN_ID`. Un nombre creado entre comillas dobles se guarda tal cual: `"customerName"`.

El driver de Ragnos aplica una regla sencilla para que tu código se escriba igual que en MySQL:

```
  Escribes en Ragnos        Oracle usa               Por qué
  ──────────────────        ──────────────────       ──────────────────────────────
  spriden            ──►    SPRIDEN                  todo en minúsculas = nombre
  spriden_pidm       ──►    SPRIDEN_PIDM             creado sin comillas
  customerNumber     ──►    "customerNumber"         mayúsculas y minúsculas mezcladas
                                                     = nombre creado con comillas

  Oracle devuelve           Ragnos te entrega
  ──────────────────        ──────────────────
  SPRIDEN_ID, TOTAL  ──►    spriden_id, total        todo en mayúsculas → minúsculas
  customerNumber     ──►    customerNumber           lo demás, tal cual
```

Con esta regla:

- Las tablas de Ragnos (`gen_usuarios`, `gen_audit_logs`...) y tu código no cambian.
- Un esquema típico de Oracle, creado sin comillas, se escribe **en minúsculas** en tu controlador: `setTableName('spriden')`, `addField('spriden_last_name', ...)`.
- Los alias sin comillas (`COUNT(*) AS total`) llegan como `total`, igual que en MySQL.
- La demo Classicmodels, con nombres camelCase, se creó con comillas (como en PostgreSQL) y funciona sin cambios.

### Campos declarados en MAYÚSCULAS

Si prefieres escribir los nombres como los ves en Oracle, también funciona: un campo declarado como `addField('SPRIDEN_LAST_NAME', ...)` o `setIdField('SPRIDEN_PIDM')` llega en MAYÚSCULAS en las filas, porque el driver anota esos nombres al declararlos. Lo que no conviene es **mezclar** los dos estilos en un mismo dataset. El generador escribe minúsculas.

En SQL escrito a mano, una columna sin comillas llega en minúsculas; si quieres que llegue en mayúsculas, escríbela entre acentos graves (`` `SPRIDEN_ID` ``) y pásala por `portableSql()`.

### Lo que tienes que cuidar tú

Todo el SQL que **genera Ragnos** ya sigue la regla. En el SQL que escribes a mano:

| Escribes | Funciona en Oracle | Nota |
| :-- | :-: | :-- |
| `SELECT spriden_id FROM spriden` | ✔ | Sin comillas, Oracle lo pasa a mayúsculas. Es la forma natural en un esquema de Oracle. |
| ``SELECT `customerName` FROM customers`` | ✔ | Los acentos graves se traducen a `"customerName"` (en `'query'`, `setQuery()`, `executeQuery()`, `queryToAssocArray()`, `getCachedData()` y `portableSql()`). |
| `SELECT customerName FROM customers` | ✘ | Sin comillas, Oracle busca `CUSTOMERNAME`: *ORA-00904: invalid identifier*. |
| `SELECT "spriden_id" FROM spriden` | ✘ | Entre comillas dobles y en minúsculas, Oracle busca exactamente `spriden_id`, que no existe. |

## 8. Diferencias con MySQL que debes conocer

Ragnos se encarga de estas diferencias en el SQL que genera. **En tu propio SQL** las tienes que tener en cuenta tú.

| Tema | MySQL / MariaDB | Oracle | Qué hacer |
| :-- | :-- | :-- | :-- |
| **Texto vacío** | `''` es un texto vacío, distinto de `NULL` | **`''` es `NULL`**. `WHERE col = ''` nunca es verdadero | Usa `IS NULL`. En una columna `NOT NULL`, un texto vacío es un error: si el campo puede ir vacío, la columna debe admitir `NULL`. |
| **Mayúsculas al comparar** | `WHERE name = 'ana'` encuentra "Ana" | `=` y `LIKE` distinguen mayúsculas | Compara con `LOWER(col) = LOWER(...)`. La búsqueda de la grilla y el filtro "contiene" del reporte ya lo hacen. |
| **Booleanos** | `TINYINT(1)` | 19c no tiene `BOOLEAN` en columnas: `NUMBER(1)` con 1/0 | Un campo `switch` funciona con `NUMBER(1)`. El generador lo propone solo. |
| **Fechas** | `DATE` (sin hora) y `DATETIME` | `DATE` guarda **fecha y hora**; `TIMESTAMP` añade fracciones | Ragnos fija el formato `AAAA-MM-DD HH24:MI:SS` en cada conexión y un campo `date` muestra solo la fecha. En tu SQL usa literales `DATE '2024-03-15'` o `TO_DATE(...)`. |
| **Textos largos** | `TEXT` | `VARCHAR2` hasta 4000 bytes; más largo, `CLOB` | Ragnos lee y guarda `CLOB` como texto normal, también de más de 4000 bytes. No compares un `CLOB` con `=` ni lo uses en `GROUP BY` u `ORDER BY`. |
| **Autonumérico** | `AUTO_INCREMENT` | `GENERATED AS IDENTITY` (12c+) o una secuencia | Ver sección 11. |
| **Paginación** | `LIMIT 10, 20` | `OFFSET 10 ROWS FETCH NEXT 20 ROWS ONLY` | En `portableSql()` y en el SQL de Ragnos, `LIMIT n`, `LIMIT n OFFSET m` y `LIMIT m, n` se traducen solos. |
| **Concatenar** | `CONCAT(a, b, c)` | `CONCAT` acepta solo dos partes; se usa `a \|\| b \|\| c` | `CONCAT` de tres o más partes y `CONCAT_WS` se traducen solos en `portableSql()`. |
| **Alias de tablas** | `FROM orders AS o` | `AS` no se permite en alias de tablas | Escribe `FROM orders o`. `portableSql()` quita ese `AS`. |
| **`SELECT` sin tabla** | `SELECT 1` | Necesita `FROM DUAL` (antes de 23ai) | `portableSql()` agrega `FROM DUAL` cuando falta. |
| **Palabras reservadas** | Pocas | `DATE`, `LEVEL`, `COMMENT`, `SIZE`, `USER`, `NUMBER`, `UID`... no pueden ser nombres de columna sin comillas | En un esquema nuevo, nómbralas distinto (`fecha_alta`, `nivel`). |
| **DDL y transacciones** | `CREATE`/`ALTER` hacen commit implícito | Igual | No mezcles DDL dentro de una transacción con datos. |
| **Orden de los `NULL`** | Primero en ascendente | Al final en ascendente | En las grillas Ragnos lo iguala a MySQL. En tu SQL usa `NULLS FIRST` / `NULLS LAST` si te importa. |
| **Nombres largos** | 64 caracteres | 128 bytes (desde 12.2) | Sin cambios en la práctica. |

### Cómo convierte el generador los tipos de Oracle

| Tipo de Oracle | Campo de Ragnos | Regla que agrega |
| :-- | :-- | :-- |
| `NUMBER(1)` | `switch` | |
| `NUMBER(p)`, `NUMBER(p,0)`, `INTEGER` | `number` | `integer` |
| `NUMBER(p,s)`, `NUMBER` a secas, `BINARY_DOUBLE` | `money` | `decimal` |
| `VARCHAR2(n)`, `NVARCHAR2(n)`, `CHAR(n)` | `text` | `max_length[n]` |
| `CLOB`, `NCLOB` | `textarea` | |
| `DATE` | `date` | |
| `TIMESTAMP` | `datetime` | |

Revisa lo que genera: un `NUMBER` a secas puede ser en realidad un identificador entero (en Banner, por ejemplo, muchos lo son) y un `DATE` puede guardar una hora que te interese mostrar (cámbialo a `datetime`).

### Lo que Ragnos iguala en los seis motores

En las pantallas que genera Ragnos (grilla, formulario, API, importación y reportes) el resultado es el mismo en MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird y SQL Server:

| Tema | Comportamiento en los seis motores |
| :-- | :-- |
| **Búsqueda** | La grilla, el filtro "contiene" del reporte y `sFilter` con `like` no distinguen mayúsculas **ni acentos**: "angel" encuentra "Ángel". |
| **Orden** | Los vacíos (`NULL`) van primero al ordenar de menor a mayor y al final de mayor a menor, como en MySQL. Si dos filas empatan, desempata la llave primaria. |
| **Números** | Llegan como texto con los decimales de su columna (`21000.00`), y `0.5` llega como `0.5` (Oracle lo entrega como `.5`). |
| **Fechas** | Un campo `date` muestra y guarda `AAAA-MM-DD`; uno `datetime`, `AAAA-MM-DD HH:MM:SS`. |
| **Filtros "vacío" y "no vacío"** | Funcionan aunque en Oracle `''` sea `NULL`. |
| **Errores de la base** | El usuario ve un mensaje claro ("Ya existe un registro con ese valor", "No se puede eliminar: hay otros registros que dependen de este", "El texto es demasiado largo"...) en lugar del `ORA-NNNNN`. El detalle técnico queda en `writable/logs/`. |
| **Transacciones** | Si falla un hook o la auditoría, el guardado se deshace o se conserva igual en los seis motores. |

## 9. Funciones que cambian entre motores

`portableSql()` traduce nombres, `LIMIT`, `CONCAT` y alias, pero **no traduce funciones** propias de MySQL. Usa la forma común cuando exista, o una rama por motor.

| MySQL | Oracle | ¿Hay forma común? |
| :-- | :-- | :-- |
| `IFNULL(a, b)` | `NVL(a, b)` | Sí: `COALESCE(a, b)` |
| `NOW()`, `CURDATE()` | `SYSDATE`, `TRUNC(SYSDATE)` | Sí: `CURRENT_TIMESTAMP`, `CURRENT_DATE` (en Oracle, `CURRENT_DATE` incluye la hora) |
| `YEAR(f)` / `MONTH(f)` | `EXTRACT(YEAR FROM f)` | Sí: `PortableSql::year()` y `PortableSql::month()` |
| `DATE_FORMAT(f, '%Y-%m')` | `TO_CHAR(f, 'YYYY-MM')` | Sí: `PortableSql::yearMonth()` |
| `DATE_SUB(f, INTERVAL 6 MONTH)` | `ADD_MONTHS(f, -6)` | No: rama por motor |
| `GROUP_CONCAT(x SEPARATOR ', ')` | `LISTAGG(x, ', ') WITHIN GROUP (ORDER BY x)` | No: rama por motor |
| `IF(c, a, b)` | `CASE WHEN c THEN a ELSE b END` | Sí: `CASE` |
| `SUBSTRING(s, 1, 3)` | `SUBSTR(s, 1, 3)` | Sí: `SUBSTR` también existe en MySQL |
| `LENGTH(s)` (bytes) | `LENGTH(s)` (caracteres) | Cuidado: en MySQL usa `CHAR_LENGTH` si quieres caracteres |

Para una rama por motor, pregunta a la conexión con `getPlatform()`, que con el driver de Ragnos devuelve `'OCI8'`:

```php
$desde = match ($this->db->getPlatform()) {
    'OCI8'    => 'ADD_MONTHS(CURRENT_DATE, -6)',
    'Postgre' => "CURRENT_DATE - INTERVAL '6 months'",
    'SQLite3' => "date('now', '-6 months')",
    default   => 'DATE_SUB(CURDATE(), INTERVAL 6 MONTH)',
};
```

El modelo `app/Models/Dashboard.php` de la demo es un ejemplo completo con los seis motores.

## 10. SQL propio con `portableSql()`

`portableSql()` es la forma de escribir una consulta una sola vez para los seis motores. Esto es lo que recibe Oracle:

```
 Escribes:
     SELECT o.`orderNumber`, CONCAT(c.`contactFirstName`, ' ', c.`contactLastName`) AS cliente
     FROM orders AS o JOIN customers AS c ON c.`customerNumber` = o.`customerNumber`
     ORDER BY o.`orderDate` DESC LIMIT 10

 Oracle recibe:
     SELECT o."orderNumber", (c."contactFirstName" || ' ' || c."contactLastName") AS cliente
     FROM orders o JOIN customers c ON c."customerNumber" = o."customerNumber"
     ORDER BY o."orderDate" DESC FETCH NEXT 10 ROWS ONLY
```

La traducción no toca lo que está entre comillas simples. Ver [Helpers](helpers.md#portablesql).

## 11. Esquemas existentes: Banner y otros sistemas

El caso más común con Oracle es construir pantallas nuevas sobre las tablas de un sistema que ya existe. Ragnos lo admite sin tocar ese esquema.

### Nombres

Escribe los nombres en minúsculas, aunque en Oracle estén en mayúsculas:

```php
class Personas extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle('Personas');
        $this->setTableName('saturn.spriden');   // tabla de otro esquema: dueño.tabla
        $this->setIdField('spriden_pidm');
        $this->addField('spriden_id', ['label' => 'ID', 'rules' => 'required|max_length[9]']);
        $this->addField('spriden_last_name', ['label' => 'Apellido', 'rules' => 'required']);
        $this->addField('spriden_first_name', ['label' => 'Nombre']);
        $this->setTableFields(['spriden_id', 'spriden_last_name', 'spriden_first_name']);
    }
}
```

`php spark ragnos:make Banner/Personas --table=saturn.spriden` genera un controlador como este.

### Tablas de otro esquema

En sistemas como Banner, las tablas son de un esquema dueño (`SATURN`, `GENERAL`...) y la aplicación entra con otro usuario. Escribe el dueño delante de la tabla (`saturn.spriden`): Ragnos lee las columnas, la llave primaria y las llaves foráneas de ese esquema, y el autonumérico funciona igual. El usuario de la aplicación necesita permisos sobre esas tablas:

```sql
GRANT SELECT, INSERT, UPDATE, DELETE ON saturn.spriden TO ragnos;
GRANT SELECT ON saturn.spriden_seq TO ragnos;   -- si la tabla usa una secuencia
```

!!! warning "Sinónimos"

    Si tu usuario ve la tabla por un sinónimo (`spriden` sin dueño), las consultas funcionan, pero Ragnos no encuentra las columnas en el diccionario (el generador no las lee y el autonumérico no se detecta). Escribe siempre `dueño.tabla`.

### Autonuméricos: IDENTITY, secuencias y triggers

| Cómo se genera el ID | ¿Ragnos lo detecta solo? | Qué hacer |
| :-- | :-- | :-- |
| `GENERATED ... AS IDENTITY` (12c+) | Sí | Nada. Es lo que usan los scripts de Ragnos. |
| `DEFAULT mi_secuencia.NEXTVAL` (12c+) | Sí | Nada: Ragnos lee el `DEFAULT` y pide `CURRVAL` después del alta. |
| Un trigger `BEFORE INSERT` que lee la secuencia | No | Asigna el ID tú en `_beforeInsert()` (abajo), o cambia el trigger por un `DEFAULT`. |
| La aplicación asigna el ID | No aplica | `setAutoIncrement(false)` y asigna el valor en `_beforeInsert()`. |

Con un trigger, el alta funciona, pero Ragnos no puede saber qué número asignó Oracle y no puede abrir el registro recién creado. La solución es pedir el número a la secuencia antes de guardar:

```php
// en el constructor
$this->setAutoIncrement(false);

// en la misma clase
public function _beforeInsert(&$data)
{
    $data['spriden_pidm'] = db_connect()
        ->query('SELECT saturn.spriden_seq.NEXTVAL AS id FROM DUAL')
        ->getRow()->id;
}
```

Si el trigger solo asigna el ID cuando viene vacío (`IF :NEW.id IS NULL THEN ...`, lo más habitual), respeta el valor que le pasas.

### Lo que conviene revisar en un esquema heredado

- **Columnas `NOT NULL` que aceptan "vacío".** En Oracle no existen: si un campo puede quedar vacío en el formulario, la columna debe admitir `NULL`.
- **Reglas de negocio en triggers y paquetes PL/SQL.** Se ejecutan igual cuando Ragnos guarda. Si un trigger rechaza un dato con `RAISE_APPLICATION_ERROR`, el usuario ve el mensaje del error.
- **Campos `DATE` con hora.** Decide si el campo es `date` o `datetime`.
- **Permisos.** Dale al usuario de Ragnos solo los permisos que necesitan sus pantallas. Una pantalla de consulta solo necesita `SELECT`.

## 12. Rendimiento

**El diccionario de datos.** Ragnos lee las columnas y llaves de cada tabla de las vistas `USER_*` (o `ALL_*` para otro esquema) con variables enlazadas, para que Oracle reutilice el plan de ejecución, y guarda el resultado durante la petición. Si una pantalla tarda en abrir **solo la primera vez**, es el análisis de esas consultas; las siguientes van rápido.

**La búsqueda.** Para no distinguir mayúsculas ni acentos, Ragnos busca así (aquí, `pérez`):

```sql
LOWER((SPRIDEN_LAST_NAME)) LIKE '%perez%'
OR (LOWER((SPRIDEN_LAST_NAME)) LIKE '%p_r_z%'
    AND TRANSLATE(LOWER((SPRIDEN_LAST_NAME)), 'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ',
                  'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao') LIKE '%perez%')
```

Primero se compara el texto tal cual, que es lo más rápido. Quitar los acentos es lo más caro, y solo se hace con los valores que se parecen: el `_` ocupa el lugar de cada letra que podría llevar acento.

Un índice normal no ayuda a un `LIKE '%texto%'` (en ningún motor). En tablas pequeñas y medianas no se nota. En tablas de millones de filas, como las de un sistema universitario, tienes tres opciones:

1. Limitar lo que se busca: `setTableFields()` solo con las columnas útiles, o un `_filters()` que acote las filas (por ejemplo, el periodo actual).
2. Un índice de texto de **Oracle Text** (`CREATE INDEX ... INDEXTYPE IS CTXSYS.CONTEXT`) con una búsqueda propia en tu modelo.
3. Pantallas de consulta (`RQueryController`) con condiciones por columna en lugar de búsqueda libre.

**Conexiones.** Cada petición de PHP abre una conexión. En producción con mucho tráfico, activa *Database Resident Connection Pooling* (DRCP) en el servidor y agrega `:POOLED` al final del `hostname` (`servidor:1521/servicio:POOLED`).

## 13. Herramientas para administrar la base

!!! success "Recomendado: PyroStudio, del mismo autor de Ragnos"

    [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), el cliente de escritorio del autor de Ragnos, se conecta también a **Oracle**, además de MariaDB, MySQL, PostgreSQL, SQLite, Firebird y SQL Server. Así usas la misma herramienta con los seis motores de Ragnos: consultas, estructura de las tablas y la generación de datasets con un clic derecho sobre una tabla. En producción, si el puerto 1521 no está abierto, se conecta por un **túnel HTTP**: subes `tunnel/pyro_tunnel_oci.php` junto a tu aplicación y administras la base por HTTPS. Ese túnel usa la extensión `oci8`, la misma que usa Ragnos, y tiene las mismas protecciones que el de MySQL (token de al menos 16 caracteres, solo `localhost` y el puerto 1521 por defecto; si Oracle está en otro servidor, agrégalo a `PYRO_TUNNEL_ALLOWED_DB_HOSTS`). Descárgalo desde [Releases](https://github.com/cgarciagl/PyroStudio/releases) y consulta la [guía de PyroStudio](../herramientas/pyrostudio.md).

Otras opciones:

- **SQL Developer** y **SQLcl**: gratuitos, de Oracle. SQLcl es la consola moderna (sustituye a SQL\*Plus) y ejecuta los scripts de `sampledatabase/oracle/`.
- **DBeaver**: gratuito, multiplataforma, sirve para los seis motores de Ragnos.
- **SQL\*Plus**: la consola clásica; viene con el *Instant Client SQL\*Plus*.


## 14. Solución de problemas

| Mensaje | Causa | Solución |
| :-- | :-- | :-- |
| *Call to undefined function oci_connect()* | La extensión `oci8` no está activa | Actívala (sección 2) y reinicia el servidor web. |
| *libclntsh.so: cannot open shared object file* | PHP no encuentra el Instant Client | `ldconfig` con la carpeta del Instant Client (Linux) o agrégala al `PATH` (Windows) y reinicia. |
| *libaio.so.1: cannot open shared object file* | Falta `libaio` | `apt install libaio1`; en Ubuntu 24.04, el enlace de la sección 2. |
| *ORA-12541: TNS:no listener* / *ORA-12514: listener does not currently know of service* | Servidor o puerto equivocado, o nombre de servicio incorrecto | Revisa `hostname`: `servidor:1521/servicio` (sección 4). |
| *ORA-01017: invalid username/password* | Usuario o clave incorrectos | Revisa el `.env`. En Oracle las claves distinguen mayúsculas. |
| *ORA-28000: the account is locked* | La cuenta se bloqueó tras varios intentos fallidos | `ALTER USER ragnos ACCOUNT UNLOCK;` como `SYSTEM`. |
| *ORA-00942: table or view does not exist* | No creaste las tablas, la tabla es de otro esquema o faltan permisos | `php spark ragnos:oracle` (sección 5), escribe `dueño.tabla` y revisa los `GRANT` (sección 11). |
| *ORA-00904: invalid identifier* | Un nombre camelCase sin acentos graves, o en minúsculas entre comillas dobles | Sección 7. |
| *ORA-01400: cannot insert NULL* al guardar un texto vacío | `''` es `NULL` en Oracle | Haz la columna `NULL` o el campo `required` (sección 8). |
| *ORA-01704: string literal too long* en tu SQL | Un texto de más de 4000 bytes escrito en el SQL | Pásalo como parámetro (`?`). Los altas de Ragnos ya lo hacen. |
| *ORA-00933: SQL command not properly ended* | `LIMIT`, `AS` en un alias de tabla o un `;` final en tu SQL | Pasa la consulta por `portableSql()` (sección 10). |
| *ORA-00923: FROM keyword not found* | `SELECT` sin tabla | Agrega `FROM DUAL` o usa `portableSql()`. |
| *ORA-00932: inconsistent datatypes: expected - got CLOB* | Comparas, agrupas u ordenas por un `CLOB` | Usa `DBMS_LOB.SUBSTR(col, 4000, 1)` o un `VARCHAR2`. |
| `ragnos:doctor` dice que el driver es `OCI8` | Usas el driver de CodeIgniter a secas | `DBDriver = Ragnos\Database\OCI8` (sección 4). |
| Un registro nuevo no se abre después de guardarlo | El ID lo pone un trigger | `_beforeInsert()` con la secuencia (sección 11). |

Si el error no está en la tabla, revisa `writable/logs/`: CodeIgniter guarda ahí la consulta completa que falló y el código `ORA-` de Oracle.

## 15. Correr las pruebas contra Oracle

La suite de Ragnos corre por defecto con SQLite en memoria. Para correrla contra Oracle (por ejemplo, la imagen de Docker de la sección 2):

```bash
RAGNOS_TEST_DB=oracle \
RAGNOS_ORACLE_HOST=127.0.0.1 RAGNOS_ORACLE_PORT=1521 RAGNOS_ORACLE_SERVICE=FREEPDB1 \
RAGNOS_ORACLE_USER=ragnos_pruebas RAGNOS_ORACLE_PASSWORD=clave \
vendor/bin/phpunit --no-coverage
```

Usa un usuario **solo para pruebas**: cada prueba borra sus tablas y secuencias. Con `RAGNOS_ORACLE_SYSTEM_PASSWORD` también se prueba una tabla de otro esquema, como en Banner. Más detalles en `tests/README.md`.

En el CI de Ragnos, cada cambio corre la suite completa en Oracle Database Free 23 y recorre la demo en el navegador sobre Oracle (tablero, catálogos, búsquedas, formularios, reportes y API).

## 16. Lo que Ragnos no hace por ti

Para que no haya sorpresas:

- **No traduce funciones** de MySQL a Oracle (sección 9).
- **No traduce nombres camelCase sin acentos graves** en tu SQL (sección 7).
- **No migra datos** entre motores. Para pasar datos a Oracle usa SQL Developer (*Migration Workbench*), Data Pump o tus propias herramientas de carga.
- **No resuelve sinónimos** al leer el diccionario (sección 11).
- **No guarda sesiones en Oracle** (sección 5).
- **No sustituye a PL/SQL.** Tus paquetes, triggers y procedimientos siguen funcionando; puedes llamarlos desde un hook con `db_connect()->query('BEGIN mi_paquete.mi_proc(?); END;', [$valor])`.

Todo lo demás (grillas, búsquedas, formularios, validaciones, reportes, importación, acciones masivas, permisos, 2FA, tableros, auditoría, API, servidor MCP, maestro-detalle y generadores) funciona igual en los seis motores.
