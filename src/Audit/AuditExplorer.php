<?php

declare(strict_types=1);

namespace Ragnos\Audit;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\ConnectionInterface;
use Ragnos\Auth\Drivers\ShieldAuthDriver;
use Throwable;

/**
 * Consultas del explorador de auditoría (gen_audit_logs).
 *
 * Filtra por catálogo (tabla), registro, usuario, acción y rango de fechas,
 * pagina en el servidor y convierte el JSON de cada fila en una lista de
 * campos con su valor antes y después. Funciona igual en MySQL/MariaDB,
 * PostgreSQL y SQLite: solo usa el Query Builder y compara fechas como texto
 * 'Y-m-d H:i:s'.
 */
final class AuditExplorer
{
    public const TABLE    = 'gen_audit_logs';
    public const PER_PAGE = 25;
    public const ACTIONS  = ['INSERT', 'UPDATE', 'DELETE'];

    /** Lo que se guarda y se muestra en lugar de un valor sensible. */
    public const MASK = '••••••';

    /**
     * Campos cuyo valor nunca se guarda ni se muestra (contraseñas, tokens,
     * secretos). "secretaria" y "secretary" son personas, no secretos; "resenha"
     * y "desenha" (portugués) tampoco son una senha.
     */
    private const SENSITIVE = '/(pword|passw|contrase|(?<!re|de)senha|token|secret(?!ar[iy])|segredo|totp|recovery|api_?key)/i';

    private ConnectionInterface $db;

