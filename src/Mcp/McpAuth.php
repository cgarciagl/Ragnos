<?php

namespace Ragnos\Mcp;

use Ragnos\Auth\RagnosAuthInterface;

/**
 * El usuario de Ragnos con el que corre el servidor MCP. Se elige al
 * arrancar (--user) y no cambia: los permisos, los filtros de fila y la
 * auditoría son los de ese usuario, como si llamara a la API con su token.
 */
final class McpAuth implements RagnosAuthInterface
{
    /** @param array<string, mixed> $user Fila de gen_usuarios con gru_nombre. */
    private function __construct(private array $user)
    {
    }

    /** Usuario activo por su login, o null si no existe o está inactivo. */
    public static function forLogin(string $login): ?self
    {
        $db   = db_connect();
        $user = $db->table('gen_usuarios u')
            ->select('u.*, g.gru_nombre')
            ->join('gen_gruposdeusuarios g', 'g.gru_id = u.usu_grupo', 'left')
            // Igual que el login web: sin distinguir mayúsculas en los tres motores.
            ->where('UPPER(u.usu_login) = ' . $db->escape(strtoupper($login)), null, false)
            ->where('u.usu_activo', 'S')
            ->get()
            ->getRowArray();

        return $user ? new self($user) : null;
    }

    public function checkLogin(): bool
    {
        return true;
    }

    public function isUserInGroup(string $group): bool
    {
        $current = trim((string) ($this->user['gru_nombre'] ?? ''));

        return $current !== '' && mb_strtolower($current) === mb_strtolower(trim($group));
    }

    public function getUserId(): ?int
    {
        return (int) $this->user['usu_id'];
    }

    public function getUserName(): ?string
    {
        return (string) ($this->user['usu_nombre'] ?? $this->user['usu_login']);
    }

    public function getUserEmail(): ?string
    {
        $email = (string) ($this->user['usu_email'] ?? '');

        return $email !== '' ? $email : null;
    }

    public function logout(): void
    {
    }

    public function checkApiToken(string $token): bool
    {
        return true;
    }

    public function isLoggedIn(): bool
    {
        return true;
    }

    public function name(): ?string
    {
        return $this->getUserName();
    }

    public function getField(string $field): mixed
    {
        return $this->user[$field] ?? '';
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

    public function login(): string
    {
        return (string) $this->user['usu_login'];
    }

    public function group(): string
    {
        return (string) ($this->user['gru_nombre'] ?? '');
    }
}
