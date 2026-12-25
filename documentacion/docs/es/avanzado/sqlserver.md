# Ragnos con SQL Server

Ragnos funciona sobre **Microsoft SQL Server 2017 o superior** (probado en CI con SQL Server 2019 y 2022) con todas las funciones de la versión 2.0: CRUD, maestro-detalle, búsqueda sin distinguir mayúsculas ni acentos, filtros de la grilla, reportes, importación CSV/Excel, acciones masivas, permisos por grupo, verificación en dos pasos, tableros, auditoría y explorador, API, servidor MCP y generadores (`ragnos:make` y `ragnos:make:query`).

Sirve tanto para **aplicaciones nuevas** (con las tablas de Ragnos y la demo Classicmodels) como para **bases existentes de SQL Server** —muy frecuentes en ERP, nóminas y sistemas administrativos hechos en .NET— con esquemas distintos de `dbo`, columnas `IDENTITY`, `BIT`, `NVARCHAR`, `DATETIME2` y nombres en `camelCase` o `PascalCase`.

CodeIgniter 4 incluye un driver `SQLSRV` sobre la extensión oficial `sqlsrv` de Microsoft, pero le faltan piezas clave para Ragnos. Por eso Ragnos incluye su propia subclase (`Ragnos\Database\SQLSRV`), sin dependencias nuevas de Composer.

## En resumen

1. Instala el driver **Microsoft ODBC Driver 17 o 18 for SQL Server** y la extensión **`sqlsrv`** de PHP.
2. Crea la base de datos en SQL Server (por ejemplo `CREATE DATABASE ragnos`).
3. Configura el `.env` con `database.default.DBDriver = Ragnos\Database\SQLSRV`, `hostname`, `port = 1433`, `database`, `username`, `password`, `encrypt` y `trustServerCertificate`.
4. Ejecuta `php spark ragnos:sqlserver` (agrega `--demo` para cargar también la tienda de ejemplo).
5. Comprueba la instalación con `php spark ragnos:doctor`.

---

## 1. Versiones soportadas

- **Mínimo soportado:** **SQL Server 2017** (versión interna `14.0`: trae `CONCAT_WS`, `TRANSLATE`, `STRING_AGG`, `OFFSET/FETCH` y corre en Linux/Docker).
- **Probado en CI:** **SQL Server 2019 y 2022** con PHP 8.3, `sqlsrv` y ODBC Driver 18.
- **Azure SQL Database:** comparte el mismo motor T-SQL y debería funcionar igual (no se prueba en CI; recuerda usar `encrypt = true` y `trustServerCertificate = false`).
- **Fuera de alcance:** SQL Server 2016 y anteriores; conexión por `pdo_sqlsrv` (CodeIgniter 4 usa la extensión `sqlsrv`, no PDO).

---

## 2. Instalar SQL Server y la extensión `sqlsrv`

### Un servidor SQL Server para desarrollar (Docker)

La forma más rápida de levantar SQL Server 2022 en local:

```bash
docker run -d --name mssql -p 1433:1433 \
  -e ACCEPT_EULA=Y \
  -e MSSQL_SA_PASSWORD='TuPassword#2026' \
  mcr.microsoft.com/mssql/server:2022-latest
```

Luego crea la base (con `sqlcmd`, SSMS, Azure Data Studio o desde Docker):

```bash
docker exec mssql /opt/mssql-tools18/bin/sqlcmd \
  -S localhost -U sa -P 'TuPassword#2026' -C \
  -Q "CREATE DATABASE ragnos"
```

### Linux (Ubuntu 24.04 / Debian)

1. Agrega el repositorio de Microsoft e instala el driver ODBC 18 y las herramientas de compilación:

```bash
curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | sudo gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg
curl -fsSL https://packages.microsoft.com/config/ubuntu/24.04/prod.list | sudo tee /etc/apt/sources.list.d/mssql-release.list
sudo apt-get update
sudo ACCEPT_EULA=Y apt-get install -y msodbcsql18 unixodbc-dev php8.3-dev php-pear
```

2. Instala y activa la extensión `sqlsrv` desde PECL:

