<?php

namespace App\Controllers;

use Ragnos\Controllers\RDatasetController;

class Usuarios extends RDatasetController
{

    public function __construct()
    {
        parent::__construct();

        $this->checkUserInGroup('Administrador');

        $this->setTitle('👨🏻‍💻 Usuarios');

        $this->setTableName('gen_usuarios');
        $this->setIdField('usu_id');

        $this->addField('usu_nombre', ['label' => 'Nombre', 'rules' => 'required']);
        $this->addField('usu_login', ['label' => 'Login', 'rules' => 'required|is_unique']);
        $this->addField(
            'usu_pword',
            [
                'label'   => 'Password',
                'rules'   => 'required',
                'type'    => 'password',
                'default' => 'pword123',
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
            'label'    => 'Activo',
            'type'     => 'switch',
            'default'  => 'N',
            'onValue'  => 'S',
            'offValue' => 'N'
        ]);

        $this->addField('usu_grupo', ['label' => 'Grupo', 'rules' => 'required']);
        $this->addSearch('usu_grupo', 'Gruposdeusuarios');

        $this->addField('usu_avatar', [
            'label'      => 'Foto de Perfil',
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
    public function quitarDosPasos($id)
    {
        (new \Ragnos\Auth\TwoFactor($this->db))->disable((int) $id);
    }

    public function _beforeDelete()
    {
        $auth = service('Admin_aut');
        $id   = oldValue('usu_id');
        if ($id == 1) {
            raise('No puede borrar al superusuario...');
        } elseif ($id == $auth->id()) {
            raise('No puede borrar su propia cuenta...');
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
            raise('Ya existe un usuario con ese login');
        }
    }

    public function _beforeUpdate(&$userData)
    {
        $id = oldValue('usu_id');
        if ($id == 1) {
            raise('No puede modificar al superusuario...');
        }
        $this->assertLoginLibre($userData, $id);
        if (isset($userData['usu_pword'])) {
            // Sólo llega si se escribió una contraseña nueva.
            $userData['usu_pword'] = \App\Libraries\Passwords::hash((string) $userData['usu_pword']);
        }
    }

    public function _beforeInsert(&$userData)
    {
        $this->assertLoginLibre($userData);
        $userData['usu_pword'] = \App\Libraries\Passwords::hash((string) $userData['usu_pword']);
    }

}
