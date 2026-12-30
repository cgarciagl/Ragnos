<?php

declare(strict_types=1);

namespace Ragnos\Audit;

use CodeIgniter\Config\Services;
use CodeIgniter\Database\ConnectionInterface;
use Ragnos\Controllers\RDatasetController;

/**
 * Devuelve a su tabla un registro borrado, con la copia que dejó la bitácora
 * (gen_audit_logs) al borrarlo.
 *
 * El trabajo lo hace el dataset que lo borró, con su conexión, su llave y su
 * gancho _afterRestore(). Quien llama ya comprobó que el usuario puede ver la
 * bitácora; aquí se exige además que el dataset le permita crear o borrar y
 * que el registro sea visible con sus _filters().
 */
final class RecordRestorer
{
    private ConnectionInterface $db;

    public function __construct(?ConnectionInterface $db = null, private ?AuditLabels $labels = null)
    {
        $this->db = $db ?? db_connect();
        $this->labels ??= new AuditLabels();
    }

    /**
     * @return array{ok: bool, message: string, table: string, record: string}
     */
    public function restore(int $auditId): array
    {
        $row  = $this->db->table(AuditExplorer::TABLE)->where('id', $auditId)->get()->getRowArray();
        $data = json_decode((string) ($row['changes'] ?? ''), true);
        $answer = static fn (bool $ok, string $message): array => [
            'ok'      => $ok,
            'message' => $message,
            'table'   => (string) ($row['table_name'] ?? ''),
            'record'  => (string) ($row['record_id'] ?? ''),
        ];
        if ($row === null || $row['action'] !== 'DELETE' || ! is_array($data['deleted_data'] ?? null) || $data['deleted_data'] === []) {
            return $answer(false, lang('Ragnos.Ragnos_restore_not_found'));
        }

        $table  = (string) $row['table_name'];
        // Una baja más reciente guardó datos más nuevos: esta copia ya no vale.
        $newer = $this->db->table(AuditExplorer::TABLE)->where('id >', $auditId)->where('action', 'DELETE')
            ->where('table_name', $table)->where('record_id', (string) $row['record_id'])->countAllResults();
        if ($newer > 0) {
            return $answer(false, lang('Ragnos.Ragnos_restore_newer', [(string) $row['record_id']]));
        }

        $denied = false;
        foreach ($this->datasets($table, $data['dataset'] ?? null) as $class) {
            $result = RDatasetController::probeDataset($class, static function (RDatasetController $c) use ($table, $row, $data, $auditId): ?array {
                // Los ganchos del dataset esperan $this->db, como en una petición normal.
                $c->initController(Services::request(), Services::response(), Services::logger());
                $model = $c->getModel();
                if ($model->table !== $table) {
                    return null;
                }
                if (! $c->canInsert() && ! $c->canDelete()) {
                    return ['denied' => true];
                }
                $masked = $model->restoreDeleted($row['record_id'], $data['deleted_data'], $auditId);

                return ['error' => $masked === null ? (string) ($model->errors['general_error'] ?? '') : null, 'masked' => $masked ?? [], 'dangling' => $model->restoreDangling];
            });
            if ($result === null) {
                continue;
            }
            if (isset($result['denied'])) {
                $denied = true;
                continue;
            }
            if ($result['error'] !== null) {
                return $answer(false, $result['error'] !== '' ? $result['error'] : lang('Ragnos.Ragnos_restore_failed'));
            }
            $message = lang('Ragnos.Ragnos_restore_done', [(string) $row['record_id']]);
            foreach (['masked', 'dangling'] as $notice) {
                if ($result[$notice] !== []) {
                    $names = array_map(fn (string $f): string => $this->labels->field($table, $f) ?? $f, $result[$notice]);
                    $message .= ' ' . lang('Ragnos.Ragnos_restore_' . $notice, [implode(', ', $names)]);
                }
            }

            return $answer(true, $message);
        }

        return $answer(false, lang($denied ? 'Ragnos.Ragnos_no_permission_create' : 'Ragnos.Ragnos_restore_no_dataset'));
    }

    /**
     * Datasets que pueden restaurar en esa tabla: primero el que borró el
     * registro (lo anota la bitácora) y luego los que usan la misma tabla.
     *
     * @return list<string>
     */
    private function datasets(string $table, mixed $recorded): array
    {
        $classes = $this->labels->datasets($table);
        if (is_string($recorded) && $recorded !== '') {
            array_unshift($classes, $recorded);
        }

        return array_values(array_unique($classes));
    }
}
