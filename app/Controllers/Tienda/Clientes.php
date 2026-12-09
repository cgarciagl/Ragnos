<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Clientes extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        // Permisos por grupo; el administrador puede ajustarlos en Grupos de usuarios.
        $this->setPermissions([
            'Administrador' => 'all',
            'Capturista'    => 'read,insert,update',
            'Invitado'      => 'read',
        ]);
        $this->setTitle(lang('Demo.customers'));
        $this->setTableName('customers');
        $this->setIdField('customerNumber');
        $this->setAutoIncrement(false);
        $this->addField('customerName', ['label' => lang('Demo.name'), 'rules' => 'required']);
        $this->addField('contactLastName', ['label' => lang('Demo.contact_last_name'), 'rules' => 'required']);
        $this->addField('contactFirstName', ['label' => lang('Demo.contact_first_name'), 'rules' => 'required']);

        $this->addField('Contacto', [
            'label' => lang('Demo.contact'),
            'rules' => 'readonly',
            'query' => "concat(`contactLastName`, ', ', `contactFirstName`)",
            'type'  => 'hidden'
        ]);

        $this->addField('phone', ['label' => lang('Demo.phone'), 'rules' => 'required']);
        $this->addField('addressLine1', ['label' => lang('Demo.address_1'), 'rules' => 'required']);
        $this->addField('addressLine2', ['label' => lang('Demo.address_2'), 'rules' => '']);
        $this->addField('city', ['label' => lang('Demo.city'), 'rules' => 'required']);
        $this->addField('state', ['label' => lang('Demo.state'), 'rules' => '']);
        $this->addField('postalCode', ['label' => lang('Demo.postal_code'), 'rules' => 'required']);
        $this->addField('country', ['label' => lang('Demo.country'), 'rules' => 'required']);

        $this->addField('salesRepEmployeeNumber', ['label' => lang('Demo.sales_rep'), 'rules' => '']);
        $this->addSearch('salesRepEmployeeNumber', 'Tienda\Empleados');

        $this->addField('creditLimit', ['label' => lang('Demo.credit_limit'), 'rules' => 'required|money']);

        $this->setTableFields(['customerName', 'Contacto', 'salesRepEmployeeNumber']);

        // El formulario, en tres pestañas; conviven con las de Resumen y los detalles.
        $this->setFieldGroups([
            lang('Demo.group_general') => ['customerName', 'contactFirstName', 'contactLastName', 'phone'],
            lang('Demo.group_address') => ['addressLine1', 'addressLine2', 'city', 'state', 'postalCode', 'country'],
            lang('Demo.group_credit')  => ['salesRepEmployeeNumber', 'creditLimit'],
        ]);

        // Maestro con dos detalles: cada uno en su pestaña debajo del formulario.
        // La de pagos no aparece para quien no puede leerla (Invitado).
        $this->setDetailsController(['Tienda\ClientesOrdenes', 'Tienda\ClientesPagos']);
    }

    /**
     * customers.customerNumber no es autoincremental en Classicmodels y el
     * formulario no lo pide: al dar de alta se asigna el siguiente número.
     */
    function _beforeInsert(&$data)
    {
        if (empty($data['customerNumber'])) {
            $max = $this->db->table('customers')->selectMax('customerNumber', 'maximo')->get()->getRow();
            $data['customerNumber'] = ((int) ($max->maximo ?? 0)) + 1;
        }
    }

    function _afterUpdate()
    {
        if (fieldHasChanged('creditLimit')) {
            $cache = \Config\Services::cache();
            $cache->delete('estadosdecuenta');
        }

        if (fieldHasChanged('country')) {
            $cache = \Config\Services::cache();
            $cache->delete('ventaspais');
        }
    }

    function _customFormDataFooter($idCliente)
    {
        // En un alta el id es 'new': todavía no hay historial que mostrar.
        if (!ctype_digit((string) $idCliente)) {
            return '';
        }

        //cargamos el modelo Dashboard para usar en la vista
        $dashboardModel = new \App\Models\Dashboard();
        $data           = [
            'historial'     => $dashboardModel->ventasDelCliente($idCliente),
            'orderStatuses' => \App\Controllers\Tienda\Ordenes::statuses()
        ];
        return view('tienda/clientescustomfooter', $data);
    }
}
