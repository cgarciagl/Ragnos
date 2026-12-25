<?php

declare(strict_types=1);

namespace Ragnos\Chat;

/** Lo que el chat le entrega a la pantalla (o a la terminal). */
final class ChatAnswer
{
    /**
     * @param list<array{dataset: string, title: string, path: string}>        $sources datasets que consultó de verdad
     * @param list<array{tool: string, args: array<mixed>|null, error: bool}>  $queries
     */
    public function __construct(
        public readonly string $text,
        public readonly array $sources,
        public readonly array $queries,
        public readonly int $tokensIn,
        public readonly int $tokensOut,
        public readonly int $calls,
    ) {
    }
}
