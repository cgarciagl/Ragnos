<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Ordenesdetalles extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        $this->checkLogin();

        $this->setTitle('Detalles de orden');
        $this->setTableName('orderdetails');
        $this->setIdField('idDetail');
        $this->addField('orderNumber', ['label' => 'Número de orden', 'rules' => 'required', 'default' => $this->master, 'type' => 'hidden']);

        // Oculto: lo asigna _beforeInsert(). Se declara para que el modelo lo guarde.
        $this->addField('orderLineNumber', ['label' => 'Renglón', 'type' => 'hidden']);

        $this->addField('productCode', ['label' => 'Producto', 'rules' => 'required']);
        $this->addSearch('productCode', 'Tienda\Productos');

        $this->addField('quantityOrdered', ['label' => 'Cantidad ordenada', 'rules' => 'required']);
        $this->addField('priceEach', ['label' => 'Precio unitario', 'rules' => 'required|money']);

        $this->setTableFields(['productCode', 'quantityOrdered', 'priceEach']);
    }

    function _filters()
    {
        $this->modelo->builder()->where('orderNumber', $this->master);
    }

    function _afterUpdate()
    {
        $cache = \Config\Services::cache();
        $cache->clean();
    }

    /**
     * orderLineNumber es NOT NULL y el formulario no lo pide: cada renglón
     * nuevo toma el siguiente número dentro de su orden. Antes MySQL guardaba 0
     * en silencio y PostgreSQL rechazaba el alta.
     */
    function _beforeInsert(&$data)
    {
        if (empty($data['orderLineNumber'])) {
            $max = $this->db->table('orderdetails')
                ->selectMax('orderLineNumber', 'maximo')
                ->where('orderNumber', $data['orderNumber'] ?? $this->master)
                ->get()->getRow();
            $data['orderLineNumber'] = ((int) ($max->maximo ?? 0)) + 1;
        }
    }

    function _afterInsert()
    {
        $cache = \Config\Services::cache();
        $cache->clean();
    }

    function _afterDelete()
    {
        $cache = \Config\Services::cache();
        $cache->clean();
    }
}
