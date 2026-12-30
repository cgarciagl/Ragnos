# Actualizar Ragnos a una versión nueva

El núcleo de Ragnos viaja **dentro de tu proyecto** (`src/` y `public/assets/`), no en `vendor/`. Por eso `composer update` actualiza CodeIgniter y las demás dependencias, pero **no** Ragnos. Actualizar Ragnos es un paso deliberado, y esta guía lo describe.

## Qué es de Ragnos y qué es tuyo

| Archivos | De quién son | Al actualizar |
| :--- | :--- | :--- |
| `src/` | Ragnos | Se reemplaza completa |
| `public/assets/` (salvo `js/custom.js` y `css/custom.css`) | Ragnos | Se reemplaza |
| `public/assets/js/custom.js` y `css/custom.css` | Tuyos (`custom.js` trae además funciones de la demo) | No se sobrescriben; el paso 5 fusiona lo nuevo |
| Tus controladores, vistas y modelos en `app/` | Tuyos | No se tocan |
| `app/Config/` (`Filters.php`, `Security.php`, `Routes.php`, `RagnosConfig.php`, `RagnosMenu.php`...), `app/Libraries/Passwords.php`, `app/Libraries/MenuBuilder.php`, `app/Services/Admin_aut.php`, `app/Controllers/Admin.php`, `Usuarios.php`, `Gruposdeusuarios.php`, `Searchusuarios.php`, `app/Views/template/`, `app/Views/admin/` (`login.php`, `inicio.php`, `perfil.php`, `busqueda.php`...), `app/Commands/`, `app/Language/*/Ragnos.php`, `app/Language/*/Admin.php` | Vienen con Ragnos pero viven en tu `app/` | Se fusionan: llegan los cambios nuevos y se conservan los tuyos (paso 5) |
| Demo Classicmodels: `app/Controllers/Tienda/`, `app/Views/tienda/`, `app/Views/admin/dashboard.php` y `ventas_por_pais.php`, `app/Models/Dashboard.php`, `app/Language/*/Demo.php` | Ragnos (demo) | Si conservas la demo, se fusionan; si la borraste, exclúyelos (paso 5) |
| `app/Database/Migrations/` | Ragnos | Las nuevas llegan en el paso 5 y se ejecutan en el 7 |
| `ai/ragnos-guide.md`, `.cursor/rules/ragnos.mdc`, `.github/copilot-instructions.md` ([asistentes de IA](../herramientas/asistentes_ia.md)) | Ragnos | Se reemplazan |
| `AGENTS.md`, `CLAUDE.md` | Ambos | Se reemplazan; si agregaste reglas propias, vuelve a ponerlas al final |
| `composer.json` | Tuyo, con las dependencias de Ragnos | No se fusiona; si Ragnos subió una versión mínima, la pones con `composer require` |
| `tests/` | Ragnos (pruebas del framework y de la demo) | Se reemplaza si corres PHPUnit; conserva tus pruebas propias |

## Procedimiento

