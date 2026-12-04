# Ragnos con PostgreSQL

Ragnos funciona con **PostgreSQL 15 o superior**. Toda la suite de pruebas corre en cada cambio contra PostgreSQL 15 y 18, y la demo completa funciona en ese motor.

MySQL/MariaDB sigue siendo el motor principal del libro y de la documentación. PostgreSQL usa el mismo código de Ragnos; lo que cambia es cómo escribes **tu propio SQL**.

```
              Tu aplicación (app/)
                      │
        ┌─────────────┴──────────────┐
        │  SQL que genera Ragnos     │  ← ya funciona en ambos motores
        │  (grillas, búsquedas,      │
        │   reportes, altas, API)    │
        ├────────────────────────────┤
        │  SQL que escribes tú       │  ← aquí aplican las reglas
        │  ('query', setQuery(),     │     de esta guía
        │   executeQuery, modelos)   │
        └─────────────┬──────────────┘
              ┌───────┴────────┐
          MySQL/MariaDB    PostgreSQL 15+
```

## 1. Requisitos y configuración

- Extensión PHP `pgsql`.
- PostgreSQL 15 o superior.

En el `.env` (el `.env.example` trae este bloque comentado):

```ini
database.default.hostname = localhost
database.default.database = ragnos
database.default.username = postgres
database.default.password =
database.default.DBDriver = Postgre
database.default.DBPrefix =
database.default.port = 5432
database.default.charset = utf8
database.default.DBCollat =
```

!!! note "charset"

    El valor por defecto de Ragnos es `utf8mb4`, que es de MySQL. PostgreSQL no lo reconoce y la conexión falla, por eso hay que poner `utf8`.

## 2. Crear la base de datos

Los scripts para PostgreSQL están en `sampledatabase/postgresql/`:

```bash
createdb ragnos
psql -d ragnos -f sampledatabase/postgresql/ragnos_base.sql
# Opcional: la demo Classicmodels
psql -d ragnos -f sampledatabase/postgresql/demo_classicmodels.sql
```

Usuario inicial: `admin` / `admin`. Las migraciones (`php spark migrate`) y los generadores (`php spark ragnos:make`, `ragnos:make:query`) también funcionan con PostgreSQL.

## 3. La regla de los nombres

PostgreSQL pasa a minúsculas todo nombre que no lleve comillas dobles: `customerName` se convierte en `customername` y la columna "no existe".

```
 Tabla creada:      "customers"."customerName"
 Tu SQL:            SELECT customerName FROM customers
 PostgreSQL lee:    SELECT customername FROM customers   → ERROR
```

Ragnos cita todos los nombres en el SQL que genera, así que `addField('customerName')` funciona sin hacer nada. Para el SQL que escribes tú tienes tres opciones:

!!! tip "¿Proyecto nuevo o esquema existente?"

    - **Proyecto nuevo:** lo más portable es nombrar tablas y columnas en minúsculas con guion bajo (`customer_name`). Así no necesitas comillas en ningún motor.
    - **Esquema existente en camelCase** (como Classicmodels): escribe los nombres entre acentos graves y Ragnos los adapta al motor.


| Opción | Ejemplo | Funciona en |
| :-- | :-- | :-- |
| Acentos graves (esquemas camelCase existentes) | ``concat(`lastName`, ', ', `firstName`)`` | MySQL y PostgreSQL |
| **Nombres en minúsculas** (recomendada en proyectos nuevos) | `concat(last_name, ', ', first_name)` | MySQL y PostgreSQL |
| Comillas dobles | `concat("lastName", ', ', "firstName")` | Solo PostgreSQL |

Con **acentos graves** escribes el SQL como siempre en MySQL. Ragnos los cambia por comillas dobles cuando el motor es PostgreSQL, y en MySQL lo deja tal cual. Esto se aplica automáticamente en:

- la opción `'query'` de `addField()`,
- `setQuery()` de `RQueryController`,
- los helpers `executeQuery()`, `queryToAssocArray()`, `queryToAssocArrayParams()` y `getCachedData()`.

Para SQL que ejecutas por tu cuenta (por ejemplo `$this->db->query()` en un modelo) usa el helper `portableSql()`:

```php
$sql = 'SELECT o.`orderNumber`, SUM(od.`priceEach`) AS `Total`
        FROM orders o JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
        GROUP BY o.`orderNumber`';

return $this->db->query(portableSql($sql))->getResultArray();
```

!!! tip "Alias en camelCase"

    Los alias también se pasan a minúsculas. Si tu vista lee `$fila['Total']`, escribe el alias como `` AS `Total` ``.

## 4. Funciones que cambian entre motores

Ragnos no traduce funciones. Si tu SQL usa funciones propias de MySQL, haz una rama por motor:

| MySQL | PostgreSQL |
| :-- | :-- |
| `YEAR(f)` / `MONTH(f)` | `EXTRACT(YEAR FROM f)` / `EXTRACT(MONTH FROM f)` |
| `MONTHNAME(f)` | `TO_CHAR(f, 'FMMonth')` |
| `DATE_SUB(f, INTERVAL 6 MONTH)` | `f - INTERVAL '6 months'` |
| `IFNULL(a, b)` | `COALESCE(a, b)` (sirve en ambos) |
| `'texto'` o `"texto"` | solo `'texto'` (comillas simples) |

```php
private function anio(string $col): string
{
    return $this->db->getPlatform() === 'Postgre'
        ? "EXTRACT(YEAR FROM {$col})"
        : "YEAR({$col})";
}
```

El modelo `app/Models/Dashboard.php` de la demo es un ejemplo completo.

## 5. Diferencias de comportamiento

- **Mayúsculas en búsquedas**: la búsqueda de la grilla y el filtro "contiene" del reporte no distinguen mayúsculas en ningún motor.
- **Campos vacíos**: en columnas numéricas, de fecha o booleanas, un campo vacío se guarda como `NULL` (PostgreSQL no acepta `''` en ellas).
- **Espacios al final**: MySQL considera iguales `'Norway'` y `'Norway  '`; PostgreSQL no. Si agrupas por texto, usa `TRIM()`.
- **Booleanos**: un campo `switch` funciona con el tipo `boolean` nativo. PostgreSQL entrega esas columnas como `t`/`f` y Ragnos las traduce al `onValue`/`offValue` del campo, así que la grilla, el formulario, la auditoría y el filtro sí/no del reporte se comportan igual que con `SMALLINT` o `CHAR(1)`.
- **Orden de los nombres en el GROUP BY**: PostgreSQL exige agrupar por toda columna que no esté dentro de una función de agregado.

## 6. Correr las pruebas contra PostgreSQL

```bash
RAGNOS_TEST_DB=postgre vendor/bin/phpunit --no-coverage
```

Detalles y variables en `tests/README.md`. Usa una base solo para pruebas: cada prueba la vacía.