    public function __construct(?ConnectionInterface $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Normaliza los filtros que llegan por GET. Lo que no es válido se ignora.
     *
     * @param array<string, mixed> $input
     *
     * @return array{tabla: string, registro: string, usuario: string, accion: string, desde: string, hasta: string}
     */
    public static function normalizeFilters(array $input): array
    {
        $text = static fn (string $key, int $max): string => mb_substr(trim(is_scalar($input[$key] ?? null) ? (string) $input[$key] : ''), 0, $max);
        $date = static function (string $value): string {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $parsed !== false && $parsed->format('Y-m-d') === $value ? $value : '';
        };

        $usuario = $text('usuario', 20);
        $accion  = strtoupper($text('accion', 10));

        return [
            'tabla'    => $text('tabla', 100),
            'registro' => $text('registro', 50),
            'usuario'  => ctype_digit($usuario) ? $usuario : '',
            'accion'   => in_array($accion, self::ACTIONS, true) ? $accion : '',
            'desde'    => $date($text('desde', 10)),
            'hasta'    => $date($text('hasta', 10)),
        ];
    }

    /**
     * Una página de resultados, del más reciente al más antiguo.
     *
     * @param array<string, string> $filters salida de normalizeFilters()
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int, perPage: int}
     */
    public function search(array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $perPage = max(1, min(100, $perPage));
        $total   = $this->filtered($filters)->countAllResults();
        $pages   = max(1, (int) ceil($total / $perPage));
        $page    = max(1, min($page, $pages));

        $rows = $this->filtered($filters)
            ->orderBy('id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();

        $names = $this->userNames(array_column($rows, 'user_id'));
        foreach ($rows as &$row) {
            $row['user_name'] = $names[(int) $row['user_id']] ?? null;
            $row['fields']    = self::describe((string) $row['action'], $row['changes'] ?? null);

            $changes              = json_decode((string) ($row['changes'] ?? ''), true);
            $row['restored_from'] = $row['action'] === 'INSERT' && isset($changes['restored_from']) ? (int) $changes['restored_from'] : null;
        }
        unset($row);
        $rows = $this->markRestorable($rows);

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'perPage' => $perPage];
    }

    /**
     * Anota en cada baja si se puede restaurar ('restorable'): guardó la copia
     * del registro y no hay un alta posterior con la misma llave.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function markRestorable(array $rows): array
    {
        $deleted = array_filter($rows, static fn (array $row): bool => $row['action'] === 'DELETE');
        $later   = [];
        if ($deleted !== []) {
            $inserts = $this->db->table(self::TABLE)->select('id, table_name, record_id')
                ->where('action', 'INSERT')
                ->where('id >', min(array_map('intval', array_column($deleted, 'id'))))
                ->whereIn('record_id', array_values(array_unique(array_map('strval', array_column($deleted, 'record_id')))))
                ->get()->getResultArray();
            foreach ($inserts as $insert) {
                $key         = $insert['table_name'] . '|' . $insert['record_id'];
                $later[$key] = max($later[$key] ?? 0, (int) $insert['id']);
            }
        }
        foreach ($rows as &$row) {
            $row['restorable'] = $row['action'] === 'DELETE' && $row['fields'] !== []
                && ($later[$row['table_name'] . '|' . $row['record_id']] ?? 0) < (int) $row['id'];
        }

        return $rows;
    }

    /** @return list<string> tablas con al menos un movimiento */
    public function tables(): array
    {
        $rows = $this->db->table(self::TABLE)->select('table_name')->distinct()->orderBy('table_name')->get()->getResultArray();

        return array_values(array_map('strval', array_column($rows, 'table_name')));
    }

    /** @return array<int, string> usuarios con al menos un movimiento (id => nombre) */
    public function users(): array
    {
        $ids = array_column($this->db->table(self::TABLE)->select('user_id')->distinct()->get()->getResultArray(), 'user_id');
        $names = $this->userNames($ids);
        $result = [];
        foreach ($ids as $id) {
            $id          = (int) $id;
            $result[$id] = $names[$id] ?? ($id === 0 ? lang('Admin.audit_system_user') : '#' . $id);
        }
        asort($result, SORT_NATURAL | SORT_FLAG_CASE);

        return $result;
    }

    /**
     * Campos de una fila: [campo, antes, después]. Los valores sensibles se
     * reemplazan por '••••••'.
     *
     * - INSERT guarda {"new": {campo: valor}}: solo hay "después".
     * - UPDATE guarda {campo: {"old": a, "new": b}}; una acción masiva guarda
     *   {"bulk_action": nombre}.
     * - DELETE guarda {"deleted_data": {campo: valor}}: solo hay "antes".
     *
     * @return list<array{field: string, before: ?string, after: ?string}>
     */
    public static function describe(string $action, mixed $changes): array
    {
        $data = is_string($changes) && $changes !== '' ? json_decode($changes, true) : $changes;
        if (! is_array($data)) {
            return [];
        }

        $fields = [];
        $add    = static function (string $field, mixed $before, mixed $after) use (&$fields): void {
            $hide     = self::isSensitive($field);
            $fields[] = [
                'field'  => $field,
                'before' => $before === null ? null : ($hide ? self::MASK : self::stringify($before)),
                'after'  => $after === null ? null : ($hide ? self::MASK : self::stringify($after)),
            ];
        };

        if ($action === 'INSERT' && is_array($data['new'] ?? null)) {
            foreach ($data['new'] as $field => $value) {
                $add((string) $field, null, $value);
            }
        } elseif ($action === 'DELETE' && is_array($data['deleted_data'] ?? null)) {
            foreach ($data['deleted_data'] as $field => $value) {
                $add((string) $field, $value, null);
            }
        } else {
            foreach ($data as $field => $value) {
                if (is_array($value) && (array_key_exists('old', $value) || array_key_exists('new', $value))) {
                    $add((string) $field, $value['old'] ?? '', $value['new'] ?? '');
                } else {
                    $add((string) $field, null, $value);
                }
            }
        }

        return $fields;
    }

    /**
     * Quita de los cambios de un movimiento los valores sensibles, antes de
     * guardarlos. La bitácora conserva que el campo cambió, no su valor. Los
     * vacíos (null y '') se quedan: dicen que no había nada.
     *
     * @param array<string, mixed> $changes mismos formatos que describe()
     * @param list<string>         $fields  otros campos que ocultar, además de isSensitive()
     *
     * @return array<string, mixed>
     */
    public static function redact(string $action, array $changes, array $fields = []): array
    {
        $mask = static fn (mixed $value): mixed => $value === null || $value === '' ? $value : self::MASK;
        $hide = static fn (string|int $field): bool => self::isSensitive((string) $field) || in_array((string) $field, $fields, true);

        $group = ['INSERT' => 'new', 'DELETE' => 'deleted_data'][$action] ?? null;
        if ($group !== null && is_array($changes[$group] ?? null)) {
            foreach ($changes[$group] as $field => $value) {
                if ($hide($field)) {
                    $changes[$group][$field] = $mask($value);
                }
            }

            return $changes;
        }

        foreach ($changes as $field => $value) {
            if ($hide($field)) {
                $changes[$field] = is_array($value) ? array_map($mask, $value) : $mask($value);
            }
        }

        return $changes;
    }

    /** ¿El valor de ese campo nunca se guarda ni se muestra? (contraseñas, tokens, secretos) */
    public static function isSensitive(string $field): bool
    {
        return preg_match(self::SENSITIVE, $field) === 1;
    }

    private static function stringify(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, string> $filters */
    private function filtered(array $filters): BaseBuilder
    {
        $builder = $this->db->table(self::TABLE);
        if (($filters['tabla'] ?? '') !== '') {
            $builder->where('table_name', $filters['tabla']);
        }
        if (($filters['registro'] ?? '') !== '') {
            $builder->where('record_id', $filters['registro']);
        }
        if (($filters['usuario'] ?? '') !== '') {
            $builder->where('user_id', (int) $filters['usuario']);
        }
        if (($filters['accion'] ?? '') !== '') {
            $builder->where('action', $filters['accion']);
        }
        if (($filters['desde'] ?? '') !== '') {
            $builder->where('created_at >=', $filters['desde'] . ' 00:00:00');
        }
        if (($filters['hasta'] ?? '') !== '') {
            $builder->where('created_at <', date('Y-m-d', strtotime($filters['hasta'] . ' +1 day')) . ' 00:00:00');
        }

        return $builder;
    }

    /**
     * Nombres de los usuarios, de la tabla del driver activo: gen_usuarios con
     * la autenticación nativa, la tabla de usuarios de Shield con Shield.
     *
     * @param list<mixed> $ids
     *
     * @return array<int, string>
     */
    public function userNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }

        try {
            if (ShieldAuthDriver::isActive()) {
                $table = (string) (config('Auth')->tables['users'] ?? 'users');
                $rows  = $this->db->table($table)->select('id, username')->whereIn('id', $ids)->get()->getResultArray();

                return array_column(array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => (string) ($r['username'] ?? '#' . $r['id'])], $rows), 'name', 'id');
            }

            $rows = $this->db->table('gen_usuarios')->select('usu_id, usu_nombre, usu_login')->whereIn('usu_id', $ids)->get()->getResultArray();

            return array_column(array_map(static fn ($r) => ['id' => (int) $r['usu_id'], 'name' => trim((string) ($r['usu_nombre'] ?: $r['usu_login']))], $rows), 'name', 'id');
        } catch (Throwable) {
            return [];
        }
    }
}
