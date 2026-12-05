# Ragnos Configuration

In addition to standard CodeIgniter 4 configuration (database, routes, etc.), Ragnos includes a specific configuration file to customize the global behavior of the framework.

## Configuration File

The file is located at `app/Config/RagnosConfig.php`.

```php
namespace Config;

use CodeIgniter\Config\BaseConfig;

class RagnosConfig extends BaseConfig
{
    public $Ragnos_application_title = '🏪 Store';
    public $Ragnos_footer_text = '© My Company. All rights reserved.';
    public $Ragnos_theme_color = 'primary';
    public $Ragnos_all_to_uppercase = false;

    public $currency = 'USD';
    public $locale = 'en_US';
}
```

## Available Variables

### Application Identity

| Variable                    | Type     | Description                                                                                                                       |
| :-------------------------- | :------- | :-------------------------------------------------------------------------------------------------------------------------------- |
| `$Ragnos_application_title` | `string` | Defines the public name of the application. This text will appear in the top bar (Topbar), side menu (Sidebar), and page headers. |
| `$Ragnos_footer_text` | `string` | Footer text of the template. |
| `$Ragnos_theme_color` | `string` | Theme color (default `primary`). It is used in the `<meta name="theme-color">` tag and made available to the template's JavaScript. |

### Data Behavior

| Variable                   | Type   | Description                                                                                                         |
| :------------------------- | :----- | :------------------------------------------------------------------------------------------------------------------ |
| `$Ragnos_all_to_uppercase` | `bool` | If set to `true`, converts what is typed in the text inputs of automatically generated forms to uppercase (not in password fields). |

### Localization

| Variable    | Type     | Description                                                                                                                                          |
| :---------- | :------- | :--------------------------------------------------------------------------------------------------------------------------------------------------- |
| `$currency` | `string` | Defines the default currency code (e.g., 'USD', 'MXN', 'EUR') used in money formatting helpers.                                                      |
| `$locale`   | `string` | Defines the default locale for date and number formats (e.g., 'es_MX', 'en_US'). Note: This is independent of the interface language handled by CI4. |

### Authentication and API

