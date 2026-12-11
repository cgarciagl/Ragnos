<?php

declare(strict_types=1);

namespace Ragnos\Generators;

/**
 * Textos de los generadores (ragnos:make, ragnos:make:query, validación de
 * specs) en el idioma de la aplicación (app.defaultLocale).
 *
 * Los {0}, {1}… se reemplazan aquí y no con el MessageFormatter de lang(),
 * que trata la comilla simple como escape y se comería las de "la tabla 'x'".
 */
final class Msg
{
    public static function t(string $key, string|int|float ...$args): string
    {
        $text = lang('Make.' . $key);
        if ($args === []) {
            return $text;
        }
        $pairs = [];
        foreach (array_values($args) as $i => $value) {
            $pairs['{' . $i . '}'] = (string) $value;
        }

        return strtr($text, $pairs);
    }
}
