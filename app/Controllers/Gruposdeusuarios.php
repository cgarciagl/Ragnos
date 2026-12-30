<?php

namespace App\Controllers;

use Ragnos\Auth\PermissionStore;
use Ragnos\Controllers\RDatasetController;

class Gruposdeusuarios extends RDatasetController
{

    public function __construct()
    {
        parent::__construct();

        $this->checkUserInGroup('Administrador');

        $this->setTitle(lang('Admin.menu_groups'));

        $this->setTableName('gen_gruposdeusuarios');
        $this->setIdField('gru_id');

        $this->addField('gru_nombre', ['label' => lang('Admin.groups_name'), 'rules' => 'required|is_unique']);
    }

    /** Botón hacia la tabla de permisos editable, en el formulario de un grupo. */
    protected function _customFormDataFooter($id)
    {
        if ($id === 'new' || (int) $id === PermissionStore::PROTECTED_GROUP || ! (new PermissionStore(null, false))->isAvailable() || \Ragnos\Auth\Drivers\ShieldAuthDriver::isActive()) {
            return '';
        }

        return '<div class="px-3 pb-3"><a class="btn btn-outline-primary" href="' . esc(site_url('gruposdeusuarios/permisos/' . (int) $id), 'attr') . '">'
            . '<i class="bi bi-shield-lock me-1"></i>' . esc(lang('Admin.perm_button')) . '</a></div>';
    }

    /**
     * Permisos del grupo en cada dataset que usa setPermissions(). GET muestra
     * la tabla; POST la guarda. Sin fila, el dataset usa lo que dice su código.
     */
    public function permisos($id = null)
    {
        $groupId = (int) $id;
        $group   = $this->db->table('gen_gruposdeusuarios')->where('gru_id', $groupId)->get()->getRowArray();
        $store   = new PermissionStore($this->db, false);
        if ($group === null || $groupId === PermissionStore::PROTECTED_GROUP || ! $store->isAvailable()) {
            return redirect()->to(site_url('gruposdeusuarios'));
        }

        $datasets = PermissionStore::editableDatasets();
        $saved    = false;
        if (strtolower($this->request->getMethod()) === 'post') {
            $modes   = (array) ($this->request->getPost('modo') ?? []);
            $actions = (array) ($this->request->getPost('acciones') ?? []);
            foreach ($datasets as $dataset) {
                $key = md5($dataset);
                $store->save($groupId, $dataset, ($modes[$key] ?? 'codigo') === 'propio' ? array_keys((array) ($actions[$key] ?? [])) : null);
            }
            $saved = true;
        }

        return view('admin/permisos', [
            'groupName'  => $group['gru_nombre'],
            'formAction' => site_url('gruposdeusuarios/permisos/' . $groupId),
            'backUrl'    => site_url('gruposdeusuarios'),
            'datasets' => $datasets,
            'guardado' => $store->forGroup($groupId),
            'acciones' => \Ragnos\Controllers\RDataset::PERMISSION_ACTIONS,
            'saved'    => $saved,
        ]);
    }

    public function _beforeDelete()
    {
        $id = oldValue('gru_id');
        if ($id == 1) {
            raise(lang('Admin.groups_no_delete_admin'));
        } else {
            $this->checkAssociatedUsers($id);
        }
    }

    public function _afterDelete()
    {
        (new PermissionStore($this->db, false))->setGroupAside((int) oldValue('gru_id'));
    }

    /** El grupo vuelve con los permisos que tenía, no con los del código. */
    public function _afterRestore(array $record)
    {
        (new PermissionStore($this->db, false))->restoreGroup((int) $record['gru_id']);
    }

    private function checkAssociatedUsers($groupId)
    {
        $db        = db_connect();
        $userCount = $db->table('gen_usuarios')->where('usu_grupo', $groupId)->countAllResults();
        if ($userCount > 0) {
            raise(lang('Admin.groups_no_delete_users'));
        }
    }

    public function _beforeUpdate(&$a)
    {
        if (oldValue('gru_id') == 1) {
            raise(lang('Admin.groups_no_edit_admin'));
        }
    }
}
