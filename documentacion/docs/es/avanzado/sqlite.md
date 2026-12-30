# Ragnos con SQLite

Ragnos funciona con **SQLite** usando exactamente el mismo código que con MySQL/MariaDB o PostgreSQL. La diferencia es que SQLite **no es un servidor**: toda la base de datos vive en un solo archivo (`writable/ragnos.db`) que PHP abre directamente. No hay nada que instalar, arrancar ni configurar con usuario y contraseña.

Esta guía explica cuándo conviene usarlo, cómo ponerlo en marcha en minutos y qué debes tener en cuenta **cuando escribes tu propio SQL**.

```
   MySQL / PostgreSQL                         SQLite

   Navegador                                  Navegador
       │                                          │
   PHP + Ragnos                               PHP + Ragnos
       │  red (puerto 3306 / 5432)                │  lee y escribe el archivo
   Servidor de base de datos                  writable/ragnos.db
       │                                      (no hay servidor)
   Archivos de datos
```

!!! info "¿Qué motor elijo?"

    SQLite es ideal para **aprender Ragnos, hacer demos y prototipos, capacitar y para sistemas pequeños** con pocas personas capturando a la vez. Si esperas muchos usuarios guardando al mismo tiempo, o la aplicación va a crecer mucho, empieza con MySQL/MariaDB o PostgreSQL (ver la sección 1). Cambiar de motor después es posible, pero cuesta trabajo (sección 13).

## En resumen

```
 1. Extensión PHP sqlite3 activa             (sección 2)
 2. php spark ragnos:sqlite --demo           (sección 4)
    → crea writable/ragnos.db
    (el paquete standalone ya la trae)       (sección 3)
 3. .env con DBDriver = SQLite3              (sección 5)
    y database = ragnos.db
 4. php spark serve → admin / admin          (sección 6)
```

## 1. ¿Cuándo sí y cuándo no?

SQLite permite que muchas personas **lean** a la vez, pero solo una **escribe** en cada momento: mientras alguien guarda, el archivo completo queda bloqueado para escritura. Cada guardado de Ragnos tarda milisegundos, así que con pocos usuarios nadie lo nota; los demás esperan su turno (hasta 5 segundos con la configuración recomendada) y siguen.

```
  tiempo ─────────────────────────────────────────────►

  Ana guarda     [██ escribe ██]
  Beto guarda          espera…  [██ escribe ██]
  Carla consulta [──── lee sin esperar (modo WAL) ────]
```

| Situación | ¿SQLite? |
| :-- | :-- |
| Aprender Ragnos o seguir el libro | ✅ Lo más rápido para empezar |
| Demo para un cliente, prototipo, capacitación | ✅ Copias el archivo y listo |
| Sistema interno de una oficina, pocas personas capturando | ✅ Funciona bien |
| Aplicación que corre en una sola computadora o en una memoria USB | ✅ |
| Decenas de usuarios guardando al mismo tiempo | ❌ Usa MySQL/MariaDB o PostgreSQL |
| El archivo `.db` en una carpeta de red (NFS, SMB, carpeta compartida de Windows) | ❌ El bloqueo de archivos en red no es confiable y la base se puede dañar |
| Varios servidores web atendiendo la misma aplicación | ❌ Cada servidor vería su propio archivo |
| Necesitas usuarios y permisos dentro de la base de datos | ❌ SQLite no los tiene: quien puede leer el archivo, lee todo |

### ¿Cuántos datos aguanta?

Más de los que parece. Lo medimos con un millón de clientes, un millón de órdenes, un millón de pagos y dos millones de renglones (un archivo de 514 MB), en una máquina de 4 núcleos y en la misma sesión que MariaDB con 2 GB de memoria para datos:

| Operación con un millón de registros | SQLite | MariaDB |
| :-- | :-- | :-- |
| Primera página de órdenes | 0.06 s | 0.2 s |
| Última página de órdenes | 1.6 s | 0.3 s |
| Filtrar órdenes por estado | 0.1 s | 0.3 s |
| Ordenar por el texto de una relación | 0.2 s | 0.6 a 1.2 s |
| Buscar un texto en clientes, en todas las columnas | 1.4 s | 0.5 s |
| Buscar un número en órdenes, con un total calculado | 1.3 s | 1 s |
| Órdenes con total mayor que 10 000 | 1.1 s | 1.1 s |

