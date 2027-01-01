# Ragnos con PostgreSQL

Ragnos funciona con **PostgreSQL 15 o superior** usando exactamente el mismo código que con MySQL/MariaDB. No hay una "versión PostgreSQL" de Ragnos: cambias la conexión en el `.env`, cargas los scripts de PostgreSQL y listo.

Esta guía explica, paso a paso, cómo instalarlo, cómo configurarlo y qué debes tener en cuenta **cuando escribes tu propio SQL**, que es lo único que cambia entre un motor y otro.

```
              Tu aplicación (app/)
                      │
        ┌─────────────┴──────────────┐
        │  SQL que genera Ragnos     │  ← ya funciona en ambos motores,
        │  (grillas, búsquedas,      │     no tienes que hacer nada
        │   reportes, altas, API)    │
        ├────────────────────────────┤
        │  SQL que escribes tú       │  ← aquí aplican las reglas
        │  ('query', setQuery(),     │     de las secciones 7 a 9
        │   executeQuery, modelos)   │
        └─────────────┬──────────────┘
              ┌───────┴────────┐
          MySQL/MariaDB    PostgreSQL 15+
```

!!! info "¿Qué motor elijo?"

    MySQL/MariaDB sigue siendo el motor de los ejemplos del libro y de la mayor parte de esta documentación. Elige PostgreSQL si tu organización ya lo usa o si necesitas algo propio de ese motor. Las dos opciones tienen el mismo soporte: cada cambio a Ragnos se prueba en ambos.

## En resumen

Si ya conoces PostgreSQL, estos son los seis pasos. Cada uno se explica en detalle más abajo.

```
 1. PostgreSQL 15+ instalado          (sección 2)
 2. Extensión PHP pgsql activa        (sección 2)
 3. Usuario y base creados            (sección 3)
 4. .env con DBDriver = Postgre       (sección 4)
    y charset = utf8
 5. Scripts de sampledatabase/        (sección 5)
    postgresql/ cargados
 6. php spark serve → admin / admin   (sección 6)
```

## 1. Versiones soportadas

| Componente | Versión | Notas |
| :-- | :-- | :-- |
| PostgreSQL | **15, 16, 17, 18** | El CI de Ragnos prueba en cada cambio la mínima (15) y la más reciente (18). La 14 y anteriores ya no tienen soporte oficial de PostgreSQL y no se prueban. |
| PHP | 8.2 o superior | Igual que con MySQL. |
| Extensión de PHP | `pgsql` | Es la que usa el driver `Postgre` de CodeIgniter. `pdo_pgsql` **no** sirve en su lugar. |
| CodeIgniter | 4.7 (incluido) | El driver `Postgre` ya viene con el framework. |

Para saber qué versión tienes:

```bash
psql --version          # versión del cliente
php -m | grep pgsql     # debe imprimir "pgsql" (en Windows: php -m | findstr pgsql)
```

## 2. Instalar PostgreSQL y la extensión de PHP

### Linux (Ubuntu / Debian)

```bash
sudo apt update
sudo apt install postgresql php-pgsql
sudo systemctl enable --now postgresql
```

Si tienes varias versiones de PHP, instala la extensión de la tuya (por ejemplo `php8.3-pgsql`) y reinicia el servidor web o PHP-FPM.