| Variable | Type | Description |
| :-- | :-- | :-- |
| `$authDriver` | `string` | Authentication driver: `native` (default) or `shield`. It can be set in `.env` with `ragnos.authDriver`. See [Authentication](../avanzado/autenticacion_integrada.md). |
| `$Ragnos_openapi_*` | various | Enable and configure the OpenAPI documentation (`enabled`, `public`, `title`, `version`, `controllers`). See [API Mode](../avanzado/guia_modo_api.md#openapi-documentation). |

## Routing (Auto Routing Legacy)

Ragnos comes pre-configured by default to operate under CodeIgniter 4's **Auto Routing (Legacy)** mode. This automatic routing mechanism refers to the framework's core ability to directly map HTTP requests (URLs) to controller classes and their respective methods based on simple naming conventions, entirely eliminating the need to explicitly define or register each route within the `Routes.php` configuration file. When a request enters the system, the routing component parses the uniform resource identifier's segments: typically, the first segment matches the controller's name, while the second segment subsequently delegates execution to a specific method defined within that class.

The defining characteristics of the Auto Routing mode lie in its transparency and agility. By removing the tedious burden of maintaining a massive list of routes and closures for every new module or endpoint added to the application, developers are free to immediately focus entirely on writing business logic and leveraging the rapid Dataset controllers that Ragnos provides out of the box. This deeply aligns with the framework's overarching "Low Code" philosophy, where robust CRUDs and advanced reports are spun up almost instantaneously, making their methods publicly accessible just by generating the file. Furthermore, it is a robust approach that has matured substantially over time, historically serving as the classic foundation in earlier iterations of CodeIgniter.

The most notable advantages of utilizing the Legacy Auto Routing environment in Ragnos revolve around significantly reducing setup time and establishing vastly predictable URL structures. This proves to be invaluable for management platforms, administrative dashboards, and internal data applications interconnected seamlessly, where the volume of distinct controllers usually expands extremely fast. It naturally facilitates quick prototyping without forcing constant context switches between routing configuration layers and the actual controllers holding the logic. Crucially, leveraging auto-routing does not severely bottleneck the system's flexibility; developers can effectively embrace a hybrid model by continuing to manually write specific secure routes conventionally in the registry whenever strict control is necessary over particular parameterized URIs, successfully blending peak productivity speed with granular protective control when demanded.

### Working Without Auto Routing (Explicit Routes)

If your security policy requires disabling Auto Routing, Ragnos keeps working fully. Just change one line in `app/Config/Routing.php`:

```php
public bool $autoRoute = false;
```

When it detects this, `app/Config/Routes.php` calls `Ragnos\Routing\RagnosRoutes::discover($routes)`, which scans `app/Controllers` and registers, for each controller:

| Controller type | Routes registered |
| :-------------- | :---------------- |
| `RDatasetController` / `RQueryController` | `index` and the actions used by the views, the JavaScript and API mode (`getAjaxGridData`, `getFormData`, `formProcess`, `searchByAjax`, `tableByAjax`, `getRecordByAjax`, `ajaxdelete`, `save`, `delete`, `history`, `getFieldsConfig`, `getTableFields`, `genericAdvancedReport`, `search`) |
| `RProcessController` | `showProgress` and `start` |
| Any other controller | Its own public methods |

In every case, the public methods the class itself declares are added as well (for example, `Ordenes::calculatotal` or `Reportes::ventaspormes`). URLs are the same as with Auto Routing, so menus and links don't change.

!!! tip "Safer than Auto Routing"

    With Auto Routing, any public method, even inherited ones (like `setSortingField()`), is reachable by URL. `RagnosRoutes` only exposes known actions and the methods you declared.

If you prefer to declare each controller by hand, use the individual methods in `Routes.php`:

```php
use Ragnos\Routing\RagnosRoutes;

RagnosRoutes::dataset($routes, 'tienda/productos', \App\Controllers\Tienda\Productos::class);
RagnosRoutes::process($routes, 'proceso', \App\Controllers\Proceso::class);
RagnosRoutes::controller($routes, 'admin', \App\Controllers\Admin::class);
```

## Public Folder (`public`)

By default, the website root folder is called `public`, just like in CodeIgniter 4. If your server or hosting requires a different name (`content`, `public_html`, `www`, …) or you simply prefer another one, you can change it like this:

1. Rename the folder (for example, from `public` to `content`).
2. Update the path in `app/Config/Paths.php`:

    ```php
    public string $publicDirectory = __DIR__ . '/../../content';
    ```

3. Point your web server's *Document Root* to the renamed folder.
4. Adjust any path that mentions the old name: the access URL (`app.baseURL` in `.env`), the `.gitignore` line that excludes user-uploaded images (`public/assets/img/usuarios/*`) and, if you use the API tester, `apitest/config.js` and `apitest/app.js` (they point to `../public/index.php`).

The browser enters through that folder's `index.php`, which needs no changes. `$publicDirectory` is used by `php spark` (including `php spark serve`) and the automated tests.

!!! note "Folder names in this documentation"

    Every example in this documentation uses `public` as the public folder name (for example, `public/assets/js/custom.js`). If you renamed it, mentally replace `public` with the name you chose.

## Security: CSRF and Secure Headers

Since version 1.2, CodeIgniter's **CSRF** protection and **secure headers** are enabled in `app/Config/Filters.php`:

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

- `Ragnos\Filters\RagnosCsrf` is CI4's CSRF filter that **skips requests with `Authorization: Bearer`** (API mode): those are authenticated with the token, not the session cookie. `admin/login` is excluded so an API client can get its token.
- Any browser `POST`, `PUT`, `PATCH`, or `DELETE` without a token gets **403**. Ragnos screens (grid, forms, searches, reports, `getValue()`, `getObject()`, `exportToExcel()`) send the token on their own.
- In your own `fetch()` calls use `Ragnos.Http.csrfHeaders()`; in your HTML forms, `<?= csrf_field() ?>`.
- In `app/Config/Security.php`, Ragnos uses `$regenerate = false` (screens make many AJAX requests with the same token) and `$expires = 0` (the token lasts for the browser session).
- In tests with `FeatureTestTrait`, add `$this->csrfFields()` to a `POST`'s data.

!!! warning "Projects created with version 1.1 or earlier"

    `app/Config/Filters.php` and `Security.php` belong to you, and an upgrade does not change them. Copy the changes above to enable the protection. See [Upgrading Ragnos](actualizacion.md).

For a frontend on another domain that consumes the API, configure **CORS** as explained in the [API mode guide](../avanzado/guia_modo_api.md#cors-frontends-on-another-domain).

## Interface Language

Framework texts (tabs, search box, buttons, messages, login screen) come from `app/Language/{es,en}/Ragnos.php` and `Admin.php`. To change the language:

```ini
# .env
app.defaultLocale = en
```

(or `$defaultLocale` in `app/Config/App.php`; `$supportedLocales = ['es', 'en']`). Your titles, labels, menu, and `raise()` messages don't change by themselves: use `lang('File.key')` with your own files in `app/Language/` if your application must be bilingual. For another language, copy `app/Language/en` under the new code and add it to `$supportedLocales`.

## Other Configurations (CodeIgniter)

Remember that Ragnos respects the native CI4 configuration. Important files in `app/Config/`:

- **App.php**: Base configuration (`baseURL`, `indexPage`).
- **Database.php**: Connection credentials.
- **Security.php**: CSRF configuration and security headers.
