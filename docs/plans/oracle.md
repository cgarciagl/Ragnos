# Plan: soporte para Oracle en Ragnos

| | |
|---|---|
| **Estado** | Completo (pendiente de revisión de Carlos) |
| **Alcance** | Completo (fases 1 a 6), pedido por Carlos el 2026-12-08 |
| **Esfuerzo total estimado** | 5 a 8 días |
| **Creado** | 2026-12-08 |
| **Responsable** | Carlos García |
| **Modelos** | [Plan de PostgreSQL](postgresql.md), [Plan de SQLite](sqlite.md) |

Este documento es la base del trabajo y el lugar donde se registran los avances
(ver [Bitácora](#bitácora-de-avances) al final). Cada vez que se termine una tarea,
se marca con `[x]` y se agrega una entrada a la bitácora con fecha y commit.

---

## 1. Objetivo

Que una aplicación Ragnos pueda usar Oracle Database como cuarto motor, junto a
MySQL/MariaDB, PostgreSQL y SQLite, con **todas** las funciones de Ragnos 2.0:
CRUD, maestro-detalle, búsqueda, filtros, reportes, importación (6 modos),
acciones masivas, permisos, 2FA, tableros, auditoría y explorador, servidor MCP,
API y generadores.

Motivo: Carlos evalúa, a mediano plazo, usar Ragnos para reemplazar Banner
(Ellucian) en una universidad. Banner vive en Oracle, así que Ragnos debe poder:

1. **Crear aplicaciones nuevas** sobre Oracle (base de Ragnos + demo).
2. **Trabajar sobre esquemas existentes** de Oracle, con tablas y columnas en
   mayúsculas (`SPRIDEN`, `SPRIDEN_PIDM`), secuencias y tipos propios de Oracle.

```
                 ┌────────────────────────────┐
                 │   Aplicación Ragnos (app/) │
                 └─────────────┬──────────────┘
                 ┌─────────────▼──────────────┐
                 │   Núcleo Ragnos (src/)     │
                 │   Query Builder de CI4     │
                 └──┬───────┬───────┬───────┬─┘
                    │       │       │       │
              ┌─────▼──┐ ┌──▼────┐ ┌▼──────┐ ┌▼──────────────────────────┐
              │ MySQLi │ │Postgre│ │SQLite3│ │ Ragnos\Database\OCI8      │
              └────────┘ └───────┘ └───────┘ │ (extiende el OCI8 de CI4) │
                                             └───────────────────────────┘
```

## 2. Punto de partida (evaluación 2026-12-08)

CodeIgniter 4.7 trae un driver `OCI8` (extensión `oci8` + Oracle Instant Client).
Probado aquí contra Oracle Database Free 23 en Docker, el driver tal cual **no
alcanza** para Ragnos:

| Problema | Detalle | Fase |
|---|---|---|
| Mayúsculas | Oracle guarda en MAYÚSCULAS los nombres creados sin comillas. El Query Builder cita todo (`"gen_usuarios"`), así que no encuentra `GEN_USUARIOS` | 1 |
| Claves de las filas | Los alias sin comillas vuelven en mayúsculas: `COUNT(*) AS total` llega como `TOTAL`, y el núcleo lee `total` | 1 |
| Metadatos | `getFieldData()` compara con `UPPER()`, `getIndexData()` con `strtolower()`: inconsistente; las claves de sus consultas internas son mayúsculas | 1 |
| Sesión | El driver no fija `NLS_DATE_FORMAT`: las fechas llegan como `08-DEC-26` | 1 |
| Números | `oci8` devuelve `0.5` como `.5` | 1 |
| CLOB | Llegan como objetos `OCILob` si no se piden como texto | 1 |
| `''` es NULL | En Oracle la cadena vacía es NULL: `campo = ''` nunca es verdadero | 1 |
| `RELEASE SAVEPOINT` | No existe en Oracle (la auditoría lo usa) | 1 |
| `LIMIT`, `CONCAT(a,b,c)`, `CONCAT_WS` | No existen en Oracle (`CONCAT` solo acepta 2 argumentos) | 1 |
| Búsqueda y orden | `LIKE` y el orden distinguen mayúsculas (`NLS_SORT=BINARY`); NULL al final en ascendente | 1 |
| Booleanos | Oracle 19c no tiene `BOOLEAN` en columnas: `NUMBER(1)` | 1 |
| Autonumérico | `IDENTITY` (12c+) o secuencia + trigger; `insertID()` de CI4 solo lee `DATA_DEFAULT` | 1 |
| Base inicial, demo, tablero | Solo scripts para los otros tres motores | 2, 3 |
| CI | Sin job de Oracle | 4 |
| Doctor | No conoce `oci8` ni el Instant Client | 2 |

### Decisión central: cómo se escriben los nombres (D2)

```
  Nombre en Ragnos          Nombre en Oracle         Por qué
  ──────────────────        ──────────────────       ──────────────────────────────
  gen_usuarios       ──►    GEN_USUARIOS             minúsculas = nombre sin comillas
  spriden_pidm       ──►    SPRIDEN_PIDM             (lo normal en Oracle y en Banner)
  customerNumber     ──►    "customerNumber"         mayúsculas y minúsculas mezcladas
                                                     = nombre creado con comillas

  Fila que devuelve Oracle  Clave que ve Ragnos
  ──────────────────        ──────────────────
  TOTAL, USU_LOGIN   ──►    total, usu_login         todo en mayúsculas → minúsculas
  customerNumber     ──►    customerNumber           lo demás, tal cual
```

Con esta regla:

- El núcleo y las tablas de Ragnos (`gen_usuarios`, `gen_audit_logs`...) no cambian.
- Un esquema de Banner se escribe en minúsculas (`spriden`, `spriden_pidm`) y SQL
  escrito a mano sin comillas funciona (`SELECT spriden_id FROM spriden`).
- Los alias sin comillas (`AS total`) vuelven como `total`, igual que en MySQL.
- La demo `classicmodels` (camelCase) se crea con comillas, igual que en PostgreSQL.
- Un campo declarado en MAYÚSCULAS (`MSRP`, `SPRIDEN_PIDM`) también funciona: el
  driver anota esos nombres al declararlos y sus filas vuelven en MAYÚSCULAS. En SQL
  escrito a mano, la clave sale en minúsculas salvo que el nombre vaya entre acentos
  graves (`` `MSRP` ``) en `portableSql()`. El generador escribe minúsculas.

## 3. Fases

```
 Fase 1: Núcleo (driver + portabilidad)   ████████████  ~2-3 días
 Fase 2: Base inicial, instalador, doctor ████          ~1 día
 Fase 3: Demo classicmodels y tablero     █████         ~1 día
 Fase 4: CI con Oracle Database Free      ███           ~0.5 día
 Fase 5: Documentación ES/EN              ████          ~1 día
 Fase 6: Libro ES/EN                      █████         ~1-2 días
```

### Fase 1: Núcleo

**Meta:** la suite de pruebas pasa contra Oracle, sin cambios en los otros motores.

- [x] 1.1 Driver `Ragnos\Database\OCI8` (Connection, Builder, Result, Forge, Utils,
      PreparedQuery) que extiende el de CI4: regla de nombres (D2), sesión NLS
      (fechas ISO, punto decimal), CLOB como texto, `0.5` en vez de `.5`,
      metadatos coherentes, `insertID()` con `IDENTITY` y `getPlatform() = 'OCI8'`.
- [x] 1.2 `PortableSql` para Oracle: acentos graves con la regla D2, `LIMIT n
      [OFFSET m]` → `FETCH FIRST`, `CONCAT` de 3 o más partes y `CONCAT_WS`,
      `year()`, `month()`, `yearMonth()`, búsqueda sin mayúsculas ni acentos.
- [x] 1.3 Ramas del núcleo: búsqueda, orden (minúsculas, NULL como MySQL), filtros
      (`''` es NULL), auditoría sin `RELEASE SAVEPOINT`, importación, reportes,
      generadores (tipos de Oracle, `NUMBER(1)` como interruptor), mensajes de error.
- [x] 1.4 Pruebas: `RAGNOS_TEST_DB=oracle` + `RAGNOS_ORACLE_*`; la suite completa
      contra Oracle Database Free 23, más pruebas propias de Oracle (nombres,
      fechas, CLOB, NUMBER(1), IDENTITY, esquema estilo Banner).
      *Hecho: 586 pruebas verdes en SQLite, MariaDB, PostgreSQL 16 y Oracle Free 23.
      La conexión de pruebas `tests/Ragnos/Support/OracleTest` traduce el DDL de las
      pruebas; `OracleSqlTest` (sin servidor) y `OracleSchemaTest` (esquema Banner,
      CLOB > 4000 bytes, secuencia, IDENTITY, camelCase).*

### Fase 2: Base inicial, instalador y doctor

- [x] 2.1 `sampledatabase/oracle/ragnos_base.sql` (IDENTITY, NUMBER(1), CLOB).
- [x] 2.2 `php spark ragnos:oracle [--demo] [--force]`: ejecuta los scripts con la
      conexión del `.env` (sin SQL\*Plus), como `ragnos:sqlite`.
- [x] 2.3 Bloque de Oracle en `.env.example` y claves en `Config\Database`.
- [x] 2.4 `ragnos:doctor`: extensión `oci8`, driver `Ragnos\Database\OCI8` (avisa si
      se usa el `OCI8` de CI4 a secas), versión mínima, ayuda de conexión.

### Fase 3: Demo classicmodels y tablero

- [x] 3.1 `sampledatabase/oracle/demo_classicmodels.sql` (nombres camelCase con comillas).
- [x] 3.2 `app/Models/Dashboard.php` y `Tienda/Tablero` con rama Oracle.
- [x] 3.3 Demo completa en el navegador: `demo-smoke.cjs` y `demo-full.cjs` sobre Oracle.
      *Hecho: los dos recorridos en verde, también con la caché de Oracle vacía
      (`ALTER SYSTEM FLUSH SHARED_POOL`). Dos hallazgos: Oracle analiza cada consulta
      nueva al diccionario en ~1 s, así que los metadatos usan variables enlazadas
      (de 1 s a 5 ms por tabla); y `demo-full` esperaba la primera respuesta de la
      grilla, que podía ser la recarga después de guardar (ahora espera la de su búsqueda).*

### Fase 4: CI

- [x] 4.1 Job `phpunit-oracle` (servicio `gvenzl/oracle-free`, `oci8` con `setup-php`).
- [x] 4.2 Job `demo-oracle` (instalador + e2e).

### Fase 5: Documentación ES/EN

- [x] 5.1 Guía `documentacion/*/avanzado/oracle.md`: instalación del Instant Client y
      `oci8` (Windows, Linux, Docker), `.env`, regla de nombres, `''` = NULL, tipos,
      secuencias, esquemas existentes (Banner), límites honestos.
- [x] 5.2 Instalación, despliegue, generador, `portableSql()`, README.

### Fase 6: Libro ES/EN

- [x] 6.1 Anexo E «Ragnos con Oracle», más detallado que la guía, con figuras JPG.
- [x] 6.2 Secciones en cap2 (instalación), cap9 (`portableSql`) y cap19 (despliegue);
      menciones de los cuatro motores.

## 4. Decisiones

Tomadas por Claude (solo afectan a Oracle):

- **D1 Versión mínima: Oracle 19c** (la versión de soporte largo que usa Banner).
  CI con Oracle Database Free 23. No se usan funciones exclusivas de 23ai
  (`BOOLEAN`, `SELECT` sin `FROM`, `IF EXISTS`).
- **D2 Nombres:** la regla de la sección 2.
- **D3 Driver propio por nombre de clase:** `database.default.DBDriver =
  Ragnos\Database\OCI8`, que CI4 admite para drivers propios. No requiere
  dependencias nuevas de Composer.
- **D4 Conexión:** cadena Easy Connect en `hostname` o `DSN`
  (`localhost:1521/FREEPDB1`), juego de caracteres `AL32UTF8`.

Abiertas (para Carlos):

- **A1 PyroStudio:** ¿PyroStudio 2.0 tendrá túnel u conexión para Oracle? Mientras
  no se sepa, la documentación no lo promete.

## 5. Fuera de alcance

- Migrar datos de otros motores a Oracle.
- Oracle anterior a 19c, PDO_OCI.
- Lo demás que pediría reemplazar Banner (SSO, colas, flujos de aprobación...):
  son planes aparte.

---

## Bitácora de avances

Formato: `AAAA-MM-DD · fase/tarea · qué se hizo · commit`

| Fecha | Tarea | Avance | Commit |
|---|---|---|---|
| 2026-12-08 | docs | Túnel de PyroStudio para Oracle (`tunnel/pyro_tunnel_oci.php`, extensión `oci8`, mismas protecciones y formato que `pyro_tunnel.php`, confirmado por Carlos) en docs pyrostudio/oracle/despliegue ES/EN; libro 9755cff (anexos PyroStudio y Oracle, cap19) | este commit |
| 2026-12-08 | 6.1, 6.2 | Libro: Anexo E «Ragnos con Oracle» ES/EN (es E porque D ya es PyroStudio) con 4 figuras JPG (fuentes en `diagramas-libro/gen_oracle.py`); cap2 §sec-instalacion-oracle, cap9 `portableSql()` en Oracle, cap19 producción sobre Oracle, cap1/índice y menciones de los cuatro motores. Receta del ID puesto por trigger probada (c6d4669); `ragnos:oracle` ya no sugiere `migrate` (d00bbd5) | libro b735d33 |
| 2026-12-08 | 5.1, 5.2 (+ correcciones) | La regla de nombres pasa a `OracleNames` (sin oci8 la declaración de campos fallaba en los otros motores: CI rojo en 7259675, 2143cfc). Tablas de otro esquema (`saturn.spriden`: `tableExists()`, `insertID()`), tipos de Oracle en `ragnos:make`/`make:query` (1c0d05a), texto de `RAISE_APPLICATION_ERROR` al usuario (aa7d090). Guía `avanzado/oracle.md` ES/EN, instalación, despliegue, helpers, tableros, novedades, README, guía de IA | 597151c |
| 2026-12-08 | — | Plan creado. Entorno de pruebas: Oracle Database Free 23 en Docker, `oci8` 3.4 con Instant Client 23 | 03a5aa1 |
| 2026-12-08 | 2.1-2.4, 3.1-3.3, 4.2 | `sampledatabase/oracle/` (base y demo, generada con `scripts/pg-demo-to-oracle.py`), `php spark ragnos:oracle [--demo] [--force]`, bloque en `.env.example`, doctor (oci8, driver, versión), tablero con rama Oracle, `OracleSql` con alias sin `AS`, `LIMIT` en CTE, `FROM DUAL` y `;` final; metadatos con variables enlazadas; nombres en MAYÚSCULAS declarados; job `demo-oracle`. Suites: 590 verdes en los 4 motores; demo-smoke y demo-full verdes en Oracle | 787014d |
| 2026-12-08 | 1.1-1.4, 4.1 | Driver `Ragnos\Database\OCI8` (nombres, sesión NLS, CLOB, literales largos enlazados, metadatos, `insertID()` con IDENTITY y secuencias), `OracleSql` (LIMIT, CONCAT, acentos graves), ramas Oracle en búsqueda/orden/filtros/reportes/generador/errores, `RELEASE SAVEPOINT` omitido, alias de tabla sin `AS` (todos los motores). Suite verde en los 4 motores; job `phpunit-oracle` | c7318ea |