Guardar un registro toma unos 5 milisegundos e importar 5 000 filas, menos de 2 segundos. Lo que pone el límite es la gente trabajando a la vez sobre esas tablas (tiempo normal, con una acción cada 3 segundos por persona):

| Personas a la vez | Primera página | Guardar | Buscar en todas las columnas |
| :-- | :-- | :-- | :-- |
| 10 | 0.07 s | 0.01 s | 1.5 s |
| 25 | 0.07 s | 0.01 s | 1.6 s |
| 50 | 0.2 s | 0.02 s | 4 s |
| 100 | 1.7 s | 2 s | 8.5 s |

En la prueba no se perdió ningún guardado ni apareció *database is locked*. Como regla, SQLite va cómodo con **un millón de registros y unas 25 personas**. Con 50 sigue siendo usable, salvo las búsquedas en todas las columnas. Para más, usa MySQL/MariaDB o PostgreSQL.

Dos cuidados con tablas grandes:

- **Los reportes que suman toda la tabla son el punto débil.** Los resúmenes de ventas de la demo, que recorren los dos millones de renglones, tardaron de 2 a 9 segundos. PHP, además, ejecuta dos veces cada consulta de SQLite: una hasta la primera fila y otra al leerla. Ragnos lo evita en sus listados; en tus propios reportes, guarda el resultado con `getCachedData()`. Cuida también las consultas con `WITH` (sección 9).
- **Una importación grande detiene a quien quiere guardar.** Importar 20 000 filas tomó 6 segundos; quien guardó mientras tanto esperó hasta 3.6. Si subes el tope con `setImportLimit()`, sube también `busyTimeout` para que alcance.

## 2. Versiones y extensión de PHP

| Componente | Versión | Notas |
| :-- | :-- | :-- |
| SQLite | **3.35 o superior** recomendada | La trae PHP; no se instala aparte. Ragnos se prueba con 3.45. |
| PHP | 8.2 o superior | Igual que con los otros motores. |
| Extensión de PHP | `sqlite3` | Es la que usa el driver `SQLite3` de CodeIgniter. `pdo_sqlite` **no** sirve en su lugar. |
| CodeIgniter | 4.7 (incluido) | El driver `SQLite3` ya viene con el framework. |

Comprueba que la tienes:

```bash
php -m | grep sqlite3                          # Windows: php -m | findstr sqlite3
php -r "echo SQLite3::version()['versionString'];"   # versión de SQLite
```

Si no aparece:

- **Ubuntu / Debian:** `sudo apt install php8.3-sqlite3` (ajusta la versión de PHP) y reinicia el servidor web.
- **macOS (Homebrew):** el PHP de Homebrew ya la trae.
- **Windows (Laragon, XAMPP o PHP suelto):** abre `php.ini`, quita el `;` de la línea `extension=sqlite3` y reinicia Apache o Laragon. En Laragon y XAMPP suele venir activa.

!!! tip "¿Tu SQLite es anterior a 3.44?"

    Las funciones `CONCAT()` y `CONCAT_WS()` llegaron a SQLite en la versión 3.44 (2023), y las distribuciones de Linux con soporte largo suelen traer una versión anterior. No tienes que hacer nada: si faltan, Ragnos las agrega a la conexión, así que la demo y los ejemplos del libro que usan `CONCAT()` en la opción `'query'` funcionan igual.

## 3. El camino más corto: el paquete standalone

