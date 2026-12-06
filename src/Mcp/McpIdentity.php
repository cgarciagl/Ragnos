<?php

namespace Ragnos\Mcp;

use Ragnos\Auth\RagnosAuthInterface;

/**
 * El usuario fijo con el que corre el servidor MCP, sea de la autenticación
 * nativa de Ragnos (McpAuth) o de CodeIgniter Shield (ShieldMcpAuth).
 */
interface McpIdentity extends RagnosAuthInterface
{
    /** Login con el que se eligió (para mensajes y el saludo del protocolo). */
    public function login(): string;

    /** Grupo o grupos del usuario, como texto. */
    public function group(): string;

    public function checkUserInGroup(string|array $grupos): void;
}
