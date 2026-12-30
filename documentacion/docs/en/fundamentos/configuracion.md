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
| `$Ragnos_theme_color` | `string` | Interface color (default `primary`, the stock blue). See [Interface color](#interface-color). |

### Interface color

`$Ragnos_theme_color` paints the main buttons, links, tabs, pagination, field focus, dashboards, in the light and dark themes, and the sign-in screen, which is always light:

```php
public $Ragnos_theme_color = '#0f766e';   // or a name: 'teal', 'indigo', 'purple', 'red'...
```

![Customers with the color #0f766e, in the light and dark themes](img/tema_color.jpg)

- **Values:** a hexadecimal (`#0f766e` or `#abc`) or a Bootstrap name: `blue`, `indigo`, `purple`, `pink`, `red`, `orange`, `yellow`, `green`, `teal`, `cyan`, `gray`, `dark`, `success`, `danger`, `warning`, `info` or `secondary`. A value it can't read leaves the stock blue.
- **Always readable:** Ragnos measures the contrast. With a yellow, button text turns black and links use a darker tone; with a navy blue, the dark theme uses a lighter one.
- **It doesn't change** the green of *Accept*, the red of delete, the logo or the colors your views and charts write by hand. In your CSS use `var(--bs-primary)`, and in JavaScript `RagnosConfig.themeColor`, to follow the configured color.

### Data Behavior

| Variable                   | Type   | Description                                                                                                         |
| :------------------------- | :----- | :------------------------------------------------------------------------------------------------------------------ |
| `$Ragnos_all_to_uppercase` | `bool` | If set to `true`, converts what is typed in the text inputs of automatically generated forms to uppercase (not in password fields). |

### Localization

| Variable    | Type     | Description                                                                                                                                          |
| :---------- | :------- | :--------------------------------------------------------------------------------------------------------------------------------------------------- |
| `$currency` | `string` | Defines the default currency code (e.g., 'USD', 'MXN', 'EUR') used in money formatting helpers.                                                      |
| `$locale`   | `string` | Defines the default locale for date and number formats (e.g., 'es_MX', 'en_US'). Note: This is independent of the interface language handled by CI4. |

> **Currency formatting:** The default combination (`$locale = 'es_MX'` and `$currency = 'USD'`) preserves the `$1,234.56` format. If you change `$locale` and `$currency` (for example, `'es_ES'`/`'EUR'`, `'pt_BR'`/`'BRL'`, or `'ja_JP'`/`'JPY'`), Ragnos automatically adapts the symbol, thousand/decimal separators, and decimal places across tables, forms, and dashboards, while always storing the plain numeric value in the database.

### Authentication and API

| Variable | Type | Description |
| :-- | :-- | :-- |
| `$authDriver` | `string` | Authentication driver: `native` (default) or `shield`. It can be set in `.env` with `ragnos.authDriver`. See [Authentication](../avanzado/autenticacion_integrada.md). |
| `$twoFactorRequiredGroups` | `array` | Groups that must use two-step verification (empty by default). Native authentication only. See [Two-step verification](../avanzado/autenticacion_integrada.md#two-step-verification-totp). |
| `$loginMaxFailures`, `$loginMaxFailuresPerIp`, `$loginMaxFailuresPerAccount`, `$loginLockSeconds` | `int` | Password attempt limit of the native login: 5 per user and IP address, 100 per address, 100 per account and a 900-second lock (0 = without that limit). See [Password attempts](../avanzado/autenticacion_integrada.md#password-attempt-limit). |
| `$apiTokenLifetime` | `int` | Seconds an API token of the native login is valid: `2592000` (30 days). 0 = never expires. See [Token expiration](../avanzado/guia_modo_api.md#token-expiration). |
| `$shieldAdminGroups` | `array` | With Shield, groups treated as administrators (`superadmin`, `admin`, `administrador` by default): they see the audit log and the permissions screen. |
| `$shieldPublicRegistration` | `bool` | With Shield, `true` if public registration (`$allowRegistration` in `Config/Auth.php`) is open on purpose: `ragnos:doctor` reports it as a warning instead of an error in production (`false` by default). See [Installing and configuring Shield](../avanzado/autenticacion_integrada.md#installing-and-configuring-shield). |
| `$Ragnos_openapi_*` | various | Enable and configure the OpenAPI documentation (`enabled`, `public`, `title`, `version`, `controllers`). See [API Mode](../avanzado/guia_modo_api.md#openapi-documentation). |

## Routing: the URL Comes from the File

In Ragnos you never write routes by hand: the URL of every screen comes from the path of its file in `app/Controllers` (`Tienda/Productos.php` → `tienda/productos`), and each public method the controller declares adds a segment (`tienda/ordenes/calculatotal`).

Ragnos **does not need** CodeIgniter 4's Auto Routing (Legacy) to fulfill that convention. There are two mechanisms and both produce exactly the same URLs:

| | Auto Routing (Legacy) | Explicit routes (`RagnosRoutes::discover`) |
| :-- | :-- | :-- |
| When it acts | `$autoRoute = true` in `app/Config/Routing.php` (installation value) | `$autoRoute = false`; the call already ships in `app/Config/Routes.php` |
| What is reachable | Any public method, even inherited ones (in a dataset, only its actions and your class's public methods) | Only Ragnos actions and the methods your controller declares |
| Routes you write | None | None |
| Recommended for | Development | Production |

The installation ships with Auto Routing on (CodeIgniter ships it off) only for convenience while developing: any controller you create answers right away. No Ragnos feature depends on it; turning it off removes no screens, menus, searches, reports or API mode.

### Working Without Auto Routing (Explicit Routes)

For production, or when your security policy forbids Auto Routing, just change one line in `app/Config/Routing.php`:

```php
public bool $autoRoute = false;
```

When it detects this, `app/Config/Routes.php` calls `Ragnos\Routing\RagnosRoutes::discover($routes)`, which scans `app/Controllers` and registers, for each controller:

| Controller type | Routes registered |
| :-------------- | :---------------- |
| `RDatasetController` / `RQueryController` | `index` and the actions used by the views, the JavaScript and API mode (`getAjaxGridData`, `getFormData`, `formProcess`, `searchByAjax`, `tableByAjax`, `getRecordByAjax`, `ajaxdelete`, `save`, `delete`, `history`, `getFieldsConfig`, `getTableFields`, `genericAdvancedReport`, `search`, `import`, `bulk`, `file`, `savedFilters`) |
| `RProcessController` | `showProgress` and `start` |
| Any other controller | Its own public methods |

In every case, the public methods the class itself declares are added as well (for example, `Ordenes::calculatotal` or `Reportes::ventaspormes`). URLs are the same as with Auto Routing, so menus and links don't change.

!!! tip "Safer than Auto Routing"

    With Auto Routing, any public method, even inherited ones, is reachable by URL. Datasets protect themselves (a setter like `setSortingField()` or the method of a bulk action answers 404), but in any other controller every public method responds: declare `protected` whatever is not a screen. `RagnosRoutes` only exposes known actions and the methods you declared.

If you prefer to declare each controller by hand, use the individual methods in `Routes.php`:

```php
use Ragnos\Routing\RagnosRoutes;

RagnosRoutes::dataset($routes, 'tienda/productos', \App\Controllers\Tienda\Productos::class);
RagnosRoutes::process($routes, 'tienda/proceso', \App\Controllers\Tienda\Proceso::class);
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

!!! warning "The site root is the public folder, not the project"

    If the web server points to the project folder, anyone can request `https://your-site/.env` and read the database password. On Apache, the `.htaccess` in the project root prevents it (it answers 403 to everything outside the public folder); keep it when you upload the project and copy it if you upgrade from an earlier version. **Nginx does not read `.htaccess`**: there, `root` must point to `public/`. `php spark ragnos:doctor` requests those files over HTTP, as a stranger would, and warns you if the server hands them over.

!!! note "Folder names in this documentation"

    Every example in this documentation uses `public` as the public folder name (for example, `public/assets/js/custom.js`). If you renamed it, mentally replace `public` with the name you chose.

## Security: CSRF and Secure Headers

CodeIgniter's **CSRF** protection and **secure headers** are enabled in `app/Config/Filters.php`:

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

Framework texts (tabs, search box, buttons, messages, login screen) come from `app/Language/{es,en,pt}/Ragnos.php` and `Admin.php` (Spanish, English and Portuguese). To change the language:

```ini
# .env
app.defaultLocale = en
```

(or `$defaultLocale` in `app/Config/App.php`; `$supportedLocales = ['es', 'en', 'pt']`). Your titles, labels, menu, and `raise()` messages don't change by themselves: use `lang('File.key')` with your own files in `app/Language/` if your application must be bilingual. For another language, copy `app/Language/en` under the new code and add it to `$supportedLocales`.

The interface language is independent of number and currency formatting: for a Brazilian Portuguese application combine `app.defaultLocale = pt` with `ragnosconfig.locale = pt_BR` and `ragnosconfig.currency = BRL`. With that locale, amounts typed by the user are read with a decimal comma (`1.500` is one thousand five hundred and `1,5` is one and a half), and the Excel export reads report numbers the same way.

## Other Configurations (CodeIgniter)

Remember that Ragnos respects the native CI4 configuration. Important files in `app/Config/`:

- **App.php**: Base configuration (`baseURL`, `indexPage`).
- **Database.php**: Connection credentials.
- **Security.php**: CSRF configuration and security headers.
