# Plan: soporte para SQLite en Ragnos

| | |
|---|---|
| **Estado** | En curso |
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

- [ ] 1.1 Revisar lo específico de un archivo: ruta relativa a `writable/`,
      `foreignKeys`, `busyTimeout` y modo WAL.
- [ ] 1.2 Revisar tipos: SQLite guarda `''` tal cual en columnas numéricas o de
      fecha (no da error, pero ordena y compara como texto). Decidir si en SQLite
      se guarda NULL como en PostgreSQL (solo afecta a SQLite).
- [ ] 1.3 Migración `WidenPasswordColumn` en SQLite (CI4 recrea la tabla).
- [ ] 1.4 Generadores `ragnos:make` y `ragnos:make:query`: detección de PK y
      traducción de tipos de SQLite (`INTEGER`, `TEXT`, `REAL`, `NUMERIC`, sin longitud).

### Fase 2: Scripts, instalador y `.env`

**Meta:** crear una app nueva sobre SQLite sin pasos raros, también en Windows.

- [ ] 2.1 `sampledatabase/sqlite/ragnos_base.sql` (usuarios, grupos, auditoría, sesiones).
- [ ] 2.2 `sampledatabase/sqlite/demo_classicmodels.sql` (camelCase igual que en
      PostgreSQL; `idDetail`/`idPayment` como `INTEGER PRIMARY KEY AUTOINCREMENT`
      y la clave natural como `UNIQUE`).
- [ ] 2.3 Instalador: comando `php spark ragnos:sqlite` que crea
      `writable/ragnos.db` desde los scripts (opción `--demo`), solo con la
      extensión `sqlite3` de PHP, sin cliente externo.
- [ ] 2.4 `.env.example` con el bloque de SQLite comentado.

Criterios de terminado: en una carpeta nueva, `php spark ragnos:sqlite` +
`spark serve` permiten iniciar sesión como admin y usar el panel de administración.

### Fase 3: Demo classicmodels

**Meta:** la demo completa corre en SQLite.

- [ ] 3.1 `Dashboard.php`: rama SQLite de `anio()`, `mes()`, `nombreMes()`,
      `mesesAntes()` y concatenación.
- [ ] 3.2 Revisar el SQL a mano de los controladores de la demo.
- [ ] 3.3 Recorrido end-to-end con Playwright: tablero, catálogos, búsquedas,
      reportes, maestro-detalle, altas/ediciones/bajas con auditoría. Comparar los
      reportes con MariaDB/PostgreSQL.

### Fase 4: CI y paquete standalone

- [ ] 4.1 Job `demo-sqlite` en `tests.yml` con `tests/e2e/demo-smoke.cjs`.
- [ ] 4.2 Paquete standalone (`ragnos.zip`): incluir `sampledatabase/sqlite/` y un
      `writable/ragnos.db` listo (base + demo), para principiantes.
- [ ] 4.3 Texto de la release con el camino de SQLite.

### Fase 5: Documentación y libro

- [ ] 5.1 Guía "Ragnos con SQLite" en `documentacion/` ES y EN, al nivel de la de
      PostgreSQL: cuándo sí y cuándo no, `.env`, instalador, scripts, diferencias
      de SQL, WAL y concurrencia, respaldos, herramientas (PyroStudio y su túnel
      `pyro_tunnel_sqlite.php`), solución de problemas, límites.
- [ ] 5.2 Instalación, despliegue, README y `sampledatabase/README.md`.
- [ ] 5.3 Libro ES/EN: sección en cap2 y anexo de SQLite.

---

## 4. Decisiones

| # | Pregunta | Propuesta | Decisión |
|---|---|---|---|
| S1 | ¿Versión mínima de SQLite? | 3.35 (2021): CTE, funciones de ventana, `RETURNING`, `DROP COLUMN`. PHP 8.2 trae una más nueva | Pendiente |
| S2 | ¿Dónde vive el archivo? | `writable/ragnos.db` (CI4 resuelve un nombre sin ruta contra `writable/`); nunca dentro de `public/` | Pendiente |
| S3 | ¿Demo en camelCase? | Sí, igual que MySQL y PostgreSQL (SQLite no distingue mayúsculas en identificadores) | Pendiente |

## 5. Fuera de alcance

- Migrar automáticamente datos de MySQL/PostgreSQL a SQLite.
- Usar SQLite como base de muchos usuarios escribiendo a la vez.
- Cifrado del archivo (SQLCipher).

---

## Bitácora de avances

Formato: `AAAA-MM-DD · fase/tarea · qué se hizo · commit`

| Fecha | Tarea | Avance | Commit |
|---|---|---|---|
| 2026-12-04 | — | Plan creado; alcance completo aprobado por Carlos | (este commit) |
