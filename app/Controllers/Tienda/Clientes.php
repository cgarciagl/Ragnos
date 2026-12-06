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
        $this->setTitle('Clientes');
        $this->setTableName('customers');
        $this->setIdField('customerNumber');
        $this->setAutoIncrement(false);
        $this->addField('customerName', ['label' => 'Nombre', 'rules' => 'required']);
        $this->addField('contactLastName', ['label' => 'Apellido de contacto', 'rules' => 'required']);
        $this->addField('contactFirstName', ['label' => 'Nombre de contacto', 'rules' => 'required']);

        $this->addField('Contacto', [
            'label' => 'Contacto',
            'rules' => 'readonly',
            'query' => "concat(`contactLastName`, ', ', `contactFirstName`)",
            'type'  => 'hidden'
        ]);

        $this->addField('phone', ['label' => 'Teléfono', 'rules' => 'required']);
        $this->addField('addressLine1', ['label' => 'Dirección 1', 'rules' => 'required']);
        $this->addField('addressLine2', ['label' => 'Dirección 2', 'rules' => '']);
        $this->addField('city', ['label' => 'Ciudad', 'rules' => 'required']);
        $this->addField('state', ['label' => 'Estado', 'rules' => '']);
        $this->addField('postalCode', ['label' => 'Código postal', 'rules' => 'required']);
        $this->addField('country', ['label' => 'País', 'rules' => 'required']);

        $this->addField('salesRepEmployeeNumber', ['label' => 'Empleado a cargo', 'rules' => '']);
        $this->addSearch('salesRepEmployeeNumber', 'Tienda\Empleados');

        $this->addField('creditLimit', ['label' => 'Límite de crédito', 'rules' => 'required|money']);

        $this->setTableFields(['customerName', 'Contacto', 'salesRepEmployeeNumber']);

        // El formulario, en tres pestañas; conviven con las de Resumen y los detalles.
        $this->setFieldGroups([
            'Datos generales' => ['customerName', 'contactFirstName', 'contactLastName', 'phone'],
            'Dirección'       => ['addressLine1', 'addressLine2', 'city', 'state', 'postalCode', 'country'],
            'Crédito'         => ['salesRepEmployeeNumber', 'creditLimit'],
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
            'orderStatuses' => \App\Controllers\Tienda\Ordenes::STATUSES
        ];
        return view('tienda/clientescustomfooter', $data);
    }
}
