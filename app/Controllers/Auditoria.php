<?php

namespace App\Controllers;

use Ragnos\Audit\AuditExplorer;
use Ragnos\Audit\AuditLabels;
use Ragnos\Auth\AuditAccess;
use Ragnos\Controllers\BaseController;

/**
 * Explorador de la bitácora de auditoría (gen_audit_logs), solo para
 * administradores: grilla paginada con filtros por catálogo, registro,
 * usuario, acción y fechas, y el detalle de cada movimiento campo por campo.
 *
 * El ícono de historial de cada ficha abre esta pantalla con ?tabla=&registro=.
 */
class Auditoria extends BaseController
{
    public function index()
    {
        $this->checkLogin();
        helper('Ragnos\Helpers\ragnos_helper');
        if (! AuditAccess::canExplore()) {
            return redirect()->to(site_url('/'));
        }

        $explorer = new AuditExplorer();
        $filters  = AuditExplorer::normalizeFilters((array) $this->request->getGet());
        $page     = max(1, (int) ($this->request->getGet('pagina') ?? 1));

        try {
            $result = $explorer->search($filters, $page);
            $tables = $explorer->tables();
            $users  = $explorer->users();
            $error  = null;
        } catch (\Throwable $e) {
            log_message('error', '[Auditoria] ' . $e->getMessage());
            $result = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'perPage' => AuditExplorer::PER_PAGE];
            $tables = [];
            $users  = [];
            $error  = lang('Admin.audit_unavailable');
        }

        return view('admin/auditoria', [
            'filters' => $filters,
            'result'  => $result,
            'tables'  => $tables,
            'users'   => $users,
            'error'   => $error,
            'labels'  => new AuditLabels(),
        ]);
    }
}
