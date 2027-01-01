# PyroStudio: el compañero de Ragnos

[**PyroStudio**](https://github.com/cgarciagl/PyroStudio) es el cliente de bases de datos de escritorio creado por el mismo autor de Ragnos. Ragnos genera la aplicación; PyroStudio te deja ver y cuidar la base que hay detrás, desde tu equipo de desarrollo hasta el servidor de producción.

Juntos son el comienzo de un **ecosistema de desarrollo** del mismo autor: Ragnos para construir la aplicación y PyroStudio para diseñar, consultar, proteger y desplegar su base de datos. Hoy son dos proyectos independientes que se usan de la mano, y la idea es que se integren cada vez más.

Es software libre (licencia MIT), nativo y ligero: está hecho con Tauri v2 (Rust) y React, sin Electron ni Java, y funciona en Windows, macOS y Linux. Su interfaz está en español, inglés y portugués.

![Editor SQL de PyroStudio con los resultados de una consulta](img/editor-sql.png)

## 1. Por qué encaja con Ragnos

```
   Tu equipo                                 Servidor (hosting compartido)

   PyroStudio ───── HTTPS ─────────────────► public/pyro_tunnel.php
       │                                          │  solo localhost (por defecto)
       │ TCP directo / SSH                        ▼
       ▼                                     MariaDB / MySQL de tu app Ragnos
   MariaDB local (desarrollo)
```

- **Los mismos motores que Ragnos.** MariaDB, MySQL, SQLite, **PostgreSQL**, **Oracle**, **Firebird** y **SQL Server**.
- **Producción sin abrir puertos.** En un hosting compartido el puerto de MySQL casi nunca está abierto. PyroStudio se conecta mediante un **túnel HTTP en PHP**: subes un archivo junto a tu aplicación y administras la base por HTTPS.
- **Cuida la base de producción.** Su **Modo Seguro** intercepta sentencias destructivas, y las conexiones marcadas como *Producción* muestran alertas reforzadas.
- **Respaldos en dos clics.** Útil para cargar los scripts de Ragnos y para respaldar antes de cada despliegue.

## 2. Motores y formas de conexión

| Motor | Conexión directa | Túnel SSH | Túnel HTTP (PHP) |
| :--- | :--- | :--- | :--- |
| MariaDB / MySQL | Sí (TCP) | Sí | `tunnel/pyro_tunnel.php` (extensión `mysqli`) |
| SQLite | Sí (archivo local) | No aplica | `tunnel/pyro_tunnel_sqlite.php` (extensión `sqlite3`) |
| PostgreSQL | Sí (TCP) | Sí | `tunnel/pyro_tunnel_pgsql.php` (extensión `pgsql`) |
| Oracle | Sí (TCP) | Sí | `tunnel/pyro_tunnel_oci.php` (extensión `oci8`) |
| Firebird | Sí (TCP) | Sí | `tunnel/pyro_tunnel_fb.php` (extensión `pdo_firebird`) |
| SQL Server | Sí (TCP) | Sí | `tunnel/pyro_tunnel_mssql.php` |

- **Conexión directa:** host, puerto, usuario, contraseña y base. Es la que usas en desarrollo, contra tu MariaDB local o contra `writable/ragnos.db` si trabajas con SQLite.
- **Túnel SSH:** reenvía el puerto a través de un servidor SSH usando el OpenSSH instalado en tu sistema.
- **Túnel HTTP:** para servidores a los que solo llegas por web. Lo vemos en la sección 4.

**Oracle.** PyroStudio también se conecta a Oracle, directo o por su túnel `pyro_tunnel_oci.php`, así que administras con la misma herramienta las bases de Ragnos en esos motores, incluidos los esquemas de sistemas que ya existen. Lo que Ragnos necesita de su lado (Instant Client, `oci8`, `.env`) está en [Ragnos con Oracle](../avanzado/oracle.md).

**Firebird.** PyroStudio también se conecta a Firebird 4.0 y 5.0 (dialecto 3), directo, por SSH o por su túnel HTTP `tunnel/pyro_tunnel_fb.php`. La conexión directa no necesita `fbclient`, y los respaldos usan `gbak`. Lo que Ragnos necesita de su lado (`pdo_firebird`, base en `UTF8`, `.env`) está en [Ragnos con Firebird](../avanzado/firebird.md).

**SQL Server.** PyroStudio también se conecta a SQL Server, directo o por su túnel HTTP `tunnel/pyro_tunnel_mssql.php`. Lo que Ragnos necesita de su lado (`sqlsrv`, ODBC Driver 17/18, `.env`) está en [Ragnos con SQL Server](../avanzado/sqlserver.md).

Versiones de motor que PyroStudio declara compatibles: MariaDB 10.3 o superior, MySQL 5.7 o superior, PostgreSQL 13 o superior, Oracle 12.2 o superior, Firebird 4.0 y 5.0, y archivos SQLite 3 (`.db`, `.sqlite`, `.sqlite3`, `.db3`).

## 3. Instalación

Descarga el instalador de tu sistema desde [Releases](https://github.com/cgarciagl/PyroStudio/releases):

- **Windows 10 (1809+) y 11:** instalador `.exe`, instalador `.msi` o ejecutable portable. Requiere Microsoft Edge WebView2, que ya viene en Windows 11 y casi siempre en Windows 10; los instaladores lo agregan si falta.
- **macOS 11 o superior:** `.dmg` universal (Apple Silicon e Intel).
- **Linux:** `AppImage` o `.deb` (necesita WebKitGTK 4.1).

!!! warning "Primera ejecución: binarios sin firma comercial"

    Los binarios se generan en GitHub Actions sin certificado comercial de firma, así que el sistema puede advertirte la primera vez.

    - **macOS:** si dice que la app «está dañada», ejecuta `xattr -cr "/Applications/Pyro Studio.app"` o usa *Ajustes del Sistema → Privacidad y seguridad → Abrir de todas formas*.
    - **Windows:** en SmartScreen pulsa *Más información → Ejecutar de todas formas*.
    - **Linux:** a la AppImage solo hay que darle permiso de ejecución (`chmod +x`).

¿Quieres verlo antes de conectar tu base? En la pantalla de inicio, el botón **Probar la demo** crea una base SQLite de ejemplo (una tienda) en la carpeta de datos de la app.

## 4. Administrar la base de producción con el túnel HTTP

El túnel es un único archivo PHP que se ejecuta en tu servidor, junto a tu aplicación Ragnos. PyroStudio le envía las consultas por HTTPS y el script las ejecuta contra la base local del servidor.

```
PyroStudio ── HTTPS + token ──► https://tu-dominio/pyro_tunnel.php
                                    │ ¿token válido? ¿host y puerto permitidos?
                                    ▼
                               mysqli ──► MariaDB/MySQL (localhost:3306)
```

### Paso a paso (MariaDB / MySQL)

1. **Obtén el script.** En PyroStudio abre *Configuración* (`Ctrl+,`) → *Túnel HTTP* → *Scripts PHP para tu servidor* y pulsa *Guardar…* junto a `pyro_tunnel.php`. Guarda la versión incluida en tu PyroStudio y te deja escribir el token dentro del archivo. También está en la carpeta `tunnel/` del repositorio, y el formulario de conexión tiene un botón *Guardar script*.
2. **Define el token.** El túnel rechaza todo si no tiene un token de al menos 16 caracteres. Pulsa *Generar token* en la conexión y ponlo en el servidor de una de dos formas: dentro del archivo (`$tunnelToken = '...';`, lo que hace el paso anterior) o como variable de entorno `PYRO_TUNNEL_TOKEN` del servidor web.
3. **Súbelo a la carpeta pública** de tu aplicación (`public/`, o el nombre que use tu hosting). El `.htaccess` de Ragnos sirve directamente los archivos que existen, así que la URL queda como `https://tu-dominio/pyro_tunnel.php`.
4. **Crea la conexión** en PyroStudio: tipo *Túnel HTTP*, la URL del script, el token, y el usuario y la contraseña de MySQL de tu aplicación (los mismos de tu `.env`). Márcala con el entorno *Producción*.
5. **Prueba y conecta.** La contraseña se guarda cifrada (AES-256-GCM) en tu equipo, nunca en texto plano.

!!! warning "El `.env` de Ragnos no configura el túnel"

    El túnel es un script independiente: no arranca CodeIgniter, así que no lee el `.env` de tu aplicación. Por eso el token va dentro del archivo o en una variable de entorno real del servidor (por ejemplo, la que configures en el panel de tu hosting).

### Seguridad por defecto

- **Token obligatorio.** Sin token válido, ninguna petición pasa. Tras 5 tokens incorrectos desde una IP en 5 minutos, la bloquea temporalmente (HTTP 429).
- **Solo `localhost` por defecto**, que es justo el caso de un hosting compartido. Si la base está en otro servidor, agrégalo a `PYRO_TUNNEL_ALLOWED_DB_HOSTS`. Solo se permiten los puertos 3306 y 3307 salvo que definas `PYRO_TUNNEL_ALLOWED_DB_PORTS`.
- **Usa HTTPS** y **retira el archivo** del servidor cuando no lo necesites.

La tabla completa de variables `PYRO_TUNNEL_*` está en el [SECURITY.md de PyroStudio](https://github.com/cgarciagl/PyroStudio/blob/main/SECURITY.md).

### SQLite, PostgreSQL y Oracle

- **SQLite:** sube `tunnel/pyro_tunnel_sqlite.php`. Usa la misma extensión `sqlite3` que Ragnos; la ruta absoluta del archivo la escribes en la conexión y el archivo debe existir (el túnel nunca crea uno vacío). Con `PYRO_TUNNEL_SQLITE_DIR` limitas los archivos a la carpeta `writable/`. Detalles en [Ragnos con SQLite](../avanzado/sqlite.md).
- **PostgreSQL:** sube `tunnel/pyro_tunnel_pgsql.php`. Usa la extensión nativa `pgsql` de PHP, la misma que usa Ragnos, así que no necesitas activar nada más. Detalles en [Ragnos con PostgreSQL](../avanzado/postgresql.md).
- **Oracle:** sube `tunnel/pyro_tunnel_oci.php`. Usa la extensión `oci8` de PHP, la misma que usa Ragnos, así que si tu aplicación ya funciona en el servidor no necesitas instalar nada más. Tiene las mismas protecciones que `pyro_tunnel.php` (token de al menos 16 caracteres, solo `localhost` por defecto, bloqueo de IP tras fallos repetidos) y responde en el mismo formato. Por defecto solo permite el puerto 1521, el habitual de Oracle; como la base de Oracle casi nunca está en el mismo servidor, agrega su host a `PYRO_TUNNEL_ALLOWED_DB_HOSTS`. Detalles en [Ragnos con Oracle](../avanzado/oracle.md).
- **Firebird:** sube `tunnel/pyro_tunnel_fb.php`. Usa la extensión `pdo_firebird`, la misma que usa Ragnos, y tiene las mismas protecciones que los otros túneles. Por defecto solo permite el puerto 3050, el habitual de Firebird. Detalles en [Ragnos con Firebird](../avanzado/firebird.md).
- **SQL Server:** sube `tunnel/pyro_tunnel_mssql.php`. Sigue el mismo esquema de token y protecciones que los demás túneles HTTP de PyroStudio para administrar instancias de SQL Server detrás de un firewall (puerto 1433). Detalles de configuración en [Ragnos con SQL Server](../avanzado/sqlserver.md).

## 5. Modo Seguro y entorno de producción

![Modo Seguro de PyroStudio deteniendo un DELETE sin WHERE](img/modo-seguro.png)

El Modo Seguro analiza cada sentencia antes de enviarla. Detecta `DELETE` o `UPDATE` sin `WHERE`, `DROP`, `TRUNCATE` y sentencias destructivas escondidas tras un punto y coma; calcula cuántas filas afectaría y te pide confirmación explícita. En una conexión marcada como *Producción* la interfaz refuerza las alertas.

Es una red de seguridad contra despistes, no un sustituto de los permisos: el usuario de base de datos de tu aplicación debe tener solo los privilegios que necesita (ver [Despliegue](../avanzado/despliegue.md)).

## 6. Genera tus datasets desde PyroStudio

Es el punto donde las dos herramientas se dan la mano. En PyroStudio, un clic derecho sobre cualquier tabla abre **Generar dataset Ragnos...**: PyroStudio lee la tabla y escribe una *spec de dataset* (un archivo JSON), y Ragnos la convierte en el controlador con `php spark ragnos:make --from-spec`. Funciona con MariaDB/MySQL, PostgreSQL y SQLite, por conexión directa, SSH o túnel HTTP.

PyroStudio nunca escribe PHP: solo describe el dataset. Por eso el controlador siempre sale con las convenciones de la versión de Ragnos que tienes instalada, y el archivo JSON nunca lleva datos de la conexión (host, usuario, contraseña ni túnel).

![Menú contextual de una tabla en PyroStudio con la opción Generar dataset Ragnos](img/ragnos-dataset-menu.jpg)

El diálogo se abre ya lleno a partir del esquema de la tabla, con la misma traducción de columnas que usa `ragnos:make` (ver [Mapeo inteligente de tipos](../fundamentos/plantilla.md#mapeo-inteligente-de-tipos)). Ajustas lo que quieras:

- **Dataset:** ruta del controlador (por ejemplo `Tienda/Productos`), título y clave primaria.
- **Campos del formulario:** qué columnas entran, con su etiqueta, tipo y reglas de CodeIgniter. Las llaves foráneas se vuelven una *búsqueda* (`addSearch()`), y puedes indicar el dataset de la otra tabla (`Tienda/Lineas`).
- **Grilla, orden inicial, permisos y menú:** las columnas de la tabla, el campo de orden, quién puede insertar, editar, borrar o importar, y una entrada opcional en el menú.

![Diálogo Generar dataset Ragnos con los campos de products](img/ragnos-dataset-dialogo.jpg)

Mientras editas, PyroStudio valida la spec contra el JSON Schema de Ragnos. Cada problema aparece con su ruta (`controller`, `fields[2].rules`) y no puedes guardar ni copiar hasta que la spec es válida, así que a Ragnos solo llegan archivos correctos.

![Errores de validación con su ruta en la spec](img/ragnos-dataset-validacion.jpg)

Cuando está lista, pulsa **Guardar .json** (o **Copiar JSON**) y ejecuta en la carpeta de tu proyecto el comando que te muestra el diálogo:

```bash
php spark ragnos:make --from-spec=productos.json --dry-run   # valida y muestra el PHP sin escribir nada
php spark ragnos:make --from-spec=productos.json             # crea el controlador (y la entrada del menú)
```

Si eliges en el diálogo la carpeta de tu proyecto Ragnos (la que tiene `spark`), **Vista previa** ejecuta el comando con `--dry-run` y **Crear** lo ejecuta de verdad, sin salir de PyroStudio. Necesitas PHP instalado.

![El dataset Productos generado, funcionando en Ragnos](img/ragnos-dataset-resultado.jpg)

Lo comprobamos con todas las tablas de la demo `classicmodels`: cada spec que genera PyroStudio pasa la validación de Ragnos y produce un dataset que lista, abre y guarda registros. El formato de la spec está documentado en [Desde una spec JSON](../fundamentos/plantilla.md#4-desde-una-spec-json-from-spec) y en la [guía de PyroStudio](https://github.com/cgarciagl/PyroStudio/blob/main/docs/RAGNOS.es.md).

## 7. Flujos de trabajo con Ragnos

**Cargar los scripts de Ragnos.** Crea la base vacía, elígela en el explorador → *Herramientas* → *Respaldar / restaurar* → pestaña *Restaurar* → *Base existente*, y elige primero `sampledatabase/ragnos_base.sql` y después `sampledatabase/demo_classicmodels.sql` (ver [Instalación](../fundamentos/instalacion.md)).

**Respaldar antes de desplegar.** Con la conexión de producción abierta, usa *Respaldar / restaurar* → *Respaldar* para obtener un volcado `.sql` antes de ejecutar `php spark migrate`.

**Entender la estructura.** El *Diagrama ER* dibuja las tablas y relaciones de la base, útil para decidir los campos de búsqueda y las relaciones de tus datasets.

**Diagnosticar consultas lentas.** El plan *EXPLAIN* visual y el *Asesor de índices* te ayudan con los catálogos grandes; el asesor solo propone el `ALTER TABLE`, nunca lo ejecuta solo.

**Pasar datos entre motores.** El asistente de *Migración y transferencia* copia tablas y datos entre conexiones, con traducción de tipos entre MariaDB/MySQL y SQLite.

## 8. Otras funciones

- Cuadrícula de datos con edición en línea, filtros y exportación e importación con Excel.
- Editor SQL con historial, consultas guardadas, autocompletado y gráficas a partir de los resultados.
- Diseño de tablas con vista previa del DDL.
- Paleta de comandos (`Ctrl+P`) y búsqueda en el esquema (`Ctrl+K`).
- En MariaDB/MySQL: panel de control con métricas del servidor en vivo, inspector de bloqueos, visor del `slow_log`, diferencias de esquema y comparación de datos entre tablas.
- Asistentes de IA opcionales (Gemini, OpenAI, Anthropic, OpenRouter, Ollama o un endpoint compatible), con un *Modo Privado* que los restringe a modelos locales.

Algunas funciones dependen del motor: en SQLite no hay usuarios, rutinas ni lista de procesos, y la interfaz oculta lo que el motor no admite. La lista completa y actualizada está en el [README de PyroStudio](https://github.com/cgarciagl/PyroStudio/blob/main/README.es.md).
