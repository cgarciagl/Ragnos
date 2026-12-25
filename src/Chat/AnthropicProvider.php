<?php

declare(strict_types=1);

namespace Ragnos\Chat;

/** Claude, por la Messages API de Anthropic. */
final class AnthropicProvider implements ChatProvider
{
    private const API_VERSION = '2026-10-21';
    private const MAX_TOKENS  = 16000;

    public function __construct(private ChatConfig $config, private ChatHttp $http = new ChatHttp())
    {
    }

    public function send(string $system, array $tools, array $messages, float $deadline, ?callable $keepGoing = null): ChatReply
    {
        $payload = [
            'model'      => $this->config->model(),
            'max_tokens' => self::MAX_TOKENS,
            // Lo que no cambia entre preguntas (herramientas e instrucciones) queda
            // en la caché del proveedor y cuesta una fracción en las siguientes.
            'system'        => [['type' => 'text', 'text' => $system, 'cache_control' => ['type' => 'ephemeral']]],
            'cache_control' => ['type' => 'ephemeral'],
            'messages'      => array_map($this->message(...), $messages),
        ];
        if ($tools !== []) {
            $payload['tools'] = array_map(static fn (array $tool): array => [
                'name'         => $tool['name'],
                'description'  => $tool['description'],
                'input_schema' => $tool['inputSchema'],
            ], $tools);
        }
        if ($this->config->effort() !== '') {
            $payload['output_config'] = ['effort' => $this->config->effort()];
        }

        $body = $this->http->post($this->config->baseUrl() . '/v1/messages', [
            'x-api-key'         => $this->config->apiKey(),
            'anthropic-version' => self::API_VERSION,
        ], $payload, $deadline, $keepGoing);

        $data = json_decode($body, true);
        $stop = (string) ($data['stop_reason'] ?? '');
        if ($stop === 'refusal') {
            throw new ChatException('refused', 'El modelo se negó: ' . json_encode($data['stop_details'] ?? null));
        }

        $text  = '';
        $calls = [];
        foreach (is_array($data['content'] ?? null) ? $data['content'] : [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= (string) $block['text'];
            }
            // Cortada por longitud, una consulta puede venir a medias: no se ejecuta.
            if (($block['type'] ?? '') === 'tool_use' && $stop === 'tool_use') {
                $calls[] = ['id' => (string) $block['id'], 'name' => (string) $block['name'], 'args' => is_array($block['input'] ?? null) ? $block['input'] : null];
            }
        }
        $usage = $data['usage'] ?? [];

        return new ChatReply(
            $text,
            $calls,
            // Sin convertir a arreglos: {} y [] deben volver como llegaron.
            json_decode($body)->content ?? [],
            (int) ($usage['input_tokens'] ?? 0) + (int) ($usage['cache_read_input_tokens'] ?? 0) + (int) ($usage['cache_creation_input_tokens'] ?? 0),
            (int) ($usage['output_tokens'] ?? 0),
            $stop === 'max_tokens',
        );
    }

    /** @param array<string, mixed> $message */
    private function message(array $message): array
    {
        if ($message['role'] === 'tool') {
            // Todos los resultados de una respuesta van en un solo mensaje.
            return ['role' => 'user', 'content' => array_map(static fn (array $result): array => [
                'type'        => 'tool_result',
                'tool_use_id' => $result['id'],
                'content'     => $result['text'],
            ] + ($result['error'] ? ['is_error' => true] : []), $message['results'])];
        }
        if (isset($message['raw'])) {
            return ['role' => 'assistant', 'content' => $message['raw']];
        }

        return ['role' => $message['role'], 'content' => $message['text']];
    }
}
