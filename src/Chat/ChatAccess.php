<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use Ragnos\Mcp\DatasetGateway;
use Ragnos\Mcp\McpIdentity;
use Throwable;

/** Qué datasets ofrece el chat, con qué proveedor, y a quién. */
final class ChatAccess
{
    /** @return list<array<string, mixed>> entradas registradas (sin la demo, si se quitó) */
    public static function registered(): array
    {
        $entries = config('RagnosConfig')->Ragnos_openapi_controllers ?? [];
        // App\Libraries\DemoData es de la aplicación: un proyecto puede no tenerla.
        if (class_exists(\App\Libraries\DemoData::class)) {
            $entries = \App\Libraries\DemoData::filterOpenApiEntries($entries);
        }

        return array_values($entries);
    }

    public static function provider(ChatConfig $config): ChatProvider
    {
        return $config->provider() === 'anthropic' ? new AnthropicProvider($config) : new OpenAiProvider($config);
    }

    /**
     * Nombres de $chatHiddenFields que no existen: con un error de dedo, el
     * campo que se quería ocultar llegaría al modelo sin que nadie lo note.
     *
     * @param list<array<string, mixed>> $entries
     *
     * @return list<string> 'dataset' o 'dataset.campo'
     */
    public static function unknownHiddenFields(ChatConfig $config, array $entries): array
    {
        if ($config->hiddenFields() === []) {
            return [];
        }
        helper(['Ragnos\Helpers\utiles_helper', 'Ragnos\Helpers\ragnos_helper']); // el doctor corre sin ellos
        // Solo lee los nombres de los campos: no depende de los permisos de nadie.
        $anyone = new class () implements McpIdentity {
            public function checkLogin(): bool { return true; }
            public function isLoggedIn(): bool { return true; }
            public function checkApiToken(string $token): bool { return true; }
            public function logout(): void {}
            public function isUserInGroup(string $group): bool { return true; }
            public function checkUserInGroup(string|array $grupos): void {}
            public function hasUserPermission(string $permission): bool { return true; }
            public function getUserId(): ?int { return 0; }
            public function getUserName(): ?string { return ''; }
            public function getUserEmail(): ?string { return null; }
            public function name(): ?string { return ''; }
            public function getField(string $field): mixed { return ''; }
            public function login(): string { return ''; }
            public function group(): string { return ''; }
        };

        return ChatSession::isolated(static fn (): array => (new DatasetGateway($entries, $anyone, $config->hiddenFields(), true))->unknownHiddenFields());
    }

    /**
     * ¿Se le muestra el chat a la persona de esta sesión? Se pregunta en cada
     * página: apagado no cuesta nada, y encendido solo mira su grupo.
     */
    public static function available(?ChatConfig $config = null): bool
    {
        try {
            $config ??= new ChatConfig();
            if (!$config->enabled()) {
                return false;
            }
            $auth = service('Admin_aut');

            return $config->problems(self::registered()) === [] && $auth->isLoggedIn() && $config->allows($auth);
        } catch (Throwable $e) {
            log_message('error', '[Chat] ' . $e->getMessage());

            return false;
        }
    }
}