Funciona igual desde la 1.0 y desde la 1.1. Para saber cuál tienes, mira `require` en tu `composer.json`: la 1.0 pide `"php": "^8.1"` y la 1.1, `"^8.2"`. Si vienes de la 1.0, lee también [Si vienes de la 1.0](#si-vienes-de-la-10).

!!! warning "En Windows, usa Git Bash"

    Ejecuta los comandos de esta guía en **Git Bash** (se instala con Git para Windows). En PowerShell y en `cmd`, Composer no recibe el `^`: `^4.7.7` se convierte en `4.7.7` y tu proyecto se queda fijo en esa versión, sin los parches de seguridad siguientes. La única diferencia es el paso 4, porque Git Bash no trae `rsync`: ahí tienes los comandos para Windows.

1. **Respalda**: *commit* de todo el proyecto en Git y copia de la base de datos y de los archivos subidos ([Respaldos y recuperación](../avanzado/respaldos.md)). El paso 5 necesita que no queden cambios sin *commit*.

    El paquete de la 1.1 no traía `.gitignore`. Si tu proyecto no tiene uno, créalo **antes** de ese *commit* para no guardar tus contraseñas ni `vendor/` con el de Ragnos:

    ```bash
    curl -o .gitignore https://raw.githubusercontent.com/cgarciagl/Ragnos/main/.gitignore
    ```

    Si ya tienes uno, agrégale `public/assets/uploads/*` y las demás carpetas donde tus usuarios suben archivos: así ni el *commit* ni la vuelta atrás los tocan.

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

    En Windows, desde PowerShell o `cmd`, en la raíz de tu proyecto:

    ```bat
    robocopy C:\temp\ragnos-nuevo\src src /MIR
    robocopy C:\temp\ragnos-nuevo\public\assets public\assets /E /XF custom.js custom.css
    ```

    `/MIR` borra de `src/` los archivos que ya no existen en la versión nueva; copiar con el Explorador los dejaría ahí. No uses `/MIR` en `public/assets`: borraría los archivos que subieron tus usuarios.

    Copia también el `.htaccess` de la raíz de la versión nueva. Si ya tenías uno propio, agrega sus reglas al tuyo.

5. **Fusiona los archivos compartidos.** Git puede aplicar a tu proyecto solo lo que cambió entre tu versión de Ragnos y la nueva, sin perder lo que tú modificaste.

    ![Fusión de tres vías: Git conserva tus cambios y agrega los de Ragnos](img/fusion_tres_vias.jpg)

    Pon en la primera línea la versión que tienes y en la segunda la nueva:

    ```bash
    git fetch --no-tags --depth 1 https://github.com/cgarciagl/Ragnos \
        refs/tags/v1.1.0:refs/ragnos/anterior \
        refs/tags/v2.0.0:refs/ragnos/nueva

    git diff --output=../ragnos.patch refs/ragnos/anterior refs/ragnos/nueva -- \
        app public/assets/js/custom.js public/assets/css/custom.css

    git apply --3way --whitespace=nowarn ../ragnos.patch
    ```

    Incluye las migraciones, los comandos, los idiomas y las pantallas nuevas. Donde tú y la versión nueva cambiaron las mismas líneas, Git deja un conflicto. Para verlos y resolverlos:

    ```bash
    git diff --name-only --diff-filter=U               # archivos con conflicto
    git checkout --theirs app/Libraries/MenuBuilder.php  # quedarte con el de Ragnos
    ```

    O abre el archivo y decide entre las marcas `<<<<<<<` y `>>>>>>>`: arriba está lo tuyo y abajo lo de Ragnos. Al terminar, `git add` de cada archivo resuelto. Los conflictos más comunes son `app/Libraries/MenuBuilder.php` (si agregaste entradas al menú) y `app/Views/admin/login.php` (si pusiste tu logo o tus textos).

    `--theirs` cambia **todo** el archivo por el de Ragnos. No lo uses en `app/Config/`: perderías tu configuración. Esos archivos resuélvelos a mano.

    Comprueba que no quede ninguna marca; este comando no debe mostrar nada:

    ```bash
    grep -rnE '^(<<<<<<<|>>>>>>>)' app public/assets/js/custom.js public/assets/css/custom.css
    ```

    !!! note "Si borraste archivos de Ragnos (por ejemplo, la demo)"

        `git apply` se detiene con `does not exist in index` y no cambia nada. Excluye esas rutas al final del `git diff` y repite:

        ```bash
        git diff --output=../ragnos.patch refs/ragnos/anterior refs/ragnos/nueva -- \
            app public/assets/js/custom.js public/assets/css/custom.css \
            ':!app/Controllers/Tienda' ':!app/Views/tienda'
        ```

    **Sin Git**, compara carpeta por carpeta con la versión nueva y lleva los cambios a mano, siguiendo las [notas por versión](#notas-por-version). Verás mezclados tus cambios y los de Ragnos:

    ```bash
    git diff --no-index app/Config /tmp/ragnos-nuevo/app/Config
    ```

    Repite con el resto de la tabla y copia las migraciones que no tengas.

6. **Dependencias**: de la 1.1 a la 2.0, el mínimo de CodeIgniter subió a la 4.7.7:

    ```bash
    composer require codeigniter4/framework:^4.7.7 -W
    composer update
    composer audit
    composer check-platform-reqs
    ```

    `composer update` pone al día las demás librerías y `composer audit` avisa si alguna tiene fallas de seguridad conocidas. No omitas estos dos: un proyecto instalado hace tiempo puede conservar versiones con fallas, como la de `symfony/yaml` que traía la 1.0.0. `composer check-platform-reqs` confirma que lo instalado funciona con tu versión de PHP: ejecútalo también en el servidor, porque el `composer.json` de Ragnos elige los paquetes como si tuvieras PHP 8.4.

    Las dos primeras órdenes instalan también PHPUnit y las demás herramientas de desarrollo, aunque tu proyecto no las tuviera. Si no las quieres (en un servidor, por ejemplo), usa `composer require codeigniter4/framework:^4.7.7 -W --update-no-dev` y `composer update --no-dev`.

    `composer.json` no va en la fusión del paso 5 a propósito: Composer reordena la lista cada vez que agregas un paquete (Shield, por ejemplo) y Git lo marca como conflicto. No lo reemplaces por el de Ragnos, porque perderías tus paquetes. Para ver qué cambió entre otras dos versiones: `git diff refs/ragnos/anterior refs/ragnos/nueva -- composer.json`.
7. **Base de datos**: `php spark migrate`.
8. **Prueba**: `php spark ragnos:doctor` (revisa `.env`, base de datos, permisos de `writable/` y migraciones pendientes) y un recorrido por las pantallas críticas, buscando textos que aparezcan como clave (`Admin.menu_home`, `Ragnos.Ragnos_...`) en lugar del texto. Si quieres correr las pruebas, instala las dependencias de desarrollo (`composer install`, sin `--no-dev`), copia `tests/` de la versión nueva y ejecuta `vendor/bin/phpunit`. Prueba también tus propios formularios, llamadas `POST` e integraciones. Después, *commit* y despliegue ([Despliegue](../avanzado/despliegue.md)).

## Volver a la versión anterior

**Antes del *commit* final**, desde la raíz del proyecto:

```bash
git reset --hard            # archivos como en el paso 1
git clean -fd app src       # quita los que agregó la versión nueva
composer install --no-dev   # regresa CodeIgniter a la versión de tu composer.lock
```

`git clean` borra también cualquier archivo tuyo sin *commit* en `app/` y `src/`. **No lo uses sobre `public/`**: ahí están los archivos que suben tus usuarios y los borraría. Los archivos nuevos que queden en `public/assets/` no estorban.

**Después del *commit***, deshazlo con otro, y Composer regresa las dependencias:

```bash
git revert --no-edit HEAD   # o el identificador del commit de la actualización
composer install --no-dev
```

En los dos casos, reinicia PHP (`php-fpm` o Apache): puede dar error 500 mientras conserve en memoria el código nuevo. Los clientes de la API tienen que iniciar sesión otra vez.

**La base de datos**, según lo que haya pasado desde la actualización:

- **Ya hay datos nuevos que quieres conservar**: déjala como está. Ragnos 1.1 funciona sobre una base migrada a la 2.0, porque las migraciones solo agregan columnas y tablas. Ten en cuenta que la 1.1 no pide la verificación en dos pasos ni aplica los permisos editados en pantalla.
- **Quieres la base de antes**: carga tu copia en una base **vacía**, no encima de la actual ([cómo restaurarla](../avanzado/respaldos.md#restaurar)). Encima, la tabla `migrations` se queda, y cuando vuelvas a actualizar `php spark migrate` creerá que no hay nada que hacer. `ragnos:doctor` detecta ese caso.

## Notas por versión

### De 1.1 a 2.0

La versión 1.2 no se publicó por separado: todo lo que traía viene en la 2.0.

Si hiciste la fusión del paso 5, los archivos de `app/` de esta lista ya están en tu proyecto (el kit para asistentes de IA sí se copia aparte): revisa los avisos de CSRF, el menú y la demo, y lee el resto como resumen de lo que llegó. Si comparas a mano, cópialos uno por uno.

- **CSRF y cabeceras seguras activos por defecto.** Lleva a tu `app/Config/Filters.php` el alias `'csrf' => \Ragnos\Filters\RagnosCsrf::class`, `'csrf' => ['except' => ['admin/login']]` en `globals['before']` y `'secureheaders'` en `globals['after']`; en `app/Config/Security.php`, `$regenerate = false` y `$expires = 0`. Detalles en [Configuración](configuracion.md#seguridad-csrf-y-cabeceras-seguras). **Revisa tus propios envíos `POST`, porque sin token responden 403**:
    - Formularios HTML escritos a mano: agrega `<?= csrf_field() ?>` dentro de cada `<form method="post">` (`form_open()` lo pone solo).
    - `fetch()` o `XMLHttpRequest` propios: agrega las cabeceras de `Ragnos.Http.csrfHeaders()`. `getObject()` y `getValue()` ya las envían.
    - Rutas que recibe otro sistema sin sesión (*webhooks*, avisos de pago): agrégalas a la excepción, por ejemplo `'csrf' => ['except' => ['admin/login', 'hooks/*']]`, y valida su firma o clave en el controlador.
    - Para encontrarlos: `grep -rnE '<form|fetch\(|XMLHttpRequest' app/Views public/assets/js/custom.js`.
- **CodeIgniter 4.7.7 como mínimo.** Las versiones anteriores tienen 13 avisos de seguridad publicados (inyección SQL, falsificación de sesiones y filtros que se podían saltar, entre otros). Si tu aplicación está detrás de un proxy inverso o balanceador, agrega en `$proxyIPs` (`app/Config/App.php`) **todos** los proxies de confianza: CodeIgniter ya no acepta la IP que declara un proxy que no esté en la lista, y la auditoría registraría la del proxy. Los demás cambios están en las [notas de CodeIgniter 4.7.7](https://codeigniter4.github.io/userguide/changelogs/v4.7.7.html). Para comprobar tus dependencias en cualquier momento: `composer audit`.
- Soporte para PostgreSQL, SQLite, Oracle, Firebird y SQL Server (comandos `ragnos:sqlite`, `ragnos:oracle`, `ragnos:firebird` y `ragnos:sqlserver`, en `app/Commands/`).
- **Las llaves de `addSearch` se comprueban al guardar.** El formulario, la API y MCP rechazan una llave que no existe o que el usuario no puede ver en el dataset relacionado (permiso de lectura y `_filters()`). Los registros que ya tenían una llave así se pueden seguir editando. Revisa las integraciones que envían un valor como `0` para decir "ninguno": ahora deben enviarlo vacío. Si necesitas otra regla, redefine `_isSearchKeyVisible()` ([detalle](../datasets/datasets.md#la-llave-se-comprueba-al-guardar)).
- **El reporte avanzado tiene un tope de 20 000 filas.** Con más, muestra un aviso que pide acotar los filtros, en lugar del reporte. Si alguno de tus reportes pasa de ahí, sube el tope en su dataset con `$this->setReportLimit(50000)` (0 = sin tope, como antes). También aplica a `RDatasetReportGenerator::generateHTML()`. El aviso usa la clave `Ragnos_report_too_many` de `Language/{es,en}/Ragnos.php` ([detalle](../avanzado/rendimiento.md#tope-del-reporte-avanzado)).
- Nuevo tipo de campo `multiselect`.
- **Base de datos**: `php spark migrate` agrega las columnas de la verificación en dos pasos y las tablas `gen_permisos` (permisos editables), `gen_filtros` (filtros guardados de la grilla) y `gen_chat_log` (uso del chat con IA) (las migraciones no fallan si ya existen).
- **Textos de administración**: copia completo `app/Language/{es,en}/Admin.php` (o agrega todas las claves que te falten; son más de 160). El menú, la barra superior, el login, el inicio, el perfil y las pantallas nuevas de abajo toman de ahí sus textos: sin ellas, el menú muestra `Admin.menu_home` en todas las pantallas.
- **Interfaz traducible**: compara `Views/template/` (`template_lte.php`, `template_lte_simple.php`, `topbar.php`), `Views/admin/login.php`, `inicio.php`, `busqueda.php` y `Controllers/Searchusuarios.php`: ahora usan las claves de `Admin.php` y el idioma de la interfaz.
- **Permisos editables por grupo**: para la pantalla *Permisos por dataset*, copia `Controllers/Gruposdeusuarios.php`, `Views/admin/permisos.php` y las claves `perm_*` de `Language/{es,en}/Admin.php`. Con CodeIgniter Shield, copia además `Controllers/Permisos.php`, `Views/admin/permisos_shield.php` y `$shieldAdminGroups` de `Config/RagnosConfig.php`.
- **Proyectos con CodeIgniter Shield**: la fusión del paso 5 conserva tu configuración de Shield (`Auth.php`, `AuthGroups.php`, sus rutas y `$csrfProtection = 'session'`). Si copias `Config/Security.php` a mano, no pierdas ese `'session'`: sin él, la pantalla de entrada de Shield se detiene con un error. Además:
    - `admin/login` ahora lleva a la pantalla de Shield. Si para eso habías agregado una ruta propia o cambiado `Controllers/Admin.php`, puedes quitarlo; si el paso 5 deja un conflicto en `login()`, quédate con el de Ragnos.
    - *Mi perfil* y *Cambiar contraseña* usan la cuenta de Shield. Antes mostraban, y cambiaban, la de `gen_usuarios` que tuviera el mismo número.
    - Una cuenta suspendida o sin activar pierde el acceso aunque tenga la sesión abierta.
    - El menú *Administración* ya no enlaza a *Usuarios*, que edita `gen_usuarios`. Si todavía usas esa pantalla, sigue en `/usuarios` y puedes agregarla en `Config/RagnosMenu.php`.
    - Revisa `$allowRegistration` en `Config/Auth.php`: Shield lo trae en `true` y cualquiera puede registrarse. Si lo quieres abierto, agrega `public bool $shieldPublicRegistration = true;` a `Config/RagnosConfig.php` para que `ragnos:doctor` no lo marque como error en producción ([detalle](../avanzado/autenticacion_integrada.md#instalar-y-configurar-shield)).
    - Si comparas a mano, los archivos son `Controllers/Admin.php`, `Models/SystemSummary.php`, `Libraries/MenuBuilder.php`, `Views/admin/inicio.php` y la clave `shield_api_login` de `Language/{es,en}/Admin.php`.
- **Textos nuevos del framework**: lleva a tu `app/Language/{es,en}/Ragnos.php` las claves nuevas (filtros, importación, acciones masivas, grupos de campos, detalles, accesibilidad `a11y_*` y `editor`). Si faltan, esas pantallas muestran la clave en lugar del texto.
- **Los campos `hidden` ya no se ofrecen como filtro del reporte avanzado.** Si usabas alguno, agrégale `'report' => true` ([detalle](../avanzado/reportes_automaticos.md#que-campos-aparecen-como-filtro)).
- **`$Ragnos_theme_color` ahora pinta la interfaz.** Si le habías puesto otro valor, verás el cambio; con `'primary'` todo sigue igual ([detalle](configuracion.md#color-de-la-interfaz)). Si comparas a mano, lleva las dos líneas de `Views/template/template_lte.php` que usan `ThemeColor::hex()`.
- **Restaurar registros borrados** ([detalle](../avanzado/auditlog.md#restaurar-un-registro-borrado)): además de los archivos del explorador, copia las claves `Ragnos_restore_*` de `Language/{es,en}/Ragnos.php`. Si tu `_afterDelete()` recalcula algo, agrega `_afterRestore()`. Si comparas a mano, lleva también los `_afterRestore()` de `Controllers/Usuarios.php` y `Controllers/Gruposdeusuarios.php`, y el `_afterDelete()` de este último: sin ellos, un grupo restaurado pierde los permisos que le ajustaste.
- **Explorador de auditoría**: copia `Controllers/Auditoria.php`, `Views/admin/auditoria.php`, las claves `audit_*` de `Language/{es,en}/Admin.php` y la entrada *Auditoría* de `Libraries/MenuBuilder.php`.
- **Portugués**: copia `app/Language/pt/` y agrega `'pt'` a `$supportedLocales` en `app/Config/App.php`.
- **Límite de intentos de contraseña**: está en `login()` de `Controllers/Admin.php`. Si comparas a mano, lleva también `Libraries/Passwords.php`, la clave `login_locked` de `Language/{es,en}/Admin.php` y las propiedades `$login*` de `Config/RagnosConfig.php` (sin ellas valen los límites de fábrica). Un cliente de la API puede recibir ahora un **429** al iniciar sesión.
- **Guardar, borrar, importar y las acciones masivas ya no aceptan `GET`** (responden 405). Las pantallas y la API ya usaban `POST`; revisa solo tus propios enlaces a `/delete/<id>`.
- **Los campos `disabled` se protegen en el servidor, como los `readonly`.** Si tu JavaScript habilita un campo con esa regla para capturarlo, quita la regla y deshabilita el control desde JavaScript ([detalle](../datasets/campos.md#7-campo-readonly)).
- **`oldValue()` en `_beforeUpdate()` y `_afterUpdate()` sale siempre de la base**, no del formulario. En un campo `addSearch` es la llave (el formulario daba el texto) y un campo vacío es `null`: compara con `empty()`, no con `=== ''`.
- **`newValue()` en un campo `addSearch` es la llave**, también al guardar desde el formulario (antes daba el texto visible, por ejemplo `Jennings, Leslie` en lugar de `1165`). Una regla que consultaba la base con ese valor no encontraba nada y ahora sí se aplica. Si un hook tuyo compara `newValue()` con un texto, compáralo con la llave o consulta el nombre en su tabla. Un hook que buscaba la llave por su cuenta con `getInputValue('Ragnos_id_campo')` sigue funcionando.
- **Los métodos de `addBulkAction()` y los heredados de Ragnos dan 404 por URL.** Decláralos `protected`, salvo que también los uses desde otra clase.
- **Cambiar la contraseña cierra las demás sesiones y anula el token de la API.** Si comparas a mano, lleva los cambios de `completeLogin()`, `sess()` y `cambiar_password()` de `Controllers/Admin.php` y los de `Controllers/Usuarios.php`.
- **El token de la API caduca a los 30 días y los que ya existen dejan de valer al actualizar.** Tus integraciones deben iniciar sesión otra vez, y hacerlo de nuevo cuando la API responda 401. El plazo es `$apiTokenLifetime` de `Config/RagnosConfig.php` (0 = no caduca; sin la propiedad valen los 30 días). La base guarda solo la huella del token: si escribías uno a mano en `usu_token`, usa `\Ragnos\Auth\ApiToken::issue($usuarioId)`; si lo leías de la sesión, ya no está ahí ([detalle](../avanzado/guia_modo_api.md#caducidad-del-token)). Si comparas a mano, lleva `login()` y `completeLogin()` de `Controllers/Admin.php`: sin ese cambio la API no acepta ningún token.
- **La bitácora ya no guarda contraseñas, tokens ni secretos.** Los anteriores siguen ahí hasta que los limpies: copia `app/Commands/AuditRedact.php`, respalda `gen_audit_logs` y ejecuta `php spark ragnos:audit-redact` ([detalle](../avanzado/auditlog.md#contrasenas-tokens-y-secretos)).
- **Las sesiones abiertas siguen abiertas después de actualizar.** Si quieres que todos vuelvan a entrar, borra los archivos `ci_session*` de `writable/session/` (o vacía la tabla `ci_sessions`, si guardas ahí las sesiones). Las contraseñas no cambian, tampoco las antiguas en MD5: se convierten solas al siguiente inicio de sesión.
- **Las subidas rechazan archivos SVG, HTML y XML**, porque el navegador podría ejecutar su contenido. Los que ya subieron tus usuarios se conservan y sus registros se pueden editar, pero **siguen abriéndose en el navegador**: revisa los que no reconozcas con `find public -type f \( -name '*.svg' -o -name '*.htm*' -o -name '*.xml' \)`. Si un campo necesita XML (facturas CFDI, por ejemplo), agrega `'downloadExtensions' => ['xml']` a su definición ([detalle](../datasets/campos.md)).
- **El alta de usuarios ya no propone una contraseña**: hay que escribirla, también por la API y la importación. Si comparas a mano, quita el `default` de `usu_pword` en `Controllers/Usuarios.php`, y pide que la cambien a los usuarios que se hayan quedado con la propuesta.
- **`.htaccess` en la raíz del proyecto**: cópialo de la versión nueva. En Apache impide descargar el `.env` y el código si el servidor apunta al proyecto y no a `public/`. Si publicas a propósito otra carpeta del proyecto, ponle su propio `.htaccess` con `RewriteEngine On`.
- **`arrayToCSVFile()`** antepone un apóstrofo a los textos que empiezan como fórmula. Si un programa lee ese archivo, agrega `escapeFormulas: false` ([detalle](../avanzado/helpers.md#arraytocsvfile)).
- **Verificación en dos pasos**: si quieres la pantalla y el login en dos pasos, lleva a tu `app/` los cambios de `Controllers/Admin.php` (login, `verificar()` y `tfa_*()`), `Views/admin/verificar.php`, la tarjeta de `Views/admin/perfil.php`, las claves `tfa_*` de `Language/{es,en}/Admin.php`, `$twoFactorRequiredGroups` en `Config/RagnosConfig.php` y, si quieres la acción para quitarla, `Controllers/Usuarios.php`. (`public/assets/js/qrcode.js` ya llega con el paso 4).
- **Comandos**: copia de la versión nueva `app/Commands/Doctor.php` (`ragnos:doctor`), `app/Commands/Mcp.php` (`ragnos:mcp`), `app/Commands/ShieldInstall.php` (`ragnos:shield`, configura Shield con el registro cerrado) y `app/Commands/MakeDataset.php` (llaves foráneas, `--menu` y `--from-spec`).
- **Chat con IA** (opcional, apagado): copia `Controllers/Chat.php`, `Commands/Chat.php`, las propiedades `$chat*` de `Config/RagnosConfig.php` y las dos líneas `view('Ragnos\Views\chat/...')` de `Views/template/topbar.php` y `template_lte.php` ([guía](../herramientas/chat.md)).
- **Menú declarativo**: copia `app/Config/RagnosMenu.php` y lleva a tu `app/Libraries/MenuBuilder.php` la lectura de esa configuración (si no lo personalizaste, reemplázalo). Si le habías agregado entradas propias, lo más simple es reemplazarlo y pasar tus entradas a `RagnosMenu.php` (con `parent` para meterlas en un desplegable).
- **Demo Classicmodels**: si la conservas, copia `Controllers/Tienda/` (incluye los nuevos `Tablero.php`, `Clientesordenes.php`, `Clientespagos.php` y `Proceso.php`), `Views/tienda/`, `Views/admin/dashboard.php` y `ventas_por_pais.php`, `Models/Dashboard.php`, `Language/{es,en}/Demo.php` y las entradas `clientesordenes` y `clientespagos` de `$Ragnos_openapi_controllers` en `Config/RagnosConfig.php`. El `MenuBuilder.php` nuevo toma de `Demo.php` los textos del menú de la demo y enlaza al tablero de ventas (`tienda/tablero`): sin esos archivos verás `Demo.menu_catalogs` y un error 404. Actualiza además `_productCodeOnSearch()` y `_OrdenesdetallesOnChange()` en `public/assets/js/custom.js`: con las anteriores, elegir un producto en el detalle de una orden da un error de JavaScript y no pone el precio.
- **Archivos que ya no existen**: borra `Controllers/Proceso.php` (la demo lo movió a `Controllers/Tienda/Proceso.php`) y `Controllers/Catalogos.php` (no se usaba), salvo que los hayas personalizado. Un controlador con el mismo nombre que una carpeta la tapa: con `Proceso.php` presente, `/proceso/tareas` da 404 aunque exista `Proceso/Tareas.php`.
- **PostgreSQL y `database.default.schema`**: esta línea del `.env` no tenía efecto y la conexión usaba siempre `public`. Con el `app/Config/Database.php` de la 2.0 sí se aplica: Ragnos busca cada tabla primero en ese esquema y después en `public`. Si la tienes escrita, comprueba que el valor sea el correcto o bórrala antes de actualizar.
- **Si vas a cambiar de motor** (PostgreSQL, SQLite, Oracle, Firebird o SQL Server): lleva también `Libraries/Passwords.php`, las claves nuevas de `Config/Database.php` (`foreignKeys`, `busyTimeout`, `trustServerCertificate`) y la versión nueva de la migración `WidenPasswordColumn`.
- **Kit para asistentes de IA**: copia `ai/`, `AGENTS.md`, `CLAUDE.md`, `.cursor/rules/ragnos.mdc` y `.github/copilot-instructions.md` (si ya tienes un `AGENTS.md` propio, agrega tus reglas al final del nuevo).
- Novedades que no piden cambios, porque viven en `src/`: importar CSV/Excel (`setCanImport`), acciones masivas (`setBulkActions`, `addBulkAction`), permisos por grupo y acción (`setPermissions`) y tableros declarativos (`RDashboardController`).

#### Si vienes de la 1.0

El procedimiento es el mismo; en el paso 5 escribe `refs/tags/v1.0.2` como versión anterior (la 1.0.0, la 1.0.1 y la 1.0.2 tienen el mismo código en `app/` y `src/`). Además de lo anterior:

- **PHP 8.2 como mínimo**, porque la 1.0 aceptaba 8.1. Compruébalo con `php -v` en el servidor antes de empezar y cambia `"php": "^8.1"` por `"^8.2"` en tu `composer.json`.
- **Si tu API respondía `Undefined property: Config\Format::$jsonEncodeDepth`**, le pasaba a la 1.0 con CodeIgniter 4.7. El paso 5 lo corrige; si comparas a mano, agrega `public int $jsonEncodeDepth = 512;` a `app/Config/Format.php`.