!!! warning "Revisa la versión que instala tu distribución"

    Ubuntu 24.04 trae PostgreSQL 16 y Debian 12 trae la 15, así que sirven. **Ubuntu 22.04 trae la 14**, que es demasiado antigua: en ese caso instala PostgreSQL desde el repositorio oficial `apt.postgresql.org` (instrucciones en [postgresql.org/download](https://www.postgresql.org/download/linux/ubuntu/)).

### macOS (Homebrew)

```bash
brew install postgresql@18
brew services start postgresql@18
```

El PHP de Homebrew ya incluye la extensión `pgsql`.

### Windows (Laragon, XAMPP o PHP suelto)

1. Descarga el instalador oficial desde [postgresql.org/download/windows](https://www.postgresql.org/download/windows/). Incluye el servidor, la consola `psql` y pgAdmin. Durante la instalación te pide una contraseña para el usuario `postgres`: guárdala.
2. Activa la extensión de PHP:
    - **Laragon:** menú → PHP → Extensiones → marca `pgsql`.
    - **XAMPP o PHP suelto:** abre `php.ini`, busca la línea `;extension=pgsql`, quítale el `;` y guarda.
3. Reinicia Apache (o todo Laragon).
4. Comprueba con `php -m | findstr pgsql`.

!!! tip "Si PHP no carga la extensión en Windows"

    La extensión necesita `libpq.dll`, que viene en la carpeta de PHP. Si Apache dice que no puede cargar `pgsql`, revisa que `libpq.dll` esté junto a `php.exe` y que estés editando el `php.ini` correcto (el que indica `php --ini`).

## 3. Crear el usuario y la base de datos

Conviene que Ragnos use su propio usuario, dueño de su base, en lugar del superusuario `postgres`.

```
   postgres (superusuario, solo para administrar)
        │
        │ crea
        ▼
   rol "ragnos"  ──── dueño de ────►  base "ragnos"
   (lo usa la app)                     (tablas de Ragnos y de tu sistema)
```

Abre la consola de PostgreSQL como superusuario:

- **Linux:** `sudo -u postgres psql`
- **macOS (Homebrew):** `psql postgres`
- **Windows:** menú Inicio → *SQL Shell (psql)*; acepta los valores por defecto y escribe la contraseña de `postgres`.

Y ejecuta:

```sql
CREATE ROLE ragnos LOGIN PASSWORD 'cambia-esta-clave';
CREATE DATABASE ragnos OWNER ragnos ENCODING 'UTF8';
\q
```

Comprueba que el nuevo usuario puede entrar:

```bash
psql -h localhost -U ragnos -d ragnos -c "SELECT version();"
```

!!! note "Si te dice *password authentication failed* o *Peer authentication failed*"

    PostgreSQL decide quién puede entrar con el archivo `pg_hba.conf`. Las instalaciones de Linux suelen usar `peer` para conexiones locales por socket, pero `scram-sha-256` (contraseña) para `localhost`. Por eso conviene conectarse siempre con `-h localhost`, igual que hará PHP. Revisa también que la contraseña sea la del `CREATE ROLE`.

## 4. Configurar el `.env`

El `.env.example` trae este bloque comentado (opción 2). En tu `.env`, pon `#` al inicio de las 7 líneas de MySQL (opción 1), quita el `#` de las líneas de PostgreSQL y escribe la contraseña del paso 3, porque solo puede haber una conexión `default`:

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

| Clave | Valor para PostgreSQL | Qué cambia respecto a MySQL |
| :-- | :-- | :-- |
| `DBDriver` | `Postgre` (así, con esa escritura) | En MySQL es `MySQLi`. |
| `port` | `5432` | En MySQL es `3306`. |
| `charset` | **`utf8`** | El valor por defecto de Ragnos es `utf8mb4`, que solo existe en MySQL. Con `utf8mb4` la conexión falla con *invalid value for parameter "client_encoding"*. El `utf8` de PostgreSQL ya admite emojis y cualquier carácter. |
| `DBCollat` | vacío | PostgreSQL toma la intercalación de la base. |
| `schema` | (opcional) `public` | Solo si tus tablas están en otro esquema: `database.default.schema = mi_esquema`. |

!!! warning "No mezcles las dos conexiones"

    Si dejas activas las líneas de MySQL y de PostgreSQL, gana la **primera** que aparece en el archivo: como el bloque de MySQL va antes, Ragnos seguiría intentando conectarse a MySQL. Si algo "no se conecta", revisa primero que solo haya un `DBDriver` sin comentar.

### Tablas en varios esquemas

Tienes dos formas de trabajar con esquemas distintos de `public`:

1. **Un esquema principal para toda la app:** configura `database.default.schema = ventas` en `.env`. Las tablas de `public` se siguen encontrando.
2. **Tablas en varios esquemas a la vez:** indica el esquema en cada controlador con `$this->setTableName('ventas.facturas')`.

El generador acepta el mismo nombre:

```bash
php spark ragnos:make Ventas/Facturas --table ventas.facturas
```

Las relaciones conservan el esquema: una llave foránea hacia `ventas.clientes` enlaza el dataset de `ventas.clientes`, aunque exista otra tabla `clientes` en `public`.

## 5. Cargar las tablas de Ragnos y la demo

Los scripts para PostgreSQL están en `sampledatabase/postgresql/`. Son los equivalentes de los de MySQL que están un nivel arriba:

| Script | Qué crea | ¿Obligatorio? |
| :-- | :-- | :-- |
| `ragnos_base.sql` | Usuarios (`gen_usuarios`), grupos (`gen_gruposdeusuarios`), bitácora de auditoría (`gen_audit_logs`) y sesiones (`ci_sessions`). Crea el usuario `admin` / `admin`. | **Sí** |
| `demo_classicmodels.sql` | Las tablas de la tienda de ejemplo (clientes, empleados, productos, órdenes, pagos...) con sus datos. | Solo si quieres la demo |

Desde la carpeta del proyecto:

```bash
psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/ragnos_base.sql
# Opcional: la demo Classicmodels
psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/demo_classicmodels.sql
```

En Windows, si `psql` "no se reconoce como comando", agrega `C:\Program Files\PostgreSQL\18\bin` al `PATH` o usa la ruta completa. También puedes abrir los archivos en pgAdmin (*Query Tool* → abrir archivo → ejecutar).

!!! danger "Los scripts borran y recrean sus tablas"

    Son scripts de instalación inicial. Si los vuelves a correr sobre una base con datos, **pierdes los usuarios y la bitácora** (y los datos de la demo). No los uses para actualizar una instalación existente.

Para comprobar que se cargaron:

```bash
psql -h localhost -U ragnos -d ragnos -c "\dt"
```

Debes ver al menos `gen_usuarios`, `gen_gruposdeusuarios`, `gen_audit_logs` y `ci_sessions`.

!!! note "¿Y `php spark migrate`?"

    Las tablas base se crean con el script, no con migraciones. Las migraciones que trae Ragnos sirven para poner al día una base creada con una versión anterior (columnas y tablas nuevas); en una instalación nueva el script ya lo incluye todo, así que correrlas no cambia nada. Tus propias migraciones sí funcionan en PostgreSQL, siempre que usen el Forge de CodeIgniter y no SQL de MySQL.

## 6. Comprobar que todo funciona

```bash
php spark serve
```

Deja esa terminal abierta y abre `http://localhost:8080` (para esto, `app.baseURL` debe ser `'http://localhost:8080/'`; con Laragon, XAMPP o Apache abre en cambio la dirección que pusiste en `app.baseURL`). Entra con `admin` / `admin` y **cambia esa contraseña**. Si cargaste la demo, recorre el tablero, los catálogos de la tienda y los reportes: deben verse igual que en MySQL.

Los generadores también funcionan contra PostgreSQL: `php spark ragnos:make` lee la tabla (incluida la llave primaria) y `php spark ragnos:make:query` lee las columnas de una consulta. Ver [Primeros pasos](../fundamentos/primeros_pasos.md).

## 7. La regla de los nombres

Esta es **la diferencia más importante** y la que más errores causa.

PostgreSQL convierte a minúsculas todo nombre de tabla o columna que no lleve comillas dobles. MySQL, en cambio, respeta lo que escribas. Si una columna se creó como `"customerName"` (con mayúscula), PostgreSQL solo la encuentra si la escribes con comillas dobles:

```
 La columna se llama:   "customerName"

 Tú escribes:           SELECT customerName FROM customers
 PostgreSQL entiende:   SELECT customername FROM customers
                                ^^^^^^^^^^^^
                        ERROR: column "customername" does not exist

 Con comillas:          SELECT "customerName" FROM customers   ✔
```

Con nombres en minúsculas el problema no existe: `customer_name` es `customer_name` con o sin comillas.

### Lo que Ragnos hace por ti

Todo el SQL que **genera Ragnos** ya pone las comillas que hacen falta. Esto funciona tal cual en ambos motores, aunque los nombres tengan mayúsculas:

```php
$this->setTableName('customers');
$this->setIdField('customerNumber');
$this->addField('customerName', ['label' => 'Cliente']);
$this->setTableFields(['customerName']);
$this->modelo->builder()->where('salesRepEmployeeNumber', 1370);  // Query Builder: también cita
```

Las grillas, las búsquedas, los formularios, los reportes, la API, la auditoría y `addSearch()` no necesitan nada especial.

### Lo que tienes que cuidar tú

El SQL que escribes a mano como texto. Ragnos no lo reescribe por su cuenta, salvo los acentos graves (ver abajo). Estos son los lugares:

```
 'query' => '...'          en addField()           ┐
 setQuery('...')           en RQueryController     │  Ragnos traduce los
 executeQuery('...')                               │  acentos graves
 queryToAssocArray('...')                          │  automáticamente
 queryToAssocArrayParams('...')                    │
 getCachedData('...')                              ┘

 $this->db->query('...')   en tus modelos          ┐  usa portableSql()
 where('...', null, false) con SQL escrito a mano  ┘
```

### Qué estilo usar

!!! tip "¿Proyecto nuevo o esquema existente?"

    - **Proyecto nuevo:** nombra tablas y columnas en **minúsculas con guion bajo** (`customer_name`, `order_date`). Funciona en ambos motores sin comillas ni traducción, y es la convención habitual en PostgreSQL.
    - **Esquema existente con mayúsculas** (camelCase, como Classicmodels): escribe los nombres **entre acentos graves**, como harías en MySQL, y Ragnos los adapta al motor.

| Estilo | Ejemplo | MySQL | PostgreSQL |
| :-- | :-- | :-: | :-: |
| **Minúsculas con guion bajo** (recomendado en proyectos nuevos) | `concat(last_name, ', ', first_name)` | ✔ | ✔ |
| **Acentos graves** (esquemas camelCase existentes) | ``concat(`lastName`, ', ', `firstName`)`` | ✔ | ✔ (Ragnos los cambia por comillas dobles) |
| Sin comillas con mayúsculas | `concat(lastName, ', ', firstName)` | ✔ | ✘ "column lastname does not exist" |
| Comillas dobles | `concat("lastName", ', ', "firstName")` | ✘ (en MySQL `"..."` es un texto) | ✔ |

### Cómo funcionan los acentos graves

En MySQL, el SQL llega al motor sin cambios. En PostgreSQL, Ragnos cambia cada `` `nombre` `` por `"nombre"` justo antes de ejecutarlo:

```
 Escribes (una sola vez):
     SELECT `customerName`, `creditLimit` FROM customers WHERE `country` = 'USA'

 MySQL recibe:       SELECT `customerName`, `creditLimit` FROM customers WHERE `country` = 'USA'
 PostgreSQL recibe:  SELECT "customerName", "creditLimit" FROM customers WHERE "country" = 'USA'
```

La traducción **no toca** lo que está dentro de comillas simples (textos como `'USA'`) ni lo que ya está entre comillas dobles.

### Ejemplos antes y después

**Campo calculado con `'query'`:**

```php
// Antes (solo MySQL)
$this->addField('nombreCompleto', [
    'label' => 'Nombre completo',
    'query' => "concat(lastName, ', ', firstName)",
]);

// Después (MySQL y PostgreSQL)
$this->addField('nombreCompleto', [
    'label' => 'Nombre completo',
    'query' => "concat(`lastName`, ', ', `firstName`)",
]);
```

**Opciones de un dropdown con `queryToAssocArray()`:**

```php
// Antes (solo MySQL)
$empleados = queryToAssocArray(
    "SELECT employeeNumber, CONCAT(lastName, ', ', firstName) AS name FROM employees",
    'employeeNumber', 'name'
);

// Después (MySQL y PostgreSQL)
$empleados = queryToAssocArray(
    "SELECT `employeeNumber`, CONCAT(`lastName`, ', ', `firstName`) AS name FROM employees",
    'employeeNumber', 'name'
);
```

**Consulta de un `RQueryController`:**

```php
// Después (MySQL y PostgreSQL)
$this->setQuery("
    SELECT c.`customerNumber`, c.`customerName`, SUM(p.amount) AS `totalPagado`
    FROM customers c
    JOIN payments p ON p.`customerNumber` = c.`customerNumber`
    GROUP BY c.`customerNumber`, c.`customerName`
");
```

**SQL propio en un modelo, con `portableSql()`:**

```php
$sql = 'SELECT o.`orderNumber`, SUM(od.`priceEach` * od.`quantityOrdered`) AS `Total`
        FROM orders o
        JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
        GROUP BY o.`orderNumber`';

return $this->db->query(portableSql($sql))->getResultArray();
```

**Condición escrita a mano en `_filters()`:**

```php
public function _filters()
{
    // Con nombre de columna y valor, el Query Builder cita solo:
    $this->modelo->builder()->where('salesRepEmployeeNumber', 1370);

    // Con SQL escrito a mano (tercer parámetro false), usa portableSql():
    $this->modelo->builder()->where(portableSql('`creditLimit` > 50000'), null, false);
}
```

!!! tip "Los alias también cuentan"

    PostgreSQL también pasa a minúsculas los alias sin comillas: `AS Total` llega a PHP como `total`. Si tu vista lee `$fila['Total']`, escribe el alias como `` AS `Total` `` (o usa alias en minúsculas).

## 8. Diferencias con MySQL que debes conocer

Ragnos se encarga de estas diferencias en el SQL que genera. **En tu propio SQL** las tienes que tener en cuenta tú.

| Tema | MySQL / MariaDB | PostgreSQL | Qué hacer |
| :-- | :-- | :-- | :-- |
| **Mayúsculas al comparar** | `WHERE name = 'ana'` encuentra "Ana" (la intercalación habitual no distingue mayúsculas) | `=` y `LIKE` **sí** distinguen mayúsculas | Compara con `LOWER(col) = LOWER(?)`. La búsqueda de la grilla y el filtro "contiene" del reporte ya lo hacen. |
| **Textos entre comillas** | `'texto'` o `"texto"` | Solo `'texto'`; `"texto"` es un nombre de columna | Usa siempre comillas simples para textos. |
| **Texto vacío en números o fechas** | `''` se convierte en `0` o en fecha cero (sin modo estricto) | Error: *invalid input syntax for type integer: ""* | Usa `NULL`. Los formularios de Ragnos ya guardan `NULL` en esos casos. |
| **GROUP BY** | Permite columnas que no están en el `GROUP BY` | Exige agrupar por toda columna que no esté en una función de agregado | Agrega todas las columnas al `GROUP BY` (el ejemplo de `setQuery()` de arriba lo hace). |
| **Espacios al final** | `'Norway' = 'Norway  '` es verdadero | Son distintos | Usa `TRIM()` si agrupas o comparas texto con espacios. |
| **Booleanos** | `TINYINT(1)` con 1/0 | Tipo `boolean`; `boolean = 1` es un error | Un campo `switch` de Ragnos funciona con `boolean` nativo, `SMALLINT` o `CHAR(1)`. En tu SQL compara con `TRUE`/`FALSE` o con `'1'`/`'0'` entre comillas. |
| **Concatenar** | `CONCAT(a, b)`; `||` es "o" lógico | `CONCAT(a, b)` o `a || b` | Usa `CONCAT()`, que sirve en ambos. |
| **Paginación** | `LIMIT 10, 20` | Solo `LIMIT 20 OFFSET 10` | Usa `LIMIT ... OFFSET ...`, que sirve en ambos. |
| **Autoincremento** | `AUTO_INCREMENT` | `SERIAL` o `GENERATED ... AS IDENTITY` (usan una secuencia) | Si insertas filas con ID explícito (importaciones), ajusta la secuencia al final (ver sección 13). |
| **Tipos estrictos** | Convierte tipos sin avisar (`WHERE id = '12abc'`) | Rechaza comparaciones entre tipos incompatibles | Compara números con números y textos con textos. |
| **`ENUM`** | Tipo de columna | No existe como en MySQL | Usa `VARCHAR` con una restricción `CHECK`, o un dropdown de Ragnos con sus opciones. |
| **Errores en una transacción** | La transacción sigue | Tras un error, todo lo demás falla con *current transaction is aborted* hasta el `ROLLBACK` | Busca el **primer** error en el log: los siguientes son consecuencia. |

### Lo que Ragnos iguala en los seis motores

En las pantallas que genera Ragnos (grilla, formulario, API y reportes) el resultado es el mismo en MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird y SQL Server (la guía de [Oracle](oracle.md) explica sus particularidades):

| Tema | Comportamiento en los seis motores |
| :-- | :-- |
| **Búsqueda** | La grilla, el filtro "contiene" del reporte y `sFilter` con `like` no distinguen mayúsculas **ni acentos**: "angel" encuentra "Ángel". |
| **Orden** | Las columnas de texto se ordenan sin distinguir mayúsculas. Los vacíos (`NULL`) van primero al ordenar de menor a mayor y al final de mayor a menor, como en MySQL. Si dos filas empatan, desempata la llave primaria, así que las páginas no repiten ni saltan filas. |
| **Relaciones vacías** | Un campo de búsqueda sin valor se muestra vacío (antes PostgreSQL y SQLite mostraban restos como `", "`). |
| **Números** | Llegan como texto, con los decimales de su columna (`21000.00`), igual que en MySQL. |
| **Fechas y montos** | Un campo `date`/`datetime` solo acepta fechas reales y las guarda como `AAAA-MM-DD`; un campo de dinero solo acepta números. Un vacío se guarda como `NULL` si la columna lo admite. |
| **Errores de la base** | El usuario ve un mensaje claro ("Ya existe un registro con ese valor; debe ser único", "No se puede eliminar: hay otros registros que dependen de este", "Falta un valor obligatorio"...). El detalle técnico queda en `writable/logs/`. |
| **Transacciones** | Si falla un hook o la auditoría, el guardado se deshace o se conserva igual en los seis motores (antes PostgreSQL podía perder el registro sin avisar). |

!!! note "Cambios que también notarás en MySQL"
    Para igualar los motores, en MySQL un campo vacío en una columna de número o fecha que admite `NULL` ahora se guarda como `NULL` (antes `0` o fecha cero), y los campos de fecha y dinero se validan aunque no les pongas reglas.

!!! tip "Orden de campos calculados"
    El orden de un campo calculado con tu propio SQL (`setQuery()`, `'query'`) lo decide la intercalación de la base. Si creaste la base con `LC_COLLATE = 'C'`, las mayúsculas van antes que las minúsculas. Para un orden natural crea la base con una intercalación de idioma, por ejemplo `CREATE DATABASE ragnos ... LC_COLLATE 'es_MX.UTF-8' LC_CTYPE 'es_MX.UTF-8' TEMPLATE template0;`.

## 9. Funciones que cambian entre motores

Ragnos **no traduce funciones**, solo los nombres entre acentos graves. Si tu SQL usa funciones propias de MySQL, tienes dos caminos: usar la forma estándar que sirve en ambos, o hacer una rama por motor.

| MySQL | PostgreSQL | ¿Hay forma común? |
| :-- | :-- | :-- |
| `IFNULL(a, b)` | `COALESCE(a, b)` | Sí: `COALESCE` sirve en ambos |
| `NOW()`, `CURDATE()` | `NOW()`, `CURRENT_DATE` | Sí: `CURRENT_DATE` / `CURRENT_TIMESTAMP` |
| `YEAR(f)` / `MONTH(f)` | `EXTRACT(YEAR FROM f)` / `EXTRACT(MONTH FROM f)` | Sí: `EXTRACT` también existe en MySQL |
| `MONTHNAME(f)` | `TO_CHAR(f, 'FMMonth')` | No: rama por motor |
| `DATE_FORMAT(f, '%Y-%m')` | `TO_CHAR(f, 'YYYY-MM')` | No: rama por motor |
| `DATE_SUB(f, INTERVAL 6 MONTH)` | `f - INTERVAL '6 months'` | No: rama por motor |
| `GROUP_CONCAT(x SEPARATOR ', ')` | `STRING_AGG(x, ', ')` | No: rama por motor |
| `IF(c, a, b)` | `CASE WHEN c THEN a ELSE b END` | Sí: `CASE` sirve en ambos |

Para hacer una rama por motor, pregunta al modelo con `isPostgres()` (o a la conexión con `getPlatform()`):

```php
private function anio(string $col): string
{
    return $this->db->getPlatform() === 'Postgre'
        ? "EXTRACT(YEAR FROM {$col})"
        : "YEAR({$col})";
}

private function etiquetaMes(string $col): string
{
    return $this->db->getPlatform() === 'Postgre'
        ? "TO_CHAR({$col}, 'YYYY-MM')"
        : "DATE_FORMAT({$col}, '%Y-%m')";
}
```

El modelo `app/Models/Dashboard.php` de la demo es un ejemplo completo: todas las gráficas del tablero usan estas ramas.

## 10. Rendimiento e índices

Para que la búsqueda de la grilla no distinga mayúsculas ni acentos, en PostgreSQL Ragnos busca así (aquí, `garcía`):

```sql
LOWER(CAST(("customers"."customerName") AS TEXT)) LIKE '%g_r___%'
AND TRANSLATE(LOWER(CAST(("customers"."customerName") AS TEXT)), 'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ', 'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao') LIKE '%garcia%'
```

La primera línea descarta casi todas las filas con poco trabajo: el `_` ocupa el lugar de cada letra que podría llevar acento. Quitar los acentos es lo más caro, y solo se hace con las filas que pasan ese filtro.

### Índices de trigramas (`pg_trgm`), opcionales

Un índice normal no ayuda a un `LIKE '%texto%'` (en MySQL tampoco). PostgreSQL ofrece índices de trigramas, que sí aceleran ese tipo de búsqueda, y Ragnos los aprovecha si existen:

```sql
CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE INDEX customers_name_trgm
    ON customers USING gin (TRANSLATE(LOWER(CAST(("customerName") AS TEXT)),
        'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ', 'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao') gin_trgm_ops);
```

Esto cambió en la prueba, en la pantalla de clientes de la demo y buscando en todas las columnas:

| Con un millón de clientes | Sin índices | Con índices |
|---|---|---|
| Buscar un cliente concreto | 0.3 s | 0.05 s |
| Buscar un texto que casi nadie tiene | 0.3 s | 0.02 s |
| Buscar un texto que tienen 142 857 clientes | 0.5 s | 0.4 a 0.5 s |
| Espacio en disco (la tabla ocupa 137 MB) | 0 | 63 MB más, dos índices |
| Guardar un registro, dentro del motor | 0.3 ms | 0.4 ms |
| Insertar 5 000 filas de una vez | 0.06 a 0.08 s | 0.13 s |

**Cuándo crearlos.** Con menos de unos cientos de miles de filas no hacen falta: con 100 000 clientes, una búsqueda tarda menos de 0.2 s sin ellos. Valen la pena en tablas más grandes donde la gente busca todo el día un registro concreto. No ayudan con textos que aparecen en muchas filas, ni con búsquedas de una o dos letras.

**Qué deben cubrir.** Si el usuario busca en todas las columnas, PostgreSQL solo usa los índices cuando **cada** columna de texto de la grilla tiene el suyo; con una sola sin índice, recorre la tabla. Si elige una columna en el buscador, basta el de esa columna. Además:

- El texto de una relación (`addSearch`) no necesita un índice de trigramas, solo el índice normal de la llave foránea.
- En un campo calculado, usa `||` en lugar de `concat()`: PostgreSQL no permite `concat()` en un índice. En la demo, `Contacto` quedaría como `` `contactLastName` || ', ' || `contactFirstName` ``. Con `||`, si una de las partes es nula, el resultado es nulo. Hazlo solo si tu aplicación usa siempre PostgreSQL: en MySQL y MariaDB, `||` significa "o".

```sql
CREATE INDEX customers_contact_trgm
    ON customers USING gin (TRANSLATE(LOWER(CAST(("contactLastName" || ', ' || "contactFirstName") AS TEXT)),
        'áéíóúüñàèìòùâêîôûäëïöçãõÁÉÍÓÚÜÑÀÈÌÒÙÂÊÎÔÛÄËÏÖÇÃÕ', 'aeiouunaeiouaeiouaeiocaoaeiouunaeiouaeiouaeiocao') gin_trgm_ops);
```

- Una fecha tampoco se puede indexar así. Si la grilla muestra una, el índice solo sirve al buscar en una columna concreta.

La expresión del índice debe ser igual a la que genera Ragnos. Comprueba con `EXPLAIN ANALYZE` que la consulta lo usa: debe aparecer `Bitmap Index Scan` con el nombre de tu índice.

## 11. Herramientas para administrar la base

!!! success "Recomendado: PyroStudio, del mismo autor de Ragnos"

    [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), el cliente de escritorio del autor de Ragnos, se conecta también a **PostgreSQL**, además de MariaDB, MySQL, SQLite y Oracle. Así usas la misma herramienta con cualquiera de los motores de Ragnos. Descárgalo desde [Releases](https://github.com/cgarciagl/PyroStudio/releases) y consulta la [guía de PyroStudio](../herramientas/pyrostudio.md).

Otras opciones:

- **pgAdmin**: viene con el instalador de Windows y existe para macOS y Linux.
- **DBeaver**: gratuito, multiplataforma, sirve para MySQL y PostgreSQL.
- **psql**: la consola oficial; útil para cargar scripts y para servidores.

En producción, si el puerto 5432 no está abierto (lo normal en un hosting compartido), PyroStudio se conecta por un **túnel HTTP**: subes `tunnel/pyro_tunnel_pgsql.php` junto a tu aplicación y administras la base por HTTPS. Ese túnel usa la extensión nativa `pgsql` de PHP, la misma que usa Ragnos, así que no necesitas activar nada más. Los detalles están en la [guía de despliegue](despliegue.md). Si tienes acceso SSH, también puedes abrir un túnel SSH (`ssh -L 5432:localhost:5432 usuario@servidor`).

## 12. Pasar una base existente de MySQL a PostgreSQL

Ragnos no migra datos entre motores. La herramienta habitual es [pgloader](https://pgloader.io/), que copia tablas, datos e índices:

```bash
pgloader mysql://usuario:clave@localhost/mi_base \
         postgresql://ragnos:clave@localhost/ragnos
```

Ten en cuenta tres cosas:

1. **Mayúsculas.** Por defecto pgloader convierte los nombres a minúsculas. Si quieres conservar un esquema camelCase, usa la opción `quote identifiers` en un archivo de comandos de pgloader. Si prefieres pasar a minúsculas, recuerda cambiar también los nombres en tus controladores.
2. **Tablas de Ragnos.** Crea primero las tablas base con `ragnos_base.sql` y migra solo las de tu sistema, o migra también `gen_usuarios` para conservar los usuarios.
3. **Secuencias.** Revisa que las secuencias de los autoincrementos continúen después del último ID (ver la siguiente sección).

Después, revisa tu propio SQL con las secciones 7 a 9.

## 13. Solución de problemas

| Mensaje | Causa | Solución |
| :-- | :-- | :-- |
| *Call to undefined function pg_connect()* | La extensión `pgsql` no está activa | Actívala (sección 2) y reinicia el servidor web. |
| *invalid value for parameter "client_encoding": "utf8mb4"* | `charset` de MySQL | `database.default.charset = utf8` |
| *Connection refused* / *could not connect to server* | PostgreSQL no está corriendo o el puerto no es el 5432 | Arranca el servicio y revisa `port` en el `.env`. |
| *password authentication failed for user* / *Peer authentication failed* | Contraseña incorrecta o `pg_hba.conf` | Revisa la clave y conéctate con `-h localhost` (sección 3). |
| *relation "gen_usuarios" does not exist* | No cargaste `ragnos_base.sql`, o estás en otra base o esquema | Carga el script (sección 5) y revisa `database` y `schema`. |
| *permission denied for table ...* | Las tablas son de otro usuario (las creaste como `postgres`) | Cárgalas con el usuario de la app o ejecuta `ALTER TABLE ... OWNER TO ragnos`. |
| *column "customername" does not exist* (en minúsculas) | Un nombre camelCase sin comillas en tu SQL | Escríbelo entre acentos graves (sección 7). |
| *function year(date) does not exist*, *function date_format... does not exist* | Función propia de MySQL | Usa la forma común o una rama por motor (sección 9). |
| *invalid input syntax for type integer: ""* | Un `''` en una columna numérica en tu SQL | Usa `NULL` (sección 8). |
| *column "x" must appear in the GROUP BY clause* | `GROUP BY` incompleto | Agrega la columna al `GROUP BY` (sección 8). |
| *operator does not exist: boolean = integer* | Comparas un `boolean` con `1` | Compara con `TRUE` o con `'1'` entre comillas. |
| *duplicate key value violates unique constraint "..._pkey"* al dar de alta | La secuencia quedó atrás después de una importación con IDs explícitos | `SELECT setval(pg_get_serial_sequence('tabla', 'id'), (SELECT MAX(id) FROM tabla));` |
| *current transaction is aborted* | Un error anterior en la misma transacción | Busca el primer error en `writable/logs/`. |
| La búsqueda no encuentra "Ana" al escribir "ana" en **tu** consulta | `=` y `LIKE` distinguen mayúsculas | `LOWER(col) LIKE LOWER(...)` (sección 8). |
| Un alias llega en minúsculas (`$fila['total']` en vez de `$fila['Total']`) | Alias sin comillas | `` AS `Total` `` (sección 7). |

Si el error no está en la tabla, revisa `writable/logs/`: CodeIgniter guarda ahí la consulta completa que falló.

## 14. Correr las pruebas contra PostgreSQL

La suite de Ragnos corre por defecto con SQLite en memoria. Para correrla contra PostgreSQL:

```bash
RAGNOS_TEST_DB=postgre \
RAGNOS_PG_HOST=127.0.0.1 RAGNOS_PG_PORT=5432 \
RAGNOS_PG_DATABASE=ragnos_tests RAGNOS_PG_USER=ragnos RAGNOS_PG_PASSWORD=ragnos \
vendor/bin/phpunit --no-coverage
```

Usa una base **solo para pruebas**: cada prueba la vacía. Más detalles en `tests/README.md`.

En el CI de Ragnos, cada cambio corre la suite completa en PostgreSQL 15 y 18 y recorre la demo en el navegador sobre PostgreSQL 18 (tablero, catálogos, búsquedas, formularios y reportes).

## 15. Lo que Ragnos no hace por ti

Para que no haya sorpresas:

- **No traduce funciones** de MySQL a PostgreSQL (sección 9).
- **No traduce nombres sin acentos graves** en tu SQL (sección 7).
- **No migra datos** entre motores (sección 12).
- **No crea índices de búsqueda** de texto (sección 10).

Todo lo demás (grillas, búsquedas, formularios, validaciones, reportes, API, auditoría, maestro-detalle y generadores) funciona igual en ambos motores.
