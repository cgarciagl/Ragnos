<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use Ragnos\Auth\RagnosAuthInterface;

/**
 * Configuración del chat integrado: las propiedades $chat* de RagnosConfig y la
 * clave del proveedor, que solo se lee de .env (ragnos.chatApiKey).
 *
 * El chat está apagado mientras $chatEnabled no sea true, y no ve ningún
 * dataset mientras no se listen en $chatDatasets.
 */
final class ChatConfig
{
    public const PROVIDERS = ['anthropic', 'openai', 'google'];

    private const URLS = [
        'openai' => 'https://api.openai.com/v1',
        'google' => 'https://generativelanguage.googleapis.com/v1beta/openai',
    ];

    private const DEFAULTS = [
        'chatEnabled'          => false,
        'chatProvider'         => 'anthropic',
        'chatModel'            => '',
        'chatBaseUrl'          => '',
        'chatEffort'           => '',
        'chatDatasets'         => [],
        'chatHiddenFields'     => [],
        'chatGroups'           => [],
        'chatInstructions'     => '',
        'chatOnlyData'         => false,
        'chatQuestionsPerHour' => 30,
        'chatMonthlyTokens'    => 10_000_000,
        'chatUserMonthlyTokens' => 2_000_000,
        'chatMaxConcurrent'    => 5,
        'chatTimeout'          => 120,
        'chatLogQuestions'     => false,
    ];

    /** @var array<string, mixed> */
    private array $values = [];

    /** @param array<string, mixed>|null $values para pruebas; null = RagnosConfig y .env */
    public function __construct(?array $values = null)
    {
        $config = $values === null ? config('RagnosConfig') : null;
        foreach (self::DEFAULTS as $name => $default) {
            // Un RagnosConfig anterior no trae estas propiedades: valen los de fábrica.
            $value = $values === null ? ($config->{$name} ?? $default) : ($values[$name] ?? $default);
            settype($value, gettype($default));
            $this->values[$name] = $value;
        }
        $this->values['chatApiKey'] = trim((string) ($values === null ? env('ragnos.chatApiKey', '') : ($values['chatApiKey'] ?? '')));
    }

    public function enabled(): bool
    {
        return $this->values['chatEnabled'];
    }

    public function provider(): string
    {
        return strtolower(trim($this->values['chatProvider']));
    }

    public function model(): string
    {
        return trim($this->values['chatModel']);
    }

    public function apiKey(): string
    {
        return $this->values['chatApiKey'];
    }

    public function baseUrl(): string
    {
        $url = rtrim(trim($this->values['chatBaseUrl']), '/');

        return $url !== '' ? $url : (self::URLS[$this->provider()] ?? 'https://api.anthropic.com');
    }

    public function effort(): string
    {
        return trim($this->values['chatEffort']);
    }

    /** Contexto del negocio que escribe el dueño del sistema para el asistente. */
    public function instructions(): string
    {
        return trim($this->values['chatInstructions']);
    }

    /** true = del modelo no se muestra ningún texto, solo los resultados de sus consultas. */
    public function onlyData(): bool
    {
        return $this->values['chatOnlyData'];
    }

    public function questionsPerHour(): int
    {
        return max(0, $this->values['chatQuestionsPerHour']);
    }

    public function monthlyTokens(): int
    {
        return max(0, $this->values['chatMonthlyTokens']);
    }

    /** De cada persona, para que una sola no agote el mes de todos. */
    public function userMonthlyTokens(): int
    {
        return max(0, $this->values['chatUserMonthlyTokens']);
    }

    public function maxConcurrent(): int
    {
        return max(0, $this->values['chatMaxConcurrent']);
    }

    /** Segundos que puede durar una pregunta completa, con todas sus consultas. */
    public function timeout(): int
    {
        return max(10, $this->values['chatTimeout']);
    }

    public function logQuestions(): bool
    {
        return $this->values['chatLogQuestions'];
    }

    /** @return array<string, list<string>> */
    public function hiddenFields(): array
    {
        return array_map(static fn ($fields): array => array_map('strval', array_values((array) $fields)), $this->values['chatHiddenFields']);
    }

    /**
     * Las entradas de $Ragnos_openapi_controllers que el chat puede usar.
     *
     * @param list<array<string, mixed>> $entries
     *
     * @return list<array<string, mixed>>
     */
    public function datasets(array $entries): array
    {
        $allowed = array_map('strval', $this->values['chatDatasets']);
        if (in_array('*', $allowed, true)) {
            return array_values($entries);
        }

        return array_values(array_filter($entries, static fn (array $entry): bool => in_array(self::entryId($entry), $allowed, true)));
    }

    /** @param array<string, mixed> $entry */
    public static function entryId(array $entry): string
    {
        return (string) ($entry['id'] ?? trim(strtolower((string) ($entry['path'] ?? '')), '/'));
    }

    /** ¿Este usuario puede usar el chat? (además de sus permisos en cada dataset) */
    public function allows(RagnosAuthInterface $auth): bool
    {
        $groups = $this->values['chatGroups'];
        if ($groups === []) {
            return true;
        }
        foreach ($groups as $group) {
            if ($auth->isUserInGroup((string) $group)) {
                return true;
            }
        }

        return false;
    }

    /** ¿El servidor está en este equipo o en la red local? (los datos no salen a Internet) */
    public function isLocal(): bool
    {
        $host = trim((string) parse_url($this->baseUrl(), PHP_URL_HOST), '[]');
        if ($host === 'localhost' || str_ends_with($host, '.local') || !str_contains($host, '.') && !str_contains($host, ':')) {
            return true;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * Lo que falta para que funcione: claves de Chat.problem_* (vacío = listo).
     *
     * @param list<array<string, mixed>> $entries
     *
     * @return list<string>
     */
    public function problems(array $entries): array
    {
        $scheme = strtolower((string) parse_url($this->baseUrl(), PHP_URL_SCHEME));

        return array_keys(array_filter([
            'curl'     => !function_exists('curl_init'),
            'provider' => !in_array($this->provider(), self::PROVIDERS, true),
            'model'    => $this->model() === '',
            'url'      => !in_array($scheme, ['http', 'https'], true),
            'key'      => $this->apiKey() === '' && !$this->isLocal(),
            // La clave y los datos viajarían a la vista de la red.
            'insecure' => $scheme === 'http' && !$this->isLocal(),
            'datasets' => $this->datasets($entries) === [],
        ]));
    }
}