El paquete [`ragnos.zip`](https://github.com/cgarciagl/Ragnos/releases/download/latest/ragnos.zip) ya trae `writable/ragnos.db` con las tablas de Ragnos, el usuario `admin`/`admin` y la demo Classicmodels. No necesitas Composer, Git ni base de datos:

1. Descomprime el ZIP dentro de la carpeta de tu proyecto (por ejemplo `C:\laragon\www\mi-proyecto`); `app/`, `public/` y `writable/` deben quedar directamente en ella.
2. Copia `.env.example` como `.env` (`cp .env.example .env`; en Windows, `copy .env.example .env`).
3. En el `.env`:
    - Pon en `app.baseURL` la dirección exacta que usarás en el navegador: `http://localhost/mi-proyecto/public/` con Laragon, XAMPP o Apache, o `http://localhost:8080/` si usarás `php spark serve`.
    - Pon `#` al inicio de las 7 líneas `database.default.*` de MySQL (opción 1) y quita el `#` de las 5 líneas de SQLite (opción 3), como en la sección 5.
4. Abre la aplicación (sección 6) e inicia sesión con `admin` / `admin`.

¿Quieres empezar en limpio, sin la demo? Ejecuta `php spark ragnos:sqlite --force` (sección 4).

## 4. Crear la base con el instalador

El comando `ragnos:sqlite` crea el archivo con los scripts de `sampledatabase/sqlite/`. Solo usa la extensión `sqlite3` de PHP: no necesitas el programa `sqlite3`, que casi nadie tiene instalado en Windows.

```bash
php spark ragnos:sqlite              # tablas de Ragnos y usuario admin
php spark ragnos:sqlite --demo       # además, la demo Classicmodels
```

En una instalación nueva no necesitas nada más. `php spark migrate` solo hace falta al actualizar Ragnos sobre una base que ya tenías.

| Opción | Qué hace |
| :-- | :-- |
| `--demo` | Carga también `demo_classicmodels.sql` (catálogos, reportes y tablero). |
| `--file <ruta>` | Crea el archivo en otra ruta. Un nombre sin carpeta (`mi_app.db`) queda dentro de `writable/`. |
| `--force` | Reemplaza el archivo si ya existe, sin preguntar. **Borra todos sus datos.** |

Sin `--file`, el comando usa el archivo que diga tu `.env` (si ya pusiste `DBDriver = SQLite3`) o, si no, `writable/ragnos.db`. Al terminar te muestra las líneas que van en el `.env`.

Si prefieres el programa `sqlite3`, el resultado es el mismo:

```bash
sqlite3 writable/ragnos.db < sampledatabase/sqlite/ragnos_base.sql
sqlite3 writable/ragnos.db < sampledatabase/sqlite/demo_classicmodels.sql   # opcional
```

!!! warning "Los scripts son de instalación"

    `ragnos_base.sql` y `demo_classicmodels.sql` eliminan y recrean sus tablas. Úsalos solo para instalar, nunca sobre una base con datos reales.

## 5. Configurar el `.env`

Comenta las líneas de MySQL y descomenta las de SQLite que ya vienen en `.env.example`:

```ini
# database.default.hostname = localhost
# database.default.database = ragnos
# database.default.username = root
# database.default.password =
# database.default.DBDriver = MySQLi
# database.default.port = 3306

database.default.DBDriver = SQLite3
database.default.database = ragnos.db
database.default.DBPrefix =
database.default.foreignKeys = true
database.default.busyTimeout = 5000
```

| Clave | Valor | Para qué |
| :-- | :-- | :-- |
| `DBDriver` | `SQLite3` | Usa el driver de SQLite de CodeIgniter. |
| `database` | `ragnos.db` | Nombre del archivo. Sin carpeta, CodeIgniter lo busca en `writable/`. También acepta una ruta absoluta (`/var/data/ragnos.db`, `C:\datos\ragnos.db`). |
| `foreignKeys` | `true` | Hace que SQLite respete las llaves foráneas. Viene apagado en SQLite si no lo pides. |
| `busyTimeout` | `5000` | Milisegundos que espera una escritura si otra está en curso, antes de fallar con *database is locked*. |

`hostname`, `username`, `password`, `port`, `charset` y `DBCollat` no se usan con SQLite.

!!! note "Sesiones"

    Ragnos guarda las sesiones en archivos (`writable/session/`), y así debe quedar con SQLite: el manejador de sesiones en base de datos de CodeIgniter solo existe para MySQL y PostgreSQL. Por eso el script de SQLite no crea la tabla `ci_sessions`.

## 6. Comprobar que todo funciona

```bash
php spark serve
```

Deja esa terminal abierta, abre `http://localhost:8080`, entra con `admin` / `admin` y **cambia la contraseña**. Si cargaste la demo, el tablero debe mostrar las gráficas de ventas y los catálogos de la tienda.

`php spark serve` exige `app.baseURL = 'http://localhost:8080/'` en el `.env`; si lo dejas como viene en `.env.example`, Ragnos te redirige a una dirección que no existe. Con Laragon, XAMPP o Apache no necesitas `php spark serve`: abre la dirección que pusiste en `app.baseURL`.

## 7. Dónde vive el archivo y sus permisos

```
mi-proyecto/
├── public/          ← lo que el navegador puede ver. NUNCA pongas aquí el .db
├── writable/
│   ├── ragnos.db        ← la base completa
│   ├── ragnos.db-wal    ← cambios recientes (modo WAL), parte de la base
│   └── ragnos.db-shm    ← índice compartido del WAL
└── .env
```

- **Nunca dentro de `public/`.** Si el archivo queda ahí, cualquiera podría descargarlo con todos tus datos, incluidas las contraseñas cifradas.
- **Los tres archivos son la base.** Mientras la aplicación está en uso, `-wal` contiene cambios que aún no pasan al `.db`. Para copiar o respaldar, sigue la sección 11.
- **Permisos en Linux:** el usuario del servidor web (por ejemplo `www-data`) necesita escribir **en el archivo y en la carpeta** que lo contiene, porque SQLite crea ahí los archivos `-wal` y `-shm`. `writable/` ya cumple esa condición en una instalación normal de Ragnos.
- `writable/*.db` está en el `.gitignore` de Ragnos: tu base no se sube al repositorio por accidente.

## 8. Concurrencia, WAL y `busyTimeout`

Dos ajustes hacen que SQLite se porte bien con varios usuarios:

- **Modo WAL** (*write-ahead log*): las lecturas no esperan a quien escribe. El script base lo activa con `PRAGMA journal_mode = WAL`, y queda guardado en el archivo. Compruébalo con `PRAGMA journal_mode;`, que debe responder `wal`.
- **`busyTimeout`**: si dos personas guardan a la vez, la segunda espera hasta ese tiempo en lugar de fallar al instante.

Si en `writable/logs/` empiezas a ver *database is locked* con frecuencia, aunque tengas los dos ajustes, la aplicación ya tiene más escrituras simultáneas de las que SQLite maneja con comodidad: es momento de pasar a MySQL/MariaDB o PostgreSQL (sección 13).

## 9. SQL propio: lo que cambia con SQLite

Todo el SQL que genera Ragnos (grillas, búsquedas, formularios, reportes, API, auditoría, maestro-detalle) ya funciona en SQLite. Esto es lo que debes saber cuando escribes el tuyo:

- **Los nombres no distinguen mayúsculas.** `customerName`, `customername` y `CUSTOMERNAME` son la misma columna, como en MySQL. Puedes escribirlos entre acentos graves (`` `customerName` ``) igual que para PostgreSQL: SQLite los acepta tal cual. Así tu SQL sirve en los seis motores.
- **Tipos flexibles.** SQLite no impide guardar texto en una columna `INTEGER` ni respeta la longitud de `VARCHAR(50)`. Las validaciones de Ragnos (`rules`) son tu verdadera protección; declara los tipos de todos modos, porque deciden cómo se ordena y se compara.
- **Campos vacíos.** En columnas numéricas o de fecha, Ragnos guarda un campo vacío como `NULL`, igual que en PostgreSQL. Si no lo hiciera, SQLite guardaría `''` como texto: ordenaría mal y, con llaves foráneas, un `''` no apunta a ningún registro y la escritura falla. En tu propio SQL usa `NULL`, no `''`.
- **Fechas como texto.** SQLite guarda las fechas como texto `AAAA-MM-DD` (o `AAAA-MM-DD HH:MM:SS`). Con ese formato se ordenan y comparan bien; las funciones de fecha cambian (sección 10).
- **`LIKE` no distingue mayúsculas solo en letras sin acento.** En tu SQL, buscar "ana" encuentra "Ana", pero "ángel" no encuentra "Ángel". Las búsquedas de Ragnos (grilla, reportes, `sFilter`) sí ignoran mayúsculas y acentos, con la función `RAGNOS_FOLD()` que Ragnos registra en la conexión; puedes usarla en tu SQL: `RAGNOS_FOLD(nombre) LIKE '%angel%'`.
- **Mismo resultado que en los demás motores.** Orden, vacíos, números, fechas, montos y mensajes de error se comportan igual en los seis motores; el detalle está en [Lo que Ragnos iguala en los seis motores](postgresql.md#lo-que-ragnos-iguala-en-los-seis-motores).
- **`RIGHT JOIN` y `FULL JOIN` solo desde SQLite 3.39**, y `ALTER TABLE ... ALTER COLUMN` no existe. Para cambiar una columna en una migración, CodeIgniter recrea la tabla por ti.
- **Un `WITH` unido con `JOIN` puede calcularse una vez por fila.** Si la subconsulta agrupa u ordena una tabla grande y la unes a otra, SQLite puede repetirla por cada fila de la otra: con 100 000 órdenes, un reporte de la demo pasaba de 100 segundos. Si solo necesitas un dato de ella, como la fecha inicial, pídelo en el `WHERE`, que se calcula una sola vez: `WHERE fecha >= (SELECT MIN(desde) FROM periodo)`. El mismo reporte quedó en 0.4 segundos, y el SQL sirve en los seis motores. Para revisar una consulta, antepón `EXPLAIN QUERY PLAN`: la señal de alerta es que el `WITH` aparezca como `CO-ROUTINE` y más abajo como `SCAN` después de otra tabla; `MATERIALIZE` indica que se calcula una vez.
- **Decimales.** `DECIMAL(10,2)` se guarda como número de punto flotante. Para montos de una tienda pequeña es suficiente; para contabilidad estricta, prefiere MySQL o PostgreSQL.

## 10. Funciones que cambian entre motores

| Necesitas | MySQL/MariaDB | PostgreSQL | SQLite |
| :-- | :-- | :-- | :-- |
| Año de una fecha | `YEAR(f)` | `EXTRACT(YEAR FROM f)` | `CAST(strftime('%Y', f) AS INTEGER)` |
| Mes (número) | `MONTH(f)` | `EXTRACT(MONTH FROM f)` | `CAST(strftime('%m', f) AS INTEGER)` |
| Nombre del mes | `MONTHNAME(f)` | `TO_CHAR(f, 'FMMonth')` | No existe: `CASE` con los 12 nombres |
| Restar meses | `DATE_SUB(f, INTERVAL 3 MONTH)` | `f - INTERVAL '3 months'` | `date(f, '-3 months')` (ver nota) |
| Hoy | `CURDATE()` | `CURRENT_DATE` | `date('now')` |
| Formatear fecha | `DATE_FORMAT(f, '%d/%m/%Y')` | `TO_CHAR(f, 'DD/MM/YYYY')` | `strftime('%d/%m/%Y', f)` |
| Concatenar | `CONCAT(a, b)` | `CONCAT(a, b)` | `CONCAT(a, b)` (Ragnos la agrega si falta) o `a \|\| b` |
| Valor si es nulo | `IFNULL(a, b)` | `COALESCE(a, b)` | `IFNULL(a, b)` o `COALESCE(a, b)` |

Lo más portable es `COALESCE`, `CONCAT`, `CASE`, `ROUND`, `SUM`, `COUNT` y `TRIM`, que funcionan en los tres.

!!! warning "Restar meses a fin de mes"

    `date('2005-05-31', '-3 months')` da **3 de marzo** en SQLite, porque calcula "31 de febrero" y lo recorre. MySQL y PostgreSQL dan **28 de febrero**. Si el resultado importa, recorta al último día del mes. El tablero de la demo lo hace así en `app/Models/Dashboard.php` (método `mesesAntes()`).

Cuando una consulta necesita una función distinta en cada motor, pregunta por el motor y arma la expresión, como hace el tablero de la demo:

```php
private function anio(string $col): string
{
    return match ($this->db->getPlatform()) {
        'Postgre' => "CAST(EXTRACT(YEAR FROM {$col}) AS INTEGER)",
        'SQLite3' => "CAST(strftime('%Y', {$col}) AS INTEGER)",
        default   => "YEAR({$col})",   // MySQL/MariaDB
    };
}
```

## 11. Respaldos

Respaldar una base SQLite es copiar un archivo, con un cuidado: **no copies `ragnos.db` mientras alguien escribe**, porque los cambios recientes pueden estar todavía en `ragnos.db-wal`.

Formas seguras:

```bash
# 1. Desde SQL (SQLite 3.27+): genera una copia completa y consistente
sqlite3 writable/ragnos.db "VACUUM INTO 'respaldos/ragnos-2026-12-04.db'"

# 2. Con el comando de respaldo del cliente sqlite3
sqlite3 writable/ragnos.db ".backup 'respaldos/ragnos-2026-12-04.db'"

# 3. Con la aplicación detenida: copiar el .db (y el -wal, si existe)
```

`VACUUM INTO` también funciona desde PHP o desde cualquier herramienta que ejecute SQL sobre el archivo. Guarda los respaldos **fuera de `public/`**. Para restaurar, detén la aplicación, **borra `ragnos.db-wal` y `ragnos.db-shm`** y reemplaza el archivo: si se quedan los anteriores, SQLite los aplica sobre la base restaurada y la daña. Para respaldar también los archivos subidos y el `.env`, sigue [Respaldos y recuperación](respaldos.md).

## 12. Herramientas para administrar la base

!!! success "Recomendado: PyroStudio, del mismo autor de Ragnos"

    [**PyroStudio**](https://github.com/cgarciagl/PyroStudio), el cliente de escritorio del autor de Ragnos, abre bases **SQLite** además de MariaDB, MySQL, PostgreSQL, Oracle, Firebird y SQL Server: usas la misma herramienta con cualquiera de los motores de Ragnos. En tu equipo, abre directamente `writable/ragnos.db`.

    Para una base SQLite que está en un **servidor**, PyroStudio trae un túnel HTTP propio para este motor: sube `tunnel/pyro_tunnel_sqlite.php` junto a tu aplicación y administras el archivo por HTTPS, sin descargarlo. Descárgalo desde [Releases](https://github.com/cgarciagl/PyroStudio/releases) y consulta la [guía de PyroStudio](../herramientas/pyrostudio.md).

```
PyroStudio ──POST: token + dbfile=/ruta/writable/ragnos.db──► pyro_tunnel_sqlite.php
                                                                │
                              ¿token válido?  ¿la ruta está dentro de
                              PYRO_TUNNEL_SQLITE_DIR (si se definió)?
                                                                │
                                         new SQLite3(ruta, READWRITE)
```

- **Extensión:** usa la extensión `sqlite3` de PHP, la misma que usa Ragnos. A diferencia del túnel de PostgreSQL, no necesitas nada más en el servidor. Si falta, el túnel responde *The PHP SQLite3 extension is not available on this server.*
- **Ruta del archivo:** no se configura en el servidor. La escribes en PyroStudio, en la conexión, y viaja en cada petición (campo `dbfile`). Usa la ruta absoluta del archivo en el servidor, por ejemplo `/home/usuario/mi-app/writable/ragnos.db`.
- **El archivo debe existir:** el túnel lo abre en modo lectura y escritura y nunca crea uno vacío. Si la ruta está mal escrita, recibes un error en lugar de una base vacía.
- **Limita la carpeta:** define la variable de entorno `PYRO_TUNNEL_SQLITE_DIR` con la carpeta `writable/` de tu aplicación. Así el túnel solo acepta archivos dentro de ella (se compara con `realpath`) y nadie con el token puede abrir otro archivo del servidor.
- **Token:** igual que el túnel de MySQL, exige `PYRO_TUNNEL_TOKEN` (o la variable `$tunnelToken` del archivo) de al menos 16 caracteres. Como con cualquier túnel, retíralo del servidor cuando no lo uses.

Otras opciones:

- **DB Browser for SQLite**: gratuito y multiplataforma, pensado solo para SQLite.
- **sqlite3**: la consola oficial; útil para scripts y servidores.
- **DBeaver**: gratuito, sirve para los seis motores de Ragnos.

## 13. Cuando la aplicación crezca: pasar a MySQL o PostgreSQL

Ragnos no migra datos entre motores, pero tu código casi no cambia: la misma aplicación corre en los seis motores. El camino:

1. Crea la base nueva con los scripts de ese motor (`sampledatabase/ragnos_base.sql` o `sampledatabase/postgresql/ragnos_base.sql`) y las tablas de tu sistema.
2. Copia los datos. Para PostgreSQL, [pgloader](https://pgloader.io/) lee SQLite directamente (`pgloader sqlite:///ruta/ragnos.db postgresql://...`). Para MySQL, exporta cada tabla a CSV (PyroStudio, DB Browser o `sqlite3 -csv`) e impórtala.
3. Cambia el `.env` al nuevo motor.
4. Revisa tu propio SQL: funciones de fecha (sección 10) y, en PostgreSQL, la [regla de los nombres](postgresql.md#7-la-regla-de-los-nombres).

Si desde el principio escribes los nombres entre acentos graves y usas funciones portables, el cambio se reduce a los pasos 1 a 3.

## 14. Solución de problemas

| Mensaje | Causa | Solución |
| :-- | :-- | :-- |
| *Class "SQLite3" not found* | La extensión `sqlite3` no está activa | Actívala (sección 2) y reinicia el servidor web. |
| *unable to open database file* | La carpeta no existe o el servidor web no puede escribir en ella | Revisa la ruta de `database` y los permisos de `writable/` (sección 7). |
| *attempt to write a readonly database* | El archivo o su carpeta son de otro usuario | Da permiso de escritura al usuario del servidor web sobre el archivo **y** la carpeta. |
| *no such table: gen_usuarios* | No creaste la base, o el `.env` apunta a otro archivo (SQLite crea uno vacío si no existe) | `php spark ragnos:sqlite` y revisa `database` en el `.env`. |
| *database is locked* | Otra escritura tardó más que `busyTimeout`, o un programa tiene el archivo abierto con una transacción pendiente | Pon `busyTimeout = 5000`, cierra la transacción en la otra herramienta. Si es frecuente, ver sección 8. |
| *FOREIGN KEY constraint failed* | El registro apunta a otro que no existe, o intentas borrar uno que otros usan | Revisa los datos; con `foreignKeys = true` SQLite lo impide, como MySQL y PostgreSQL. |
| *no such function: YEAR* (o `MONTH`, `MONTHNAME`, `DATE_FORMAT`, `NOW`) | Función propia de MySQL en tu SQL | Usa la forma de SQLite o una rama por motor (sección 10). |
| *Invalid session database handler ... Only "MySQLi" and "Postgre" are supported* | Configuraste sesiones en base de datos | Deja `FileHandler` en `app/Config/Session.php` (sección 5). |
| *The PHP SQLite3 extension is not available on this server.* (PyroStudio) | El túnel no encuentra la extensión `sqlite3` en el servidor | Actívala, igual que para Ragnos (sección 2). |
| *Ya existe ... / Already exists* al correr `ragnos:sqlite` | El archivo ya está creado | Contesta `s` a la pregunta o usa `--force` (borra los datos). |
| Un filtro de fecha no trae nada | Fechas guardadas en otro formato (`04/12/2026`) | Guárdalas como `AAAA-MM-DD`; los campos `date` de Ragnos ya lo hacen. |

Si el error no está en la tabla, revisa `writable/logs/`: CodeIgniter guarda ahí la consulta completa que falló.

## 15. Pruebas

La suite de Ragnos corre por defecto con **SQLite en memoria**, así que cada cambio al framework ya se prueba en este motor:

```bash
vendor/bin/phpunit --no-coverage
```

Además, en el CI de Ragnos cada cambio crea la base con `php spark ragnos:sqlite --demo` y recorre la demo en el navegador sobre SQLite (tablero, catálogos, búsquedas, formularios y reportes).

## 16. Lo que Ragnos no hace por ti

Para que no haya sorpresas:

- **No convierte SQLite en un servidor:** las escrituras siguen yendo de una en una (sección 1).
- **No traduce funciones** de MySQL a SQLite, salvo `CONCAT()`/`CONCAT_WS()` cuando faltan (sección 10).
- **No migra datos** entre motores (sección 13).
- **No cifra el archivo:** protégelo con los permisos del sistema y mantenlo fuera de `public/`.
- **No respalda por ti** (sección 11).

Todo lo demás (grillas, búsquedas, formularios, validaciones, reportes, API, auditoría, maestro-detalle y generadores `ragnos:make`) funciona igual que con los otros motores.
