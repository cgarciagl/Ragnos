<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use Ragnos\Auth\RagnosAuthInterface;
use Ragnos\Mcp\McpIdentity;
use Ragnos\Mcp\McpRuntime;

/**
 * La persona que tiene la sesión abierta, vista por los datasets mientras el
 * chat los consulta: el mismo driver de autenticación de la página (nativo,
 * Shield o uno propio), así que sus grupos, permisos y filtros de fila son los
 * de siempre. Solo cambia que un permiso negado no redirige: es un error que
 * recibe el asistente.
 *
 * Se construye después de checkLogin(), que ya comprobó que la cuenta vale.
 */
final class SessionIdentity implements McpIdentity
{
    public function __construct(private RagnosAuthInterface $auth)
    {
    }

    public function checkLogin(): bool
    {
        return true;
    }

    public function isLoggedIn(): bool
    {
        return true;
    }

    public function checkApiToken(string $token): bool
    {
        return true;
    }

    public function logout(): void
    {
    }

    public function isUserInGroup(string $group): bool
    {
        return $this->auth->isUserInGroup($group);
    }

    public function checkUserInGroup(string|array $grupos): void
    {
        foreach ((array) $grupos as $group) {
            if ($this->auth->isUserInGroup((string) $group)) {
                return;
            }
        }
        McpRuntime::haltIfActive(403, ['error' => 'Forbidden']);
    }

    public function hasUserPermission(string $permission): bool
    {
        return method_exists($this->auth, 'hasUserPermission') && (bool) $this->auth->hasUserPermission($permission);
    }

    public function getUserId(): ?int
    {
        return $this->auth->getUserId();
    }

    public function getUserName(): ?string
    {
        return $this->auth->getUserName();
    }

    public function getUserEmail(): ?string
    {
        return $this->auth->getUserEmail();
    }

    public function name(): ?string
    {
        return $this->auth->name();
    }

    public function getField(string $field): mixed
    {
        return $this->auth->getField($field);
    }

    public function login(): string
    {
        return (string) ($this->auth->getField('usu_login') ?: $this->auth->getUserName());
    }

    public function group(): string
    {
        return (string) $this->auth->getField('gru_nombre');
    }

    /** Un driver propio puede tener más métodos, y un dataset usarlos. */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->auth->{$method}(...$arguments);
    }
}
