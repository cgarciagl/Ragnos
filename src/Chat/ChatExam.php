<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use InvalidArgumentException;
use Ragnos\Database\PortableSql;

/**
 * Preguntas con respuesta conocida, para saber cuánto acierta un modelo con tus
 * datos antes de encender el chat. Se califica lo que la persona vería.
 */
final class ChatExam
{
    public const RIGHT = 'right';
    public const NONE  = 'none';
    public const WRONG = 'wrong';

    /** @param list<array{q: string, expect: list<string>}> $questions */
    private function __construct(public readonly array $questions)
    {
    }

    /** @throws InvalidArgumentException */
    public static function fromFile(string $file): self
    {
        $json = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($json) || $json === [] || !array_is_list($json)) {
            throw new InvalidArgumentException($file);
        }
        $questions = [];
        foreach ($json as $i => $item) {
            $expect = is_array($item) ? ($item['expect'] ?? null) : null;
            if (!is_string($item['q'] ?? null) || trim($item['q']) === '' || !is_array($expect) || array_filter($expect, 'is_scalar') !== $expect) {
                throw new InvalidArgumentException('#' . ($i + 1));
            }
            $questions[] = ['q' => $item['q'], 'expect' => array_map('strval', array_values($expect))];
        }

        return new self($questions);
    }

    /** @param list<string> $expect */
    public static function grade(array $expect, ?ChatAnswer $answer): string
    {
        $cells = [];
        foreach ($answer?->evidence ?? [] as $item) {
            foreach ($item->rows as $row) {
                array_push($cells, ...$row);
            }
        }
        if ($cells === []) {
            // Nada que mostrar: es lo correcto solo si no había nada que encontrar.
            return $expect === [] ? self::RIGHT : self::NONE;
        }
        foreach ($expect as $wanted) {
            $found = array_filter($cells, static fn (string $cell): bool => self::same($wanted, $cell));
            if ($found === []) {
                return self::WRONG;
            }
        }

        return $expect === [] ? self::WRONG : self::RIGHT;
    }

    /** Una cifra debe ser igual ($1,234.50 = 1234.5); un texto basta con que aparezca. */
    private static function same(string $wanted, string $cell): bool
    {
        if (is_numeric($wanted)) {
            $number = (string) preg_replace('/[^\d.\-]/', '', $cell);

            return preg_match('/\p{L}/u', $cell) !== 1 && is_numeric($number) && abs((float) $number - (float) $wanted) < 0.005;
        }

        return str_contains((string) PortableSql::fold($cell), (string) PortableSql::fold($wanted));
    }
}