```bash
sudo pecl install sqlsrv
echo "extension=sqlsrv.so" | sudo tee /etc/php/8.3/mods-available/sqlsrv.ini
sudo phpenmod sqlsrv
php -m | grep -i sqlsrv
# sqlsrv
```

Reinicia Apache o PHP-FPM si usas servidor web.

### Windows (Laragon, XAMPP o PHP suelto)

1. Instala **Microsoft ODBC Driver 18 for SQL Server** (instalador `.msi` de Microsoft; la versión 17 también sirve).
2. Descarga las DLL oficiales de **Microsoft Drivers for PHP for SQL Server** (*SQLSRV*) desde GitHub (`microsoft/msphpsql`), eligiendo el archivo que coincida con tu versión de PHP, arquitectura (`x64`/`x86`) y tipo (`ts` Thread Safe para Apache/Laragon/XAMPP, `nts` Non-Thread Safe para IIS/FastCGI): por ejemplo `php_sqlsrv_83_ts_x64.dll`.
3. Copia la DLL a la carpeta `ext/` de tu PHP y actívala en `php.ini`:
   ```ini
   extension=php_sqlsrv_83_ts_x64.dll
   ```
4. Reinicia el servidor web y comprueba con `php -m` que aparezca `sqlsrv`.

### Docker (imagen de PHP)

En un `Dockerfile` basado en `php:8.3-fpm` o `php:8.3-apache` (Debian 12):

```dockerfile
RUN apt-get update && apt-get install -y curl gnupg2 unixodbc-dev \
    && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
    && curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list > /etc/apt/sources.list.d/mssql-release.list \
    && apt-get update && ACCEPT_EULA=Y apt-get install -y msodbcsql18 \
    && pecl install sqlsrv && docker-php-ext-enable sqlsrv \
    && rm -rf /var/lib/apt/lists/*
```

---

## 3. Configurar el `.env`

Activa el bloque de SQL Server en `.env` (y comenta los de los otros motores):

```ini
database.default.DBDriver = Ragnos\Database\SQLSRV
database.default.hostname = localhost
database.default.port = 1433
database.default.database = ragnos
database.default.username = sa
database.default.password = TuPassword#2026
database.default.DBPrefix =
database.default.charset = utf8
database.default.encrypt = true
database.default.trustServerCertificate = true
```

### Certificados y ODBC Driver 18

A partir de **ODBC Driver 18**, Microsoft cifra todas las conexiones por omisión y **rechaza certificados autofirmados**. El driver `SQLSRV` de CodeIgniter 4 solo envía `Encrypt`, sin `TrustServerCertificate`. El driver de Ragnos (`Ragnos\Database\SQLSRV`) agrega `database.default.trustServerCertificate`:

- **Desarrollo local / Docker (certificado autofirmado):** `encrypt = true` y `trustServerCertificate = true` (o `encrypt = false`).
- **Producción / Azure SQL (certificado válido):** `encrypt = true` y `trustServerCertificate = false`.

### Autenticación de Windows

Si tu servidor PHP corre en Windows dentro del mismo dominio y quieres conectar con la cuenta de Windows (Integrated Security), deja `username` y `password` vacíos en `.env`: el driver omitirá `UID` y `PWD` automáticamente.

### Usa siempre `Ragnos\Database\SQLSRV`

No uses `DBDriver = SQLSRV` a secas: `php spark ragnos:doctor` te avisará. La subclase de Ragnos es la que resuelve `TrustServerCertificate`, `IDENTITY_INSERT`, la limpieza de columnas `IDENTITY` en `UPDATE`, los esquemas distintos de `dbo`, las CTE sin prefijo y los metadatos completos para el generador.

---

## 4. Crear las tablas de Ragnos y la demo

El instalador usa la conexión del `.env` y **no requiere `sqlcmd`**:

```bash
# Solo las tablas base de Ragnos (usuarios, grupos, permisos, filtros, auditoría)
php spark ragnos:sqlserver

# Tablas base + tienda de ejemplo Classicmodels
php spark ragnos:sqlserver --demo

# Reemplazar las tablas si ya existen
php spark ragnos:sqlserver --demo --force
```

