<?php

namespace Ragnos\Mcp;

/**
 * Usuario de CodeIgniter Shield con el que corre el servidor MCP
 * (authDriver = 'shield'). Igual que McpAuth, se elige al arrancar y no
 * cambia: los grupos son los de Shield (inGroup), así que setPermissions()
 * y checkUserInGroup() se evalúan como en la web con ShieldAuthDriver, y la
 * auditoría queda a nombre de su id.
 *
 * No usa auth()->login(): en la terminal no hay sesión, y el usuario no
 * debe "entrar" (ni registrar un login) por arrancar el servidor.
 */
final class ShieldMcpAuth implements McpIdentity
{
    /** @param object $user Entidad CodeIgniter\Shield\Entities\User (o equivalente). */
    private function __construct(private object $user, private string $login)
    {
    }

    /**
     * Usuario por su username o, si trae @, por su correo. null si no existe,
     * está suspendido (banned) o le falta activar la cuenta.
     *
     * @param object|null $provider UserModel de Shield; por omisión auth()->getProvider().
     */
    public static function forLogin(string $login, ?object $provider = null): ?self
    {
        if ($provider === null) {
            if (! function_exists('auth')) {
                helper('auth');
            }
            if (! function_exists('auth')) {
                return null;
            }
            $provider = auth()->getProvider();
        }

        $key  = str_contains($login, '@') ? 'email' : 'username';
        $user = $provider->findByCredentials([$key => $login]);
        if ($user === null) {
            return null;
        }
        if (method_exists($user, 'isBanned') && $user->isBanned()) {
            return null;
        }
        if (method_exists($user, 'isActivated') && ! $user->isActivated()) {
            return null;
        }

        return new self($user, $login);
    }

    public function checkLogin(): bool
    {
        return true;
    }

    public function isLoggedIn(): bool
    {
        return true;
    }

    public function isUserInGroup(string $group): bool
    {
        return trim($group) !== '' && (bool) $this->user->inGroup(trim($group));
    }

    /** Permiso de Shield asignado al usuario (no por su grupo). */
    public function hasUserPermission(string $permission): bool
    {
        return method_exists($this->user, 'hasPermission') && (bool) $this->user->hasPermission($permission);
    }

    public function checkUserInGroup(string|array $grupos): void
    {
        foreach ((array) $grupos as $group) {
            if ($this->isUserInGroup((string) $group)) {
                return;
            }
        }
        McpRuntime::haltIfActive(403, ['error' => 'Forbidden']);
    }

    public function getUserId(): ?int
    {
        return isset($this->user->id) ? (int) $this->user->id : null;
    }

    public function getUserName(): ?string
    {
        $name = $this->user->username ?? null;

        return $name !== null && $name !== '' ? (string) $name : $this->login;
    }

    public function getUserEmail(): ?string
    {
        $email = $this->user->email ?? null;

        return $email !== null && $email !== '' ? (string) $email : null;
    }

    public function name(): ?string
    {
        return $this->getUserName();
    }

    /** Campo de la entidad; 'gru_nombre' da el primer grupo, como ShieldAuthDriver. */
    public function getField(string $field): mixed
    {
        if ($field === 'gru_nombre') {
            return explode(', ', $this->group())[0];
        }

        return $this->user->{$field} ?? '';
    }

    public function logout(): void
    {
    }

    public function checkApiToken(string $token): bool
    {
        return true;
    }

    public function login(): string
    {
        return (string) ($this->user->username ?? $this->login);
    }

    public function group(): string
    {
        $groups = method_exists($this->user, 'getGroups') ? (array) $this->user->getGroups() : [];

        return implode(', ', array_map('strval', $groups));
    }
}
