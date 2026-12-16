<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

/**
 * Pestaña "Órdenes" en el formulario de Clientes: las órdenes del cliente,
 * solo de consulta (se capturan en Ordenes de compra).
 */
class ClientesOrdenes extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        $this->setPermissions(['*' => 'read,export']);
        $this->setTitle(lang('Demo.orders'));
        $this->setTableName('orders');
        $this->setIdField('orderNumber');
        $this->setAutoIncrement(false);

        $this->addField('customerNumber', ['label' => lang('Demo.customer'), 'type' => 'hidden', 'default' => $this->master]);
        $this->addField('orderNumber', ['label' => lang('Demo.order_number')]);
        $this->addField('orderDate', ['label' => lang('Demo.order_date'), 'type' => 'date']);
        $this->addField('requiredDate', ['label' => lang('Demo.required_date'), 'type' => 'date']);
        $this->addField('shippedDate', ['label' => lang('Demo.shipped_date'), 'type' => 'date']);
        $this->addField('status', ['label' => lang('Demo.status'), 'type' => 'dropdown', 'options' => Ordenes::statuses()]);
        $this->addField('total', [
            'label' => lang('Demo.total'),
            'rules' => 'disabled|money',
            'query' => 'select sum(od.`quantityOrdered` * od.`priceEach`) from orderdetails od where od.`orderNumber` = orders.`orderNumber`',
        ]);

        $this->setTableFields(['orderNumber', 'orderDate', 'status', 'total']);
        $this->setSortingField('orderDate', 'desc');

        $this->setCanInsert(false);
        $this->setCanUpdate(false);
        $this->setCanDelete(false);

        $this->setDetailsController('Tienda\Ordenesdetalles');
    }

    function _filters()
    {
        $this->modelo->builder()->where('customerNumber', $this->master);
    }
}
