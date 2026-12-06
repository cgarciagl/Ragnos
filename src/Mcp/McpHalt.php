<?php

namespace Ragnos\Mcp;

/** Respuesta que, fuera del servidor MCP, se habría enviado con exit. */
final class McpHalt extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly mixed $payload)
    {
        parent::__construct(is_array($payload) ? (string) ($payload['error'] ?? $payload['message'] ?? json_encode($payload, JSON_UNESCAPED_UNICODE)) : (string) $payload, $status);
    }
}
