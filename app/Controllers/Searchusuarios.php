<?php

namespace App\Controllers;

use Ragnos\Controllers\RQueryController;

class Searchusuarios extends RQueryController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkUserInGroup('Administrador');
        $this->setTitle('🔎 ' . lang('Admin.menu_users'));
        $this->setQuery('SELECT usu_id, usu_nombre as `Nombre`, usu_login as `Login`, usu_activo as `Activo`, usu_grupo FROM gen_usuarios');
        $this->setIdField('usu_id');
        $this->addField('Nombre', ['label' => lang('Admin.users_name')]);
        $this->addField('Login', ['label' => lang('Admin.users_login')]);
        $this->addField('Activo', [
            'label'   => lang('Admin.users_active'),
            'type'    => 'dropdown',
            'options' => ['S' => lang('Admin.users_yes'), 'N' => lang('Admin.users_no')],
        ]);
        $this->addField('usu_grupo', ['label' => lang('Admin.users_group')]);
        $this->addSearch('usu_grupo', 'Gruposdeusuarios');
        $this->setTableFields(['Nombre', 'Login', 'Activo', 'usu_grupo']);
    }

}