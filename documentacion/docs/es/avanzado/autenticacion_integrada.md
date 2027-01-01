# Sistema de Autenticación y Permisos en Ragnos

Ragnos incorpora un sistema de autenticación ligero y flexible integrado directamente en el núcleo del framework. Este sistema gestiona sesiones de usuario, protección de controladores y control de acceso basado en roles (grupos).

El sistema se apoya principalmente en el servicio `App\Services\Admin_aut` y en la clase `BaseController`.

## Tablas de Base de Datos

El sistema espera una estructura de base de datos específica:

- **`gen_usuarios`**: Tabla de usuarios (`usu_id`, `usu_nombre`, `usu_login`, `usu_pword`, `usu_activo`, `usu_grupo`, `usu_token`, `usu_avatar`).
- **`gen_gruposdeusuarios`**: Tabla de roles (`gru_id`, `gru_nombre`).

## Protección de Controladores

Todos los controladores que extienden de `BaseController` (incluyendo [`RDatasetController`](../datasets/datasets.md), [`RProcessController`](server_side_events.md), etc.) tienen acceso a métodos de protección simplificados.

### Flujo de Verificación

```mermaid
graph TD
    Req["Petición Entrante"] --> Controller["Controlador"]
    Controller -->|Llama| Check{"checkLogin( )"}

    Check -- "No hay sesión" --> Type{"¿Es API?"}
    Type -- "Sí" --> Error401["JSON 401 Unauthorized"]
    Type -- "No" --> Login["Redirigir a Login"]

    Check -- "Hay sesión" --> Group{"¿checkUserInGroup( )?"}

    Group -- "No requerido" --> Access["✅ Acceso Permitido"]
    Group -- "Requerido" --> Role{"¿Usuario en Grupo?"}

    Role -- "Sí" --> Access
    Role -- "No" --> Error403["⛔ Redirigir / Error 403"]

    %% Estilos mejorados
    style Access fill:#d4edda,stroke:#155724,stroke-width:2px,color:#155724
    style Error401 fill:#f8d7da,stroke:#721c24,stroke-width:2px,color:#721c24
    style Login fill:#fff3cd,stroke:#856404,stroke-width:2px,color:#856404
    style Error403 fill:#f8d7da,stroke:#721c24,stroke-width:2px,color:#721c24
```

### `checkLogin()`

Este método verifica si el usuario tiene una sesión activa. Si no la tiene:

1.  Para peticiones Web: Redirige al login (`admin/login`).
2.  Para API: Verifica el header `Authorization` contra la huella guardada en `usu_token` y revisa que el token no haya caducado. Si falla, devuelve un error 401 JSON.

**Uso:**
Se recomienda llamarlo al inicio de cualquier función que requiera autenticación, o en el constructor si todo el controlador es privado.

!!! tip "Controllers Públicos"

    Si tienes un controlador público (ej. página de inicio), simplemente no llames a `checkLogin()`.

```php
public function miFunciopPrivada()
{
    $this->checkLogin();

    // El resto del código solo se ejecuta si el usuario está logueado
    return view('mi_vista');
}
```

### `checkUserInGroup($grupos)`

Restringe el acceso exclusivamente a usuarios que pertenezcan a los grupos especificados.

- **Parámetro**: Puede ser un `string` con el nombre de un grupo o un `array` de strings para permitir múltiples grupos.
- **Comportamiento**:
  - Si no cumple la condición, redirige a `admin/index` (o devuelve 403/401 si es API).
  - Internamente llama a `checkLogin()`, por lo que no es necesario llamar a ambos.

**Uso:**

```php
public function __construct()
{
    // Solo permitir acceso a Administradores
    $this->checkUserInGroup('Administrador');
}

public function reporteGerencial()
{
    // Permitir acceso a Administradores o Gerentes
    $this->checkUserInGroup(['Administrador', 'Gerencia']);

    // Lógica del reporte...
}
```

