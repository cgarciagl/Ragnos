<?php

declare(strict_types=1);

namespace Ragnos\Mcp;

/**
 * Quita de un texto los caracteres que una persona no ve en la pantalla pero
 * que un modelo de lenguaje sí lee: con ellos se puede esconder una orden
 * completa dentro de un nombre o un comentario que se ve normal.
 *
 * - Etiquetas Unicode (U+E0000 a U+E007F): una copia invisible del ASCII.
 * - Selectores de variación suplementarios (U+E0100 a U+E01EF) seguidos: cada
 *   uno puede llevar un byte. Uno solo es legítimo en nombres japoneses.
 * - Controles de dirección (U+202A a U+202E, U+2066 a U+2069): muestran el
 *   texto en otro orden del que tiene.
 * - Espacios de ancho cero y separadores invisibles (U+200B, U+2060 a U+2064,
 *   U+FEFF).
 *
 * Se conservan los que el texto normal necesita: U+200C y U+200D (persa,
 * lenguas de la India, emojis compuestos) y U+200E y U+200F (árabe y hebreo).
 */
final class HiddenText
{
    private const PATTERN = '/[\x{E0000}-\x{E007F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{200B}\x{2060}-\x{2064}\x{FEFF}]|[\x{E0100}-\x{E01EF}]{2,}/u';

    /** Limpia los textos de $data (también anidados) y suma en $removed los caracteres quitados. */
    public static function strip(mixed $data, int &$removed = 0): mixed
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = self::strip($value, $removed);
            }

            return $data;
        }
        if (!is_string($data) || $data === '') {
            return $data;
        }

        // Con UTF-8 inválido el patrón no se puede aplicar (null): encode() hará la
        // misma sustitución al responder, así que se adelanta aquí.
        if (!mb_check_encoding($data, 'UTF-8')) {
            $data = mb_scrub($data, 'UTF-8');
        }

        return preg_replace_callback(self::PATTERN, static function (array $m) use (&$removed): string {
            $removed += mb_strlen($m[0], 'UTF-8');

            return '';
        }, $data) ?? '';
    }
}
