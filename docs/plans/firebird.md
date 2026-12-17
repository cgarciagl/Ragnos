# Plan: soporte para Firebird en Ragnos

| | |
|---|---|
| **Estado** | Fases 1 a 5 completadas (pendiente de revisión de Carlos; Fase 6 libro después de la revisión) |
| **Alcance** | Completo (fases 1 a 6), aprobado por Carlos el 2026-12-11 |
| **Esfuerzo total estimado** | 6 a 9 días |
| **Creado** | 2026-12-11 |
| **Responsable** | Carlos García |
| **Modelos** | [Plan de Oracle](oracle.md), [Plan de PostgreSQL](postgresql.md), [Plan de SQLite](sqlite.md) |

Este documento es la base del trabajo y el lugar donde se registran los avances
(ver [Bitácora](#bitácora-de-avances) al final). Cada vez que se termine una tarea,
se marca con `[x]` y se agrega una entrada a la bitácora con fecha y commit.

---

## 1. Objetivo

Que una aplicación Ragnos pueda usar Firebird como quinto motor, junto a
MySQL/MariaDB, PostgreSQL, SQLite y Oracle, con **todas** las funciones de
Ragnos 2.0: CRUD, maestro-detalle, búsqueda, filtros, reportes, importación,
acciones masivas, permisos, 2FA, tableros, auditoría y explorador, servidor MCP,
API y generadores.

Firebird es muy común en sistemas heredados (aplicaciones de escritorio en Delphi,
sistemas administrativos y contables). Ragnos debe poder:

1. **Crear aplicaciones nuevas** sobre Firebird (base de Ragnos + demo).
2. **Trabajar sobre bases existentes** de Firebird, con tablas y columnas en
   MAYÚSCULAS y autonuméricos con generador + trigger, que es lo habitual.

PyroStudio tendrá túnel para Firebird (confirmado por Carlos el 2026-12-11).

## 2. Punto de partida (evaluación 2026-12-11)

CodeIgniter 4 **no trae driver para Firebird** (con Oracle partimos del OCI8 de
CI4). Hay un paquete comunitario (`dgvirtual/codeigniter4-firebird`, MIT), pero
le faltan piezas que Ragnos necesita (metadatos con la forma de CI4, transacciones,
regla de nombres) y agregaría una dependencia de un tercero. Se escribe un driver
propio sobre `pdo_firebird`, que viene con PHP.

Probado contra Firebird 5.0.4 (Docker `firebirdsql/firebird:5`) con
`pdo_firebird` de PHP 8.3:

| Tema | Firebird | Qué hace Ragnos | Fase |
|---|---|---|---|
| Driver | No existe en CI4 | Driver propio `Ragnos\Database\Firebird` (PDO) | 1 |
| Mayúsculas | Igual que Oracle: sin comillas = MAYÚSCULAS | Misma regla de nombres que Oracle (`OracleNames`) | 1 |
| Claves de las filas | `COUNT(*) AS total` llega como `TOTAL` | Igual que Oracle: todo MAYÚSCULAS → minúsculas | 1 |
| `BOOLEAN` | Existe (3.0+) | Columna nativa, `true`/`false` | 1 |
| Autonumérico | `IDENTITY` (3.0+) o generador + trigger | `INSERT … RETURNING` de la clave: sirve para los dos | 1 |
| `LIMIT` | No existe; `OFFSET … FETCH` (3.0+) | Builder y `portableSql()` | 1 |
| `CONCAT` | No existe; `\|\|` da NULL si una parte es NULL | `CONCAT(a,b,…)` → `COALESCE` + `\|\|` | 1 |
| `''` | No es NULL (a diferencia de Oracle) | Como PostgreSQL | 1 |
| `SELECT` sin `FROM` | No existe | `FROM RDB$DATABASE` (como `DUAL`) | 1 |
| Búsqueda | `LIKE` distingue mayúsculas y acentos; no hay `TRANSLATE` | Collation `UNICODE_CI_AI` | 1 |
| Metadatos | No hay `information_schema`; tablas `RDB$` | Consultas propias en el driver | 1 |
| Base inicial, demo, tablero | Solo scripts para los otros motores | `sampledatabase/firebird/` + `ragnos:firebird` | 2, 3 |
| CI | Sin job de Firebird | Servicio Docker + `pdo_firebird` | 4 |
| Windows | `pdo_firebird` necesita `fbclient.dll` | Doctor y guía lo explican | 2, 5 |

## 3. Fases

```
 Fase 1: Núcleo (driver + portabilidad)   ████████████  ~2-3 días
 Fase 2: Base inicial, instalador, doctor ████          ~1 día
 Fase 3: Demo classicmodels y tablero     ████          ~0.5-1 día
 Fase 4: CI con Firebird en Docker        ██            ~0.5 día
 Fase 5: Documentación ES/EN              ████          ~1 día
 Fase 6: Libro ES/EN                      █████         ~1-1.5 días
```

### Fase 1: Núcleo

**Meta:** la suite de pruebas pasa contra Firebird, sin cambios en los otros motores.

- [x] 1.1 Driver `Ragnos\Database\Firebird` (Connection, Builder, Result, Forge,
      Utils, PreparedQuery) sobre `pdo_firebird`: conexión, transacciones y
      savepoints, regla de nombres (D2), `LIMIT` → `OFFSET/FETCH`, `insertID()`
      con `RETURNING`, `isWriteType()`, `insertBatch()` con `EXECUTE BLOCK`,
      `SET BIND` a `LEGACY`, metadatos (`RDB$`), `getPlatform() = 'Firebird'`.
- [x] 1.2 `PortableSql` para Firebird (`FirebirdSql`): acentos graves con la regla
      D2, `LIMIT`, `CONCAT`/`CONCAT_WS`, `FROM RDB$DATABASE`, `year()`, `month()`,
      `yearMonth()`, búsqueda sin mayúsculas ni acentos (`UNICODE_CI_AI`).
- [x] 1.3 Ramas del núcleo: búsqueda, orden, filtros, auditoría, importación,
      reportes, generadores (tipos de Firebird, `BOOLEAN` y `SMALLINT` con CHECK
      como interruptor), mensajes de error.
- [x] 1.4 Pruebas: `RAGNOS_TEST_DB=firebird` + `RAGNOS_FIREBIRD_*`; la suite
      completa contra Firebird, más pruebas propias (nombres, generador + trigger,
      BLOB de texto, mayúsculas).
      *Hecho: 605 pruebas en verde en Firebird 5 y SQLite, PHPStan sin errores.
      `FirebirdSqlTest` (sin servidor) y `FirebirdSchemaTest` (generador + trigger,
      BLOB > 32 KB, BOOLEAN nativo, SMALLINT con CHECK, camelCase, savepoints).*

### Fase 2: Base inicial, instalador y doctor

- [x] 2.1 `sampledatabase/firebird/ragnos_base.sql`.
- [x] 2.2 `php spark ragnos:firebird [--demo] [--force]` con la conexión del `.env`
      (sin `isql`), como `ragnos:oracle`.
- [x] 2.3 Bloque de Firebird en `.env.example` y claves en `Config\Database`.
- [x] 2.4 `ragnos:doctor`: extensión `pdo_firebird`, driver, versión mínima,
      ayuda de conexión.

### Fase 3: Demo classicmodels y tablero

- [x] 3.1 `sampledatabase/firebird/demo_classicmodels.sql` (camelCase con comillas,
      generada con `scripts/pg-demo-to-firebird.py`).
- [x] 3.2 `app/Models/Dashboard.php` con rama Firebird (`EXTRACT`, `CASE` de mes,
      `DATEADD`).
- [x] 3.3 Demo completa en el navegador: `demo-smoke.cjs` y `demo-full.cjs`.
      *Hecho: ambos recorridos en verde sobre Firebird 5.0.4 (`Demo OK` y
      `Demo completa OK`). Dos hallazgos: `singlePrimaryKey()` ahora respalda
      con `RDB$IDENTITY_TYPE` en tablas de PK compuesta (`payments.idPayment`,
      `orderdetails.idDetail`), y `FirebirdInstaller` agrupa INSERTs en una
      transacción (~7 s para toda la demo).*

### Fase 4: CI

- [x] 4.1 Job `phpunit-firebird` (Docker `firebirdsql/firebird:5`, base UTF8, `pdo_firebird`).
- [x] 4.2 Job `demo-firebird` (instalador `ragnos:firebird --demo` + `demo-smoke.cjs` y `demo-full.cjs`).

### Fase 5: Documentación ES/EN

- [x] 5.1 Guía `documentacion/*/avanzado/firebird.md`: instalación de
      `pdo_firebird` (Windows, Linux, Docker), `.env`, regla de nombres, tipos,
      generadores, bases existentes, límites honestos.
- [x] 5.2 Instalación, despliegue, túnel de PyroStudio (detalles marcados como
      pendientes), `portableSql()`, novedades, índice, `mkdocs.yml`, `README.md`,
      `ai/ragnos-guide.md`, `AGENTS.md`.

### Fase 6: Libro ES/EN

- [x] 6.1 Anexo «Ragnos con Firebird», más detallado que la guía, con figuras JPG.
- [x] 6.2 Secciones en cap2 (instalación), cap9 (`portableSql`) y cap19 (despliegue);
      menciones de los cinco motores. *Hecho: Anexo F (libroragnos edcd8d7, 729a388);
      cap19 «Producción en Firebird» agregado el 2026-12-17 (libroragnos fd8912e).*

## 4. Decisiones

Tomadas por Claude (solo afectan a Firebird):

- **D1 Versión mínima: Firebird 4.0** (compatible con `SET BIND` a `LEGACY`,
  `BOOLEAN`, `IDENTITY`, `OFFSET/FETCH` e identificadores de hasta 63 bytes).
  CI con Firebird 4.0 y 5.0. (Revisado por Claude el 2026-12-12: en Firebird 3.0 la
  suite pasa, pero la grilla de la demo falla porque Ragnos arma alias de más de
  31 bytes, como `nombreCompleto_salesRepEmployeeNumber`; el mínimo 4.0 se queda.)
- **D2 Nombres:** la regla de Oracle (ver [oracle.md](oracle.md), D2): un nombre
  en minúsculas en Ragnos es un nombre sin comillas, que Firebird guarda en
  MAYÚSCULAS; uno con mayúsculas y minúsculas mezcladas se cita tal cual.
- **D3 Driver propio por nombre de clase:** `database.default.DBDriver =
  Ragnos\Database\Firebird`. Sin dependencias nuevas de Composer.
- **D4 Conexión:** `hostname`, `port`, `database` (ruta del `.fdb` en el servidor
  o alias) o `DSN` de PDO; juego de caracteres `UTF8`, dialecto 3.

Abiertas (para Carlos):

- **A1 Firebird 2.5:** sin `BOOLEAN`, `IDENTITY` ni `OFFSET/FETCH`. Queda fuera
  salvo que Carlos lo necesite (por ejemplo, para un sistema heredado concreto).

## 5. Hallazgos verificados (2026-12-11, para quien implemente)

Probados con Firebird 3.0 y 5.0.4 en Docker y `pdo_firebird` de PHP 8.3.6:

- **pdo_firebird y transacciones (crítico).** En modo autocommit (el de PDO por
  omisión), después de cualquier sentencia `inTransaction()` queda en `true`,
  `beginTransaction()` falla con "There is already an active transaction", un
  `rollBack()` no deshace nada y los `SAVEPOINT` "no existen". Lo que sí funciona:
  conectar con `PDO::ATTR_AUTOCOMMIT => false` y abrir siempre la transacción a
  mano. El driver debe abrir una transacción corta para cada sentencia fuera de
  una transacción de CI4 (`beginTransaction` → ejecutar → leer filas →
  `commit`), y por eso leer el resultado completo antes de confirmar. Así
  funcionan rollback, savepoints y `RELEASE SAVEPOINT`.
- **`BOOLEAN` no acepta `'1'`/`'0'` ni `1`/`0`** (error -413 "conversion error
  from string"), ni al escribir ni al comparar (`b = '1'`). Solo `TRUE`/`FALSE`.
  Recomendación: la base y la demo usan `SMALLINT` para los interruptores (como
  `NUMBER(1)` en Oracle); para columnas `BOOLEAN` de bases existentes, el Builder
  convierte `'1'`/`'0'` en `TRUE`/`FALSE` (con los metadatos de la tabla).
- **`INSERT … RETURNING`**: `isWriteType()` de CI4 excluye las sentencias con
  `RETURNING`, así que `insert()` del Builder devolvería un Result en vez de
  `true`. Si el Builder agrega `RETURNING <clave>` para `insertID()`, hay que
  sobrescribir `isWriteType()` para esas sentencias.
- **`insertBatch`**: en CI4 4.7, `_insertBatch()` recibe `$values` como arreglo de
  arreglos (usar `formatValues()`); Firebird no acepta `VALUES (...), (...)`:
  `EXECUTE BLOCK` con un INSERT por fila.
- **Palabras reservadas** como alias en consultas a `RDB$`: `CHAR_LENGTH` falla.
- **Juego de caracteres:** la imagen Docker crea la base con `NONE` por omisión;
  `COLLATE UNICODE_CI_AI` falla en columnas `NONE`. Crear las bases con
  `DEFAULT CHARACTER SET UTF8`. La búsqueda sin acentos que funcionó:
  `CAST(expr AS VARCHAR(8191) CHARACTER SET UTF8) COLLATE UNICODE_CI_AI LIKE '%texto%'`
  (no hay `TRANSLATE`; `UPPER()` no iguala "José" con "jose").
- **Otros:** sin `CONCAT()`, `||` con un NULL da NULL (usar `COALESCE`); `''` no es
  NULL; NULL va primero en `ASC` (como MySQL); `SELECT` exige `FROM RDB$DATABASE`;
  `ORDER BY nombre COLLATE UNICODE_CI` también exige columna UTF8; los nombres de
  `RDB$` vienen rellenados con espacios (`TRIM`); el generador de una IDENTITY está
  en `RDB$RELATION_FIELDS.RDB$GENERATOR_NAME`; `pdo_firebird` no informa el tipo SQL
  de las columnas de un resultado (solo `pdo_type`, `len`, `precision`).
- **Entorno de pruebas en la nube:** `apt-get install php8.3-interbase` y
  `docker run -d -p 3050:3050 -e FIREBIRD_ROOT_PASSWORD=masterkey -e FIREBIRD_USER=ragnos
  -e FIREBIRD_PASSWORD=ragnos firebirdsql/firebird:5` (también `:3`). Crear la base con
  `isql` dentro del contenedor y `DEFAULT CHARACTER SET UTF8`.
- **Borrador de driver:** hay un primer borrador (driver PDO con transacciones
  cortas, metadatos `RDB$`, Builder con `RETURNING`, conexión de pruebas que traduce
  el DDL) ya está en `main`, a pedido de Carlos, para que Antigravity lo continúe:
  `src/Database/Firebird/` y `tests/Ragnos/Support/FirebirdTest/`, más la rama
  `RAGNOS_TEST_DB=firebird` en `tests/Ragnos/RagnosTestCase.php`. Nada lo carga si el
  `.env` no lo pide, así que los otros motores no cambian (suite SQLite verde).
  Con `RAGNOS_TEST_DB=firebird` daba 596 pruebas, 103 con fallas: unas 80 por los
  puntos de `RETURNING`/`isWriteType()` e `insertBatch` de arriba; el resto, ramas
  del núcleo que aún no conocen la plataforma `'Firebird'` (búsqueda, orden, filtros,
  reportes, tablero, generador). Base de pruebas: `/var/lib/firebird/data/ragnos_tests.fdb`
  (variables `RAGNOS_FIREBIRD_HOST/PORT/DATABASE/USER/PASSWORD`).

## 6. Fuera de alcance

- Migrar datos de otros motores a Firebird.
- Firebird 2.5 y anteriores (ver A1), Firebird embebido.
- Bases en dialecto 1.

---

## Bitácora de avances

| Fecha | Tarea | Avance | Commit |
|---|---|---|---|
| 2026-12-12 | Revisión | Revisión de Claude: suite 606/606 en Firebird 4 y 5, SQLite y CI completo en verde; demo-smoke y demo-full verdes en Firebird 5. Corregido: la búsqueda fallaba en toda la grilla si un texto pasaba de 8191 caracteres (`foldExpression` ahora usa `CAST(... AS BLOB SUB_TYPE TEXT ...)`; prueba en `FirebirdSchemaTest`); la prueba del generador ya no depende de la versión. Confirmado el mínimo 4.0 (en 3.0 fallan alias de más de 31 bytes); docs: CI con 4.0 y 5.0 | este commit |
| 2026-12-11 | 5.1, 5.2 | Guía `documentacion/{es,en}/avanzado/firebird.md`, navegación en `mkdocs.yml`, actualizaciones bilingües ES/EN en instalación, despliegue, `helpers.md` (`portableSql()`), `pyrostudio.md` (túnel Firebird marcado como pendiente), `novedades.md`, `index.md`, más `README.md`, `ai/ragnos-guide.md` y `AGENTS.md` | f4e664c |
| 2026-12-11 | 4.1, 4.2 | Jobs `phpunit-firebird` y `demo-firebird` agregados a `.github/workflows/tests.yml` (Docker `firebirdsql/firebird:5` con base UTF8 + `pdo_firebird`) | a9418e3 |
| 2026-12-11 | 3.1–3.3 | `scripts/pg-demo-to-firebird.py` y `sampledatabase/firebird/demo_classicmodels.sql`, rama Firebird en `app/Models/Dashboard.php`, respaldo `IDENTITY` en `singlePrimaryKey()` para PK compuesta (`payments`/`orderdetails`), agrupación de INSERTs en transacción en `FirebirdInstaller`, fix de carrera en `demo-full.cjs`. `demo-smoke.cjs` y `demo-full.cjs` 100% verdes en Firebird 5.0.4 | c6c9dbd |
| 2026-12-11 | 2.1–2.4 | `sampledatabase/firebird/ragnos_base.sql`, `FirebirdInstaller`, comando `php spark ragnos:firebird [--demo] [--force]`, bloque Firebird 4.0+ en `.env.example` y revisiones Firebird en `ragnos:doctor` (ES/EN). Probado en vivo contra Firebird 5.0.4 (10 bien, 0 errores) | 5b80a85 |
| 2026-12-11 | 1.3, 1.4 | Ramas Firebird en núcleo (`SearchFilterTrait`, `JsonResultTrait`, `CrudOperationsTrait`, `ControllerGenerator` con `SMALLINT CHECK (0,1)` y tipos Firebird, `DbErrorMessage`), fix de binds `BOOLEAN` en `Builder`; `FirebirdSqlTest` y `FirebirdSchemaTest`. Suite: 605/605 verde en Firebird 5 y SQLite, PHPStan 0 errores | 2fc9733 |
| 2026-12-11 | 1.1, 1.2 | Driver `Ragnos\Database\Firebird` completado (`isWriteType()` con `RETURNING`/`EXECUTE BLOCK`, `_insertBatch()`, `Forge`, `SET BIND TO LEGACY` para Firebird 4+, limpieza de caché DDL) y `FirebirdSql` + `PortableSql` (`year`, `month`, `yearMonth`, `foldExpression` con `UNICODE_CI_AI`) | 41c8bd1 |
| 2026-12-11 | 1.1 (borrador) | Borrador del driver y de la conexión de pruebas en `main`, a pedido de Carlos, para que Antigravity lo continúe. Suite SQLite verde; con Firebird, 103 de 596 con fallas | d95ea66 |
| 2026-12-11 | — | Carlos decide que otro agente (Antigravity) implemente y Claude revise. Hallazgos verificados en la sección 5 | c37a378 |
| 2026-12-11 | — | Plan creado. Entorno de pruebas: Firebird 3.0 y 5.0.4 en Docker, `pdo_firebird` de PHP 8.3 (`php8.3-interbase`) | 1d9a261 |