Los scripts están en `sampledatabase/sqlserver/ragnos_base.sql` y `sampledatabase/sqlserver/demo_classicmodels.sql` (también se pueden ejecutar directamente desde SSMS, Azure Data Studio o `sqlcmd`).

Comprueba que todo quedó bien:

```bash
php spark ragnos:doctor
```

---

## 5. Cómo trabaja Ragnos con SQL Server

### Nombres de tablas y columnas

A diferencia de Oracle y Firebird, en SQL Server los nombres **se escriben tal cual**, sin ninguna regla especial de mayúsculas: las collations habituales (`*_CI_*`, como `SQL_Latin1_General_CP1_CI_AS`) no distinguen mayúsculas en nombres de tablas ni columnas, así que `gen_usuarios`, `customerNumber` y `NombreCliente` funcionan sin fricción.

> Si trabajas contra una base existente creada con una collation sensible a mayúsculas (`*_CS_*`), escribe en tus controladores el nombre de cada tabla y columna con las mismas mayúsculas exactas que tiene en SQL Server.

### Texto Unicode y búsqueda sin acentos

- Los scripts de Ragnos usan **`NVARCHAR` / `NVARCHAR(MAX)`** y la conexión se abre con `CharacterSet = UTF-8`, para almacenar cualquier carácter Unicode sin depender de la collation del servidor.
- El Query Builder envía las cadenas como literales Unicode (`N'...'`), igual que los patrones de búsqueda. Sin ese prefijo, SQL Server convierte el texto a la página de códigos de la base y guarda `?` en lugar de los caracteres que no caben (por ejemplo, griego, cirílico o emoji en una base `SQL_Latin1_General_CP1_CI_AS`).
- En `LIKE`, el corchete `[` es comodín en SQL Server; Ragnos lo escapa para que buscar `[A]` encuentre el texto literal.
- En SQL Server, `LIKE` sigue la collation de la columna, que suele distinguir acentos (`*_AS`). Ragnos compara con `CAST((expresión) AS NVARCHAR(MAX)) COLLATE Latin1_General_CI_AI` los valores que tienen acentos u otros caracteres especiales, y con una comparación más ligera los demás, en el buscador de la grilla y en los filtros «contiene», para que buscar `jose nunez` encuentre `José Núñez` incluso si la columna tiene collation `*_CS_AS`.

### Columnas `IDENTITY`

SQL Server tiene dos restricciones conocidas con columnas `IDENTITY`:

1. No permite insertar un valor explícito sin activar `SET IDENTITY_INSERT tabla ON`.
2. No permite incluir la columna `IDENTITY` en el `SET` de un `UPDATE` (ni siquiera con el mismo valor).

El Query Builder de `Ragnos\Database\SQLSRV` maneja ambos casos automáticamente:

- Si un `INSERT` (o `insertBatch`) incluye un valor explícito en la columna `IDENTITY`, envuelve solo esa sentencia con `SET IDENTITY_INSERT ... ON` / `OFF`. Si el valor es `NULL`, omite la columna para que SQL Server genere el id.
- Si un `UPDATE` trae la columna `IDENTITY` en los datos, la quita del `SET` antes de ejecutar. Si no queda ninguna otra columna, el `UPDATE` no hace nada.
- En `insertBatch`, las filas con id explícito van dentro de `IDENTITY_INSERT` y las filas con id `NULL` van en otro `INSERT` sin esa columna, así que puedes mezclarlas en el mismo lote.

### Esquemas distintos de `dbo`

Indica el esquema en el controlador con `$this->setTableName('ventas.facturas')`; sin esquema, Ragnos usa `dbo`. Una misma aplicación puede usar tablas de varios esquemas, y el generador acepta el mismo nombre: `php spark ragnos:make Ventas/Facturas --table ventas.facturas`. El driver consulta `sys.columns`, llaves foráneas e índices filtrando por el esquema real de la tabla.

### Tipos de datos en el generador (`ragnos:make`)

`php spark ragnos:make` inspecciona `sys.columns` y traduce los tipos propios de SQL Server:

