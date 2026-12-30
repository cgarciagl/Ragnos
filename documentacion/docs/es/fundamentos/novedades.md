# Novedades de Ragnos 2.0

Ragnos 2.0 es la versión más grande hasta ahora y se publica junto con **PyroStudio 2.0**. Incluye todo lo que se había preparado para la 1.2, que no se publicó por separado. Si vienes de la 1.1, la guía [Actualizar Ragnos](actualizacion.md#de-11-a-20) dice qué copiar a tu proyecto.

## Bases de datos

| Novedad | Qué te da | Dónde leer más |
|---|---|---|
| **PostgreSQL** | Ragnos funciona igual sobre PostgreSQL 15 o posterior, con scripts de instalación y demo propios. | [PostgreSQL](../avanzado/postgresql.md) |
| **SQLite** | Una base en un solo archivo, sin servidor: `php spark ragnos:sqlite` la crea con datos de ejemplo. | [SQLite](../avanzado/sqlite.md) |
| **Oracle** | Ragnos funciona sobre Oracle 19c o posterior, también sobre esquemas existentes (tablas de otro esquema, secuencias, triggers): `php spark ragnos:oracle` crea las tablas y la demo. | [Oracle](../avanzado/oracle.md) |
| **Firebird** | Ragnos funciona sobre Firebird 4.0 o posterior (driver propio sobre `pdo_firebird`), también sobre bases existentes en MAYÚSCULAS con generador + trigger: `php spark ragnos:firebird` crea las tablas y la demo. | [Firebird](../avanzado/firebird.md) |
| **SQL Server** | Ragnos funciona sobre Microsoft SQL Server 2017 o posterior (`Ragnos\Database\SQLSRV` sobre `sqlsrv`), también sobre bases existentes con esquemas propios, `IDENTITY` y `BIT`: `php spark ragnos:sqlserver` crea las tablas y la demo. | [SQL Server](../avanzado/sqlserver.md) |
| **Español, inglés y portugués** | La interfaz, la demo y los comandos siguen `app.defaultLocale`; con `ragnosconfig.locale = pt_BR` los importes se leen con coma decimal. | [Configuración](configuracion.md#idioma-de-la-interfaz) |
| **Accesibilidad y celular** | Los registros se eligen y abren solo con el teclado, los controles tienen nombre para lectores de pantalla y las pantallas caben en un celular. | [Accesibilidad](../frontend/accesibilidad.md) |
| **`ragnos:doctor`** | Revisa PHP, el `.env`, la conexión, las tablas, las migraciones y la contraseña de ejemplo, y dice cómo arreglar cada problema. | [Instalación](instalacion.md#si-algo-falla) |

## Desarrollo más rápido

| Novedad | Qué te da | Dónde leer más |
|---|---|---|
| **Generador con relaciones** | `ragnos:make` convierte las llaves foráneas en `addSearch`, los `TINYINT(1)` en switches y con `--menu` agrega la opción al menú. | [Generador CLI](plantilla.md) |
| **Menú declarativo** | El menú lateral se arma desde `app/Config/RagnosMenu.php`, sin tocar código. | [Personalización de la UI](../frontend/personalizacion_ui.md) |
| **`--from-spec`** | Genera un dataset desde una spec JSON; es lo que usa PyroStudio 2.0 para crear datasets con un clic derecho. | [Generador CLI](plantilla.md), [PyroStudio](../herramientas/pyrostudio.md) |
| **Campo `multiselect`** | Varias opciones de una lista fija en un solo campo. | [Campos](../datasets/campos.md) |

## Trabajo con muchos registros

| Novedad | Qué te da | Dónde leer más |
|---|---|---|
| **Importar CSV o Excel** | `setCanImport()` agrega un botón para subir un archivo, revisar las columnas y guardar todo o nada, con las validaciones y los hooks del dataset. Seis modos, los mismos de PyroStudio: agregar, actualizar, agregar o actualizar, agregar sin actualizar, borrar y copiar. | [Datasets](../datasets/datasets.md#importar-desde-csv-o-excel) |
| **Acciones masivas** | `setBulkActions()` y `addBulkAction()` permiten seleccionar filas y borrarlas, exportarlas o aplicarles una acción propia. | [Datasets](../datasets/datasets.md#acciones-masivas) |
| **Aviso de conflicto** | Si dos personas cambian el mismo campo de un registro, la segunda ve los dos valores y decide, en lugar de borrar sin saberlo el cambio de la primera. | [Datasets](../datasets/datasets.md#dos-personas-en-el-mismo-registro) |
| **Filtros de la grilla** | Un botón para combinar condiciones por campo y guardarlas como filtros personales que se aplican con un clic. | [Datasets](../datasets/datasets.md#filtros-de-la-grilla) |
| **Grupos de campos** | `setFieldGroups()` reparte un formulario largo en pestañas o secciones con título. | [Campos](../datasets/campos.md#grupos-de-campos-setfieldgroups) |
| **Maestro-detalle renovado** | Varios detalles por maestro (una pestaña cada uno), detalles anidados hasta tres niveles (`setMaxDetailDepth()`), formularios de detalle y búsquedas en un panel lateral con ruta de regreso al maestro, y el pie del formulario como primera pestaña *Resumen* (`setFooterTab()`). | [Maestro-detalle](../datasets/maestro-detalle.md#detalles-anidados-y-proteccion-contra-ciclos) |
| **Tableros declarativos** | `RDashboardController` arma un tablero con indicadores, gráficas y tablas a partir de consultas, sin escribir HTML ni JavaScript. | [Tableros](../frontend/tableros.md) |
| **Tablas grandes** | Los listados, las búsquedas y la importación se midieron con un millón de registros y se corrigió lo que salía lento; el reporte avanzado tiene un tope de filas configurable (`setReportLimit()`). | [Rendimiento](../avanzado/rendimiento.md) |
| **Muchas personas a la vez** | Se midió con hasta 200 personas simuladas y se corrigieron los choques: altas con el mismo número consecutivo, renglones simultáneos de una orden, reportes lentos que detenían las otras pestañas y consultas en caché que todos repetían al vencer (`releaseSession()` para tus propios reportes). | [Rendimiento](../avanzado/rendimiento.md#muchas-personas-al-mismo-tiempo) |

## Seguridad

| Novedad | Qué te da | Dónde leer más |
|---|---|---|
| **Permisos por grupo y acción** | `setPermissions()` decide qué grupo puede ver, crear, editar, borrar, importar o exportar en cada dataset, también en el modo API, y el administrador puede ajustarlo por grupo desde la pantalla de grupos, también con Shield. | [Datasets](../datasets/datasets.md#permisos-por-grupo-y-accion) |
| **Explorador de auditoría** | Administración > Auditoría: quién cambió qué y cuándo, con filtros y el antes/después de cada campo; un ícono discreto en cada ficha abre su historial. Los registros borrados se pueden [restaurar](../avanzado/auditlog.md#restaurar-un-registro-borrado) con un botón. | [Auditoría](../avanzado/auditlog.md#explorador-de-auditoria) |
| **Color de la interfaz** | `$Ragnos_theme_color` pinta la pantalla de entrada, los botones, los enlaces y las pestañas con el color de tu marca, también en el tema oscuro. | [Configuración](configuracion.md#color-de-la-interfaz) |
| **Campos fuera del reporte** | `'report' => false` en `addField()` quita un campo de los filtros, las agrupaciones y las columnas del reporte avanzado. | [Reportes](../avanzado/reportes_automaticos.md#que-campos-aparecen-como-filtro) |
| **Verificación en dos pasos** | Códigos TOTP con cualquier app autenticadora, códigos de respaldo, obligatoria por grupo y bloqueo tras 5 intentos fallidos. | [Autenticación](../avanzado/autenticacion_integrada.md#verificacion-en-dos-pasos-totp) |
| **Límite de intentos de contraseña** | El login web y el de la API se bloquean 15 minutos tras 5 fallos, sin que nadie pueda dejar fuera al dueño de la cuenta desde otra red. | [Autenticación](../avanzado/autenticacion_integrada.md#limite-de-intentos-de-contrasena) |
| **Archivos internos protegidos** | Un `.htaccess` en la raíz impide descargar el `.env` si Apache apunta al proyecto, y `ragnos:doctor` lo comprueba por HTTP. | [Configuración](configuracion.md#carpeta-publica-public) |
| **CSRF y cabeceras seguras** | Activas por defecto en los proyectos nuevos. | [Configuración](configuracion.md#seguridad-csrf-y-cabeceras-seguras) |

## Inteligencia artificial

| Novedad | Qué te da | Dónde leer más |
|---|---|---|
| **Kit para asistentes de IA** | Cada proyecto trae `AGENTS.md` y una guía de Ragnos que Claude Code, Cursor, Copilot y otros leen solos, para que generen código que sigue las reglas del framework. | [Asistentes de IA](../herramientas/asistentes_ia.md) |
| **Chat con IA integrado** | Tus usuarios preguntan por sus datos dentro de la aplicación, cada quien con sus permisos. Solo consulta y apagado de fábrica; con Claude, Gemini, OpenAI o un modelo en tu red. | [Chat](../herramientas/chat.md) |
| **Servidor MCP** | `php spark ragnos:mcp` deja que un asistente consulte (y, si lo permites, modifique) tus datasets con los permisos de un usuario. | [Servidor MCP](../herramientas/mcp.md) |
