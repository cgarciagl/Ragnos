<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class RagnosConfig extends BaseConfig
{
    public $Ragnos_application_title = 'Ragnos';
    public $Ragnos_footer_text = '© Mi Empresa. Todos los derechos reservados.';
    public $Ragnos_theme_color = 'primary';
    public $Ragnos_all_to_uppercase = false;

    public $currency = 'USD';
    public $locale = 'es_MX';

    /**
     * Driver de autenticación activo.
     * Opciones soportadas: 'native' | 'shield'
     */
    public string $authDriver = 'native';

    /**
     * Con authDriver = 'shield': grupos de Shield que abren la pantalla de
     * permisos por dataset y que no se pueden ajustar desde ella (siempre
     * usan lo que dice el código), para que nadie se quede sin administrador.
     */
    public array $shieldAdminGroups = ['superadmin', 'admin', 'administrador'];

    /**
     * Grupos que deben usar verificación en dos pasos (TOTP). Al entrar sin
     * tenerla activada, el usuario va a "Mi perfil" a activarla antes de
     * poder usar el sistema. Ej.: ['Administrador'].
     */
    public array $twoFactorRequiredGroups = [];

    /**
     * Freno a los intentos de contraseña del login nativo, web y API (0 = sin
     * límite). Pasado un límite, no se acepta ninguna contraseña durante
     * $loginLockSeconds, ni siquiera la correcta.
     *
     * Detrás de un proxy o balanceador, declara su dirección en $proxyIPs
     * (app/Config/App.php): si no, todos los usuarios comparten la IP del proxy
     * y también el límite por IP.
     */
    public int $loginMaxFailures = 5;             // por usuario y dirección IP
    public int $loginMaxFailuresPerIp = 100;      // por dirección IP, con cualquier usuario
    public int $loginMaxFailuresPerAccount = 100; // por usuario, desde cualquier dirección
    public int $loginLockSeconds = 900;

    /**
     * Segundos que vale un token de la API del login nativo desde que se emite
     * (0 = no caduca). Pasado el plazo, la API responde 401 y el cliente debe
     * volver a iniciar sesión. Un plazo nuevo vale también para los tokens ya
     * emitidos. No se usa con Shield, que maneja sus propios tokens.
     */
    public int $apiTokenLifetime = 2592000; // 30 días

    /**
     * Con authDriver = 'shield': true si el registro público de Shield
     * ($allowRegistration en app/Config/Auth.php) está abierto a propósito,
     * por ejemplo en un portal de alumnos. Así ragnos:doctor lo reporta como
     * aviso y no como error en producción. Protege cada módulo con
     * setPermissions(): con checkLogin() a secas, cualquier cuenta nueva entra.
     */
    public bool $shieldPublicRegistration = false;

    public function __construct()
    {
        parent::__construct();

        $envDriver = env('ragnos.authDriver');
        if ($envDriver !== null && $envDriver !== '') {
            $this->authDriver = (string) $envDriver;
        }
    }

    public bool $Ragnos_openapi_enabled = true;
    public bool $Ragnos_openapi_public = ENVIRONMENT !== 'production';
    public string $Ragnos_openapi_title = 'Ragnos API';
    public string $Ragnos_openapi_version = '1.0.0';
    public array $Ragnos_openapi_controllers = [
        ['id' => 'clientes', 'class' => \App\Controllers\Tienda\Clientes::class, 'path' => '/tienda/clientes', 'tag' => 'Clientes'],
        ['id' => 'clientesordenes', 'class' => \App\Controllers\Tienda\Clientesordenes::class, 'path' => '/tienda/clientesordenes', 'tag' => 'Órdenes del cliente'],
        ['id' => 'clientespagos', 'class' => \App\Controllers\Tienda\Clientespagos::class, 'path' => '/tienda/clientespagos', 'tag' => 'Pagos del cliente'],
        ['id' => 'empleados', 'class' => \App\Controllers\Tienda\Empleados::class, 'path' => '/tienda/empleados', 'tag' => 'Empleados'],
        ['id' => 'lineas', 'class' => \App\Controllers\Tienda\Lineas::class, 'path' => '/tienda/lineas', 'tag' => 'Líneas'],
        ['id' => 'oficinas', 'class' => \App\Controllers\Tienda\Oficinas::class, 'path' => '/tienda/oficinas', 'tag' => 'Oficinas'],
        ['id' => 'ordenes', 'class' => \App\Controllers\Tienda\Ordenes::class, 'path' => '/tienda/ordenes', 'tag' => 'Órdenes'],
        ['id' => 'ordenesdetalles', 'class' => \App\Controllers\Tienda\Ordenesdetalles::class, 'path' => '/tienda/ordenesdetalles', 'tag' => 'Detalles de órdenes'],
        ['id' => 'pagos', 'class' => \App\Controllers\Tienda\Pagos::class, 'path' => '/tienda/pagos', 'tag' => 'Pagos'],
        ['id' => 'productos', 'class' => \App\Controllers\Tienda\Productos::class, 'path' => '/tienda/productos', 'tag' => 'Productos'],
        ['id' => 'usuarios', 'class' => \App\Controllers\Usuarios::class, 'path' => '/usuarios', 'tag' => 'Usuarios'],
        ['id' => 'grupos', 'class' => \App\Controllers\Gruposdeusuarios::class, 'path' => '/gruposdeusuarios', 'tag' => 'Grupos de usuarios'],
    ];
}
