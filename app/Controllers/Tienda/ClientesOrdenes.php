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
        $this->setTitle('Órdenes');
        $this->setTableName('orders');
        $this->setIdField('orderNumber');
        $this->setAutoIncrement(false);

        $this->addField('customerNumber', ['label' => 'Cliente', 'type' => 'hidden', 'default' => $this->master]);
        $this->addField('orderNumber', ['label' => 'Número de orden']);
        $this->addField('orderDate', ['label' => 'Fecha de orden', 'type' => 'date']);
        $this->addField('requiredDate', ['label' => 'Fecha requerida', 'type' => 'date']);
        $this->addField('shippedDate', ['label' => 'Fecha de envío', 'type' => 'date']);
        $this->addField('status', ['label' => 'Estado', 'type' => 'dropdown', 'options' => Ordenes::STATUSES]);
        $this->addField('total', [
            'label' => 'Total',
            'rules' => 'disabled|money',
            'query' => 'select sum(od.`quantityOrdered` * od.`priceEach`) from orderdetails od where od.`orderNumber` = orders.`orderNumber`',
        ]);

        $this->setTableFields(['orderNumber', 'orderDate', 'status', 'total']);
        $this->setSortingField('orderDate', 'desc');

        $this->setCanInsert(false);
        $this->setCanUpdate(false);
        $this->setCanDelete(false);
    }

    function _filters()
    {
        $this->modelo->builder()->where('customerNumber', $this->master);
    }
}
