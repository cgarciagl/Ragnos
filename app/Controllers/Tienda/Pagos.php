<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Pagos extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle(lang('Demo.payments'));
        $this->setTableName('payments');
        $this->setIdField('idPayment');
        $this->addField('customerNumber', ['label' => lang('Demo.customer'), 'rules' => 'required']);
        $this->addSearch('customerNumber', 'Tienda\Clientes');
        $this->addField('checkNumber', ['label' => lang('Demo.check_number'), 'rules' => 'required']);
        $this->addField('paymentDate', ['label' => lang('Demo.payment_date'), 'rules' => 'required', 'type' => 'date']);
        $this->addField('amount', ['label' => lang('Demo.amount'), 'rules' => 'required|numeric|money|greater_than[0]']);

        $this->setTableFields(['customerNumber', 'checkNumber', 'paymentDate', 'amount']);

        $this->setSortingField('paymentDate', 'desc');
    }

    function _afterInsert()
    {
        $this->invalidateDashboardCache();
    }

    function _afterUpdate()
    {
        $this->invalidateDashboardCache();
    }

    function _afterDelete()
    {
        $this->invalidateDashboardCache();
    }

    function _afterRestore(array $record)
    {
        $this->invalidateDashboardCache();
    }

    private function invalidateDashboardCache(): void
    {
        \Config\Services::cache()->delete('estadosdecuenta');
    }

}