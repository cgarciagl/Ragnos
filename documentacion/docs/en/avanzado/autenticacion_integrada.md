# Integrated Authentication and Permissions System

Ragnos includes a lightweight, flexible authentication system built directly into the framework core. It handles user sessions, controller protection, and Role-Based Access Control (RBAC).

The system relies mainly on the `App\Services\Admin_aut` service and the `BaseController` class.

## Database Tables

The system expects a specific database structure:

- **`gen_usuarios`**: The users table (`usu_id`, `usu_nombre`, `usu_login`, `usu_pword`, `usu_activo`, `usu_grupo`, `usu_token`, `usu_avatar`).
- **`gen_gruposdeusuarios`**: The roles table (`gru_id`, `gru_nombre`).

## Controller Protection

All controllers extending `BaseController` (including [`RDatasetController`](../datasets/datasets.md), [`RProcessController`](server_side_events.md), etc.) have access to simplified protection methods.

### Verification Flow

```mermaid
graph TD
    Req["Incoming Request"] --> Controller["Controller"]
    Controller -->|Calls| Check{"checkLogin( )"}

    Check -- "No session" --> Type{"Is API?"}
    Type -- "Yes" --> Error401["JSON 401 Unauthorized"]
    Type -- "No" --> Login["Redirect to Login"]

    Check -- "Has session" --> Group{"checkUserInGroup( )?"}

    Group -- "Not required" --> Access["✅ Access Allowed"]
    Group -- "Required" --> Role{"User in Group?"}

    Role -- "Yes" --> Access
    Role -- "No" --> Error403["⛔ Redirect / Error 403"]

    %% Improved styles
    style Access fill:#d4edda,stroke:#155724,stroke-width:2px,color:#155724
    style Error401 fill:#f8d7da,stroke:#721c24,stroke-width:2px,color:#721c24
    style Login fill:#fff3cd,stroke:#856404,stroke-width:2px,color:#856404
    style Error403 fill:#f8d7da,stroke:#721c24,stroke-width:2px,color:#721c24
```

### `checkLogin()`

This method checks whether the user has an active session. If not:

1.  Web requests: it redirects to the login page (`admin/login`).
2.  API requests: it validates the `Authorization` header against the fingerprint stored in `usu_token` and checks that the token has not expired. If validation fails, it returns a 401 error in JSON.

**Usage:**
Call it at the start of any function that requires authentication, or in the constructor if the whole controller is private.

!!! tip "Public Controllers"

    If you have a public controller (e.g. Home page), simply do not call `checkLogin()`.

```php
public function myPrivateFunction()
{
    $this->checkLogin();

    // The rest of the code only runs if the user is logged in
    return view('my_view');
}
```

### `checkUserInGroup($groups)`

Restricts access to users who belong to the specified groups.

- **Parameter**: A `string` with the group name, or an `array` of strings for several groups.
- **Behavior**:
  - If the condition is not met, it redirects to `admin/index` (or returns 403/401 for API requests).
  - It calls `checkLogin()` internally, so you do not need to call both.

**Usage:**

```php
public function __construct()
{
    // Only allow access to administrators
    $this->checkUserInGroup('Administrador');
}

public function managementReport()
{
    // Allow administrators or management
    $this->checkUserInGroup(['Administrador', 'Management']);

    // Report logic...
}
```

!!! tip "Finding out why access was denied"

    When it denies access, Ragnos triggers the `ragnos_group_denied` event with the groups the page required. The response stays the same and does not say which groups were needed: only the code on your server that asks for it receives them, for example in `app/Config/Events.php`:

    ```php
    Events::on('ragnos_group_denied', static function (array $groups): void {
        log_message('notice', 'Access denied to {url}. Required: {groups}', [
            'url'    => uri_string(),
            'groups' => implode(', ', $groups),
        ]);
    });
    ```

    In development, [Ragnos DevTools](../herramientas/devtools.md) shows it on the request that received the 403.

---

## `Admin_aut` Service

For finer-grained logic inside views or controllers, use the authentication service directly.

The recommended way to get it is `service('Admin_aut')`.

### Main Functions

#### `isLoggedIn()`

