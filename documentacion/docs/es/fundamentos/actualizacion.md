# Actualizar Ragnos a una versión nueva

El núcleo de Ragnos viaja **dentro de tu proyecto** (`src/` y `public/assets/`), no en `vendor/`. Por eso `composer update` actualiza CodeIgniter y las demás dependencias, pero **no** Ragnos. Actualizar Ragnos es un paso deliberado, y esta guía lo describe.

## Qué es de Ragnos y qué es tuyo

| Archivos | De quién son | Al actualizar |
| :--- | :--- | :--- |
| `src/` | Ragnos | Se reemplaza completa |
| `public/assets/` (salvo `js/custom.js` y `css/custom.css`) | Ragnos | Se reemplaza |
| `public/assets/js/custom.js` y `css/custom.css` | Tuyos | No se tocan |
| Tus controladores, vistas y modelos en `app/` | Tuyos | No se tocan |
| `app/Config/` (`Filters.php`, `Security.php`, `Routes.php`, `RagnosConfig.php`, `RagnosMenu.php`...), `app/Libraries/Passwords.php`, `app/Libraries/MenuBuilder.php`, `app/Services/Admin_aut.php`, `app/Controllers/Admin.php`, `Usuarios.php`, `Gruposdeusuarios.php`, `Searchusuarios.php`, `app/Views/template/`, `app/Views/admin/` (`login.php`, `inicio.php`, `perfil.php`, `busqueda.php`...), `app/Commands/`, `app/Language/*/Ragnos.php`, `app/Language/*/Admin.php` | Vienen con Ragnos pero viven en tu `app/` | Se comparan y los cambios nuevos se llevan a mano |
| Demo Classicmodels: `app/Controllers/Tienda/`, `app/Views/tienda/`, `app/Views/admin/dashboard.php` y `ventas_por_pais.php`, `app/Models/Dashboard.php`, `app/Controllers/Proceso.php`, `app/Language/*/Demo.php` | Ragnos (demo) | Si conservas la demo, se reemplazan; si no la usas, puedes borrarlos |
| `app/Database/Migrations/` | Ragnos | Se copian las nuevas y se ejecutan |
| `ai/ragnos-guide.md`, `.cursor/rules/ragnos.mdc`, `.github/copilot-instructions.md` ([asistentes de IA](../herramientas/asistentes_ia.md)) | Ragnos | Se reemplazan |
| `AGENTS.md`, `CLAUDE.md` | Ambos | Se reemplazan; si agregaste reglas propias, vuelve a ponerlas al final |
| `composer.json` | Ambos | Se compara la sección `require` |
| `tests/` | Ragnos (pruebas del framework y de la demo) | Se reemplaza si corres PHPUnit; conserva tus pruebas propias |

## Procedimiento