!!! tip "Saber por qué se negó el acceso"

    Al negar el acceso, Ragnos dispara el evento `ragnos_group_denied` con los grupos que pedía la página. La respuesta sigue siendo la misma y no dice qué grupos hacían falta: el dato solo lo recibe el código de tu servidor que lo pida, por ejemplo en `app/Config/Events.php`:

    ```php
    Events::on('ragnos_group_denied', static function (array $grupos): void {
        log_message('notice', 'Acceso negado a {url}. Pedía: {grupos}', [
            'url'    => uri_string(),
            'grupos' => implode(', ', $grupos),
        ]);
    });
    ```

    En desarrollo, [Ragnos DevTools](../herramientas/devtools.md) lo muestra en la petición que recibió el 403.

---

## Servicio `Admin_aut`

Para lógica más granular dentro de tus vistas o controladores, puedes acceder directamente al servicio de autenticación.

Lo ideal es invocarlo mediante `service('Admin_aut')`.

### Funciones Principales

#### `isLoggedIn()`

Devuelve `true` si hay un usuario logueado, `false` en caso contrario.

```php
if (service('Admin_aut')->isLoggedIn()) {
    echo "Usuario conectado";
}
```

#### `id()`

Devuelve el ID (`usu_id`) del usuario actual.

#### `name()`

Devuelve el nombre completo (`usu_nombre`) del usuario actual.

#### `isUserInGroup($grupo)`

Evalúa si el usuario actual pertenece al grupo indicado. Es muy útil para ocultar o mostrar botones en las vistas o aplicar lógica condicional. Comparación _case-insensitive_.

```php
// En un controlador o vista
if (service('Admin_aut')->isUserInGroup('Ventas')) {
    // Mostrar botón de crear pedido
}
```

#### `getField($nombreCampo)`

Obtiene cualquier campo de la tabla `gen_usuarios` para el usuario actual. La información se carga bajo demanda (lazy loading) la primera vez que se solicita un campo.

```php
// Obtener el email o cualquier campo personalizado
$email = service('Admin_aut')->getField('usu_email');
```

---

## Arquitectura de Drivers (`RagnosAuthInterface`)

En Ragnos Framework, el sistema de autenticación está desacoplado bajo el patrón **Adapter/Driver**. Esto permite intercambiar la capa de autenticación sin alterar la API pública documentada (`service('Admin_aut')`, `$this->checkLogin()`, `$this->checkUserInGroup()`, bitácoras de auditoría, etc.).

### Drivers Disponibles

1. **`native` (Por defecto)**:
   - Basado en sesiones nativas de PHP y las tablas `gen_usuarios` y `gen_gruposdeusuarios`.
   - Incluye soporte para Bearer Tokens en peticiones API: `usu_token` guarda solo la huella SHA-256 del token.
   - Comparación de roles insensible a mayúsculas/minúsculas.
