# Plan: soporte para PostgreSQL en Ragnos

| | |
|---|---|
| **Estado** | Terminado: fases 1 a 5 completas; PostgreSQL 15+ soportado sin etiqueta "experimental" |
| **Alcance aprobado** | Fase 1 (núcleo "experimental" con pruebas en PostgreSQL) |
| **Fases 2 a 4** | Aprobadas por Carlos el 2026-12-04 |
| **Esfuerzo total estimado** | ~2 semanas (fase 1: ~1 semana) |
| **Creado** | 2026-12-04 |
| **Responsable** | Carlos García |

Este documento es la base del trabajo y el lugar donde se registran los avances
(ver [Bitácora](#bitácora-de-avances) al final). Cada vez que se termine una tarea,
se marca con `[x]` y se agrega una entrada a la bitácora con fecha y commit.

---

## 1. Objetivo

Que una aplicación Ragnos pueda usar PostgreSQL como base de datos, empezando por
el núcleo (`src/`), sin romper el soporte actual de MySQL/MariaDB ni el de SQLite
que usan las pruebas.

```
                 ┌────────────────────────────┐
                 │   Aplicación Ragnos (app/) │
                 └─────────────┬──────────────┘
                               │
                 ┌─────────────▼──────────────┐
                 │   Núcleo Ragnos (src/)     │  ◄── Fase 1
                 │   Query Builder de CI4     │
                 └──────┬──────┬───────┬──────┘
                        │      │       │
                 ┌──────▼─┐ ┌──▼────┐ ┌▼──────────┐
                 │ MySQLi │ │SQLite3│ │ Postgre   │
                 │ (hoy)  │ │(tests)│ │ (nuevo)   │
                 └────────┘ └───────┘ └───────────┘
```

## 2. Punto de partida (evaluación 2026-12-04)

El núcleo es casi portable: usa el Query Builder de CodeIgniter 4, ya existe
`isPostgres()` para el `LIKE` insensible a mayúsculas
(`src/Models/Traits/SearchFilterTrait.php`), los CTE de `RQueryController`
funcionan en PostgreSQL y las pruebas ya corren en SQLite.

| Área | Situación | Fase |
|---|---|---|
| Expresiones `tabla.campo` armadas a mano (búsquedas, filtros `IN`, reportes) | Sin comillas: fallan con nombres camelCase | 1 |
| Reporte avanzado (`RDatasetReportGenerator`) | PostgreSQL exige GROUP BY estricto | 1 |
| Migración `2026-11-02-000000_WidenPasswordColumn` | `modifyColumn` genera SQL distinto en Postgre | 2 |
| `app/Models/Dashboard.php` | Usa `MONTHNAME`, `YEAR`, `MONTH`, `CONCAT` de MySQL | 3 |
| `sampledatabase/ragnos_base.sql`, `demo_classicmodels.sql` | Volcados de MySQL | 2 y 3 |
| Documentación (`documentacion/`) y libro ES/EN | Solo hablan de MySQL/MariaDB | 4 |

### Riesgo principal: nombres camelCase

PostgreSQL pasa a minúsculas todo identificador que no lleve comillas dobles.
El Query Builder pone comillas, pero el SQL que escribe el desarrollador a mano no.

```
 Tabla creada con comillas:  "customers"."customerNumber"

 SQL del desarrollador:      SELECT customerNumber FROM customers
 PostgreSQL entiende:        SELECT customernumber FROM customers
                                    ^^^^^^^^^^^^^^
                                    columna inexistente → ERROR
```

Afecta al SQL escrito a mano en la opción `'query'` de los campos, en `_filters()`
y en las consultas de `RQueryController`. El núcleo no puede corregir ese SQL; la
regla para el desarrollador será: **en PostgreSQL usar nombres en minúsculas
(snake_case) o poner comillas dobles en el SQL propio**. El núcleo sí debe poner
comillas correctas en todo lo que arma él mismo.

## 3. Fases

```
 Fase 1: Núcleo experimental   ████████████  ~4-5 días   ◄── aprobada
 Fase 2: Instalador y migración ███           ~1 día      (opcional)
 Fase 3: Demo classicmodels    ███████       ~2-3 días   (opcional)
 Fase 4: Docs y libro ES/EN    █████         ~2 días     (opcional, parcial en F1)
```

Orden de dependencias:

```
 F1 ──► F2 ──► F3
  │
  └──► F4 (una nota "experimental" mínima sale con F1; lo completo, al final)
```

---

### Fase 1: Núcleo compatible (experimental)

**Meta:** el núcleo funciona en PostgreSQL y la suite de pruebas pasa contra
PostgreSQL en GitHub Actions, sin cambios de comportamiento en MySQL/SQLite.

Tareas:

- [x] 1.1 Centralizar la detección de plataforma: un helper/trait único
      (`isPostgres()` hoy vive en `SearchFilterTrait` y abre conexión cada vez).
      *Hecho: todo el núcleo pregunta a `RDatasetModel::isPostgres()`, que usa la conexión del modelo.*
- [x] 1.2 Inventario de todo SQL armado a mano en `src/` (`grep` de
      `"$table.`, `->where("`, `->select("`, `->groupBy(`, `->orderBy(` con
      cadenas, `query(`). Lista en [Inventario](#inventario-del-sql-armado-a-mano-tarea-12).
- [x] 1.3 Poner comillas con `$db->protectIdentifiers()` / `escapeIdentifiers()`
      en las expresiones `tabla.campo` que arma el núcleo: búsqueda de texto,
      filtros `IN`, `RSearchField::getSqlForSearch()`, orden de columnas.
- [x] 1.4 Reporte avanzado: GROUP BY estricto (agrupar por todas las columnas no
      agregadas o usar agregados), y revisar truncado/conversión a texto
      (`CAST(... AS TEXT)` en vez de funciones MySQL).
      *Hecho: el reporte no usa GROUP BY en SQL (agrupa en PHP). Lo que fallaba era el
      filtro "contiene": distinguía mayúsculas en PostgreSQL y en todos los motores
      trataba `%` y `_` como comodines.*
- [x] 1.5 Revisar funciones específicas de MySQL en `src/` (`CONCAT`, `IFNULL`,
      `DATE_FORMAT`, `LIMIT x,y`, backticks, `ON DUPLICATE KEY`) y sustituirlas
      por equivalentes portables o por ramas por plataforma.
      *Hecho: `src/` no usa ninguna; solo la demo (`Dashboard.php`, fase 3).*
- [x] 1.6 Tipos y booleanos: revisar comparaciones `campo = ''` en columnas
      numéricas/fecha (PostgreSQL no convierte implícitamente) y valores `0/1`
      frente a `boolean`.
      *Hecho: en PostgreSQL un campo vacío en columna no textual se guarda como NULL.
      Pendiente menor: el filtro booleano del reporte compara con 1/0, que falla si la
      columna es `boolean` nativo (con `SMALLINT` o `CHAR(1)` funciona).*
- [x] 1.7 Autoincrementos: confirmar que `insertID()` funciona con secuencias
      (`SERIAL`/`IDENTITY`) en altas desde formularios y API.
      *Hecho: altas sin `id = NULL`; `insertedId` (lo que devuelve la API) sale de la secuencia.*
- [x] 1.8 Pruebas: permitir elegir el motor de pruebas por variable de entorno
      (`RAGNOS_TEST_DB=postgre`, ver `tests/README.md`) y hacer que el esquema de prueba
      (`tests/_support/`) se cree en los tres motores.
- [x] 1.9 Agregar pruebas de regresión específicas: tabla y columnas camelCase,
      búsqueda, filtros, reporte agrupado, alta con autoincremento.
      *Hecho: `CamelCaseIdentifiersTest`, `CamelCaseSearchFieldTest`, `ReportPortabilityTest`, `PortableTypesTest`.*
- [x] 1.10 CI: nuevo job en `.github/workflows/tests.yml` con
      `services: postgres` (imagen oficial, versión soportada actual) y
      extensión `pgsql`, corriendo la suite completa.
- [x] 1.11 Nota mínima en README y en `documentacion/` (ES y EN, según
      `AGENTS.md`): "PostgreSQL: soporte experimental", requisitos y la regla de
      nombres camelCase.

Criterios de terminado:

- La suite completa pasa en SQLite **y** en PostgreSQL en GitHub Actions.
- Cero regresiones en MySQL/MariaDB (prueba manual de la demo actual).
- Ninguna expresión `tabla.campo` del núcleo sin comillas del driver.
- El README y la documentación ES/EN marcan PostgreSQL como experimental.

```
 Flujo de CI esperado al terminar la fase 1

 push/PR ──► job phpunit (SQLite)   PHP 8.3, 8.4 ──┐
         └─► job phpunit-postgres   PHP 8.3       ──┼──► verde = se integra
                 └─ service: postgres               │
         └─► phpstan                               ──┘
```

---

### Fase 2: Instalador, migraciones y base inicial (opcional)

**Meta:** crear una app nueva de Ragnos sobre PostgreSQL sin pasos manuales raros.

- [x] 2.1 Migración `WidenPasswordColumn`: rama por plataforma o SQL portable
      (`ALTER COLUMN ... TYPE`).
      *Hecho: sin la clave `'name'` en `modifyColumn` (en PostgreSQL hacía un RENAME a sí misma). Probada en PostgreSQL y MariaDB.*
- [x] 2.2 Esquema base (`gen_usuarios`, grupos, auditoría, etc.) como migraciones
      de CI4 o un `ragnos_base.pgsql.sql` equivalente a `ragnos_base.sql`.
      *Hecho: `sampledatabase/postgresql/ragnos_base.sql` (y la demo, tarea 3.1).*
- [x] 2.3 Instalador/comandos `spark` de Ragnos: aceptar `Postgre` como driver.
      *Hecho: `ragnos:make` detecta la PK en PostgreSQL; `ragnos:make` y `ragnos:make:query` traducen los tipos de PostgreSQL.*
- [x] 2.4 `.env.example` con el bloque de PostgreSQL comentado.

Criterios de terminado: en una base PostgreSQL vacía, `migrate` (o el script
base) + `spark serve` permiten iniciar sesión como admin y usar el panel de
administración.

---

### Fase 3: Demo classicmodels (opcional)

**Meta:** la demo completa corre en PostgreSQL.

- [x] 3.1 Convertir `demo_classicmodels.sql` a PostgreSQL (decidir: nombres en
      minúsculas o conservar camelCase con comillas).
      *Hecho: `sampledatabase/postgresql/demo_classicmodels.sql`, conserva el camelCase entre comillas.*
- [x] 3.2 `app/Models/Dashboard.php`: sustituir `MONTHNAME/YEAR/MONTH/CONCAT`
      por expresiones portables o ramas por plataforma (`EXTRACT`, `TO_CHAR`).
      *Hecho: funciones de fecha por motor (`anio()`, `mes()`, `nombreMes()`, `mesesAntes()`); `TRIM(country)` para que "Norway" y "Norway  " agrupen igual en ambos motores.*
- [x] 3.3 Revisar el SQL a mano de los controladores de la demo (`'query'`,
      `_filters()`, consultas de `RQueryController`).
      *Hecho: identificadores camelCase entre acentos graves (ver D5); `Oficinas` usaba `addressline1`/`postalcode` (MySQL ignora mayúsculas, PostgreSQL no).*
- [x] 3.4 Recorrido end-to-end con Playwright (mismo guion que en MariaDB).
      *Hecho: dashboard, 9 catálogos con búsqueda, 7 reportes, maestro-detalle, alta/edición/borrado
      con auditoría. Los 7 reportes dan exactamente lo mismo en MariaDB y PostgreSQL.*

Criterios de terminado: todas las pantallas de la demo y el dashboard funcionan
en PostgreSQL sin errores en el log.

---

### Fase 4: Documentación y libro (opcional, después de F1-F3)

- [x] 4.1 Guía "Usar Ragnos con PostgreSQL" en `documentacion/` ES y EN.
      *Hecho: `avanzado/postgresql.md` (ES/EN, en el menú), `portableSql()` en Helpers, nota de instalación actualizada.*
- [x] 4.2 Sección en el libro (`libroragnos`) ES y EN: configuración, regla de
      nombres, diferencias de SQL.
      *Hecho: cap2 «¿Y si prefieres PostgreSQL?» y cap9 `portableSql()`, ES y EN (libro ff33ed4).*
- [x] 4.3 Quitar la etiqueta "experimental" cuando F1-F3 lleven un tiempo
      estables (al hacerlo, quitar `continue-on-error` del job `phpunit-postgres`, decisión D3).
      *Hecho por pedido de Carlos (2026-12-04): sin "experimental" en README, docs ES/EN, libro ES/EN,
      `.env.example`, scripts y CI. El job `phpunit-postgres` ya falla el run si falla.*

Criterios de terminado: documentación y libro coherentes en ambos idiomas.

---

### Fase 5: Cierre de huecos (después de quitar "experimental")

Aprobada por Carlos el 2026-12-04 ("haz el 1 y el 2"). El anuncio (release) queda para después.

- [x] 5.1 Campo `switch` sobre columna `boolean` nativa.
      *Hecho: PostgreSQL entrega `t`/`f`; `RSwitchField::normalizeValue()` los traduce a `onValue`/`offValue`
      al leer (`find()`, formulario, grilla), y el filtro sí/no del reporte compara como texto (`'1'`), que
      PostgreSQL acepta en `boolean`. Antes: switch siempre apagado, grilla con ❌, cada guardado contaba como
      cambio, y el filtro fallaba si `onValue` era entero. `NativeBooleanSwitchTest`.*
- [x] 5.2 Prueba de la demo en el navegador sobre PostgreSQL en CI.
      *Hecho: `tests/e2e/demo-smoke.cjs` (Playwright: login, tablero, 9 catálogos con grilla, búsqueda y
      formulario, 8 reportes; falla con HTTP 5xx, error JS o error PHP/SQL en pantalla) y job `demo-postgres`
      en `tests.yml` (postgres:18). En su primera corrida encontró un error real: buscar en la grilla de
      Empleados daba 500 porque el dropdown "Reporta a" tiene la opción vacía "Nadie" y PostgreSQL rechaza
      `''` en una columna entera. Corregido en `SearchFilterTrait::buildDropdownCondition` (la opción vacía
      busca `IS NULL`; las claves se escapan con el driver). `DropdownSearchPortabilityTest`.*

- [x] 5.3 Guía de PostgreSQL más explícita (pedido de Carlos) y PyroStudio 2.0.
      *Hecho: `avanzado/postgresql.md` ES/EN reescrita (versiones, instalación por sistema, usuario y base,
      `.env` clave por clave, scripts, regla de nombres con antes/después, diferencias con MySQL, funciones,
      índices `pg_trgm`, herramientas, pgloader, tabla de errores, límites). Libro: nuevo Anexo B ES/EN.
      PyroStudio 2.0 (PostgreSQL + túnel `pyro_tunnel_pgsql.php`, que usa la extensión `pgsql`; corregido el 2026-12-05, antes decía `pdo_pgsql`) en instalación,
      despliegue, guía, README y libro. Texto de la release standalone menciona `sampledatabase/postgresql/`
      (el ZIP ya lo incluía).*

### Fase 6: Afinado antes de la v1.2.0 (pedido de Carlos, 2026-12-05)

Pasada profunda sobre PostgreSQL y SQLite, comparando lado a lado con MariaDB (la misma demo en los tres
motores a la vez y la suite de PHPUnit en los tres). La release v1.2.0 espera a que termine. El registro
de SQLite está en `docs/plans/sqlite.md` (fase 7).

- [x] 6.1 Transacciones: una consulta que falla dentro de un guardado o borrado.
      *Hecho: dentro de una transacción CodeIgniter no lanza excepción, devuelve false. En PostgreSQL la
      transacción queda abortada y el COMMIT se vuelve ROLLBACK sin error: si fallaba la auditoría o una
      consulta de un hook, el usuario veía "registro creado" y no se guardaba nada. En MySQL y SQLite se
      guardaba a medias. Ahora: se confirma solo si ninguna consulta falló (si no, se deshace todo y se
      informa), y la auditoría va en un SAVEPOINT, así que si falla no impide el guardado (como antes en
      MySQL). `TransactionIntegrityTest`.*
- [x] 6.2 Mensajes de error de la base para el usuario.
      *Hecho: antes, todo fallo de la base decía "No se pudo insertar/eliminar el registro." Nueva
      `Ragnos\Database\DbErrorMessage`: llave foránea al borrar ("hay otros registros que dependen de
      este"), valor relacionado inexistente, duplicado, dato obligatorio, valor largo, número fuera de rango,
      formato, CHECK. Mismo texto en los tres motores; en PostgreSQL se lee el SQLSTATE (no depende del
      idioma del servidor). El texto del motor queda en el log. `DbErrorMessageTest`.*
- [x] 6.3 Fechas y montos.
      *Hecho: un campo `date`/`datetime` lleva la regla `valid_date_Ragnos` (fecha real AAAA-MM-DD, hora
      opcional) y uno `money`, `numeric`, salvo que ya traigan su regla. Antes "2024-02-30" o "12abc" daban
      error de base en PostgreSQL, en MySQL se guardaban como 0000-00-00 o 12 y en SQLite tal cual. Las
      fechas se guardan en ISO ("2024-1-5" → "2024-01-05"; datetime con segundos). Mensaje en
      `src/Language/{es,en}/Validation.php`.*
- [x] 6.4 Suite de PHPUnit también sobre MariaDB.
      *Hecho: `RAGNOS_TEST_DB=mysql` (variables `RAGNOS_MYSQL_*`) y job `phpunit-mariadb` en CI. Encontró que
      en MySQL un campo numérico o de fecha vacío se guardaba como 0 o 0000-00-00 (la grilla mostraba
      30/11/-0001): ahora va NULL si la columna lo admite, como en PostgreSQL y SQLite.*
- [x] 6.5 Orden, búsqueda y valores en las grillas y la API.
      *Hecho, comparando 297 consultas de grilla (9 catálogos × columnas × dirección × búsqueda) y 13 de la API
      en los tres motores a la vez; quedan 2 distintas (ver límites):*
      - *NULL al principio en orden ascendente y al final en descendente, como MySQL (`NULLS FIRST/LAST`).*
      - *Desempate por la clave primaria: con valores repetidos, cada motor y cada página de LIMIT/OFFSET
        podía devolver otro orden (al paginar, una fila salía dos veces y otra ninguna).*
      - *Texto sin distinguir mayúsculas al ordenar: `LOWER()` en columnas de texto conocidas (PostgreSQL),
        `COLLATE NOCASE` en SQLite.*
      - *Búsqueda sin distinguir mayúsculas ni acentos, como las collations `_ci` de MySQL ("queretaro"
        encuentra "Querétaro"): `lower()` + `translate()` en PostgreSQL (sin extensiones) y la función
        `RAGNOS_FOLD` en SQLite (`PortableSql::fold()`). También en las opciones de un dropdown.*
      - *Relación vacía: con un campo calculado como `CONCAT(apellido, ', ', nombre)`, la grilla mostraba
        ", " en PostgreSQL y SQLite (su `CONCAT` ignora NULL); ahora queda vacía en los tres.*
      - *Datos de la demo: 21 textos con doble codificación ("QuÃ©bec") corregidos en los tres scripts.*
      - *`GridParityTest`.*
- [x] 6.6 Generadores (`ragnos:make`, `ragnos:make:query`) con tipos y casos borde. Clave compuesta: se usa
      una columna con índice UNIQUE si existe; si no, la primera columna de la clave, con aviso. Autoincremento
      detectado en los tres motores (`setAutoIncrement(false)` cuando la clave se escribe a mano, y entonces el
      campo aparece en el formulario). Tipos de MySQL (`long`, `newdecimal`, `var_string`...) y de SQLite
      (fecha/número deducidos de una fila de ejemplo). `make:query` traduce acentos graves en PostgreSQL y, sin
      columna `id`, usa la primera como clave con aviso.
- [x] 6.7 Hooks, API y reportes con agrupaciones. Hooks y API cubiertos por 6.1-6.5. Reportes: filas en el
      orden del dataset más la clave dentro de cada grupo (PostgreSQL y SQLite devolvían otro orden), filtro
      "contiene" sin mayúsculas ni acentos, números como texto (`portableRow()`); `sFilter` con `like` también
      sin mayúsculas ni acentos.
- [x] 6.8 Regresión completa en MariaDB: suite y `demo-full`. 428/428 en MariaDB, PostgreSQL y SQLite;
      `demo-smoke` y `demo-full` verdes en los tres. Guías PostgreSQL y SQLite ES/EN: sección "Lo que Ragnos
      iguala en los tres motores", cambios visibles en MySQL e intercalación recomendada.

---

## 4. Decisiones abiertas

| # | Pregunta | Propuesta | Decisión |
|---|---|---|---|
| D1 | ¿Versión mínima de PostgreSQL? | La más antigua con soporte oficial vigente | **PostgreSQL 15** (Carlos, 2026-12-04; primero 14, subido a 15 porque 14 perdió soporte oficial en nov. 2026). CI prueba 15 y 18 |
| D2 | ¿Exigir minúsculas o soportar camelCase con comillas en el SQL propio? | Documentar ambas; recomendar minúsculas | **Soportar camelCase**: el núcleo cita sus nombres; en SQL propio, comillas dobles (`"customerName"`) o minúsculas (Carlos, 2026-12-04) |
| D3 | ¿El job de PostgreSQL bloquea el merge desde el inicio? | No bloquear hasta terminar F1 | **No bloquea mientras sea experimental**; pasa a bloquear al quitar la etiqueta (tarea 4.3) (Carlos, 2026-12-04). **Aplicado** el 2026-12-04: sin `continue-on-error` |
| D5 | ¿Cómo escribir SQL propio que corra en ambos motores? | — | **Acentos graves** (`` `customerName` ``): Ragnos los cambia por comillas dobles en PostgreSQL (`PortableSql`, `portableSql()`); se aplica solo a la opción `'query'`, `setQuery()` y los helpers `executeQuery`/`queryToAssocArray`/`getCachedData`. En MySQL no cambia nada. Complementa D2. **Aprobada por Carlos (2026-12-04)**; para proyectos nuevos se recomienda snake_case en minúsculas |
| D6 | ¿La demo de PostgreSQL usa nombres en minúsculas? | Dejar camelCase entre comillas | **Se queda en camelCase** (Carlos, 2026-12-04): Classicmodels es un esquema camelCase existente, muestra la vía de acentos graves (D5) y mantiene demo, libro y docs alineados. Minúsculas/snake_case es la recomendación para proyectos nuevos |
| D4 | El filtro "contiene" del reporte ahora trata `%` y `_` como texto también en MySQL | — | **Se mantiene** en todos los motores (Carlos, 2026-12-04) |

## Inventario del SQL armado a mano (tarea 1.2)

Resultado de revisar `src/` y de correr la suite en PostgreSQL 16 el 2026-12-04.
Primera corrida: 346 pruebas, 23 fallaban; todas se debían a las tres primeras filas.

| Lugar | Qué armaba a mano | Problema en PostgreSQL | Estado |
|---|---|---|---|
| `SearchFilterTrait::buildTextCondition` | `LOWER('%x%' ESCAPE '!')` | Sintaxis inválida: `ESCAPE` quedaba dentro de `LOWER()`; **toda búsqueda de texto fallaba en PostgreSQL** | Corregido |
| `CrudOperationsTrait::performInsert` | `INSERT ... (id) VALUES (NULL)` | PostgreSQL rechaza `NULL` explícito en `SERIAL` (SQLite y MySQL lo toleran) | Corregido |
| `SearchFilterTrait` (búsqueda de texto y `IN` de dropdowns) | `tabla.campo` sin comillas | camelCase pasa a minúsculas: "missing FROM-clause entry" | Corregido |
| `SearchFilterTrait::checkRelations`, `RDatasetReportGenerator` | alias `( query ) as campo` sin comillas | Las claves del resultado llegan en minúsculas | Corregido |
| `RSearchField::checkRelation` | `tabla.campo as alias` y SQL de búsqueda sin comillas | Igual que arriba | Corregido |
| `WITH tabla AS (...)` en `JsonResultTrait`, `SearchFilterTrait`, `CrudOperationsTrait`, `RDatasetModel`, `RDataset` | Nombre de la CTE sin comillas | No coincide con el `FROM "tabla"` del Query Builder si la tabla es camelCase | Corregido (`cteName()`) |
| `RDatasetReportGenerator` (agrupaciones) | Agrupa en PHP, sin GROUP BY | Sin problema | OK |
| `RDatasetReportGenerator` (filtro "contiene") | `like()` del builder / LIKE manual | Distinguía mayúsculas en PostgreSQL; `%` y `_` actuaban como comodines en todos los motores | Corregido |
| `CrudOperationsTrait::createInputDataArray` | `''` en columnas numéricas/fecha | PostgreSQL rechaza `''` en esas columnas | Corregido (NULL, solo PostgreSQL) |
| `RTableModel`, `JsonResultTrait` (`orderBy`, `where`) | Pasan por el Query Builder | Sin problema: el builder pone comillas | OK |
| Opción `'query'`, `_filters()`, `baseQuerySQL` de `RQueryController` | SQL del desarrollador | El núcleo no lo reescribe; regla de nombres (D2) | Documentar |
| `SearchFilterTrait::buildDropdownCondition` | `campo IN ('', ...)` con la opción vacía | PostgreSQL rechaza `''` en columnas numéricas (500 al buscar en Empleados) | Corregido (5.2) |
| `RSwitchField` / filtro sí/no | Compara con `1`/`0` y lee `t`/`f` | `boolean = 1` no existe en PostgreSQL; `t` ≠ `1` en PHP | Corregido (5.1) |

Ayudas nuevas en el modelo: `qi()` cita un identificador con el carácter del
driver y `cteName()` da el nombre de la CTE igual que el `FROM` del builder.

---

## 5. Fuera de alcance

- SQL Server, Oracle y otros motores.
- Migrar automáticamente datos de MySQL a PostgreSQL.
- Reescribir el SQL de aplicaciones de terceros hecho a mano.

---

## Bitácora de avances

Formato: `AAAA-MM-DD · fase/tarea · qué se hizo · commit`

| Fecha | Tarea | Avance | Commit |
|---|---|---|---|
| 2026-12-04 | — | Plan creado y aprobado el alcance de la fase 1 | a65b0ae |
| 2026-12-04 | 1.8 | `RagnosTestCase` elige motor con `RAGNOS_TEST_DB=postgre`; esquema limpio por prueba; tipos SQLite traducidos | e64e125 |
| 2026-12-04 | 1.2 | Inventario hecho (ver sección). Primera corrida en PostgreSQL 16: 23 de 346 pruebas fallaban | e64e125 |
| 2026-12-04 | 1.3, 1.7 | Corregidos `ESCAPE` del LIKE, `id = NULL` en altas, comillas en `tabla.campo`, alias y CTE. Nueva `CamelCaseIdentifiersTest` | e64e125 |
| 2026-12-04 | 1.10 | Job `phpunit-postgres` (postgres:16, no bloqueante) en `tests.yml` | e64e125 |
| 2026-12-04 | Verificación | 351/351 en SQLite y 351/351 en PostgreSQL 16 local. Demo en MariaDB: listados y búsquedas (incluidas las de campos relacionados) sin errores | e64e125 |
| 2026-12-04 | 1.4, 1.9 | Filtro "contiene" del reporte: escapa `%`/`_` (todos los motores) y no distingue mayúsculas en PostgreSQL. `ReportPortabilityTest`, `CamelCaseSearchFieldTest` | 6dadcc2 |
| 2026-12-04 | 1.5, 1.6, 1.7 | `src/` sin funciones de MySQL. `''` → NULL en columnas no textuales (solo PostgreSQL). `insertedId` verificado. `PortableTypesTest` | 6dadcc2 |
| 2026-12-04 | 1.1, 1.11 | Detección única vía `isPostgres()`. Nota "experimental" en README e instalación ES/EN | 6dadcc2 |
| 2026-12-04 | Verificación | 360/360 en SQLite y en PostgreSQL 16. Demo en MariaDB: listados, búsquedas y reporte avanzado sin errores | 6dadcc2 |
| 2026-12-04 | Decisiones | D1 = PostgreSQL 14 (CI prueba 14 y 16), D2 = camelCase con comillas, D3 = bloquea al salir de experimental, D4 = `%`/`_` literales en todos los motores. Docs ES/EN actualizadas | ceba7d2 |
| 2026-12-04 | D1 | Mínimo subido a PostgreSQL 15; CI prueba 15 y 18; docs ES/EN actualizadas | 78245e6 |
| 2026-12-04 | 2.1-2.4 | Fase 2 terminada: scripts `sampledatabase/postgresql/`, migración portable, `ragnos:make`/`ragnos:make:query` con PostgreSQL, bloque en `.env.example`. Verificado: base nueva + `spark serve`, login admin y panel de usuarios en PostgreSQL | b4265ed |
| 2026-12-04 | 3.1-3.4 | Fase 3 terminada: demo completa en PostgreSQL; `PortableSql` (acentos graves → comillas dobles en PostgreSQL); `Dashboard.php` portable; reportes idénticos en MariaDB y PostgreSQL; demo en MariaDB sin regresiones | f3f3a94 |
| 2026-12-04 | 4.1 | Guía "Ragnos con PostgreSQL" ES/EN, `portableSql()` en Helpers, instalación actualizada; `mkdocs build` sin avisos | 0bb4eef |
| 2026-12-04 | 4.2 | Libro ES/EN: cap2 sección PostgreSQL, cap9 `portableSql()` | libro ff33ed4 |
| 2026-12-04 | D5 | D5 aprobada. Guía ES/EN y libro: snake_case para proyectos nuevos; acentos graves para esquemas camelCase existentes | 387d569, libro 343408f |
| 2026-12-04 | D6 | Demo de PostgreSQL se queda en camelCase entre comillas; sin cambios de código | 0e5fdb0 |
| 2026-12-04 | 4.3 | Etiqueta "experimental" retirada (README, docs ES/EN, libro ES/EN libro 76d09fb, `.env.example`, scripts); `phpunit-postgres` sin `continue-on-error` | 745efe7 |
| 2026-12-04 | 5.1, 5.2 | Switch con `boolean` nativo; prueba de la demo en navegador en CI (job `demo-postgres`); corregida la búsqueda en dropdowns con opción vacía (500 en Empleados). 374/374 en SQLite y PostgreSQL | 23fa656 |
| 2026-12-04 | 5.3 | Guía PostgreSQL ES/EN reescrita a detalle; libro Anexo B ES/EN (libro 3348bdd); PyroStudio 2.0 con PostgreSQL y túnel `pyro_tunnel_pgsql.php`; release standalone menciona los scripts de PostgreSQL | b4f550f |
| 2026-12-04 | Revisión | Recorrido completo de la demo en navegador (`tests/e2e/demo-full.cjs`, 57 comprobaciones) en MariaDB y PostgreSQL, ahora también en CI (jobs `demo-postgres` y `demo-mariadb`). Corregidos: alta de cliente (500 y número), oficinas sin código, órdenes sin fecha requerida, renglón sin número, detalle cargado con maestro 'new', precio sugerido y total en `custom.js`, API de borrado bloqueado (500 → 400). Libro af43356 | 8e6045f |
| 2026-12-05 | 6.1-6.4 | Afinado: transacciones que perdían el registro en PostgreSQL, mensajes de error claros e iguales en los tres motores, fechas y montos validados, suite en MariaDB (job `phpunit-mariadb`). 416/416 en SQLite, PostgreSQL y MariaDB; `demo-full` verde en los tres | a0cdb7f |
| 2026-12-05 | 6.5 | Grillas y API iguales en los tres motores: NULL como MySQL, desempate por clave, orden y búsqueda sin mayúsculas ni acentos, relación vacía sin ", ", textos de la demo sin doble codificación | d2f726f |
| 2026-12-05 | 6.6, 6.7 | Generadores: clave compuesta, autoincremento, tipos de MySQL/SQLite, `make:query` en PostgreSQL. Reportes en el orden del dataset + clave, filtro parcial y `sFilter` like sin acentos. 428/428 en los tres motores | 9e4e37a |
| 2026-12-05 | 6.8 | Regresión final: 428/428 en MariaDB, PostgreSQL y SQLite; `demo-smoke` y `demo-full` verdes en los tres. Guías ES/EN actualizadas (búsqueda sin acentos, orden, errores, cambios en MySQL) | 067c7f8 |
| 2026-12-22 | — | `ragnos:make` y MCP con `esquema.tabla` (`ventas.facturas`): existencia, IDENTITY, columna única y llaves foráneas se leen de `pg_catalog`, porque el driver de CodeIgniter solo mira `public` o ignora el esquema. Sin esquema, ya no se mezclan las columnas de dos tablas con el mismo nombre. Prueba `SchemaMakeDatasetTest` (PostgreSQL y SQL Server) | 5c467d5 |
| 2026-12-22 | — | `database.default.schema` del `.env` se ignoraba (CodeIgniter solo lee las claves declaradas en `$default`): `Config\Database` lo aplica ahora en PostgreSQL. Prueba `DatabaseSchemaEnvTest`. En SQL Server se sigue ignorando: aplicarlo mandaría también las tablas `gen_*` a ese esquema, así que se quitó de la documentación | este commit |
