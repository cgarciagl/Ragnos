<?php

namespace Ragnos\Mcp;

/**
 * Marca que el código corre dentro del servidor MCP (php spark ragnos:mcp).
 *
 * Ahí no hay petición HTTP que terminar: las salidas que normalmente envían
 * la respuesta y hacen exit (returnAsJSON, el 401/403 de la API, las
 * redirecciones) lanzan McpHalt con el estado y los datos, y el servidor
 * los convierte en el resultado de la herramienta sin detenerse.
 */
final class McpRuntime
{
    private static bool $active = false;

    public static function activate(bool $active = true): void
    {
        self::$active = $active;
    }

    public static function isActive(): bool
    {
        return self::$active;
    }

    /** Si el servidor MCP está activo, corta aquí con los datos de la respuesta. */
    public static function haltIfActive(int $status, mixed $payload): void
    {
        if (self::$active) {
            throw new McpHalt($status, $payload);
        }
    }
}