1. **Respalda**: *commit* de todo el proyecto en Git y copia de la base de datos.
2. **Lee las notas de la versión** en [GitHub Releases](https://github.com/cgarciagl/Ragnos/releases): indican qué archivos de `app/` cambiaron y si hay migraciones.
3. **Descarga la versión nueva en otra carpeta** (nunca encima de tu proyecto):

    ```bash
    composer create-project --no-dev cgarciagl/ragnos:^2.0 /tmp/ragnos-nuevo
    ```

    Pon la versión a la que actualizas (aquí, `^2.0`): sin ella, Composer baja la última publicada en Packagist, que puede no ser la que buscas. En Windows usa otra carpeta, por ejemplo `C:\temp\ragnos-nuevo`.

    O descomprime el ZIP de la versión en otra carpeta.

4. **Reemplaza el núcleo** desde la raíz de tu proyecto:

    ```bash
    rsync -a --delete /tmp/ragnos-nuevo/src/ src/
    rsync -a --exclude js/custom.js --exclude css/custom.css \
          /tmp/ragnos-nuevo/public/assets/ public/assets/
    ```

    En Windows, copia las carpetas con el Explorador sin sobrescribir `custom.js` ni `custom.css`.

5. **Compara los archivos compartidos** y lleva solo los cambios nuevos:

    ```bash
    git diff --no-index app/Config /tmp/ragnos-nuevo/app/Config
    ```

    Repite con el resto de la tabla y copia las migraciones que no tengas.

6. **Dependencias**: si cambió la sección `require` del `composer.json`, cópiala y ejecuta `composer update`.
7. **Base de datos**: `php spark migrate`.
8. **Prueba**: `php spark ragnos:doctor` (revisa `.env`, base de datos, permisos de `writable/` y migraciones pendientes) y un recorrido por las pantallas críticas, buscando textos que aparezcan como clave (`Admin.menu_home`, `Ragnos.Ragnos_...`) en lugar del texto. Si quieres correr las pruebas, instala las dependencias de desarrollo (`composer install`, sin `--no-dev`), copia `tests/` de la versión nueva y ejecuta `vendor/bin/phpunit`. Después, *commit* y despliegue ([Despliegue](../avanzado/despliegue.md)).

## Notas por versión

### De 1.1 a 2.0

La versión 1.2 no se publicó por separado: todo lo que traía viene en la 2.0.

- **CSRF y cabeceras seguras activos por defecto.** Lleva a tu `app/Config/Filters.php` el alias `'csrf' => \Ragnos\Filters\RagnosCsrf::class`, `'csrf' => ['except' => ['admin/login']]` en `globals['before']` y `'secureheaders'` en `globals['after']`; en `app/Config/Security.php`, `$regenerate = false` y `$expires = 0`. Si tienes `fetch()` propios con `POST`, agrega `Ragnos.Http.csrfHeaders()`. Detalles en [Configuración](configuracion.md#seguridad-csrf-y-cabeceras-seguras).
- Soporte para PostgreSQL, SQLite, Oracle, Firebird y SQL Server (comandos `ragnos:sqlite`, `ragnos:oracle`, `ragnos:firebird` y `ragnos:sqlserver`, en `app/Commands/`).
- Nuevo tipo de campo `multiselect`.
- **Base de datos**: `php spark migrate` agrega las columnas de la verificación en dos pasos y las tablas `gen_permisos` (permisos editables) y `gen_filtros` (filtros guardados de la grilla) (las migraciones no fallan si ya existen).
- **Textos de administración**: copia completo `app/Language/{es,en}/Admin.php` (o agrega todas las claves que te falten; son más de 160). El menú, la barra superior, el login, el inicio, el perfil y las pantallas nuevas de abajo toman de ahí sus textos: sin ellas, el menú muestra `Admin.menu_home` en todas las pantallas.
- **Interfaz traducible**: compara `Views/template/` (`template_lte.php`, `template_lte_simple.php`, `topbar.php`), `Views/admin/login.php`, `inicio.php`, `busqueda.php` y `Controllers/Searchusuarios.php`: ahora usan las claves de `Admin.php` y el idioma de la interfaz.
- **Permisos editables por grupo**: para la pantalla *Permisos por dataset*, copia `Controllers/Gruposdeusuarios.php`, `Views/admin/permisos.php` y las claves `perm_*` de `Language/{es,en}/Admin.php`. Con CodeIgniter Shield, copia además `Controllers/Permisos.php`, `Views/admin/permisos_shield.php` y `$shieldAdminGroups` de `Config/RagnosConfig.php`.
- **Textos nuevos del framework**: lleva a tu `app/Language/{es,en}/Ragnos.php` las claves nuevas (filtros, importación, acciones masivas, grupos de campos, detalles). Si faltan, esas pantallas muestran la clave en lugar del texto.
- **Explorador de auditoría**: copia `Controllers/Auditoria.php`, `Views/admin/auditoria.php`, las claves `audit_*` de `Language/{es,en}/Admin.php` y la entrada *Auditoría* de `Libraries/MenuBuilder.php`.
- **Portugués**: copia `app/Language/pt/` y agrega `'pt'` a `$supportedLocales` en `app/Config/App.php`.
- **Verificación en dos pasos**: si quieres la pantalla y el login en dos pasos, lleva a tu `app/` los cambios de `Controllers/Admin.php` (login, `verificar()` y `tfa_*()`), `Views/admin/verificar.php`, la tarjeta de `Views/admin/perfil.php`, las claves `tfa_*` de `Language/{es,en}/Admin.php`, `$twoFactorRequiredGroups` en `Config/RagnosConfig.php` y, si quieres la acción para quitarla, `Controllers/Usuarios.php`. (`public/assets/js/qrcode.js` ya llega con el paso 4).
- **Comandos**: copia de la versión nueva `app/Commands/Doctor.php` (`ragnos:doctor`), `app/Commands/Mcp.php` (`ragnos:mcp`) y `app/Commands/MakeDataset.php` (llaves foráneas, `--menu` y `--from-spec`).
- **Menú declarativo**: copia `app/Config/RagnosMenu.php` y lleva a tu `app/Libraries/MenuBuilder.php` la lectura de esa configuración (si no lo personalizaste, reemplázalo). Si le habías agregado entradas propias, lo más simple es reemplazarlo y pasar tus entradas a `RagnosMenu.php` (con `parent` para meterlas en un desplegable).
- **Demo Classicmodels**: si la conservas, copia `Controllers/Tienda/` (incluye los nuevos `Tablero.php`, `ClientesOrdenes.php` y `ClientesPagos.php`), `Views/tienda/`, `Views/admin/dashboard.php` y `ventas_por_pais.php`, `Models/Dashboard.php`, `Controllers/Proceso.php`, `Language/{es,en}/Demo.php` y las entradas `clientesordenes` y `clientespagos` de `$Ragnos_openapi_controllers` en `Config/RagnosConfig.php`. El `MenuBuilder.php` nuevo toma de `Demo.php` los textos del menú de la demo y enlaza al tablero de ventas (`tienda/tablero`): sin esos archivos verás `Demo.menu_catalogs` y un error 404.
- **Si vas a cambiar de motor** (PostgreSQL, SQLite, Oracle, Firebird o SQL Server): lleva también `Libraries/Passwords.php`, las claves nuevas de `Config/Database.php` (`foreignKeys`, `busyTimeout`, `trustServerCertificate`) y la versión nueva de la migración `WidenPasswordColumn`.
- **Kit para asistentes de IA**: copia `ai/`, `AGENTS.md`, `CLAUDE.md`, `.cursor/rules/ragnos.mdc` y `.github/copilot-instructions.md` (si ya tienes un `AGENTS.md` propio, agrega tus reglas al final del nuevo).
- Novedades que no piden cambios, porque viven en `src/`: importar CSV/Excel (`setCanImport`), acciones masivas (`setBulkActions`, `addBulkAction`), permisos por grupo y acción (`setPermissions`) y tableros declarativos (`RDashboardController`).