2. **`shield`**:
   - Integración directa con [CodeIgniter 4 Shield](https://shield.codeigniter.com/).
   - Mapea llamadas a las APIs de Shield (`auth()`, `auth()->user()`, `auth('tokens')`, etc.).
   - Si Shield no está instalado en el proyecto, el sistema usa el driver nativo. Entonces entran las cuentas de `gen_usuarios`, incluida `admin`: cambia su contraseña aunque uses Shield, y revisa con `php spark ragnos:doctor` que el paquete esté.
   - El [servidor MCP](../herramientas/mcp.md#con-codeigniter-shield) también lo usa: `--user` es el username o el correo de Shield.

### Configuración del Driver

Puedes definir el driver activo en `app/Config/RagnosConfig.php`:

```php
public string $authDriver = 'native'; // Opciones: 'native' | 'shield'
```

O sobreescribirlo por entorno en tu archivo `.env`:

```ini
ragnos.authDriver = shield
```

### Instalar y configurar Shield

1. Instala el paquete y configúralo con `ragnos:shield`. El comando corre `shield:setup` (publica `Auth.php`, `AuthGroups.php` y `AuthToken.php`, agrega sus rutas, pone `$csrfProtection = 'session'` y ofrece correr las migraciones) y deja el registro público cerrado:

    ```bash
    composer require codeigniter4/shield
    php spark ragnos:shield
    php spark migrate --all
    ```

2. En `app/Config/AuthGroups.php`, agrega a `$groups` los grupos que usan tus módulos. La clave se compara con los nombres de `checkUserInGroup()` y `setPermissions()` sin distinguir mayúsculas:

    ```php
    'administrador' => ['title' => 'Administrador', 'description' => 'Acceso completo'],
    'capturista'    => ['title' => 'Capturista', 'description' => 'Captura de datos'],
    ```

3. Revisa el registro en `app/Config/Auth.php`. `ragnos:shield` lo deja cerrado, así que las cuentas las crea un administrador:

    ```php
    public bool $allowRegistration = false;
    ```

    Si tu sistema necesita registro público (un portal de alumnos, por ejemplo), cámbialo a `true` a propósito, protege cada módulo con `setPermissions()` en lugar de solo `checkLogin()` y márcalo como intencional en `app/Config/RagnosConfig.php`:

    ```php
    public bool $shieldPublicRegistration = true;
    ```

    Así `ragnos:doctor` lo reporta como aviso y no como error en producción.

    !!! warning "Shield trae el registro abierto"

        Si instalas con `php spark shield:setup` en lugar de `ragnos:shield`, el registro queda abierto: cualquiera puede crearse una cuenta desde la pantalla de entrada, y esa cuenta abre todos los módulos que solo llaman a `checkLogin()`. `ragnos:doctor` lo marca como error en producción.

4. Activa el driver en `.env` con `ragnos.authDriver = shield` y crea el primer administrador (pide la contraseña):

    ```bash
    php spark shield:user create -n ana -e ana@empresa.com -g administrador
    ```

5. Comprueba todo con `php spark ragnos:doctor`: avisa si faltan el paquete, sus rutas o sus tablas, si `csrfProtection` no es `session` y si el registro está abierto. Con `CI_ENVIRONMENT = production`, el registro abierto cuenta como error, no como aviso, salvo que `$shieldPublicRegistration` en `app/Config/RagnosConfig.php` diga que es intencional.

Las cuentas de `gen_usuarios` no se copian a Shield: crea las tuyas con `shield:user`.

### Qué cambia en las pantallas con Shield

| Pantalla | Con Shield |
| :--- | :--- |
| `admin/login` | Lleva a la pantalla de Shield (`/login`) y, después de entrar, el usuario vuelve a la página que había pedido. Si le falta el código de Email2FA, lleva a ese paso |
| Cuenta suspendida (`$user->ban()`) | Pierde el acceso en su siguiente petición, aunque tuviera la sesión abierta, y ve el motivo en la pantalla de entrada |
| *Mi perfil* | Muestra el usuario y los grupos de Shield |
| *Cambiar contraseña* | Cambia la de Shield y aplica sus reglas (`Auth::$passwordValidators`) |
| Menú *Administración* | Muestra *Permisos por dataset*; no enlaza a *Usuarios* ni a *Grupos de usuarios*, que editan las cuentas nativas |
| `POST admin/login` en modo API | Responde 400: los tokens los emite Shield |

Para darle un token de API a un usuario de Shield:

```php
$token = $user->generateAccessToken('app-movil')->raw_token; // solo se ve esta vez
```

El cliente lo envía como siempre, en `Authorization: Bearer <token>`.

### Métodos del Contrato `RagnosAuthInterface`

Todos los drivers implementan `Ragnos\Auth\RagnosAuthInterface`:

| Método                         | Tipo Retorno | Descripción                                   |
| ------------------------------ | ------------ | --------------------------------------------- |
| `checkLogin()`                 | `bool`       | Retorna `true` si hay un usuario autenticado. |
| `isUserInGroup(string $group)` | `bool`       | Comprueba pertenencia al grupo indicado.      |
| `getUserId()`                  | `?int`       | Identificador único del usuario o `null`.     |
| `getUserName()`                | `?string`    | Nombre del usuario autenticado o `null`.      |
| `getUserEmail()`               | `?string`    | Correo electrónico del usuario o `null`.      |
| `logout()`                     | `void`       | Cierra la sesión activa del usuario y, con el driver `native`, revoca su token API. |
| `checkApiToken(string $token)` | `bool`       | Valida un token Bearer para peticiones API.   |

Para mantener 100% de retrocompatibilidad, los drivers y el servicio `Admin_aut` también exponen los métodos clásicos `$auth->isLoggedIn()`, `$auth->id()`, `$auth->name()`, `$auth->getField($field)` y `$auth->checkUserInGroup($grupos)`.

---

## Límite de intentos de contraseña

El login nativo, en la web y en la API, frena los intentos masivos de contraseña con tres contadores. Pasado un límite no se acepta ninguna contraseña durante 15 minutos, ni siquiera la correcta:

| Contador | Límite | Qué ataque frena |
| :-- | :-- | :-- |
| Usuario + dirección IP | `$loginMaxFailures = 5` | Probar muchas contraseñas en una cuenta. El dueño puede seguir entrando desde otra red, así que nadie puede dejarlo fuera equivocándose a propósito desde la suya. |
| Dirección IP | `$loginMaxFailuresPerIp = 100` | Probar una misma contraseña en muchas cuentas. Es alto porque una oficina entera suele salir por una sola dirección. |
| Cuenta | `$loginMaxFailuresPerAccount = 100` | Un ataque repartido entre muchas direcciones. |

- Los límites y la duración (`$loginLockSeconds = 900`) se cambian en `app/Config/RagnosConfig.php`; `0` desactiva un límite.
- La API responde **429** con la cabecera `Retry-After` (segundos).
- Una contraseña correcta borra los fallos de esa cuenta desde esa dirección.
- La respuesta es la misma si el usuario no existe, para no revelar qué cuentas hay.
- Cada bloqueo queda en `writable/logs/` con el usuario y la dirección. Para quitar un bloqueo antes de tiempo: `php spark cache:clear`.
- *Cambiar contraseña* y *Desactivar la verificación en dos pasos* tienen el mismo límite para la contraseña actual.
- Con Shield no aplica: el login es el suyo.

!!! warning "Detrás de un proxy o balanceador"

    Declara la dirección del proxy en `$proxyIPs` (`app/Config/App.php`). Si no, Ragnos ve a todos los usuarios con la dirección del proxy: comparten el límite por IP y los fallos de uno bloquean esa cuenta para todos. Con varios servidores, usa una caché compartida (Redis o Memcached) para que cuenten juntos.

## Cambio de contraseña y sesiones abiertas

Con el login nativo, cambiar la contraseña cierra las demás sesiones de esa cuenta y anula su token de la API, tanto si la cambia el usuario desde *Cambiar contraseña* (su sesión actual sigue abierta) como si lo hace un administrador en *Usuarios*. Es lo que esperas al sospechar que alguien más conoce la contraseña. Los clientes de la API deben volver a pedir su token.

## Verificación en dos pasos (TOTP)

Cada usuario puede activar la verificación en dos pasos desde **Mi perfil**: escanea el código QR con su app autenticadora (Google Authenticator, Microsoft Authenticator, Authy, 1Password...), confirma con un código y recibe 10 **códigos de respaldo** de un solo uso. Desde entonces, al entrar se le pide el código de 6 dígitos después de la contraseña.

- Es el estándar TOTP (RFC 6238), implementado en Ragnos sin dependencias (`Ragnos\Auth\Totp`); el QR se dibuja en el navegador con `public/assets/js/qrcode.js` (MIT).
- Un código no se puede usar dos veces, y los códigos de respaldo se guardan como hash.
- **Bloqueo por intentos**: después de 5 códigos equivocados seguidos, la verificación de esa cuenta se bloquea 15 minutos, también en el modo API (aunque se vuelva a escribir la contraseña). Un código correcto reinicia la cuenta.
- Para desactivarla, el usuario escribe su contraseña y un código vigente.
- **Cambiar de teléfono**: con la verificación activa no se puede volver a activar encima (la sesión sola no reemplaza el secreto). Primero se desactiva, con contraseña y código, y luego se activa con la app nueva.
- Si alguien pierde el teléfono y sus códigos, un administrador la quita desde **Usuarios** con la acción masiva *Quitar verificación en dos pasos*.
- **Obligatoria por grupo**: en `app/Config/RagnosConfig.php`, `public array $twoFactorRequiredGroups = ['Administrador'];`. Un usuario de esos grupos que aún no la activa solo puede usar su perfil hasta hacerlo, y no puede desactivarla.
- **Modo API**: si la cuenta tiene la verificación activa, `POST admin/login` también pide el campo `codigo` (código de la app o de respaldo); sin él responde 400. El token que devuelve se usa igual que siempre. Un usuario de un grupo de `$twoFactorRequiredGroups` que aún no la activa no recibe token (400, con el aviso de activarla desde *Mi perfil* en la web): la API no tiene perfil donde activarla.
- **Varios servidores**: el contador de códigos equivocados vive en la caché de CodeIgniter (`app/Config/Cache.php`). Con la caché de archivos por defecto, cada servidor cuenta por su lado; detrás de un balanceador usa una caché compartida (Redis o Memcached) para que el bloqueo valga en todos. El contador no es atómico: unas cuantas peticiones simultáneas pueden colar algún intento de más antes del bloqueo, lo que no cambia en la práctica las probabilidades de adivinar un código de 6 dígitos.
- Necesita tres columnas en `gen_usuarios` (`usu_totp_secret`, `usu_totp_last`, `usu_totp_recovery`). Los scripts de instalación de la 2.0 ya las traen; en una base anterior, ejecuta `php spark migrate`. `php spark ragnos:doctor` avisa si faltan.
- **Solo con la autenticación nativa.** Con `authDriver = 'shield'` las cuentas y el inicio de sesión son de Shield, así que la tarjeta no aparece en *Mi perfil* y `$twoFactorRequiredGroups` no aplica. Para un segundo factor con Shield, activa su acción **Email2FA** (código por correo) en `app/Config/Auth.php`: `public array $actions = ['register' => null, 'login' => \CodeIgniter\Shield\Authentication\Actions\Email2FA::class];`. Ver la [documentación de Shield](https://shield.codeigniter.com/latest/references/authentication/auth_actions/).

## Autenticación vía API

El sistema soporta autenticación para APIs REST de forma transparente.

1.  Al hacer login por la API, la respuesta trae un token que vale 30 días (`$apiTokenLifetime`). La base guarda solo su huella SHA-256 en `usu_token`: quien lea la tabla o un respaldo no obtiene un token que sirva.
2.  El cliente debe enviar este token en el header `Authorization`.
3.  `checkLogin()` detecta automáticamente si la petición es una llamada API (`isApiCall()`) y valida el token en lugar de la sesión de PHP.

Esto permite utilizar los mismos controladores para la interfaz web y para aplicaciones móviles o frontends desacoplados.

## Ejemplo Completo

```php
<?php

namespace App\Controllers;

use Ragnos\Controllers\BaseController;

class Pedidos extends BaseController
{
    public function __construct()
    {
        // Cargar helpers necesarios
        helper(['form', 'url']);
    }

    public function index()
    {
        // 1. Asegurar que esté logueado
        $this->checkLogin();

        $auth = service('Admin_aut');

        // 2. Obtener datos del usuario
        $data['usuario'] = $auth->name();
        $data['esAdmin'] = $auth->isUserInGroup('Administrador');

        return view('pedidos/index', $data);
    }

    public function eliminar($id)
    {
        // 3. Restricción estricta: Solo Admins pueden eliminar
        $this->checkUserInGroup('Administrador');

        $model = new \App\Models\PedidosModel();
        $model->delete($id);

        return redirect()->to('/pedidos');
    }
}
```
