<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use Ragnos\Database\PortableSql;

/**
 * Coteja el texto del modelo con lo que devolvieron las consultas. Una cifra o
 * un nombre que no esté en los resultados, en la pregunta o en lo ya
 * conversado no se muestra: puede ser inventado.
 */
final class ChatFacts
{
    private const NUMBER = '/(?<![\p{L}\d_])\d+(?:[.,]\d+)*/u';

    /** Palabras que multiplican la cifra que las precede. «mil millones» va antes que «mil». */
    private const SCALES = '/^\s*(?:(mil millones|billions?|bilh(?:ão|ões)|milliards?)|(mill[oó]n(?:es)?|millions?|milh(?:ão|ões)|M\b)|(mil\b|mille\b|milliers\b|thousand|k\b))/iu';

    private const WORDS = [
        'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'doce' => 12, 'trece' => 13, 'catorce' => 14, 'quince' => 15, 'veinte' => 20, 'treinta' => 30, 'cien' => 100,
        'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'twenty' => 20, 'thirty' => 30,
        'deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'sept' => 7, 'huit' => 8, 'dix' => 10, 'douze' => 12, 'treize' => 13, 'quatorze' => 14, 'quinze' => 15, 'vingt' => 20, 'trente' => 30,
        'dois' => 2, 'duas' => 2, 'quatro' => 4, 'sete' => 7, 'oito' => 8, 'nove' => 9, 'dez' => 10, 'onze' => 11, 'doze' => 12, 'treze' => 13, 'vinte' => 20, 'trinta' => 30, 'cem' => 100,
    ];

    private const MONTHS = [
        ['enero', 'january', 'janeiro', 'janvier'], ['febrero', 'february', 'fevereiro', 'fevrier'], ['marzo', 'march', 'marco', 'mars'], ['abril', 'april', 'avril'],
        ['mayo', 'may', 'maio', 'mai'], ['junio', 'june', 'junho', 'juin'], ['julio', 'july', 'julho', 'juillet'], ['agosto', 'august', 'aout'],
        ['septiembre', 'setiembre', 'september', 'setembro', 'septembre'], ['octubre', 'october', 'outubro', 'octobre'], ['noviembre', 'november', 'novembro', 'novembre'], ['diciembre', 'december', 'dezembro', 'decembre'],
    ];

    /** @var array<string, float> cifras respaldadas, por su valor */
    private array $numbers = [];

    /** @var array<string, true> las mismas como se escriben: teléfonos, folios */
    private array $written = [];

    /** @var array<string, true> palabras respaldadas, sin acentos ni mayúsculas */
    private array $words = [];

    /** @var list<array{names: list<string>, about: list<string>, result: int, numbers: array<string, float>}> */
    private array $rows = [];

    private int $count = 0;

    /** @var array<string, float> cifras que no pertenecen a una fila en particular */
    private array $loose = [];

    /** En alemán todos los sustantivos llevan mayúscula: solo dos seguidas se toman por un nombre. */
    private bool $capitalNouns;

    public function __construct(string $known)
    {
        $this->capitalNouns = ChatLanguage::of($known) === 'de';
        $this->know($known . ' 0 ' . date('Y-m-d'));
        foreach (self::MONTHS as $names) {
            foreach ($names as $name) {
                $this->words[$name] = true;
            }
        }
    }

    /** Texto que se da por cierto: la pregunta, los títulos y etiquetas, lo ya conversado. */
    public function know(string $text): void
    {
        $this->loose += $this->learn($text);
    }

    /**
     * @param array<string, mixed> $data  resultado de una consulta
     * @param list<string>         $about nombres por los que se filtró: todas sus filas son de ellos
     */
    public function addResult(array $data, array $about = []): void
    {
        $this->know(implode('. ', $about));
        $about = array_map(static fn (string $name): string => PortableSql::fold($name), $about);
        $rows = is_array($data['record'] ?? null) ? [$data['record']] : (is_array($data['rows'] ?? null) ? $data['rows'] : []);
        $this->know(count($rows) . ' ' . (is_scalar($data['total'] ?? null) ? $data['total'] : ''));
        foreach ($rows as $row) {
            $names   = [];
            $numbers = [];
            foreach ((array) $row as $column => $value) {
                if (!is_scalar($value) || (string) $value === '') {
                    continue;
                }
                $value  = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $values = $this->learn($value);
                $period = preg_match('/_(year|month)$/', (string) $column) === 1;
                if ($period || preg_match('/\p{L}{3}/u', $value) === 1) {
                    $names[] = PortableSql::fold(trim($value));
                }
                if (!$period) {
                    $numbers += $values;
                    continue;
                }
                $this->loose += $values;
                if (preg_match('/^\d{4}-(\d{2})$/', trim($value), $m) === 1) {
                    // «may» también es un verbo: en inglés, ese mes solo no se reconoce.
                    array_push($names, ...array_diff(self::MONTHS[(int) $m[1] - 1] ?? [], ['may']));
                }
            }
            $this->rows[] = ['names' => $names, 'about' => $about, 'result' => $this->count, 'numbers' => $numbers];
        }
        $this->count++;
    }

