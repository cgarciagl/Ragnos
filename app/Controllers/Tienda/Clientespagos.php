<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

/**
 * Pestaña "Pagos" en el formulario de Clientes. Los invitados no tienen
 * permiso de lectura, así que para ellos la pestaña no aparece.
 */
class Clientespagos extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        $this->setPermissions([
            'Administrador' => 'all',
            'Capturista'    => 'read,insert,update,export',
        ]);
        $this->setTitle(lang('Demo.payments'));
        $this->setTableName('payments');
        $this->setIdField('idPayment');

        // La llave del maestro: oculta y con el cliente abierto como valor.
        $this->addField('customerNumber', ['label' => lang('Demo.customer'), 'rules' => 'required', 'type' => 'hidden', 'default' => $this->master]);
        $this->addField('checkNumber', ['label' => lang('Demo.check_number'), 'rules' => 'required']);
        $this->addField('paymentDate', ['label' => lang('Demo.payment_date'), 'rules' => 'required', 'type' => 'date']);
        $this->addField('amount', ['label' => lang('Demo.amount'), 'rules' => 'required|numeric|money|greater_than[0]']);

        $this->setTableFields(['checkNumber', 'paymentDate', 'amount']);
        $this->setSortingField('paymentDate', 'desc');
    }

    function _filters()
    {
        $this->modelo->builder()->where('customerNumber', $this->master);
    }

    function _afterInsert()
    {
        \Config\Services::cache()->delete('estadosdecuenta');
    }

    function _afterUpdate()
    {
        \Config\Services::cache()->delete('estadosdecuenta');
    }

    function _afterDelete()
    {
        \Config\Services::cache()->delete('estadosdecuenta');
    }

    function _afterRestore(array $record)
    {
        \Config\Services::cache()->delete('estadosdecuenta');
    }
}
