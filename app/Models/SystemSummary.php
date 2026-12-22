<?php

declare(strict_types=1);

namespace App\Models;

use Ragnos\Audit\AuditExplorer;
use Ragnos\Auth\Drivers\ShieldAuthDriver;
use Ragnos\Auth\ShieldPermissionMatrix;
use Throwable;

/**
 * Indicadores del sistema para el panel de inicio genérico, el que se muestra
 * cuando la demo Classicmodels no está instalada. Solo usa las tablas de
 * sampledatabase/ragnos_base.sql.
 */
class SystemSummary
{
    /**
     * @return array{usuarios:int, activos:int, grupos:int, cambios7dias:int}
     */
    public function counters(): array
    {
        $db = db_connect();

        $changes = $this->safeCount(static fn () => $db->table('gen_audit_logs')
            ->where('created_at >=', date('Y-m-d H:i:s', strtotime('-7 days')))
            ->countAllResults());

        // Con CodeIgniter Shield, las cuentas y los grupos son los suyos.
        if (ShieldAuthDriver::isActive()) {
            $users = (string) (config('Auth')->tables['users'] ?? 'users');

            return [
                'usuarios'     => $this->safeCount(static fn () => $db->table($users)->where('deleted_at', null)->countAllResults()),
                'activos'      => $this->safeCount(static fn () => $db->table($users)->where('deleted_at', null)
                    ->groupStart()->where('status', null)->orWhere('status !=', 'banned')->groupEnd()->countAllResults()),
                'grupos'       => $this->safeCount(static fn () => count((new ShieldPermissionMatrix())->groups())),
                'cambios7dias' => $changes,
            ];
        }

        return [
            'usuarios'     => $this->safeCount(static fn () => $db->table('gen_usuarios')->countAllResults()),
            'activos'      => $this->safeCount(static fn () => $db->table('gen_usuarios')->where('usu_activo', 'S')->countAllResults()),
            'grupos'       => $this->safeCount(static fn () => $db->table('gen_gruposdeusuarios')->countAllResults()),
            'cambios7dias' => $changes,
        ];
    }

    /**
     * Últimos movimientos registrados en la bitácora de auditoría.
     *
     * @return list<array<string, mixed>>
     */
    public function recentActivity(int $limit = 8): array
    {
        try {
            $rows = db_connect()->table('gen_audit_logs')
                ->select('table_name, record_id, action, created_at, user_id')
                ->orderBy('id', 'DESC')
                ->limit($limit)
                ->get()
                ->getResultArray();
            // Los nombres salen de la tabla del driver activo (gen_usuarios o Shield).
            $names = (new AuditExplorer())->userNames(array_column($rows, 'user_id'));

            return array_map(static fn (array $row): array => $row + ['usu_nombre' => $names[(int) $row['user_id']] ?? null], $rows);
        } catch (Throwable) {
            return [];
        }
    }

    private function safeCount(callable $query): int
    {
        try {
            return (int) $query();
        } catch (Throwable) {
            return 0;
        }
    }
}