    /**
     * El texto sin las tablas ni las listas que repiten los resultados: esas las
     * pinta Ragnos, y así ninguna cifra queda junto al nombre equivocado.
     */
    public function prose(string $text): string
    {
        $text  = (string) preg_replace('/```.*?(```|$)/s', '', $text);
        $lines = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $item = preg_replace('/^\s*(?:[-*•]|\d+[.)])\s+/u', '', $line, 1, $isItem);
            // «Pagos: Año es 2004 · Suma de Monto» y «Año | Suma»: imita lo que escribe Ragnos.
            if (preg_match('/^\s*\|.*\||\s[|·]\s/u', $line) === 1 || ($isItem > 0 && ($this->figures((string) $item) !== [] || $this->namesIn((string) $item) !== []))) {
                continue;
            }
            $lines[] = $line;
        }

        return trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));
    }

    /**
     * El texto sin direcciones web: una respuesta nunca manda a otro sitio, y
     * si la dirección es un dato del registro, está en la tabla.
     */
    public static function withoutLinks(string $text, string $instead): string
    {
        return (string) preg_replace('~(?:\b[a-z][a-z0-9+.-]*://|\bwww\.)\S+|(?<![@\w.])(?:[\w-]+\.)+[a-z]{2,24}/\S*~iu', $instead, $text);
    }

    /** @return list<string> cifras y nombres del texto sin respaldo, tal como están escritos */
    public function problems(string $text): array
    {
        $text  = (string) preg_replace('/^\s*\d+[.)]\s/m', '', str_replace(['**', '`'], '', $text));
        $wrong = [];
        // «Motor Mint Inc. fue…» sigue siendo la misma frase.
        foreach (preg_split('/(?<=[.!?;])\s+(?=[\p{Lu}¿¡])|\R/u', $text) ?: [] as $sentence) {
            $names = $this->namesIn($sentence);
            foreach ($this->figures($sentence) as [$written, $value, $decimals, $scale]) {
                if (!isset($this->written[$written]) && !self::has($this->numbers, $value, $decimals, $scale)) {
                    $wrong[] = $written;
                } elseif ($names !== [] && !self::has($this->loose, $value, $decimals, $scale) && !$this->belongs($names, $value, $decimals, $scale)) {
                    $wrong[] = $written; // es de otra fila: el monto de un cliente junto al nombre de otro
                }
            }
            // La primera palabra lleva mayúscula por serlo, no por ser un nombre.
            preg_match_all('/(?<=[\p{L}\d,)+&.\'’] )(?:\p{Lu}\p{Ll}{2,}|\p{Lu}{5,})(?![\p{L}])/u', $sentence, $found);
            foreach ($found[0] as $word) {
                if (!$this->knows($word) && (!$this->capitalNouns || preg_match('/\p{Lu}[\p{L}.&]+ ' . $word . '|' . $word . ' \p{Lu}/u', $sentence) === 1)) {
                    $wrong[] = $word;
                }
            }
        }

        return array_values(array_unique($wrong));
    }

    /**
     * Lo que la pregunta pide y ninguna consulta tomó en cuenta: un año, un mes,
     * un nombre o una opción de una lista («en disputa»). Es la forma más común
     * de dar un dato cierto que contesta otra cosa.
     *
     * @param list<array{args: array<mixed>, names: array<string, string>, fields: list<array<string, mixed>>}> $queries las que encontraron algo
     * @param string                                                               $common títulos y etiquetas: no son condiciones
     *
     * @return list<string>
     */
    public static function ignored(string $question, array $queries, string $common): array
    {
        $values  = '';
        $grouped = [];
        foreach ($queries as $query) {
            $args    = $query['args'];
            $values .= ' ' . implode(' ', $query['names']); // el nombre de lo que se filtró por su llave
            foreach ((array) ($args['filters'] ?? []) as $filter) {
                $values .= ' ' . (is_scalar($filter['value'] ?? null) ? $filter['value'] : '');
            }
            foreach (['query', 'id', 'master', 'limit'] as $name) {
                $values .= ' ' . (is_scalar($args[$name] ?? null) ? $args[$name] : '');
            }
            foreach ((array) ($args['group_by'] ?? []) as $group) {
                $grouped[] = is_array($group) ? (string) ($group['field'] ?? '') : (string) $group;
                $grouped[] = is_array($group) ? (string) ($group['period'] ?? '') : '';
            }
        }
        $used    = PortableSql::fold($values);
        $byDate  = array_filter($grouped, static fn (string $name): bool => preg_match('/^(year|month)\b/i', $name) === 1) !== [];
        $byMonth = array_filter($grouped, static fn (string $name): bool => preg_match('/^month\b/i', $name) === 1) !== [];
        $ignored = [];

        foreach (['m[eê]s|month|mois' => [$byMonth, 'mensual(?:es)?|mensal|mensais|mensuel(?:le)?s?|monthly'], 'a[ñn]o|year|ann[eé]e|an' => [$byDate, 'anual(?:es)?|anuais|annuel(?:le)?s?|yearly|annual']] as $period => [$done, $word]) {
            if (!$done && preg_match("/(?<!\\p{L})(?:(?:por|cada|al|ao|by|per|each|every|par|chaque) (?:{$period})|{$word})(?!\\p{L})/iu", $question, $m) === 1) {
                $ignored[] = $m[0];
            }
        }

        preg_match_all('/(?<![\p{L}\d.,])\d{3,}(?:[.,]\d+)*(?![\p{L}\d])/u', $question, $found);
        foreach ($found[0] as $number) {
            $plain = (string) preg_replace('/[.,](?=\d{3}(\D|$))/', '', $number);
            if (!str_contains($values, $plain) && !($byDate && preg_match('/^(19|20)\d\d$/', $plain) === 1)) {
                $ignored[] = $number;
            }
        }

        preg_match_all('/\p{L}+/u', $question, $found, PREG_OFFSET_CAPTURE);
        $run = [];
        $end = -1;
        foreach ($found[0] as $i => [$word, $at]) {
            $folded = PortableSql::fold($word);
            $upper  = preg_match('/^\p{Lu}/u', $word) === 1;
            foreach (self::MONTHS as $month => $names) {
                // «may» y «march» también son verbos: en inglés, solo con mayúscula.
                if (in_array($folded, $names, true) && ($upper || !in_array($folded, ['may', 'march'], true))
                    && !$byMonth && preg_match('/-0?' . ($month + 1) . '(\D|$)/', $values) !== 1) {
                    $ignored[] = $word;
                }
            }

            foreach ($queries as $query) {
                foreach ($query['fields'] as $field) {
                    if (!is_array($field['options'] ?? null) || count($field['options']) > 40 || in_array($field['name'], $grouped, true)) {
                        continue;
                    }
                    foreach ($field['options'] as $key => $label) {
                        if (is_scalar($label) && (self::mentions($folded, PortableSql::fold((string) $label)) || self::mentions($folded, PortableSql::fold((string) $key))) && !self::contains($used, (string) $key) && !self::contains($used, (string) $label)
                            && !self::sharesStem($folded, $used)) {
                            $ignored[] = $word;
                        }
                    }
                }
            }

            // Un nombre propio de varias palabras cuenta como uno: basta con usar una de ellas.
            $starts = $i === 0 || preg_match('/[.!?¿¡:]\s*$/u', substr($question, 0, $at)) === 1;
            if ($upper && !$starts && mb_strlen($word) > 2 && !self::sharesStem($folded, PortableSql::fold($common)) && !in_array($folded, array_merge(...self::MONTHS), true)) {
                if ($run !== [] && trim(substr($question, $end, $at - $end), " +&.-'") !== '') {
                    self::closeRun($run, $used, $ignored);
                    $run = [];
                }
                $run[] = $word;
                $end   = $at + strlen($word);
            }
        }
        self::closeRun($run, $used, $ignored);
        if (ChatLanguage::of($question) === 'de') {
            // Un sustantivo suelto no es un nombre: «Kunden».
            $ignored = array_filter($ignored, static fn (string $word): bool => str_contains($word, ' ') || self::isMonth($word) || preg_match('/^\p{Lu}/u', $word) !== 1);
        }

        return array_values(array_unique($ignored));
    }

    /**
     * Valores por los que se filtró y que la pregunta no dice: «Germany» cuando
     * preguntaron por Alemania. Ragnos no sabe si es una traducción o un error,
     * así que se le dice a la persona.
     *
     * @param list<array{args: array<mixed>, names: array<string, string>, fields: list<array<string, mixed>>}> $queries
     *
     * @return list<string>
     */
    public static function rewritten(string $question, array $queries): array
    {
        $question = PortableSql::fold($question);
        $values   = [];
        foreach ($queries as $query) {
            $lists = array_column(array_filter($query['fields'], static fn (array $field): bool => !empty($field['options'])), 'name');
            $texts = [is_scalar($query['args']['query'] ?? null) ? (string) $query['args']['query'] : ''];
            foreach ((array) ($query['args']['filters'] ?? []) as $filter) {
                if (is_scalar($filter['value'] ?? null) && in_array($filter['op'] ?? '', ['=', 'contains'], true) && !in_array($filter['field'] ?? '', $lists, true)) {
                    $texts[] = $query['names'][$filter['field'] ?? ''] ?? (string) $filter['value'];
                }
            }
            foreach ($texts as $text) {
                $words = preg_split('/[^\p{L}]+/u', PortableSql::fold($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                if ($words !== [] && array_filter($words, static fn (string $word): bool => self::sharesStem($word, $question)) === []) {
                    $values[] = trim($text);
                }
            }
        }

        return array_values(array_unique($values));
    }

    /**
     * @param list<string> $run
     * @param list<string> $ignored
     */
    private static function closeRun(array $run, string $used, array &$ignored): void
    {
        foreach ($run as $word) {
            if (self::sharesStem(PortableSql::fold($word), $used)) {
                return;
            }
        }
        if ($run !== []) {
            $ignored[] = implode(' ', $run);
        }
    }

    public static function isMonth(string $word): bool
    {
        return in_array(PortableSql::fold($word), array_merge(...self::MONTHS), true);
    }

    private static function contains(string $used, string $value): bool
    {
        $value = PortableSql::fold($value);

        return $value !== '' && preg_match('/(^|[^\p{L}\d])' . preg_quote($value, '/') . '($|[^\p{L}\d])/u', $used) === 1;
    }

    /** «canceladas» o «cancelaron» mencionan la opción «Cancelado». */
    private static function mentions(string $word, string $label): bool
    {
        foreach (preg_split('/[^\p{L}]+/u', $label, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (mb_strlen($part) >= 5 && self::commonPrefix($word, $part) >= max(5, mb_strlen($part) - 3)) {
                return true;
            }
        }

        return false;
    }

    /** ¿Alguna palabra del texto empieza igual? Francia y France, Alemania no. */
    private static function sharesStem(string $word, string $text): bool
    {
        foreach (preg_split('/[^\p{L}\d]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $other) {
            if ($word === $other || self::commonPrefix($word, $other) >= 4) {
                return true;
            }
        }

        return false;
    }

    private static function commonPrefix(string $a, string $b): int
    {
        $max = min(mb_strlen($a), mb_strlen($b));
        for ($i = 0; $i < $max && mb_substr($a, $i, 1) === mb_substr($b, $i, 1); $i++);

        return $i;
    }

    private function knows(string $word): bool
    {
        $word = PortableSql::fold($word);

        return isset($this->words[$word]) || (mb_strlen($word) > 4 && isset($this->words['~' . mb_substr($word, 0, 4)]));
    }

    /** @return array<string, float> las cifras del texto, ya aprendidas */
    private function learn(string $text): array
    {
        $numbers = [];
        foreach ($this->figures($text, false) as [$written, $value, , $scale]) {
            $this->written[$written] = true;
            foreach ($value as $number) {
                $numbers[(string) $number] = $number;
                if ($scale > 1) {
                    $numbers[(string) ($number * $scale)] = $number * $scale; // «50 mil» también es 50,000
                }
            }
        }
        foreach (preg_split('/[^\p{L}]+/u', PortableSql::fold($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $this->words[$word] = true;
            if (mb_strlen($word) > 4) {
                $this->words['~' . mb_substr($word, 0, 4)] = true;
            }
        }
        $this->numbers += $numbers;

        return $numbers;
    }

    /**
     * @return list<array{0: string, 1: list<float>, 2: int, 3: float}> como está escrita, valores
     *                                                                  posibles, decimales y escala
     */
    private function figures(string $text, bool $spelled = true): array
    {
        // «189 840,15», como se escribe en francés, es una sola cifra.
        $text   = (string) preg_replace_callback('/(?<![\d.,])\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})+(?!\d)/u', static fn (array $m): string => (string) preg_replace('/\D+/', '', $m[0]), $text);
        $result = [];
        preg_match_all(self::NUMBER, $text, $found, PREG_OFFSET_CAPTURE);
        foreach ($found[0] as [$written, $at]) {
            $scale = 1.0;
            if (preg_match(self::SCALES, substr($text, $at + strlen($written), 40), $m) === 1) {
                $scale = ($m[1] ?? '') !== '' ? 1e9 : (($m[2] ?? '') !== '' ? 1e6 : 1e3);
            }
            [$values, $decimals] = self::values($written);
            $result[] = [$written, $values, $decimals, $scale];
        }
        if ($spelled) {
            preg_match_all('/\p{L}+/u', $text, $found);
            foreach ($found[0] as $word) {
                $value = self::WORDS[mb_strtolower($word)] ?? null;
                if ($value !== null) {
                    $result[] = [$word, [(float) $value], 0, 1.0];
                }
            }
        }

        return $result;
    }

    /**
     * «1.234» puede ser mil doscientos o uno con decimales, según el país: valen las dos lecturas.
     *
     * @return array{0: list<float>, 1: int}
     */
    private static function values(string $written): array
    {
        $plain = (float) preg_replace('/\D/', '', $written);
        if (preg_match('/^\d+$/', $written) === 1) {
            return [[$plain], 0];
        }
        $last     = max((int) strrpos($written, '.'), (int) strrpos($written, ','));
        $decimals = strlen($written) - $last - 1;
        $values   = [(float) (preg_replace('/\D/', '', substr($written, 0, $last)) . '.' . substr($written, $last + 1))];
        if (preg_match('/^\d{1,3}(?:([.,])\d{3})(?:\1\d{3})*$/', $written) === 1) {
            return [[$plain, ...$values], 0];
        }

        return [$values, $decimals];
    }

    /**
     * @param array<string, float> $numbers
     * @param list<float>          $values
     */
    private static function has(array $numbers, array $values, int $decimals, float $scale): bool
    {
        foreach ($values as $value) {
            foreach ($numbers as $number) {
                // Se vale redondear ($78,103 por 78,102.78), no aproximar a ojo.
                if (abs($number / $scale - $value) < 1e-9 || (($scale > 1 || floor($number) !== $number) && abs(round($number / $scale, $decimals) - $value) < 1e-9)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> nombres de los resultados que aparecen en el texto */
    private function namesIn(string $text): array
    {
        $text  = PortableSql::fold($text);
        $names = [];
        $parts = [];
        foreach ($this->rows as $row) {
            foreach ([...$row['names'], ...$row['about']] as $name) {
                if (self::contains($text, $name)) {
                    $names[$name] = $name;
                }
                foreach (array_unique(preg_split('/[^\p{L}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: []) as $part) {
                    if (mb_strlen($part) > 3) {
                        $parts[$part][$name] = true;
                    }
                }
            }
        }
        if ($names === []) {
            // «Mini Gifts» por «Mini Gifts Distributors Ltd.»: vale la palabra que solo tiene ese nombre.
            foreach ($parts as $part => $owners) {
                if (count($owners) === 1 && self::contains($text, (string) $part)) {
                    $names[] = (string) array_key_first($owners);
                }
            }
        }

        return array_values($names);
    }

    /**
     * @param list<string> $names
     * @param list<float>  $values
     */
    private function belongs(array $names, array $values, int $decimals, float $scale): bool
    {
        // Si la frase nombra una fila («en 2003»), la cifra es de esa; el nombre por
        // el que se filtró vale para todas y solo cuenta cuando no nombra ninguna.
        $named = [];
        foreach ($this->rows as $row) {
            $named[$row['result']] = ($named[$row['result']] ?? false) || array_intersect($names, $row['names']) !== [];
        }
        foreach ($this->rows as $row) {
            if (array_intersect($names, $named[$row['result']] ? $row['names'] : $row['about']) !== [] && self::has($row['numbers'], $values, $decimals, $scale)) {
                return true;
            }
        }

        return false;
    }
}
