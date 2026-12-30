# Configuración de Ragnos

Además de la configuración estándar de CodeIgniter 4 (base de datos, rutas, etc.), Ragnos incluye un archivo de configuración específico para personalizar el comportamiento global del framework.

## Archivo de Configuración

El archivo se encuentra en `app/Config/RagnosConfig.php`.

```php
namespace Config;

use CodeIgniter\Config\BaseConfig;

class RagnosConfig extends BaseConfig
{
    public $Ragnos_application_title = '🏪 Tienda';
    public $Ragnos_footer_text = '© Mi Empresa. Todos los derechos reservados.';
    public $Ragnos_theme_color = 'primary';
    public $Ragnos_all_to_uppercase = false;

    public $currency = 'USD';
    public $locale = 'es_MX';
}
```

## Variables Disponibles

### Identidad de la Aplicación

| Variable                    | Tipo     | Descripción                                                                                                                                                 |
| :-------------------------- | :------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `$Ragnos_application_title` | `string` | Define el nombre público de la aplicación. Este texto aparecerá en la barra superior (Topbar), en el menú lateral (Sidebar) y en los encabezados de página. |
| `$Ragnos_footer_text` | `string` | Texto del pie de página de la plantilla. |
| `$Ragnos_theme_color` | `string` | Color de la interfaz (por defecto `primary`, el azul de fábrica). Ver [Color de la interfaz](#color-de-la-interfaz). |

### Color de la interfaz

`$Ragnos_theme_color` pinta los botones principales, los enlaces, las pestañas, la paginación, el foco de los campos, los tableros, en tema claro y oscuro, y la pantalla de entrada, que siempre es clara:

```php
public $Ragnos_theme_color = '#0f766e';   // o un nombre: 'teal', 'indigo', 'purple', 'red'...
```

![Clientes con el color #0f766e, en tema claro y oscuro](img/tema_color.jpg)

- **Valores:** un hexadecimal (`#0f766e` o `#abc`) o un nombre de Bootstrap: `blue`, `indigo`, `purple`, `pink`, `red`, `orange`, `yellow`, `green`, `teal`, `cyan`, `gray`, `dark`, `success`, `danger`, `warning`, `info` o `secondary`. Un valor que no se entiende deja el azul de fábrica.
- **Siempre se lee:** Ragnos mide el contraste. Con un amarillo, el texto de los botones sale negro y los enlaces usan un tono más oscuro; con un azul marino, el tema oscuro usa uno más claro.
- **No cambia** el verde de *Aceptar*, el rojo de borrar, el logotipo ni los colores que tus vistas o gráficas escriben a mano. En tu CSS usa `var(--bs-primary)` y en JavaScript `RagnosConfig.themeColor` para seguir el color configurado.

### Comportamiento de Datos

| Variable                   | Tipo   | Descripción                                                                                                                                             |
| :------------------------- | :----- | :------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `$Ragnos_all_to_uppercase` | `bool` | Si se establece en `true`, convierte a mayúsculas lo que se escribe en los campos de texto de los formularios generados automáticamente (no en los de contraseña). |

### Regionalización

| Variable    | Tipo     | Descripción                                                                                                                                                   |
| :---------- | :------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `$currency` | `string` | Define el código de moneda por defecto (ej. 'USD', 'MXN', 'EUR') utilizado en los helpers de formateo de dinero.                                              |
| `$locale`   | `string` | Define el locale predeterminado para formatos de fecha y número (ej. 'es_MX', 'en_US'). Nota: Esto es independiente del idioma de la interfaz que maneja CI4. |

> **Formato de moneda:** La combinación por defecto (`$locale = 'es_MX'` y `$currency = 'USD'`) conserva el formato `$1,234.56`. Si cambias `$locale` y `$currency` (por ejemplo, `'es_ES'`/`'EUR'`, `'pt_BR'`/`'BRL'` o `'ja_JP'`/`'JPY'`), Ragnos adapta automáticamente símbolo, separadores de miles/decimales y cantidad de decimales en tablas, formularios y tableros, guardando siempre el número puro en la base de datos.

### Autenticación y API

| Variable | Tipo | Descripción |
| :-- | :-- | :-- |
| `$authDriver` | `string` | Driver de autenticación: `native` (por defecto) o `shield`. Se puede fijar en `.env` con `ragnos.authDriver`. Ver [Autenticación](../avanzado/autenticacion_integrada.md). |
| `$twoFactorRequiredGroups` | `array` | Grupos que deben usar la verificación en dos pasos (vacío por defecto). Solo con la autenticación nativa. Ver [Verificación en dos pasos](../avanzado/autenticacion_integrada.md#verificacion-en-dos-pasos-totp). |
| `$loginMaxFailures`, `$loginMaxFailuresPerIp`, `$loginMaxFailuresPerAccount`, `$loginLockSeconds` | `int` | Límite de intentos de contraseña del login nativo: 5 por usuario y dirección IP, 100 por dirección, 100 por cuenta y 900 segundos de bloqueo (0 = sin ese límite). Ver [Intentos de contraseña](../avanzado/autenticacion_integrada.md#limite-de-intentos-de-contrasena). |
| `$apiTokenLifetime` | `int` | Segundos que vale un token de la API del login nativo: `2592000` (30 días). 0 = no caduca. Ver [Caducidad del token](../avanzado/guia_modo_api.md#caducidad-del-token). |
| `$shieldAdminGroups` | `array` | Con Shield, grupos que se tratan como administradores (`superadmin`, `admin`, `administrador` por defecto): ven la auditoría y la pantalla de permisos. |
| `$shieldPublicRegistration` | `bool` | Con Shield, `true` si el registro público (`$allowRegistration` en `Config/Auth.php`) está abierto a propósito: `ragnos:doctor` lo reporta como aviso y no como error en producción (`false` por defecto). Ver [Instalar y configurar Shield](../avanzado/autenticacion_integrada.md#instalar-y-configurar-shield). |
| `$Ragnos_openapi_*` | varios | Activan y configuran la documentación OpenAPI (`enabled`, `public`, `title`, `version`, `controllers`). Ver [Modo API](../avanzado/guia_modo_api.md#documentacion-openapi). |

## Enrutamiento: la URL sale del archivo

En Ragnos nunca escribes rutas a mano: la URL de cada pantalla sale de la ruta de su archivo en `app/Controllers` (`Tienda/Productos.php` → `tienda/productos`) y cada método público propio agrega un segmento (`tienda/ordenes/calculatotal`).

Ragnos **no necesita** el Auto Routing (Legacy) de CodeIgniter 4 para cumplir esa convención. Hay dos mecanismos y ambos producen exactamente las mismas URLs:

| | Auto Routing (Legacy) | Rutas explícitas (`RagnosRoutes::discover`) |
| :-- | :-- | :-- |
| Cuándo actúa | `$autoRoute = true` en `app/Config/Routing.php` (valor de la instalación) | `$autoRoute = false`; la llamada ya está en `app/Config/Routes.php` |
| Qué queda expuesto | Cualquier método público, incluso heredado (en un dataset, solo sus acciones y los métodos públicos de tu clase) | Solo las acciones de Ragnos y los métodos que declara tu controlador |
| Rutas que escribes | Ninguna | Ninguna |
| Recomendado para | Desarrollo | Producción |

La instalación trae el Auto Routing encendido (CodeIgniter lo trae apagado de fábrica) solo por comodidad durante el desarrollo: cualquier controlador que crees responde al instante. Ninguna función de Ragnos depende de él; apagarlo no quita pantallas, menús, búsquedas, reportes ni el modo API.

### Trabajar sin Auto Routing (rutas explícitas)

Para producción, o si tu política de seguridad prohíbe el Auto Routing, basta con cambiar una línea en `app/Config/Routing.php`:

```php
public bool $autoRoute = false;
```

Al detectarlo, `app/Config/Routes.php` llama a `Ragnos\Routing\RagnosRoutes::discover($routes)`, que recorre `app/Controllers` y registra, para cada controlador:

| Tipo de controlador | Rutas que registra |
| :------------------ | :----------------- |
| `RDatasetController` / `RQueryController` | `index` y las acciones que usan las vistas, el JavaScript y el modo API (`getAjaxGridData`, `getFormData`, `formProcess`, `searchByAjax`, `tableByAjax`, `getRecordByAjax`, `ajaxdelete`, `save`, `delete`, `history`, `getFieldsConfig`, `getTableFields`, `genericAdvancedReport`, `search`, `import`, `bulk`, `file`, `savedFilters`) |
| `RProcessController` | `showProgress` y `start` |
| Cualquier otro controlador | Sus métodos públicos propios |

En todos los casos se agregan además los métodos públicos que declara la propia clase (por ejemplo, `Ordenes::calculatotal` o `Reportes::ventaspormes`). Las URLs son las mismas que con Auto Routing, así que menús y enlaces no cambian.

!!! tip "Más seguro que el Auto Routing"

    Con el Auto Routing cualquier método público, incluso heredado, es alcanzable por URL. Los datasets se protegen solos (un *setter* como `setSortingField()` o el método de una acción masiva dan 404), pero en los demás controladores todo método público responde: declara `protected` lo que no sea una pantalla. `RagnosRoutes` solo expone acciones conocidas y los métodos que tú declaraste.

Si prefieres declarar cada controlador a mano, usa los métodos individuales en `Routes.php`:

```php
use Ragnos\Routing\RagnosRoutes;

RagnosRoutes::dataset($routes, 'tienda/productos', \App\Controllers\Tienda\Productos::class);
RagnosRoutes::process($routes, 'tienda/proceso', \App\Controllers\Tienda\Proceso::class);
RagnosRoutes::controller($routes, 'admin', \App\Controllers\Admin::class);
```

## Carpeta pública (`public`)

Por defecto, la carpeta raíz del sitio web se llama `public`, igual que en CodeIgniter 4. Si tu servidor o hosting exige otro nombre (`content`, `public_html`, `www`, …) o simplemente prefieres uno distinto, puedes cambiarlo así:

1. Renombra la carpeta (por ejemplo, de `public` a `content`).
2. Actualiza la ruta en `app/Config/Paths.php`:

    ```php
    public string $publicDirectory = __DIR__ . '/../../content';
    ```

3. Apunta el *Document Root* de tu servidor web a la carpeta renombrada.
4. Ajusta las rutas que mencionen el nombre anterior: la URL de acceso (`app.baseURL` en `.env`), la línea de `.gitignore` que excluye las imágenes subidas por los usuarios (`public/assets/img/usuarios/*`) y, si usas el probador de API, `apitest/config.js` y `apitest/app.js` (apuntan a `../public/index.php`).

El navegador entra por el `index.php` de esa carpeta, que no necesita cambios. `$publicDirectory` lo usan `php spark` (incluido `php spark serve`) y las pruebas automatizadas.

!!! warning "La raíz del sitio es la carpeta pública, no el proyecto"

    Si el servidor web apunta a la carpeta del proyecto, cualquiera puede pedir `https://tu-sitio/.env` y leer la contraseña de la base de datos. En Apache, el `.htaccess` de la raíz del proyecto lo impide (responde 403 a todo lo que no esté en la carpeta pública); consérvalo al subir el proyecto y si actualizas desde una versión anterior, cópialo. **Nginx no lee `.htaccess`**: ahí, `root` debe apuntar a `public/`. `php spark ragnos:doctor` pide esos archivos por HTTP, como lo haría un extraño, y avisa si el servidor los entrega.

!!! note "Nombres de carpeta en esta documentación"

    En todos los ejemplos de esta documentación la carpeta pública se llama `public` (por ejemplo, `public/assets/js/custom.js`). Si la renombraste, sustituye mentalmente `public` por el nombre que elegiste.

## Seguridad: CSRF y cabeceras seguras

La protección **CSRF** y las **cabeceras seguras** de CodeIgniter vienen activas en `app/Config/Filters.php`:

```php
public array $aliases = [
    'csrf' => \Ragnos\Filters\RagnosCsrf::class,
    // ...
];

public array $globals = [
    'before' => [
        'csrf' => ['except' => ['admin/login']],
    ],
    'after' => [
        'secureheaders',
    ],
];
```

- `Ragnos\Filters\RagnosCsrf` es el filtro CSRF de CI4 que **omite las peticiones con `Authorization: Bearer`** (modo API): esas se autentican con el token, no con la cookie de sesión. `admin/login` queda fuera para que un cliente API pueda obtener su token.
- Todo `POST`, `PUT`, `PATCH` o `DELETE` del navegador sin token responde **403**. Las pantallas de Ragnos (grilla, formularios, búsquedas, reportes, `getValue()`, `getObject()`, `exportToExcel()`) envían el token solas.
- En tus propios `fetch()` usa `Ragnos.Http.csrfHeaders()`; en tus formularios HTML, `<?= csrf_field() ?>`.
- En `app/Config/Security.php`, Ragnos usa `$regenerate = false` (las pantallas hacen muchas peticiones AJAX con el mismo token) y `$expires = 0` (el token dura la sesión del navegador).
- En pruebas con `FeatureTestTrait`, agrega `$this->csrfFields()` a los datos de un `POST`.

!!! warning "Proyectos creados con la versión 1.1 o anterior"

    `app/Config/Filters.php` y `Security.php` son tuyos y una actualización no los cambia. Copia los cambios de arriba para activar la protección. Ver [Actualizar Ragnos](actualizacion.md).

Para un frontend en otro dominio que consume la API, configura **CORS** como se explica en la [guía del modo API](../avanzado/guia_modo_api.md#cors-frontends-en-otro-dominio).

## Idioma de la interfaz

Los textos del framework (pestañas, buscador, botones, mensajes, pantalla de acceso) salen de `app/Language/{es,en,pt}/Ragnos.php` y `Admin.php` (español, inglés y portugués). Para cambiar el idioma:

```ini
# .env
app.defaultLocale = en
```

(o `$defaultLocale` en `app/Config/App.php`; `$supportedLocales = ['es', 'en', 'pt']`). Tus títulos, etiquetas, menú y mensajes de `raise()` no cambian solos: usa `lang('Archivo.clave')` con tus propios archivos en `app/Language/` si tu aplicación debe ser bilingüe. Para otro idioma, copia `app/Language/en` con el nuevo código y agrégalo a `$supportedLocales`.

El idioma de la interfaz es independiente del formato de números y moneda: para una aplicación en portugués de Brasil combina `app.defaultLocale = pt` con `ragnosconfig.locale = pt_BR` y `ragnosconfig.currency = BRL`. Con ese locale los importes que el usuario teclea se leen con coma decimal (`1.500` son mil quinientos y `1,5` es uno y medio), y la exportación a Excel lee igual los números de los reportes.

## Otras Configuraciones (CodeIgniter)

Recuerda que Ragnos respeta la configuración nativa de CI4. Archivos importantes en `app/Config/`:

- **App.php**: Configuración base (`baseURL`, `indexPage`).
- **Database.php**: Credenciales de conexión.
- **Security.php**: Configuración CSRF y headers de seguridad.
