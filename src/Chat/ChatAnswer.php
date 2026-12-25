<?php

declare(strict_types=1);

namespace Ragnos\Chat;

/** Lo que el chat le entrega a la pantalla (o a la terminal). */
final class ChatAnswer
{
    /**
     * @param list<array{dataset: string, title: string, path: string}>        $sources datasets que consultó de verdad
     * @param list<array{tool: string, args: array<mixed>|null, error: bool}>  $queries
     * @param list<ChatEvidence>                                               $evidence resultados que pinta Ragnos
     * @param list<string>                                                     $notes    avisos de Ragnos sobre la respuesta
     */
    public function __construct(
        public readonly string $text,
        public readonly array $sources,
        public readonly array $queries,
        public readonly int $tokensIn,
        public readonly int $tokensOut,
        public readonly int $calls,
        public readonly array $evidence = [],
        public readonly array $notes = [],
    ) {
    }

    /** Lo que se mostró, como texto: así el modelo sabe a qué se refiere «el primero» en la pregunta siguiente. */
    public function asText(): string
    {
        return trim(implode("\n\n", array_filter([$this->text, ...array_map(static fn (ChatEvidence $item): string => $item->asText(), $this->evidence)])));
    }
}
