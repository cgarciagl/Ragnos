<?php

declare(strict_types=1);

namespace Ragnos\Chat;

/** Una respuesta del modelo, igual para todos los proveedores. */
final class ChatReply
{
    /**
     * @param list<array{id: string, name: string, args: array<mixed>|null}> $calls consultas que pide (args null = JSON ilegible)
     * @param mixed                                                         $raw   el mensaje tal como llegó: se devuelve intacto en la petición siguiente
     */
    public function __construct(
        public readonly string $text,
        public readonly array $calls,
        public readonly mixed $raw,
        public readonly int $tokensIn,
        public readonly int $tokensOut,
        public readonly bool $truncated = false,
    ) {
    }
}
