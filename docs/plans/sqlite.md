# Plan: soporte para SQLite en Ragnos

| | |
|---|---|
| **Estado** | Terminado: fases 1 a 5 completas (2026-12-04) |
| **Alcance aprobado** | Completo (fases 1 a 5), aprobado por Carlos el 2026-12-04 |
| **Esfuerzo total estimado** | 3 a 5 días |
| **Creado** | 2026-12-04 |
| **Responsable** | Carlos García |
| **Modelo** | [Plan de PostgreSQL](postgresql.md) |

Este documento es la base del trabajo y el lugar donde se registran los avances
(ver [Bitácora](#bitácora-de-avances) al final). Cada vez que se termine una tarea,
se marca con `[x]` y se agrega una entrada a la bitácora con fecha y commit.

---

## 1. Objetivo

Que una aplicación Ragnos pueda usar SQLite como base de datos: un solo archivo
`.db` dentro de `writable/`, sin servidor de base de datos. Pensado para:

- **Principiantes:** descomprimir el paquete standalone, cambiar dos líneas del
  `.env` y entrar. Sin instalar MySQL ni PostgreSQL.
- **Desarrollo, demos, prototipos y capacitación.**
- **Sistemas pequeños** con pocos usuarios capturando a la vez.

```
                 ┌────────────────────────────┐
                 │   Aplicación Ragnos (app/) │
                 └─────────────┬──────────────┘
                               │
                 ┌─────────────▼──────────────┐
                 │   Núcleo Ragnos (src/)     │
                 │   Query Builder de CI4     │
                 └──────┬──────┬───────┬──────┘
                        │      │       │
                 ┌──────▼─┐ ┌──▼────┐ ┌▼──────────────────┐
                 │ MySQLi │ │Postgre│ │ SQLite3 (nuevo)   │
                 │        │ │       │ │ writable/ragnos.db│
                 └────────┘ └───────┘ └───────────────────┘
```

### Lo que SQLite no es (límite honesto)

SQLite bloquea **todo el archivo** mientras alguien escribe. Las lecturas son
concurrentes (más aún con WAL), pero las escrituras van de una en una:

```
   Usuario A guarda ──► [ bloqueo de escritura ] ──► listo
   Usuario B guarda ──►        espera...         ──► [ bloqueo ] ──► listo
   Usuario C lee    ──► lee sin esperar (con WAL)
```

Con pocas personas capturando a la vez esto no se nota. Con muchas escrituras
simultáneas, o con el archivo en una carpeta de red (NFS/SMB), conviene MySQL/MariaDB
o PostgreSQL. La documentación y el libro lo dirán así.

## 2. Punto de partida (evaluación 2026-12-04)

Mucho trabajo ya está hecho: la suite del núcleo (374 pruebas) corre en SQLite
en memoria, el Query Builder de CI4 cita identificadores para SQLite, y SQLite
acepta los acentos graves (`` `customerNumber` ``) como comillas de identificador,
así que `PortableSql` no necesita cambios para SQLite.

| Área | Situación | Fase |
|---|---|---|
| Núcleo (`src/`) | Probado en SQLite en memoria; falta un archivo real, sesiones y auditoría | 1 |
| `app/Models/Dashboard.php` | Funciones de fecha por motor: falta la rama SQLite (`strftime`, `date(..., '-6 months')`, nombres de mes) | 3 |
| `CONCAT()` en SQL de la demo | SQLite solo lo tiene desde 3.44: usar `\|\|` en SQLite | 3 |
| Columnas `idDetail`/`idPayment` (`SERIAL UNIQUE` con PK compuesta) | SQLite solo autoincrementa `INTEGER PRIMARY KEY` | 2 |
| `sampledatabase/` | Solo scripts de MySQL y PostgreSQL | 2 |
| Crear el `.db` sin herramientas | En Windows casi nadie tiene el cliente `sqlite3` | 2 |
| `.env.example` | Sin bloque de SQLite | 2 |
| CI | Pruebas en SQLite en memoria; falta la demo en el navegador sobre un `.db` | 4 |
| Documentación y libro ES/EN | Solo MySQL/MariaDB y PostgreSQL | 5 |

## 3. Fases

```
 Fase 1: Núcleo sobre archivo .db        ██        ~0.5 día
 Fase 2: Scripts, instalador y .env      ████      ~1 día
 Fase 3: Demo classicmodels              ████      ~1 día
 Fase 4: CI y paquete standalone         ██        ~0.5 día
 Fase 5: Documentación y libro ES/EN     ████      ~1 día
```

```
 F1 ──► F2 ──► F3 ──► F4
                 └──► F5
```

---

### Fase 1: Núcleo sobre un archivo `.db`

**Meta:** el núcleo funciona igual con un archivo real que con `:memory:`.

- [x] 1.1 Revisar lo específico de un archivo: ruta relativa a `writable/`,
      `foreignKeys`, `busyTimeout` y modo WAL.
      *Hecho: CI4 resuelve `ragnos.db` contra `writable/`. `foreignKeys` y `busyTimeout` no se podían
      fijar desde el `.env` (CI4 solo lee del `.env` las claves que ya existen en `app/Config/Database.php`):
      se agregaron a `$default` con los valores neutros de CI4 (MySQL y PostgreSQL los ignoran). WAL se
      activa en el script base y queda guardado en el archivo. Las sesiones en base de datos de CI4 no
      existen para SQLite: se quedan en archivos (lo que Ragnos usa por omisión).*
- [x] 1.2 Revisar tipos: SQLite guarda `''` tal cual en columnas numéricas o de
      fecha (no da error, pero ordena y compara como texto). Decidir si en SQLite
      se guarda NULL como en PostgreSQL (solo afecta a SQLite).
      *Hecho: en SQLite un campo vacío en columna no textual se guarda como NULL, igual que en PostgreSQL.
      Sin esto, el empleado con "Reporta a: Nadie" fallaba con las llaves foráneas activas (`''` no apunta a
      ningún empleado). Además, `CONCAT()`/`CONCAT_WS()` solo existen en SQLite desde 3.44 y la demo y el
      libro las usan en la opción `'query'`: `PortableSql` las registra en la conexión si faltan.*
- [x] 1.3 Migración `WidenPasswordColumn` en SQLite (CI4 recrea la tabla).
      *Hecho: corre sin error. SQLite no aplica la longitud de `VARCHAR`, así que el hash cabe de todos modos.*
- [x] 1.4 Generadores `ragnos:make` y `ragnos:make:query`: detección de PK y
      traducción de tipos de SQLite (`INTEGER`, `TEXT`, `REAL`, `NUMERIC`, sin longitud).
      *Hecho: la PK ya venía marcada; los tipos con longitud (`VARCHAR(50)`) se normalizan y la longitud
      pasa a `max_length[50]`. `ragnos:make:query` pide 1 fila en SQLite (sin fila no hay tipos).*

### Fase 2: Scripts, instalador y `.env`

**Meta:** crear una app nueva sobre SQLite sin pasos raros, también en Windows.

- [x] 2.1 `sampledatabase/sqlite/ragnos_base.sql` (usuarios, grupos, auditoría; sin `ci_sessions`, ver 1.1).
- [x] 2.2 `sampledatabase/sqlite/demo_classicmodels.sql` (camelCase igual que en
      PostgreSQL; `idDetail`/`idPayment` como `INTEGER PRIMARY KEY AUTOINCREMENT`
      y la clave natural como `UNIQUE`).
- [x] 2.3 Instalador: comando `php spark ragnos:sqlite` que crea
      `writable/ragnos.db` desde los scripts (opción `--demo`), solo con la
      extensión `sqlite3` de PHP, sin cliente externo.
- [x] 2.4 `.env.example` con el bloque de SQLite comentado.
      *Hecho (2.1-2.4): `Ragnos\Database\SqliteInstaller` + comando `ragnos:sqlite` (`--demo`, `--file`,
      `--force`); `writable/*.db` en `.gitignore`. Verificado: base nueva, `migrate`, login admin.*

Criterios de terminado: en una carpeta nueva, `php spark ragnos:sqlite` +
`spark serve` permiten iniciar sesión como admin y usar el panel de administración.

### Fase 3: Demo classicmodels

**Meta:** la demo completa corre en SQLite.

- [x] 3.1 `Dashboard.php`: rama SQLite de `anio()`, `mes()`, `nombreMes()`,
      `mesesAntes()` y concatenación.
      *Hecho: `strftime`, nombres de mes con `CASE` y `mesesAntes()` recortado al último día del mes
      (`date('2005-05-31', '-3 months')` da 3 de marzo en SQLite; MySQL y PostgreSQL dan 28 de febrero).*
- [x] 3.2 Revisar el SQL a mano de los controladores de la demo.
- [x] 3.3 Recorrido end-to-end con Playwright: tablero, catálogos, búsquedas,
      reportes, maestro-detalle, altas/ediciones/bajas con auditoría. Comparar los
      reportes con MariaDB/PostgreSQL.
      *Hecho: `demo-smoke.cjs` pasa completo (tablero, 9 catálogos, 8 reportes). Las 9 consultas del
      tablero dan exactamente lo mismo que en PostgreSQL. Alta/edición/baja de pagos (con `idPayment`
      autonumérico) y empleado sin jefe, con 5 entradas de auditoría.*

### Fase 4: CI y paquete standalone

- [x] 4.1 Job `demo-sqlite` en `tests.yml` con `tests/e2e/demo-smoke.cjs`.
- [x] 4.2 Paquete standalone (`ragnos.zip`): incluir `sampledatabase/sqlite/` y un
      `writable/ragnos.db` listo (base + demo), para principiantes.
- [x] 4.3 Texto de la release con el camino de SQLite.
      *Hecho (4.1-4.3): `demo-sqlite` crea la base con `ragnos:sqlite --demo`, corre `migrate` y el
      recorrido del navegador. `package-release.yml` genera `writable/ragnos.db` (base + demo) dentro del
      ZIP y el texto de la release explica el camino sin servidor.*

### Fase 5: Documentación y libro

- [x] 5.1 Guía "Ragnos con SQLite" en `documentacion/` ES y EN, al nivel de la de
      PostgreSQL: cuándo sí y cuándo no, `.env`, instalador, scripts, diferencias
      de SQL, WAL y concurrencia, respaldos, herramientas (PyroStudio y su túnel
      `pyro_tunnel_sqlite.php`), solución de problemas, límites.
      *Hecho: `avanzado/sqlite.md` ES/EN (16 secciones), en el menú; `mkdocs build` sin avisos propios.*
- [x] 5.2 Instalación, despliegue, README y `sampledatabase/README.md`.
      *Hecho: nota de SQLite en instalación ES/EN, túnel `pyro_tunnel_sqlite.php` en despliegue ES/EN,
      `portableSql()` en Helpers ES/EN, tipos de SQLite en el generador ES/EN, README y `sampledatabase/README.md`.*
- [x] 5.3 Libro ES/EN: sección en cap2 y anexo de SQLite.
      *Hecho: Anexo C `anexo_sqlite.qmd` ES/EN; cap2 «¿Sin servidor de base de datos? SQLite»
      (`@sec-instalacion-sqlite`); cap9 `portableSql()` y cap19 túnel `pyro_tunnel_sqlite.php` (libro 842a2e2).*

---

### Fase 6: Revisión de la demo en SQLite (pedido de Carlos, 2026-12-05)

- [x] 6.1 Ambiente con el `ragnos.zip` publicado, como principiante: `.env` desde `.env.example`, bloque
      SQLite, `spark serve`, login admin. Sin `migrate` ni pasos extra.
- [x] 6.2 `demo-smoke.cjs` y `demo-full.cjs` sobre SQLite. Un fallo: el cambio de contraseña.
- [x] 6.3 Exploración extra: logins en minúsculas, hora de la bitácora, búsquedas y orden de las 9 grillas
      comparados contra PostgreSQL (13 búsquedas y cada columna, 158 casos: búsquedas idénticas; el orden solo
      cambia en empates y en dónde van los NULL, que en PostgreSQL van primero en orden descendente), 120
      guardados simultáneos con 8 procesos PHP (todos OK, sin *database is locked*).
- [x] 6.4 Corregido: cambio de contraseña en SQLite (`storageSupportsModernHashes()` leía `max_length`),
      login guardado en minúsculas (SQLite y PostgreSQL), login duplicado con otras mayúsculas, hora de la
      auditoría en UTC (solo SQLite). CI: `demo-full.cjs` también en el job `demo-sqlite`.

### Fase 7: Afinado antes de la v1.2.0 (pedido de Carlos, 2026-12-05)

Detalle común con PostgreSQL en `docs/plans/postgresql.md` (fase 6). Lo propio de SQLite:

- [x] 7.1 Mensajes de error: SQLite3 borra el error de `lastErrorMsg()` antes de que `error()` lo lea, así
      que solo salía el mensaje genérico. El INSERT/UPDATE/DELETE de Ragnos corre con `transException` y el
      mensaje se toma de la excepción: llave foránea, duplicado, NOT NULL y CHECK dan el texto claro.
- [x] 7.2 Tipos: SQLite guardaba cualquier texto en columnas de fecha o número ("mañana", "12abc",
      "2024-02-30"). Ahora la validación implícita de `date`/`datetime`/`money` lo detiene y las fechas se
      guardan en ISO, para que ordenen y comparen bien ("2024-1-5" quedaba después de "2024-01-31").
- [x] 7.3 Grillas y API: SQLite entregaba los números como int/float de PHP (`103`, `21000`) y MySQL y
      PostgreSQL como texto (`"103"`, `"21000.00"`). Ahora `portableRow()` los pasa a texto, con los decimales
      de su columna `DECIMAL(p,s)`, en `find()`, el formulario, la grilla y la API. Además, en una edición por
      API `oldValue()` comparaba `112` con `"112"` y todo campo numérico contaba como cambiado. Orden con
      `COLLATE NOCASE` y búsqueda sin acentos con la función `RAGNOS_FOLD` (su `LIKE` solo ignora mayúsculas
      en ASCII: "ÁNGEL" no encontraba "ángel").
- [x] 7.4 Reportes con agrupaciones y montos con decimales (REAL): orden del dataset + clave en cada grupo,
      filtro parcial sin acentos, montos con la escala de su `DECIMAL(p,s)`. Generadores: tipos deducidos de
      una fila de ejemplo (SQLite no da tipos en el resultado); `INTEGER PRIMARY KEY` cuenta como autoincremento.

## 4. Decisiones

| # | Pregunta | Propuesta | Decisión |
|---|---|---|---|
| S1 | ¿Versión mínima de SQLite? | 3.35 (2021). Ragnos no usa nada más nuevo: `CONCAT()` (3.44) se agrega si falta | **3.35 recomendada**, probado con 3.45 (solo afecta a SQLite) |
| S2 | ¿Dónde vive el archivo? | `writable/ragnos.db` (CI4 resuelve un nombre sin ruta contra `writable/`); nunca dentro de `public/` | **Aplicada** (solo afecta a SQLite) |
| S3 | ¿Demo en camelCase? | Sí, igual que MySQL y PostgreSQL (SQLite no distingue mayúsculas en identificadores) | **Aplicada** (solo afecta a SQLite) |
| S4 | ¿`''` → NULL en columnas no textuales? | Sí, como en PostgreSQL (ver 1.2) | **Aplicada** (solo afecta a SQLite) |

## 5. Fuera de alcance

- Migrar automáticamente datos de MySQL/PostgreSQL a SQLite.
- Usar SQLite como base de muchos usuarios escribiendo a la vez.
- Cifrado del archivo (SQLCipher).

---

## Bitácora de avances

Formato: `AAAA-MM-DD · fase/tarea · qué se hizo · commit`

| Fecha | Tarea | Avance | Commit |
|---|---|---|---|
| 2026-12-04 | — | Plan creado; alcance completo aprobado por Carlos | 99936a9 |
| 2026-12-04 | 1.1-1.4 | Núcleo sobre archivo `.db`: `foreignKeys`/`busyTimeout` desde el `.env`, `''` → NULL en columnas no textuales, `CONCAT()` para SQLite < 3.44, generadores con tipos de SQLite | 9ce3cb8 |
| 2026-12-04 | 2.1-2.4 | Scripts `sampledatabase/sqlite/`, instalador `php spark ragnos:sqlite`, bloque en `.env.example`. Base nueva + `migrate` + login admin verificados | 9ce3cb8 |
| 2026-12-04 | 3.1-3.3 | Demo completa en SQLite: `demo-smoke.cjs` OK, tablero idéntico a PostgreSQL, alta/edición/baja con auditoría | 9ce3cb8 |
| 2026-12-04 | Verificación | 383/383 en SQLite y 383/383 en PostgreSQL 16 | 9ce3cb8 |
| 2026-12-04 | 4.1-4.3 | Job `demo-sqlite` en CI; `ragnos.zip` trae `writable/ragnos.db` (base + demo); texto de la release | 890c410 |
| 2026-12-04 | 5.1, 5.2 | Guía "Ragnos con SQLite" ES/EN; instalación, despliegue (túnel `pyro_tunnel_sqlite.php`), Helpers, generador, README | 6304ba7 |
| 2026-12-04 | 5.3 | Libro ES/EN: Anexo C «Ragnos con SQLite», sección en cap2, cap9 y cap19. Plan terminado | libro 842a2e2 |
| 2026-12-04 | 5.1-5.3 | Túnel `pyro_tunnel_sqlite.php` a detalle (datos de Carlos): extensión `sqlite3`, ruta en `dbfile`, archivo existente, `PYRO_TUNNEL_SQLITE_DIR`, token; guía y despliegue ES/EN, libro Anexo C y cap19 ES/EN (libro 5c1925c) | d91ac68 |
| 2026-12-05 | 6.1-6.4 | Revisión de la demo en SQLite: 4 errores corregidos (contraseña, login en minúsculas, login duplicado, hora de auditoría); `demo-full` en el job `demo-sqlite`; CI verde en los 7 jobs | f49e0db |
| 2026-12-05 | 7.1, 7.2 | Afinado: mensajes de error claros (antes siempre el genérico), fechas y montos validados y fechas en ISO; transacciones y auditoría (ver plan de PostgreSQL, 6.1) | a0cdb7f |
| 2026-12-05 | 7.3 | Números como texto igual que MySQL/PostgreSQL (`portableRow()`), orden NOCASE y búsqueda sin acentos (`RAGNOS_FOLD`) | d2f726f |
| 2026-12-05 | 7.4 | Reportes con agrupaciones (orden, filtro sin acentos, decimales) y tipos deducidos en los generadores | 9e4e37a |
