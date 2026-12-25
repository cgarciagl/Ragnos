<?php

declare(strict_types=1);

namespace Ragnos\Chat;

/**
 * Un proveedor de modelos. La conversación llega en un formato propio de
 * Ragnos y cada proveedor la traduce al suyo:
 *
 * - ['role' => 'user', 'text' => string]
 * - ['role' => 'assistant', 'text' => string]           respuesta de una pregunta anterior
 * - ['role' => 'assistant', 'raw' => mixed]             ChatReply::$raw, sin tocar
 * - ['role' => 'tool', 'results' => list<['id', 'text', 'error']>]
 */
interface ChatProvider
{
    /**
     * @param list<array{name: string, description: string, inputSchema: array<string, mixed>}> $tools
     * @param list<array<string, mixed>>                                                        $messages
     * @param float                                                                             $deadline  microtime() en que se acaba el tiempo
     * @param (callable(): bool)|null                                                            $keepGoing se llama mientras se espera; false = cancelar
     *
     * @throws ChatException
     */
    public function send(string $system, array $tools, array $messages, float $deadline, ?callable $keepGoing = null): ChatReply;
}
