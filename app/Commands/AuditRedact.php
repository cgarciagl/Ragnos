<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Audit\AuditExplorer;

/**
 * Quita de la bitácora (gen_audit_logs) las contraseñas, tokens y secretos que
 * se guardaron antes de que Ragnos los ocultara al escribir. No borra
 * movimientos: solo cambia esos valores por '••••••'. No se puede deshacer.
 *
 * Uso: php spark ragnos:audit-redact [--dry-run] [--fields clave,pin]
 */
class AuditRedact extends BaseCommand
{
    private const BATCH = 500;

    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:audit-redact';
    protected $description = 'Quita contraseñas, tokens y secretos ya guardados en la bitácora / Removes passwords, tokens and secrets already stored in the audit log.';
    protected $usage       = 'ragnos:audit-redact [--dry-run] [--fields campo1,campo2]';
    protected $options     = [
        '--dry-run' => 'Solo cuenta las filas, sin cambiar nada / Preview only, changes nothing',
        '--fields'  => 'Otros campos que ocultar, separados por comas / Extra fields to redact, comma-separated',
    ];

    public function run(array $params)
    {
        $dryRun = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;
        $fields = $params['fields'] ?? CLI::getOption('fields');
        $fields = is_string($fields) ? array_values(array_filter(array_map('trim', explode(',', $fields)), 'strlen')) : [];

        $db = db_connect();
        if (! $db->tableExists(AuditExplorer::TABLE, false)) {
            CLI::error('No existe la tabla ' . AuditExplorer::TABLE . '.');

            return EXIT_ERROR;
        }

        $lastId  = 0;
        $review  = 0;
        $changed = 0;
        do {
            $rows = $db->table(AuditExplorer::TABLE)->select('id, action, changes')
                ->where('id >', $lastId)->orderBy('id', 'ASC')->limit(self::BATCH)
                ->get()->getResultArray();

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $review++;
                $before = json_decode((string) ($row['changes'] ?? ''), true);
                if (! is_array($before)) {
                    continue;
                }
                $after = AuditExplorer::redact((string) $row['action'], $before, $fields);
                if ($after === $before) {
                    continue;
                }
                $changed++;
                if (! $dryRun) {
                    $db->table(AuditExplorer::TABLE)->where('id', $lastId)
                        ->update(['changes' => json_encode($after, JSON_UNESCAPED_UNICODE)]);
                }
            }
        } while (count($rows) === self::BATCH);

        CLI::write(sprintf(
            $dryRun ? '%d movimiento(s) revisados; se limpiarían %d.' : '%d movimiento(s) revisados; %d limpiados.',
            $review,
            $changed,
        ), 'green');

        return EXIT_SUCCESS;
    }
}
