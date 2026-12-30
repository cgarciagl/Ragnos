<?php

namespace App\Controllers;

use Ragnos\Controllers\RDatasetController;

class Usuarios extends RDatasetController
{

    public function __construct()
    {
        parent::__construct();

        $this->checkUserInGroup('Administrador');

        $this->setTitle('👨🏻‍💻 ' . lang('Admin.menu_users'));

        $this->setTableName('gen_usuarios');
        $this->setIdField('usu_id');

        $this->addField('usu_nombre', ['label' => lang('Admin.users_name'), 'rules' => 'required']);
        $this->addField('usu_login', ['label' => lang('Admin.users_login'), 'rules' => 'required|is_unique']);
        $this->addField(
            'usu_pword',
            [
                'label' => lang('Admin.users_password'),
                'rules' => 'required',
                'type'  => 'password',
            ]
        );

        // $this->addField(
        //     'usu_activo',
        //     [
        //         'label'   => 'Activo',
        //         'rules'   => 'required',
        //         'type'    => 'dropdown',
        //         'default' => 'N',
        //         'options' => ['S' => 'SI', 'N' => 'NO'],
        //     ]
        // );

        $this->addField('usu_activo', [
            'label'    => lang('Admin.users_active'),
            'type'     => 'switch',
            'default'  => 'N',
            'onValue'  => 'S',
            'offValue' => 'N'
        ]);

        $this->addField('usu_grupo', ['label' => lang('Admin.users_group'), 'rules' => 'required']);
        $this->addSearch('usu_grupo', 'Gruposdeusuarios');

        $this->addField('usu_avatar', [
            'label'      => lang('Admin.users_photo'),
            'type'       => 'imageupload',
            'uploadPath' => 'assets/img/usuarios',
            'rules'      => 'is_image[usu_avatar]',
            'accept'     => 'image/*'
        ]);

        $this->setTableFields(['usu_nombre', 'usu_login', 'usu_grupo', 'usu_activo']);

        // Para quien perdió el teléfono y sus códigos de respaldo: vuelve a
        // entrar solo con su contraseña (y la activa otra vez desde su perfil).
        if ((new \Ragnos\Auth\TwoFactor())->isAvailable()) {
            $this->addBulkAction('quitarDosPasos', lang('Admin.tfa_reset_action'), 'quitarDosPasos', ['icon' => 'bi-shield-x']);
        }
    }

    /** Acción masiva: quita la verificación en dos pasos de cada usuario seleccionado. */
    protected function quitarDosPasos($id)
    {
        (new \Ragnos\Auth\TwoFactor($this->db))->disable((int) $id);
    }

    public function _beforeDelete()
    {
        $auth = service('Admin_aut');
        $id   = oldValue('usu_id');
        if ($id == 1) {
            raise(lang('Admin.users_no_delete_super'));
        } elseif ($id == $auth->id()) {
            raise(lang('Admin.users_no_delete_self'));
        }
    }

    /**
     * El inicio de sesión no distingue mayúsculas. En MySQL is_unique ya
     * rechaza "ana" si existe "ANA", pero en PostgreSQL y SQLite la
     * comparación sí distingue y quedarían dos cuentas con el mismo login.
     */
    private function assertLoginLibre(array $userData, $id = null): void
    {
        if (!isset($userData['usu_login'])) {
            return;
        }
        $builder = db_connect()->table('gen_usuarios')
            ->where('UPPER(usu_login) = ' . db_connect()->escape(mb_strtoupper(trim((string) $userData['usu_login']))), null, false);
        if ($id !== null && $id !== '') {
            $builder->where('usu_id <>', $id);
        }
        if ($builder->countAllResults() > 0) {
            raise(lang('Admin.users_login_exists'));
        }
    }

    public function _beforeUpdate(&$userData)
    {
        $id = oldValue('usu_id');
        if ($id == 1) {
            raise(lang('Admin.users_no_edit_super'));
        }
        $this->assertLoginLibre($userData, $id);
        if (isset($userData['usu_pword'])) {
            // Sólo llega si se escribió una contraseña nueva.
            // Sus sesiones abiertas se cierran solas; el token de la API se anula aquí.
            $userData['usu_pword'] = \App\Libraries\Passwords::hash((string) $userData['usu_pword']);
            $userData['usu_token'] = null;
        }
    }

    /** Mientras la cuenta estuvo borrada, otra pudo tomar su login. */
    public function _afterRestore(array $record)
    {
        $this->assertLoginLibre($record, $record['usu_id']);
    }

    public function _beforeInsert(&$userData)
    {
        $this->assertLoginLibre($userData);
        $userData['usu_pword'] = \App\Libraries\Passwords::hash((string) $userData['usu_pword']);
    }

}
