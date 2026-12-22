# Plan: soporte para SQL Server en Ragnos

| | |
|---|---|
| **Estado** | Implementado completo (fases 1 a 6) |
| **Alcance** | Completo (fases 1 a 6) |
| **Esfuerzo total estimado** | 5 a 7 días |
| **Creado** | 2026-12-15 |
| **Responsable** | Carlos García |
| **Modelos** | [Plan de Firebird](firebird.md), [Plan de Oracle](oracle.md), [Plan de PostgreSQL](postgresql.md) |

Este documento es la base del trabajo y el lugar donde se registran los avances
(ver [Bitácora](#bitácora-de-avances) al final). Cada vez que se termine una tarea,
se marca con `[x]` y se agrega una entrada a la bitácora con fecha y commit.

---

## 1. Objetivo

Que una aplicación Ragnos pueda usar Microsoft SQL Server como sexto motor, junto a
MySQL/MariaDB, PostgreSQL, SQLite, Oracle y Firebird, con **todas** las funciones de
Ragnos 2.0: CRUD, maestro-detalle, búsqueda, filtros, reportes, importación,
acciones masivas, permisos, 2FA, tableros, auditoría y explorador, servidor MCP,
API y generadores.

SQL Server es el motor de muchos sistemas administrativos en empresas y gobierno
(ERP, nóminas, sistemas hechos en .NET). Ragnos debe poder:

1. **Crear aplicaciones nuevas** sobre SQL Server (base de Ragnos + demo).
2. **Trabajar sobre bases existentes**: esquemas distintos de `dbo`, columnas
   `IDENTITY`, `BIT`, `NVARCHAR`, `DATETIME2`, nombres en camelCase o PascalCase.

## 2. Punto de partida (evaluación 2026-12-15)

A diferencia de Firebird, **CodeIgniter 4 sí trae driver** (`SQLSRV`, sobre la
extensión `sqlsrv` de Microsoft). Con una conexión de pruebas que solo traduce el
DDL de las pruebas, la suite completa corrió sin tocar el núcleo:

**606 pruebas, 34 con fallas** (Firebird empezó con 103 de 596).

Probado contra SQL Server 2022 (16.0.4335, Docker `mcr.microsoft.com/mssql/server:2022-latest`)
con `sqlsrv` 5.13.3, ODBC Driver 18 y PHP 8.3.6:

| Tema | SQL Server | Qué hace Ragnos | Fase |
|---|---|---|---|
| Driver | `SQLSRV` de CI4 | Subclase propia `Ragnos\Database\SQLSRV` para lo que falta | 1 |
| Mayúsculas | La collation por omisión no distingue mayúsculas en nombres | camelCase funciona **sin comillas**; la demo queda igual que en MySQL | 1 |
| Acentos graves | No existen | `portableSql()`: `` `x` `` → `[x]` | 1 |
| Clave autonumérica | `IDENTITY`; no acepta valor explícito sin `IDENTITY_INSERT ON` | El Builder activa `IDENTITY_INSERT` solo si el INSERT trae la clave | 1 |
| Actualizar | No permite `SET id = …` en una columna `IDENTITY` | El Builder quita la clave `IDENTITY` del `SET` | 1 |
| Savepoints | `SAVE TRANSACTION x` / `ROLLBACK TRANSACTION x`; no hay `RELEASE` | Rama en la auditoría (`CrudOperationsTrait`) | 1 |
| Búsqueda | `LIKE` sigue la collation de la columna (puede distinguir acentos) | `COLLATE Latin1_General_CI_AI` en `foldExpression()` | 1 |
| `LIMIT` | No existe; `OFFSET … FETCH` (2012+) | CI4 lo hace en el Builder; `portableSql()` para SQL escrito a mano | 1 |
| Booleanos | `BIT` (acepta 1/0) | Interruptor en el generador | 1 |
| Errores | Únicos 2627/2601, llave foránea 547 | `DbErrorMessage` | 1 |
| Fechas del tablero | `YEAR()`, `MONTH()`, `DATEADD`, `FORMAT` | Rama `SQLSRV` en `Dashboard.php` | 3 |
| Base inicial, demo | Solo scripts para los otros motores | `sampledatabase/sqlserver/` + `ragnos:sqlserver` | 2, 3 |
| CI | Sin job de SQL Server | Servicio Docker + `sqlsrv` de PECL | 4 |
| Windows | DLL `php_sqlsrv` de Microsoft + ODBC Driver 17/18 | Doctor y guía lo explican | 2, 5 |

## 3. Fases

```
 Fase 1: Núcleo (driver + portabilidad)   ██████        ~1.5-2 días
 Fase 2: Base inicial, instalador, doctor ███           ~0.5-1 día
 Fase 3: Demo classicmodels y tablero     ███           ~0.5-1 día
 Fase 4: CI con SQL Server en Docker      ██            ~0.5 día
 Fase 5: Documentación ES/EN              ████          ~1 día
 Fase 6: Libro ES/EN                      █████         ~1-1.5 días
```

### Fase 1: Núcleo

**Meta:** la suite de pruebas pasa contra SQL Server, sin cambios en los otros motores.

- [x] 1.1 Driver `Ragnos\Database\SQLSRV` (subclase del de CI4, `getPlatform()` sigue
      siendo `'SQLSRV'`): `IDENTITY_INSERT` cuando el INSERT trae la clave, quitar la
      clave `IDENTITY` del `SET` de un UPDATE, `TrustServerCertificate` configurable
      (ODBC 18 cifra por omisión), esquema distinto de `dbo`, savepoints.
- [x] 1.2 `PortableSql` para SQL Server: acentos graves → `[x]`, `LIMIT` → `OFFSET/FETCH`,
      `year()`, `month()`, `yearMonth()`, búsqueda sin mayúsculas ni acentos.
- [x] 1.3 Ramas del núcleo: búsqueda, orden (NULL primero, como MySQL), filtros,
      auditoría, importación, reportes, generador (tipos de SQL Server, `BIT` como
      interruptor, `IDENTITY`), mensajes de error.
- [x] 1.4 Pruebas: `RAGNOS_TEST_DB=sqlsrv` + `RAGNOS_SQLSRV_*`; la suite completa
      contra SQL Server, más pruebas propias (esquema propio, `IDENTITY` explícito,
      `NVARCHAR(MAX)`, collation que distingue acentos).

### Fase 2: Base inicial, instalador y doctor

- [x] 2.1 `sampledatabase/sqlserver/ragnos_base.sql`.
- [x] 2.2 `php spark ragnos:sqlserver [--demo] [--force]` con la conexión del `.env`
      (sin `sqlcmd`), como `ragnos:oracle` y `ragnos:firebird`.
- [x] 2.3 Bloque de SQL Server en `.env.example` y claves en `Config\Database`.
- [x] 2.4 `ragnos:doctor`: extensión `sqlsrv`, driver ODBC, versión mínima, ayuda de
      conexión (certificado, autenticación de Windows).

### Fase 3: Demo classicmodels y tablero

- [x] 3.1 `sampledatabase/sqlserver/demo_classicmodels.sql` (camelCase sin comillas).
- [x] 3.2 `app/Models/Dashboard.php` con rama `SQLSRV`.
- [x] 3.3 Demo completa en el navegador: `demo-smoke.cjs` y `demo-full.cjs`.

### Fase 4: CI

- [x] 4.1 Job `phpunit-sqlserver` (Docker con SQL Server 2019 y 2022, `sqlsrv` de PECL).
- [x] 4.2 Job `demo-sqlserver` (instalador `ragnos:sqlserver --demo` + recorridos e2e).

### Fase 5: Documentación ES/EN

- [x] 5.1 Guía `documentacion/*/avanzado/sqlserver.md`: instalación de `sqlsrv`
      (Windows, Linux, Docker), `.env`, certificado, tipos, `IDENTITY`, esquemas,
      bases existentes, límites honestos.
- [x] 5.2 Instalación, despliegue, PyroStudio, `portableSql()`, novedades, índice,
      `mkdocs.yml`, `README.md`, `ai/ragnos-guide.md`, `AGENTS.md`, web.

### Fase 6: Libro ES/EN

- [x] 6.1 Anexo «Ragnos con SQL Server», más detallado que la guía, con figuras JPG.
- [x] 6.2 Secciones en cap2 (instalación), cap9 (`portableSql`) y cap19 (despliegue);
      menciones de los seis motores.

## 4. Decisiones

Propuestas por Claude (solo afectan a SQL Server):

- **D0 PyroStudio:** túnel HTTP para SQL Server en `tunnel/pyro_tunnel_mssql.php`
  (confirmado por Carlos el 2026-12-15). Documentado en `pyrostudio.md`,
  `despliegue.md` y el libro ES/EN.

- **D1 Versión mínima: SQL Server 2017** (`CONCAT_WS`, `TRANSLATE`, `STRING_AGG`,
  y corre en Linux/Docker). CI con 2019 y 2022. Azure SQL Database debería
  funcionar igual (mismo motor), sin prueba en CI.
- **D2 Driver:** `database.default.DBDriver = Ragnos\Database\SQLSRV` (subclase del
  de CI4, como `Ragnos\Database\OCI8`). Sin dependencias nuevas de Composer. Se
  cuida que cargar la clase sin la extensión `sqlsrv` no rompa los otros motores
  (lección de Oracle, commit 2143cfc).
- **D3 Nombres:** se escriben tal cual, sin regla especial (a diferencia de Oracle
  y Firebird). Funciona porque las collations habituales (`*_CI_*`) no distinguen
  mayúsculas en nombres. Con una base en collation `*_CS_*` los nombres deben
  coincidir exactamente; se documenta.
- **D4 Texto:** la base y la demo usan `NVARCHAR`/`NVARCHAR(MAX)` (Unicode en
  cualquier collation) y la conexión usa `CharacterSet UTF-8`.
- **D5 Búsqueda:** `COLLATE Latin1_General_CI_AI` sobre la expresión, para igualar
  «José» con «jose» aunque la columna use una collation que distinga acentos.

Abiertas (para Carlos):

- **A1 SQL Server 2016 o anterior:** quedan fuera salvo que Carlos lo necesite.

## 5. Hallazgos verificados (2026-12-15)

- **Fallas de la primera corrida (34 de 606), por causa (según el log):** clave
  explícita en un INSERT con `IDENTITY` (la causa más común: usuarios y grupos de
  prueba creados con su id); `UPDATE` que incluye la clave `IDENTITY` (las pruebas de
  actualización parcial); `SAVEPOINT` (auditoría, arrastra al explorador y al MCP);
  acentos graves en SQL escrito a mano; búsqueda que distingue acentos; generador
  (metadatos de `IDENTITY`); tablero; mensajes de error de duplicado y llave foránea.
- **Certificado:** ODBC Driver 18 cifra la conexión por omisión y rechaza
  certificados autofirmados. El driver de CI4 solo pasa `Encrypt` 0/1, sin
  `TrustServerCertificate`. Con `Encrypt = 0` conecta; para servidores con
  cifrado obligatorio hace falta la opción nueva (fase 1.1).
- **Fechas:** CI4 conecta con `ReturnDatesAsStrings`, así que las fechas llegan como
  texto, igual que en los otros motores.
- **Entorno de pruebas en la nube:** `docker run -d --name mssql -e ACCEPT_EULA=Y
  -e MSSQL_SA_PASSWORD='Ragnos#2026' -p 1433:1433 mcr.microsoft.com/mssql/server:2022-latest`;
  repositorio de Microsoft para Ubuntu 24.04 + `ACCEPT_EULA=Y apt-get install msodbcsql18
  mssql-tools18 unixodbc-dev php8.3-dev php-pear`; `pecl install` falla por el proxy
  (HTTP 426): bajar `https://pecl.php.net/get/sqlsrv-5.13.3.tgz` con curl y
  `pecl install --offline sqlsrv-5.13.3.tgz`, luego `extension=sqlsrv.so` + `phpenmod sqlsrv`.
  Base: `sqlcmd -S 127.0.0.1 -U sa -P … -C -Q "CREATE DATABASE ragnos_tests"`.
  Suite: `RAGNOS_TEST_DB=sqlsrv RAGNOS_SQLSRV_PASSWORD=… vendor/bin/phpunit`.

## 6. Fuera de alcance

- Migrar datos de otros motores a SQL Server.
- SQL Server 2016 y anteriores (ver A1).
- Conexión con PDO (`pdo_sqlsrv`): CI4 usa la extensión `sqlsrv`.

---

## Bitácora de avances

| Fecha | Tarea | Avance | Commit |
|---|---|---|---|
| 2026-12-22 | — | `ragnos:make` con tablas fuera del esquema de la conexión (`ventas.facturas`, y también `dbo.tabla`): `tableExists()` del driver consulta el catálogo cuando el nombre lleva esquema; las llaves foráneas conservan el esquema de la tabla referida (`ventas.clientes` ya no se confunde con `dbo.clientes`). Prueba `SchemaMakeDatasetTest`; suite completa verde en SQL Server 2022, PostgreSQL y SQLite | este commit |
| 2026-12-15 | 1.1–6.2 | Driver `Ragnos\Database\SQLSRV`, `SqlsrvSql`, núcleo, errores, generador, suite PHPUnit 614/614 verde en SQL Server 2022 y SQLite; base inicial + demo + `ragnos:sqlserver` + `ragnos:doctor`; `demo-smoke.cjs` y `demo-full.cjs` 100% verdes; CI (`phpunit-sqlserver` 2019/2022 + `demo-sqlserver`); documentación ES/EN, web y libro ES/EN (Anexo SQL Server + 3 figuras JPG) | este commit |
| 2026-12-15 | — | Carlos confirma que PyroStudio tendrá túnel para SQL Server (D0) | f8479fd |
| 2026-12-15 | — | Plan creado. Evaluación con SQL Server 2022 en Docker, `sqlsrv` 5.13.3 y ODBC 18: 34 de 606 pruebas con fallas usando el driver de CI4 sin cambios | 3e0786e |