| Tipo en SQL Server | Tipo en Ragnos |
|---|---|
| `INT IDENTITY`, `BIGINT IDENTITY` | Clave primaria autonumérica (oculta en el formulario) |
| `BIT` | Interruptor (`switch`) |
| `NVARCHAR(n)`, `VARCHAR(n)`, `UNIQUEIDENTIFIER` | Texto (`text`) |
| `NVARCHAR(MAX)`, `VARCHAR(MAX)`, `NTEXT` | Área de texto (`textarea`) |
| `DATETIME2`, `DATETIME`, `SMALLDATETIME`, `DATETIMEOFFSET` | Fecha y hora (`datetime`) |
| `DATE` | Fecha (`date`) |
| `DECIMAL`, `NUMERIC`, `MONEY`, `SMALLMONEY` | Moneda / número decimal |

Los decimales se leen con el cero inicial (`0.50`, no `.50`) y las fechas `DATETIME2` sin fracción de segundo llegan al formulario como `2025-03-15 10:00:00`, igual que en los demás motores.

### Muchas personas a la vez: `READ_COMMITTED_SNAPSHOT`

En una instalación normal de SQL Server, quien lee una fila espera a quien la está escribiendo, y al revés. Con muchas personas en el sistema, los listados y las búsquedas de unas retrasan los guardados de otras. Con este ajuste, quien lee ve la última versión guardada y nadie espera por una lectura, como en Oracle o PostgreSQL:

```sql
ALTER DATABASE ragnos SET READ_COMMITTED_SNAPSHOT ON;
```

- Hazlo una sola vez por base de datos, **sin nadie conectado**: la instrucción espera a que terminen las demás conexiones.
- Comprueba que quedó activo (debe dar `1`):

```sql
SELECT is_read_committed_snapshot_on FROM sys.databases WHERE name = 'ragnos';
```

- SQL Server guarda las versiones anteriores de las filas en `tempdb`: vigila su espacio en un servidor con mucha escritura.
- En Azure SQL Database ya viene activado.
- Dos personas que guardan la misma fila siguen pasando de una en una, y el aviso de conflicto de Ragnos funciona igual.

### `portableSql()` y consultas escritas a mano

Cuando escribes SQL a mano (en `RQueryController`, campos con `'query'` o reportes) y lo pasas por `portableSql()`:

- Los acentos graves `` `columna` `` se convierten a `[columna]` (sin tocar cadenas entre comillas simples).
- `LIMIT n`, `LIMIT n OFFSET m` y `LIMIT m, n` se traducen a `OFFSET m ROWS FETCH NEXT n ROWS ONLY` (agregando `ORDER BY (SELECT NULL)` si la consulta, o la subconsulta donde está el `LIMIT`, no tenía `ORDER BY`).
- Puedes usar `ORDER BY` en la consulta base de un `RQueryController`: Ragnos la envuelve en una CTE y le agrega `OFFSET 0 ROWS`, porque SQL Server no acepta `ORDER BY` dentro de una CTE sin `TOP` u `OFFSET`. El orden que elige el usuario en la grilla sigue mandando.
- `CONCAT()` y `CONCAT_WS()` son nativas desde SQL Server 2017 y se conservan tal cual.
- `PortableSql::year()`, `month()` y `yearMonth()` generan `YEAR()`, `MONTH()` y `FORMAT(col, 'yyyy-MM')`.

---

## 6. Límites honestos

- **SQL Server 2016 o anterior:** no soportado (faltan `CONCAT_WS`, `TRANSLATE`, `STRING_AGG`).
- **Extensión `pdo_sqlsrv`:** no se usa; CodeIgniter 4 y Ragnos usan la extensión `sqlsrv`.
- **Índices sobre `NVARCHAR(MAX)`:** SQL Server no permite crear índices ni restricciones `UNIQUE` sobre columnas `NVARCHAR(MAX)`. Para columnas indexadas o únicas usa `NVARCHAR(n)` con longitud acotada (hasta 450 caracteres para índices B-tree estándar).
- **Savepoints:** SQL Server usa `SAVE TRANSACTION` / `ROLLBACK TRANSACTION` sin `RELEASE`; Ragnos ya usa esa sintaxis en la auditoría.
- **Migración de datos:** Ragnos no incluye una herramienta para migrar datos de MySQL/PostgreSQL a SQL Server; usa herramientas propias como SSMA o exportación/importación CSV.
