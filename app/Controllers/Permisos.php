<?php

namespace App\Controllers;

use Ragnos\Auth\PermissionStore;
use Ragnos\Controllers\BaseController;

/**
 * Permisos por dataset con CodeIgniter Shield (authDriver = 'shield').
 *
 * Lista los grupos de Shield (AuthGroups) y edita, para cada uno, los
 * permisos ragnos.<dataset>.<acción> de la matriz de Shield. Con la
 * autenticación nativa, los mismos ajustes se hacen desde Grupos de usuarios.
 */
class Permisos extends BaseController
{
    private PermissionStore $store;

    public function __construct()
    {
        helper(['form', 'Ragnos\Helpers\ragnos_helper']);
        $this->checkUserInGroup(PermissionStore::shieldAdminGroups());
        $this->store = new PermissionStore();
    }

    public function index()
    {
        if (! $this->store->usesShield()) {
            return redirect()->to(site_url('gruposdeusuarios'));
        }
        $protected = PermissionStore::shieldAdminGroups();
        $groups    = [];
        foreach ($this->store->shield()->groups() as $key => $title) {
            $groups[] = [
                'key'       => $key,
                'title'     => $title,
                'protected' => in_array($key, $protected, true),
                'adjusted'  => count($this->store->forGroup($key)),
            ];
        }

        return view('admin/permisos_shield', ['groups' => $groups, 'available' => $this->store->isAvailable()]);
    }

    public function grupo($key = null)
    {
        $key    = strtolower((string) $key);
        $groups = $this->store->usesShield() ? $this->store->shield()->groups() : [];
        if (! isset($groups[$key]) || in_array($key, PermissionStore::shieldAdminGroups(), true) || ! $this->store->isAvailable()) {
            return redirect()->to(site_url('permisos'));
        }

        $datasets = PermissionStore::editableDatasets();
        $saved    = false;
        if (strtolower(request()->getMethod()) === 'post') {
            $modes   = (array) (request()->getPost('modo') ?? []);
            $actions = (array) (request()->getPost('acciones') ?? []);
            foreach ($datasets as $dataset) {
                $md5 = md5($dataset);
                $this->store->save($key, $dataset, ($modes[$md5] ?? 'codigo') === 'propio' ? array_keys((array) ($actions[$md5] ?? [])) : null);
            }
            $saved = true;
        }

        return view('admin/permisos', [
            'groupName'  => $groups[$key],
            'formAction' => site_url('permisos/grupo/' . rawurlencode($key)),
            'backUrl'    => site_url('permisos'),
            'datasets'   => $datasets,
            'guardado'   => $this->store->forGroup($key),
            'acciones'   => \Ragnos\Controllers\RDataset::PERMISSION_ACTIONS,
            'saved'      => $saved,
            'shieldKey'  => $key,
        ]);
    }
}