Returns `true` if the user is logged in, and `false` otherwise.

```php
if (service('Admin_aut')->isLoggedIn()) {
    echo "User connected";
}
```

#### `id()`

Returns the current user's ID (`usu_id`).

#### `name()`

Returns the current user's full name (`usu_nombre`).

#### `isUserInGroup($group)`

Checks whether the current user belongs to the given group. It is useful for showing or hiding buttons in views, or for conditional logic. The comparison is case-insensitive.

```php
// In controller or view
if (service('Admin_aut')->isUserInGroup('Sales')) {
    // Show the create order button
}
```

#### `getField($fieldName)`

Gets any field of the current user from the `gen_usuarios` table. The data is loaded lazily on the first request.

```php
// Get email or custom field
$email = service('Admin_aut')->getField('usu_email');
```

---

## Driver Architecture (`RagnosAuthInterface`)

In Ragnos Framework, the authentication subsystem is decoupled under an **Adapter/Driver** pattern. This allows swapping the underlying authentication provider without breaking the documented public API (`service('Admin_aut')`, `$this->checkLogin()`, `$this->checkUserInGroup()`, audit logs, etc.).

### Available Drivers

1. **`native` (Default)**:
   - Built on native PHP sessions and the `gen_usuarios` and `gen_gruposdeusuarios` tables.
   - Includes Bearer token support for REST APIs: `usu_token` stores only the token's SHA-256 fingerprint.
   - Case-insensitive role comparison.
