<?php

declare(strict_types=1);

namespace Ragnos\Chat;

/**
 * Servidores compatibles con la API de OpenAI (chat/completions con
 * herramientas): OpenAI, Google (Gemini), Ollama, vLLM, LM Studio, OpenRouter y
 * otros.
 */
final class OpenAiProvider implements ChatProvider
{
    private const MAX_TOKENS = 16000;

    public function __construct(private ChatConfig $config, private ChatHttp $http = new ChatHttp())
    {
    }

    public function send(string $system, array $tools, array $messages, float $deadline, ?callable $keepGoing = null): ChatReply
    {
        $list = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $message) {
            if ($message['role'] === 'tool') {
                foreach ($message['results'] as $result) {
                    $list[] = ['role' => 'tool', 'tool_call_id' => $result['id'], 'content' => $result['text']];
                }
                continue;
            }
            $list[] = $message['raw'] ?? ['role' => $message['role'], 'content' => $message['text']];
        }

        $official = parse_url($this->config->baseUrl(), PHP_URL_HOST) === 'api.openai.com';
        $payload  = [
            'model'    => $this->config->model(),
            'messages' => $list,
            'stream'   => false,
            // OpenAI cambió el nombre; los demás servidores conservan el anterior.
            $official ? 'max_completion_tokens' : 'max_tokens' => self::MAX_TOKENS,
        ];
        if ($tools !== []) {
            $google           = $this->config->provider() === 'google';
            $payload['tools'] = array_map(static fn (array $tool): array => [
                'type'     => 'function',
                'function' => ['name' => $tool['name'], 'description' => $tool['description'], 'parameters' => $google ? self::plainSchema($tool['inputSchema']) : $tool['inputSchema']],
            ], $tools);
        }
        if ($this->config->effort() !== '') {
            $payload['reasoning_effort'] = $this->config->effort();
        }

        $headers = $this->config->apiKey() !== '' ? ['Authorization' => 'Bearer ' . $this->config->apiKey()] : [];
        $data    = json_decode($this->http->post($this->config->baseUrl() . '/chat/completions', $headers, $payload, $deadline, $keepGoing), true);

        $choice  = $data['choices'][0] ?? null;
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : null;
        if ($message === null) {
            throw new ChatException('unavailable', 'Respuesta sin mensaje: ' . mb_substr((string) json_encode($data), 0, 300));
        }
        $finish = (string) ($choice['finish_reason'] ?? '');
        if ($finish === 'content_filter' || !empty($message['refusal'])) {
            throw new ChatException('refused', 'El modelo se negó: ' . $finish);
        }

        $calls = [];
        $raw   = ['role' => 'assistant', 'content' => $message['content'] ?? ''];
        // Algunos servidores exigen que su razonamiento vuelva con la consulta.
        if (isset($message['reasoning_content'])) {
            $raw['reasoning_content'] = $message['reasoning_content'];
        }
        if ($finish !== 'length') {
            foreach (is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [] as $i => $call) {
                $arguments = $call['function']['arguments'] ?? '{}';
                $args      = is_string($arguments) ? json_decode($arguments === '' ? '{}' : $arguments, true) : $arguments;
                $id        = (string) ($call['id'] ?? '') !== '' ? (string) $call['id'] : 'call_' . count($messages) . "_{$i}";
                $calls[]   = ['id' => $id, 'name' => (string) ($call['function']['name'] ?? ''), 'args' => is_array($args) ? $args : null];
                $raw['tool_calls'][] = ['id' => $id] + $call + ['type' => 'function'];
            }
        }

        // Google no cuenta en completion_tokens lo que el modelo pensó, y lo cobra.
        $in  = (int) ($data['usage']['prompt_tokens'] ?? 0);
        $out = max((int) ($data['usage']['completion_tokens'] ?? 0), (int) ($data['usage']['total_tokens'] ?? 0) - $in);

        return new ChatReply(
            // Hay servidores que dejan el razonamiento dentro del texto.
            trim((string) preg_replace('#<think>.*?(</think>|$)#s', '', (string) ($message['content'] ?? ''))),
            $calls,
            $raw,
            $in,
            $out,
            $finish === 'length',
        );
    }

    /**
     * Google acepta solo una parte de JSON Schema: un tipo por campo y sin
     * additionalProperties ni default. Ragnos revisa los argumentos de todos modos.
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function plainSchema(array $schema): array
    {
        unset($schema['additionalProperties'], $schema['default']);
        if (is_array($schema['type'] ?? null)) {
            $schema['type'] = $schema['type'][0];
        }
        if (is_array($schema['items'] ?? null)) {
            $schema['items'] = self::plainSchema($schema['items']);
        }
        if (is_array($schema['properties'] ?? null)) {
            $schema['properties'] = array_map(self::plainSchema(...), $schema['properties']);
        }

        return $schema;
    }
}
