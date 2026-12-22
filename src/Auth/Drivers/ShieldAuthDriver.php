<?php

declare(strict_types=1);

namespace Ragnos\Auth\Drivers;

use Ragnos\Auth\RagnosAuthInterface;
use Ragnos\Auth\ShieldPermissionMatrix;
use RuntimeException;

/**
 * Class ShieldAuthDriver
 *
 * Adaptador de autenticación para CodeIgniter 4 Shield.
 * Integra las APIs de Shield (auth(), auth()->user(), Bearer Tokens con el autenticador
 * de tokens, y RBAC con inGroup) asegurando paridad con la API de Ragnos Framework.
 */
class ShieldAuthDriver implements RagnosAuthInterface
{
    public function __construct()
    {
        helper(['url', 'Ragnos\Helpers\utiles_helper']);

        if (!function_exists('auth')) {
            helper('auth');
        }
    }

    /**
     * ¿Es Shield el driver que usa la aplicación? Igual que Services::Admin_aut():
     * authDriver = 'shield' y el paquete instalado (si falta, se usa el nativo).
     */
    public static function isActive(): bool
    {
        return (config('RagnosConfig')->authDriver ?? 'native') === 'shield'
            && class_exists(\CodeIgniter\Shield\Auth::class);
    }

    /**
     * Verifica si la librería CodeIgniter Shield está disponible en el entorno.
     */
    public static function isAvailable(): bool
    {
        return class_exists(\CodeIgniter\Shield\Auth::class) || function_exists('auth');
    }

