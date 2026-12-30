<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use Ragnos\Mcp\InjectedText;

/**
 * El resultado de una consulta tal como se le muestra a la persona: qué se
 * consultó, con qué filtros, y las filas. Lo arma Ragnos con los argumentos y
 * los datos reales; el modelo no interviene.
 */
final class ChatEvidence
{
    public const MAX_ROWS = 10;

    /** Grupos de un total: caben los doce meses de dos años. */
    private const MAX_GROUPS = 24;

    private const MAX_FIELDS = 15;

    /**
     * @param list<string>       $columns
     * @param list<list<string>> $rows
     */
    private function __construct(
        public readonly string $dataset,
        public readonly string $title,
        public readonly string $path,
        public readonly string $summary,
        public readonly array $columns,
        public readonly array $rows,
        public readonly int $hidden,
        public readonly bool $empty,
    ) {
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $data    lo que devolvió la herramienta
     * @param array<string, mixed> $info    el dataset (ver DatasetGateway::catalog())
     * @param int|null             $records registros que entraron en un total
     * @param array<string, string> $names  nombre del registro que se filtró por su llave, por campo
     */
    public static function from(string $tool, array $args, array $data, array $info, string $path, ?int $records = null, array $names = []): self
    {
        $fields = array_column($info['fields'], null, 'name');
        $label  = static fn (string $name): string => trim((string) ($fields[$name]['label'] ?? '')) ?: $name;
        $empty  = !self::hasData($data);

        if (is_array($data['record'] ?? null)) {
            $rows = [];
            foreach ($data['record'] as $name => $value) {
                if (is_scalar($value) && (string) $value !== '') {
                    $rows[] = [$label((string) $name), self::option($fields[$name] ?? [], $value)];
                }
            }

            return new self(
                $info['dataset'],
                (string) $info['title'],
                $path,
                lang('Chat.ev_record', [self::text($args['id'] ?? '')]),
                [lang('Chat.ev_field'), lang('Chat.ev_value')],
                array_slice($rows, 0, self::MAX_FIELDS),
                max(0, count($rows) - self::MAX_FIELDS),
                $empty,
            );
        }

        $all   = is_array($data['rows'] ?? null) ? array_values($data['rows']) : [];
        $columns = $all === [] ? [] : array_values(array_filter(array_map('strval', array_keys($all[0])), static fn (string $name): bool => !str_ends_with($name, '_key') || isset($fields[$name])));
        $total = $tool === 'ragnos_search' ? (int) ($data['total'] ?? 0) : null;
        $shown = array_slice($all, 0, $tool === 'ragnos_aggregate' ? self::MAX_GROUPS : self::MAX_ROWS);

        return new self(
            $info['dataset'],
            (string) $info['title'],
            $path,
            implode(' · ', array_filter([
                self::filters($args, $fields, $label, $names),
                $tool === 'ragnos_aggregate' ? self::calculation($args, $label) : '',
                self::order($args, $label),
                ($count = $total ?? $records) !== null && !$empty ? lang($count === 1 ? 'Chat.ev_records_one' : 'Chat.ev_records', [number_format($count)]) : '',
            ])),
            array_map(static fn (string $name): string => self::column($name, $label, isset($fields[$name])), $columns),
            array_map(static fn (array $row): array => array_map(static fn (string $name): string => self::text($row[$name] ?? null), $columns), $shown),
            max(0, ($total !== null ? $total - (int) ($data['offset'] ?? 0) : count($all)) - count($shown)),
            $empty,
        );
    }

    /** @param array<string, mixed> $data @return bool false = la consulta no encontró registros */
    public static function hasData(array $data): bool
    {
        if (!is_array($data['rows'] ?? null)) {
            return !empty($data['record']);
        }
        foreach ($data['rows'] as $row) {
            // Un total sobre nada trae su fila, con ceros o vacía.
            if (array_filter((array) $row, static fn ($value): bool => $value !== null && $value !== '' && $value !== 0) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Como texto: para la terminal y para que el modelo recuerde lo que se mostró.
     *
     * @param bool $forModel sin los textos que parecen órdenes, y cada fila en un renglón
     */
    public function asText(bool $forModel = false): string
    {
        $row = static fn (array $cells): string => implode(' | ', $forModel
            ? array_map(static fn ($cell): string => (string) preg_replace('/\s+/u', ' ', InjectedText::redact((string) $cell)), $cells)
            : $cells);
        $lines = ["{$this->title}: {$this->summary}"];
        if ($this->empty) {
            $lines[] = lang('Chat.ev_none');
        } else {
            $lines[] = implode(' | ', $this->columns);
            foreach ($this->rows as $cells) {
                $lines[] = $row($cells);
            }
            if ($this->hidden > 0) {
                $lines[] = lang('Chat.ev_more', [number_format($this->hidden)]);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed>                $args
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, string>               $names
     */
    private static function filters(array $args, array $fields, callable $label, array $names): string
    {
        $parts = [];
        foreach (is_array($args['filters'] ?? null) ? $args['filters'] : [] as $filter) {
            $name  = (string) ($filter['field'] ?? '');
            $op    = (string) ($filter['op'] ?? '');
            $value = $filter['value'] ?? '';
            if (!is_scalar($value) || (string) $value === '') {
                $op    = match ($op) { '=' => 'empty', '!=' => 'notempty', default => $op };
                $value = '';
            }
            $date    = in_array($fields[$name]['type'] ?? '', ['date', 'datetime'], true) ? '_date' : '';
            $key     = ['=' => 'eq', '!=' => 'ne', '<' => "lt{$date}", '<=' => "le{$date}", '>' => "gt{$date}", '>=' => "ge{$date}"][$op] ?? $op;
            $parts[] = lang("Chat.ev_{$key}", [$label($name), $op === '=' && isset($names[$name]) ? $names[$name] : self::short(self::option($fields[$name] ?? [], $value))]);
        }
        if (is_scalar($args['query'] ?? null) && trim((string) $args['query']) !== '') {
            $parts[] = lang('Chat.ev_query', [self::short(trim((string) $args['query']))]);
        }
        if (is_scalar($args['master'] ?? null) && (string) $args['master'] !== '') {
            $parts[] = lang('Chat.ev_master', [(string) $args['master']]);
        }

        return $parts === [] ? lang('Chat.ev_all') : implode(', ', $parts);
    }

    /** @param array<string, mixed> $args */
    private static function calculation(array $args, callable $label): string
    {
        $metrics = [];
        foreach ((array) ($args['metrics'] ?? []) as $metric) {
            $metrics[] = lang('Chat.ev_fn_' . ($metric['fn'] ?? 'count'), [$label((string) ($metric['field'] ?? ''))]);
        }
        $groups = [];
        foreach ((array) ($args['group_by'] ?? []) as $group) {
            $name   = is_array($group) ? (string) ($group['field'] ?? '') : (string) $group;
            $period = is_array($group) ? (string) ($group['period'] ?? '') : '';
            if (preg_match('/^(year|month)\(\s*(\w+)\s*\)$/i', $name, $m) === 1) {
                [$period, $name] = [strtolower($m[1]), $m[2]];
            }
            $groups[] = $period !== '' ? lang("Chat.ev_by_{$period}", [$label($name)]) : $label($name);
        }

        return implode(', ', $metrics) . ($groups !== [] ? ' ' . lang('Chat.ev_by', [implode(', ', $groups)]) : '');
    }

    /** @param array<string, mixed> $args */
    private static function order(array $args, callable $label): string
    {
        $sort = is_array($args['sort'] ?? null) ? $args['sort'] : [];
        $name = is_string($sort['field'] ?? null) && $sort['field'] !== '' ? $label($sort['field']) : '';
        if ($name === '' && is_array($metric = $args['metrics'][(int) ($sort['metric'] ?? 0)] ?? null) && $sort !== []) {
            $name = lang('Chat.ev_fn_' . ($metric['fn'] ?? 'count'), [$label((string) ($metric['field'] ?? ''))]);
        }

        return $name === '' ? '' : lang(($sort['dir'] ?? 'asc') === 'desc' ? 'Chat.ev_desc' : 'Chat.ev_asc', [$name]);
    }

    private static function column(string $name, callable $label, bool $field): string
    {
        if ($field) {
            return $label($name);
        }
        if ($name === 'count') {
            return lang('Chat.ev_fn_count');
        }
        if (preg_match('/^(count_distinct|sum|avg|min|max)_(.+)$/', $name, $m) === 1) {
            return lang("Chat.ev_fn_{$m[1]}", [$label($m[2])]);
        }
        if (preg_match('/^(.+)_(year|month)$/', $name, $m) === 1) {
            return lang("Chat.ev_{$m[2]}");
        }

        return $name;
    }

    /** @param array<string, mixed> $field */
    private static function option(array $field, mixed $value): string
    {
        $label = is_array($field['options'] ?? null) && is_scalar($value) ? ($field['options'][(string) $value] ?? null) : null;

        return is_scalar($label) && (string) $label !== '' ? (string) $label : self::text($value);
    }

    /** Un valor que escribió el modelo: el renglón que dice qué se consultó no es lugar para un mensaje. */
    private static function short(string $value): string
    {
        return mb_strlen($value) > 60 ? mb_substr($value, 0, 60) . '…' : $value;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }
}