2. **`shield`**:
   - Direct integration with [CodeIgniter 4 Shield](https://shield.codeigniter.com/).
   - Maps calls to Shield APIs (`auth()`, `auth()->user()`, `auth('tokens')`, etc.).
   - If Shield is not installed in the project, the system uses the native driver. The accounts in `gen_usuarios` can then sign in, including `admin`: change its password even if you use Shield, and check with `php spark ragnos:doctor` that the package is there.
   - The [MCP server](../herramientas/mcp.md#with-codeigniter-shield) uses it too: `--user` is the Shield username or email.

### Driver Configuration

You can define the active driver in `app/Config/RagnosConfig.php`:

```php
public string $authDriver = 'native'; // Options: 'native' | 'shield'
```

Or override it per environment in your `.env` file:

```ini
ragnos.authDriver = shield
```

### Installing and configuring Shield

1. Install the package and set it up with `ragnos:shield`. The command runs `shield:setup` (it publishes `Auth.php`, `AuthGroups.php` and `AuthToken.php`, adds its routes, sets `$csrfProtection = 'session'` and offers to run the migrations) and leaves public registration closed:

    ```bash
    composer require codeigniter4/shield
    php spark ragnos:shield
    php spark migrate --all
    ```

2. In `app/Config/AuthGroups.php`, add the groups your modules use to `$groups`. The key is compared with the names in `checkUserInGroup()` and `setPermissions()`, ignoring case:

    ```php
    'administrador' => ['title' => 'Administrator', 'description' => 'Full access'],
    'capturista'    => ['title' => 'Data entry', 'description' => 'Captures data'],
    ```

3. Check registration in `app/Config/Auth.php`. `ragnos:shield` leaves it closed, so an administrator creates the accounts:

    ```php
    public bool $allowRegistration = false;
    ```

    If your system needs public registration (a student portal, for example), set it to `true` on purpose, protect every module with `setPermissions()` instead of just `checkLogin()` and mark it as intended in `app/Config/RagnosConfig.php`:

    ```php
    public bool $shieldPublicRegistration = true;
    ```

    Then `ragnos:doctor` reports it as a warning instead of an error in production.

    !!! warning "Shield ships with registration open"

        If you install with `php spark shield:setup` instead of `ragnos:shield`, registration stays open: anyone can create an account from the login screen, and that account opens every module that only calls `checkLogin()`. `ragnos:doctor` flags it as an error in production.

4. Turn on the driver in `.env` with `ragnos.authDriver = shield` and create the first administrator (it asks for the password):

    ```bash
    php spark shield:user create -n ana -e ana@company.com -g administrador
    ```

5. Check everything with `php spark ragnos:doctor`: it warns if the package, its routes or its tables are missing, if `csrfProtection` is not `session` and if registration is open. With `CI_ENVIRONMENT = production`, open registration counts as an error, not a warning, unless `$shieldPublicRegistration` in `app/Config/RagnosConfig.php` says it is intended.

The accounts in `gen_usuarios` are not copied to Shield: create yours with `shield:user`.

### What changes on screen with Shield

| Screen | With Shield |
| :--- | :--- |
| `admin/login` | Goes to Shield's screen (`/login`) and, after signing in, the user returns to the page they asked for. If the Email2FA code is pending, it goes to that step |
| Banned account (`$user->ban()`) | Loses access on its next request, even with an open session, and sees the reason on the login screen |
| *My profile* | Shows the Shield user and groups |
| *Change password* | Changes the Shield password and applies its rules (`Auth::$passwordValidators`) |
| *Administration* menu | Shows *Permissions by dataset*; it doesn't link to *Users* or *User groups*, which edit the native accounts |
| `POST admin/login` in API mode | Answers 400: Shield issues the tokens |

To give a Shield user an API token:

```php
$token = $user->generateAccessToken('mobile-app')->raw_token; // shown only once
```

The client sends it as usual, in `Authorization: Bearer <token>`.

### `RagnosAuthInterface` Contract Methods

All drivers implement `Ragnos\Auth\RagnosAuthInterface`:

| Method                         | Return Type | Description                                          |
| ------------------------------ | ----------- | ---------------------------------------------------- |
| `checkLogin()`                 | `bool`      | Returns `true` if a user is currently authenticated. |
| `isUserInGroup(string $group)` | `bool`      | Checks membership in the specified group.            |
| `getUserId()`                  | `?int`      | Unique user identifier or `null`.                    |
| `getUserName()`                | `?string`   | Authenticated username or `null`.                    |
| `getUserEmail()`               | `?string`   | User email address or `null`.                        |
| `logout()`                     | `void`      | Terminates the active session and, with the `native` driver, revokes the user's API token. |
| `checkApiToken(string $token)` | `bool`      | Validates a Bearer token for API requests.           |

To guarantee 100% backward compatibility, both drivers and the `Admin_aut` service also support legacy methods: `$auth->isLoggedIn()`, `$auth->id()`, `$auth->name()`, `$auth->getField($field)`, and `$auth->checkUserInGroup($grupos)`.

---

## Password Attempt Limit

The native login, on the web and in the API, slows down mass password guessing with three counters. Past a limit no password is accepted for 15 minutes, not even the right one:

| Counter | Limit | Attack it stops |
| :-- | :-- | :-- |
| User + IP address | `$loginMaxFailures = 5` | Trying many passwords on one account. The owner can still sign in from another network, so nobody can shut them out by failing on purpose from their own. |
| IP address | `$loginMaxFailuresPerIp = 100` | Trying one password on many accounts. It is high because a whole office usually shares one address. |
| Account | `$loginMaxFailuresPerAccount = 100` | An attack spread over many addresses. |

- The limits and the duration (`$loginLockSeconds = 900`) are set in `app/Config/RagnosConfig.php`; `0` turns a limit off.
- The API answers **429** with the `Retry-After` header (seconds).
- A correct password clears that account's failures from that address.
- The answer is the same when the user doesn't exist, so it doesn't reveal which accounts there are.
- Every lock is logged in `writable/logs/` with the user and address. To lift a lock early: `php spark cache:clear`.
- *Change password* and *Turn off two-step verification* have the same limit for the current password.
- It doesn't apply with Shield, which has its own login.

!!! warning "Behind a proxy or load balancer"

    List the proxy's address in `$proxyIPs` (`app/Config/App.php`). Otherwise Ragnos sees every user with the proxy's address: they share the per-IP limit, and one person's failures lock that account for everyone. With several servers, use a shared cache (Redis or Memcached) so they count together.

## Password Changes and Open Sessions

With the native login, changing the password closes the account's other sessions and revokes its API token, whether the user does it from *Change password* (the current session stays open) or an administrator does it in *Users*. That is what you want when you suspect someone else knows the password. API clients must request a new token.

## Two-Step Verification (TOTP)

Each user can turn on two-step verification from **My profile**: they scan the QR code with their authenticator app (Google Authenticator, Microsoft Authenticator, Authy, 1Password...), confirm with a code and get 10 single-use **recovery codes**. From then on, signing in asks for the 6-digit code after the password.

- It is the TOTP standard (RFC 6238), implemented in Ragnos with no dependencies (`Ragnos\Auth\Totp`); the QR is drawn in the browser with `public/assets/js/qrcode.js` (MIT).
- A code cannot be used twice, and recovery codes are stored as hashes.
- **Lockout after failed attempts**: after 5 wrong codes in a row, verification for that account is locked for 15 minutes, in API mode too (even if the password is entered again). A correct code resets the count.
- To turn it off, the user enters their password and a current code.
- **Changing phones**: while it is on, it cannot be set up again on top (the session alone does not replace the secret). Turn it off first, with password and code, then set it up with the new app.
- If someone loses their phone and their codes, an administrator removes it from **Users** with the *Remove two-step verification* bulk action.
- **Required per group**: in `app/Config/RagnosConfig.php`, `public array $twoFactorRequiredGroups = ['Administrador'];`. A user in those groups who has not turned it on can only use their profile until they do, and cannot turn it off.
- **API mode**: if the account has it on, `POST admin/login` also needs the `codigo` field (app code or recovery code); without it the answer is 400. The returned token is used as always. A user in a `$twoFactorRequiredGroups` group who hasn't turned it on gets no token (400, with a notice to turn it on from *My profile* on the web): the API has no profile page to do it.
- **Several servers**: the wrong-code counter lives in CodeIgniter's cache (`app/Config/Cache.php`). With the default file cache each server counts on its own; behind a load balancer use a shared cache (Redis or Memcached) so the lock applies everywhere. The counter isn't atomic: a few simultaneous requests can sneak in an extra attempt or two before the lock, which doesn't meaningfully change the odds of guessing a 6-digit code.
- It needs three columns in `gen_usuarios` (`usu_totp_secret`, `usu_totp_last`, `usu_totp_recovery`). The 2.0 install scripts already include them; on an older database, run `php spark migrate`. `php spark ragnos:doctor` warns if they are missing.
- **Native authentication only.** With `authDriver = 'shield'` accounts and sign-in belong to Shield, so the card doesn't appear in *My profile* and `$twoFactorRequiredGroups` doesn't apply. For a second factor with Shield, turn on its **Email2FA** action (code by email) in `app/Config/Auth.php`: `public array $actions = ['register' => null, 'login' => \CodeIgniter\Shield\Authentication\Actions\Email2FA::class];`. See the [Shield documentation](https://shield.codeigniter.com/latest/references/authentication/auth_actions/).

## API Authentication

The system supports REST API authentication transparently.

1.  When signing in through the API, the answer brings a token valid for 30 days (`$apiTokenLifetime`). The database only stores its SHA-256 fingerprint in `usu_token`: whoever reads the table or a backup doesn't get a working token.
2.  The client must send the token in the `Authorization` header.
3.  `checkLogin()` automatically detects API calls (`isApiCall()`) and validates the token instead of the PHP session.

This lets you use the same controllers for the web interface and for mobile apps or decoupled frontends.

## Complete Example

```php
<?php

namespace App\Controllers;

use Ragnos\Controllers\BaseController;

class Orders extends BaseController
{
    public function __construct()
    {
        // Load helpers
        helper(['form', 'url']);
    }

    public function index()
    {
        // 1. Make sure the user is logged in
        $this->checkLogin();

        $auth = service('Admin_aut');

        // 2. Get the user's data
        $data['user'] = $auth->name();
        $data['isAdmin'] = $auth->isUserInGroup('Administrador');

        return view('orders/index', $data);
    }

    public function delete($id)
    {
        // 3. Strict restriction: only administrators can delete
        $this->checkUserInGroup('Administrador');

        $model = new \App\Models\OrdersModel();
        $model->delete($id);

        return redirect()->to('/orders');
    }
}
```
