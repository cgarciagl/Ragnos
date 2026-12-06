<?php

declare(strict_types=1);

namespace Ragnos\Grid;

use CodeIgniter\Database\ConnectionInterface;
use InvalidArgumentException;
use Throwable;

/**
 * Filtros guardados de la grilla (tabla gen_filtros): cada usuario guarda,
 * con un nombre, el estado de la grilla de un dataset (texto de búsqueda,
 * campo, orden y condiciones) y lo vuelve a aplicar con un clic.
 *
 * Son personales: cada consulta va acotada al usuario y al dataset, así que
 * nadie ve ni borra los filtros de otro. Funciona igual con la autenticación
 * nativa y con Shield (el usuario es su id) y en los tres motores.
 */
final class SavedFilters
{
    public const TABLE = 'gen_filtros';

    /** Filtros por usuario y dataset. */
    public const MAX_PER_DATASET = 30;

    /** Condiciones por filtro. */
    public const MAX_CONDITIONS = 10;

    /** Operadores de las condiciones. */
    public const OPERATORS = ['=', '!=', '<', '<=', '>', '>=', 'contains', 'empty', 'notempty'];

    /** @var array<string, bool> */
    private static array $available = [];

    private ConnectionInterface $db;

    public function __construct(?ConnectionInterface $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public static function reset(): void
    {
        self::$available = [];
    }

    /** ¿Existe la tabla? (si no, el botón no aparece; php spark migrate la crea) */
    public function isAvailable(): bool
    {
        $key = spl_object_hash($this->db);
        if (! isset(self::$available[$key])) {
            try {
                self::$available[$key] = $this->db->tableExists(self::TABLE, false);
            } catch (Throwable) {
                self::$available[$key] = false;
            }
        }

        return self::$available[$key];
    }

    /** @return list<array{id: int, name: string, state: array<string, mixed>}> en orden alfabético */
    public function list(int $userId, string $dataset): array
    {
        $rows = $this->db->table(self::TABLE)
            ->select('fil_id, fil_nombre, fil_estado')
            ->where('fil_usuario', $userId)
            ->where('fil_dataset', $dataset)
            ->orderBy('fil_nombre')
            ->get()->getResultArray();

        return array_map(static fn (array $row): array => [
            'id'    => (int) $row['fil_id'],
            'name'  => (string) $row['fil_nombre'],
            'state' => json_decode((string) $row['fil_estado'], true) ?: [],
        ], $rows);
    }

    /**
     * Guarda (o reemplaza, si ya existe con ese nombre) un filtro.
     *
     * @param array<string, mixed> $state ya validado con normalizeState()
     */
    public function save(int $userId, string $dataset, string $name, array $state): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new InvalidArgumentException(lang('Ragnos.filters_bad_name'));
        }

        $table    = $this->db->table(self::TABLE);
        $existing = $table->select('fil_id')->where('fil_usuario', $userId)->where('fil_dataset', $dataset)->where('fil_nombre', $name)->get()->getRowArray();
        $row      = ['fil_estado' => json_encode($state, JSON_UNESCAPED_UNICODE), 'fil_fecha' => date('Y-m-d H:i:s')];

        if ($existing) {
            $this->db->table(self::TABLE)->where('fil_id', (int) $existing['fil_id'])->update($row);

            return (int) $existing['fil_id'];
        }

        $count = $this->db->table(self::TABLE)->where('fil_usuario', $userId)->where('fil_dataset', $dataset)->countAllResults();
        if ($count >= self::MAX_PER_DATASET) {
            throw new InvalidArgumentException(lang('Ragnos.filters_too_many', [self::MAX_PER_DATASET]));
        }

        $this->db->table(self::TABLE)->insert($row + ['fil_usuario' => $userId, 'fil_dataset' => $dataset, 'fil_nombre' => $name]);

        return (int) $this->db->insertID();
    }

    /** Borra un filtro del usuario; el de otro usuario no se toca. */
    public function delete(int $userId, string $dataset, int $id): bool
    {
        $this->db->table(self::TABLE)->where('fil_id', $id)->where('fil_usuario', $userId)->where('fil_dataset', $dataset)->delete();

        return $this->db->affectedRows() > 0;
    }

    /**
     * Valida el estado que manda el navegador y deja solo lo conocido.
     *
     * @param array<string, mixed> $state
     * @param list<string>         $tableFields campos de la grilla (setTableFields)
     *
     * @return array{search: string, field: string, order: list<array{0: int, 1: string}>, conditions: list<array{field: string, op: string, value: string}>}
     */
    public static function normalizeState(array $state, array $tableFields): array
    {
        $field = is_string($state['field'] ?? null) && in_array($state['field'], $tableFields, true) ? $state['field'] : '';

        $order = [];
        foreach (array_slice(is_array($state['order'] ?? null) ? $state['order'] : [], 0, 3) as $item) {
            if (is_array($item) && isset($item[0], $item[1]) && is_numeric($item[0]) && (int) $item[0] >= 0 && (int) $item[0] < count($tableFields)) {
                $order[] = [(int) $item[0], strtolower((string) $item[1]) === 'desc' ? 'desc' : 'asc'];
            }
        }

        return [
            'search'     => mb_substr(is_scalar($state['search'] ?? null) ? (string) $state['search'] : '', 0, 200),
            'field'      => $field,
            'order'      => $order,
            'conditions' => self::normalizeConditions(is_array($state['conditions'] ?? null) ? $state['conditions'] : [], $tableFields),
        ];
    }

    /**
     * @param array<mixed> $conditions
     * @param list<string> $tableFields
     *
     * @return list<array{field: string, op: string, value: string}>
     */
    public static function normalizeConditions(array $conditions, array $tableFields): array
    {
        if (count($conditions) > self::MAX_CONDITIONS) {
            throw new InvalidArgumentException(lang('Ragnos.filters_too_many_conditions', [self::MAX_CONDITIONS]));
        }

        $result = [];
        foreach ($conditions as $condition) {
            if (! is_array($condition) || ! in_array($condition['field'] ?? null, $tableFields, true) || ! in_array($condition['op'] ?? null, self::OPERATORS, true)) {
                throw new InvalidArgumentException(lang('Ragnos.filters_bad_condition'));
            }
            $value = $condition['value'] ?? '';
            if (! is_scalar($value) && $value !== null) {
                throw new InvalidArgumentException(lang('Ragnos.filters_bad_condition'));
            }
            $result[] = [
                'field' => (string) $condition['field'],
                'op'    => (string) $condition['op'],
                'value' => in_array($condition['op'], ['empty', 'notempty'], true) ? '' : mb_substr((string) $value, 0, 200),
            ];
        }

        return $result;
    }
}