    /**
     * {@inheritDoc}
     */
    public function checkLogin(): bool
    {
        if (!function_exists('auth')) {
            return false;
        }

        try {
            if (!auth()->loggedIn()) {
                return false;
            }

            // Igual que el filtro 'session' de Shield: una sesión abierta deja de
            // valer si la cuenta se suspende o queda sin activar.
            $user   = auth()->user();
            $reason = $user === null ? null : self::blockedReason($user);
            if ($reason !== null) {
                auth()->logout();
                session()->setFlashdata('error', $reason);

                return false;
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Motivo por el que una cuenta de Shield no puede usar el sistema
     * (suspendida o sin activar), o null si puede.
     */
    public static function blockedReason(object $user): ?string
    {
        if (method_exists($user, 'isBanned') && $user->isBanned()) {
            $message = method_exists($user, 'getBanMessage') ? $user->getBanMessage() : null;

            return $message !== null && $message !== '' ? (string) $message : lang('Auth.logOutBannedUser');
        }
        if (method_exists($user, 'isActivated') && !$user->isActivated()) {
            return lang('Auth.activationBlocked');
        }

        return null;
    }

    private function shield(?string $alias = null): object
    {
        if (!function_exists('auth')) {
            throw new RuntimeException('CodeIgniter Shield no está instalado.');
        }

        return auth($alias);
    }

    /**
     * Dirección a la que va admin/login cuando la aplicación usa Shield: su
     * pantalla de inicio de sesión, o el segundo paso (Email2FA) si quedó
     * pendiente. La página que el usuario pidió (bef_uri) se entrega a Shield
     * para que lo devuelva a ella después de entrar.
     */
    public function loginUrl(): string
    {
        if ($this->checkLogin()) {
            return site_url('admin');
        }

        $session = session();
        $before  = (string) ($session->get('bef_uri') ?? '');
        $session->remove('bef_uri');
        // El aviso de cuenta suspendida debe llegar a la pantalla de Shield, un
        // redirect más adelante.
        $session->keepFlashdata('error');
        // Las direcciones de datos (AJAX) no son páginas a las que volver.
        if ($before !== '' && !str_contains($before, 'getFormData') && !str_contains($before, 'getAjaxGridData')) {
            $session->setTempdata('beforeLoginUrl', $before, 300);
        }

        $route = 'login';
        try {
            $authenticator = $this->shield('session')->getAuthenticator();
            if (method_exists($authenticator, 'isPending') && $authenticator->isPending()) {
                $route = 'auth-action-show';
            }
        } catch (\Throwable) {
            // Sin estado pendiente que consultar: la pantalla de entrada.
        }

        return site_url(route_to($route) ?: 'login');
    }

    /**
     * Datos del usuario para "Mi perfil", con las claves que usa la vista
     * (las de gen_usuarios). Los grupos son los títulos de AuthGroups.
     *
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        $user = $this->shield()->user();
        if ($user === null) {
            return [];
        }

        $titles = (new ShieldPermissionMatrix())->groups();
        $groups = array_map(
            static fn ($group): string => $titles[strtolower((string) $group)] ?? (string) $group,
            (array) $user->getGroups()
        );
        $login = (string) ($user->username ?? '') !== '' ? (string) $user->username : (string) ($user->email ?? '');

        return [
            'usu_id'     => (int) $user->id,
            'usu_login'  => $login,
            'usu_nombre' => $login,
            'usu_activo' => self::blockedReason($user) === null ? 'S' : 'N',
            'usu_avatar' => null,
            'gru_nombre' => $groups === [] ? null : implode(', ', $groups),
        ];
    }

    /**
     * Cambia la contraseña del usuario actual en Shield, con sus reglas
     * (Auth::$passwordValidators).
     *
     * @return array<string, string> errores por campo (actual, password); vacío si se cambió
     */
    public function changePassword(string $current, string $new): array
    {
        $user = $this->shield()->user();
        $hash = $user === null ? '' : (string) $user->getPasswordHash();
        if ($hash === '' || !service('passwords')->verify($current, $hash)) {
            return ['actual' => lang('Admin.pw_wrong_current')];
        }

        $result = service('passwords')->check($new, $user);
        if (!$result->isOK()) {
            return ['password' => (string) $result->reason()];
        }

        $user->password = $new;
        $this->shield()->getProvider()->save($user);

        return [];
    }

    /**
     * {@inheritDoc}
     */
    public function isUserInGroup(string $group): bool
    {
        if (!function_exists('auth')) {
            return false;
        }

        try {
            $user = auth()->user();
            if ($user === null) {
                return false;
            }

            return $user->inGroup($group);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getUserId(): ?int
    {
        if (!function_exists('auth')) {
            return null;
        }

        try {
            $id = auth()->id();
            return $id !== null ? (int) $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getUserName(): ?string
    {
        if (!function_exists('auth')) {
            return null;
        }

        try {
            $user = auth()->user();
            if ($user === null) {
                return null;
            }

            return $user->username ?? $user->name ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function getUserEmail(): ?string
    {
        if (!function_exists('auth')) {
            return null;
        }

        try {
            $user = auth()->user();
            return $user?->email ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function logout(): void
    {
        if (function_exists('auth')) {
            try {
                auth()->logout();
            } catch (\Throwable) {
                session()->destroy();
            }
        } else {
            session()->destroy();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function checkApiToken(string $token): bool
    {
        if (!function_exists('auth') || trim($token) === '') {
            return false;
        }

        try {
            return auth('tokens')->attempt(['token' => $token])->isOK();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * ¿El usuario tiene ese permiso de Shield asignado a él (no por su grupo)?
     * setPermissions() lo usa para los permisos ragnos.<dataset>.<acción>.
     */
    public function hasUserPermission(string $permission): bool
    {
        if (!function_exists('auth')) {
            return false;
        }

        try {
            $user = auth()->user();

            return $user !== null && method_exists($user, 'hasPermission') && $user->hasPermission($permission);
        } catch (\Throwable) {
            return false;
        }
    }

    // -------------------------------------------------------------------------
    // Métodos de Retrocompatibilidad (Legacy API)
    // -------------------------------------------------------------------------

    /**
     * {@inheritDoc}
     */
    public function isLoggedIn(): bool
    {
        return $this->checkLogin();
    }

    /**
     * {@inheritDoc}
     */
    public function id(): ?int
    {
        return $this->getUserId();
    }

    /**
     * {@inheritDoc}
     */
    public function name(): ?string
    {
        return $this->getUserName();
    }

    /**
     * {@inheritDoc}
     */
    public function getField(string $field): mixed
    {
        if (!function_exists('auth')) {
            return '';
        }

        try {
            $user = auth()->user();
            if ($user === null) {
                return '';
            }

            if ($field === 'gru_nombre') {
                if (method_exists($user, 'getGroups')) {
                    $groups = $user->getGroups();
                    return !empty($groups) ? (string) $groups[0] : '';
                }
                return '';
            }

            return $user->{$field} ?? '';
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * {@inheritDoc}
     */
    public function checkUserInGroup(string|array $grupos): void
    {
        if (!$this->checkLogin()) {
            session()->set('bef_uri', current_url());
            redirectAndDie('admin/login', 302);
        }

        $allowed = false;
        foreach ((array) $grupos as $group) {
            if ($this->isUserInGroup((string) $group)) {
                $allowed = true;
                break;
            }
        }

        if (!$allowed) {
            redirectAndDie('admin/index', 403);
        }
    }
}

