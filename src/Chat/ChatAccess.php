<?php

declare(strict_types=1);

namespace Ragnos\Chat;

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
