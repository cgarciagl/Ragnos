<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Ordenesdetalles extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        $this->checkLogin();

        $this->setTitle(lang('Demo.order_details'));
        $this->setTableName('orderdetails');
        $this->setIdField('idDetail');
        $this->addField('orderNumber', ['label' => lang('Demo.order_number'), 'rules' => 'required', 'default' => $this->master, 'type' => 'hidden']);

        // Oculto: lo asigna _beforeInsert(). Se declara para que el modelo lo guarde.
        $this->addField('orderLineNumber', ['label' => lang('Demo.line_number'), 'type' => 'hidden']);

        $this->addField('productCode', ['label' => lang('Demo.group_product'), 'rules' => 'required']);
        $this->addSearch('productCode', 'Tienda\Productos');

        $this->addField('quantityOrdered', ['label' => lang('Demo.quantity_ordered'), 'rules' => 'required']);
        $this->addField('priceEach', ['label' => lang('Demo.unit_price'), 'rules' => 'required|money']);

        $this->setTableFields(['productCode', 'quantityOrdered', 'priceEach']);
    }

    function _filters()
    {
        $this->modelo->builder()->where('orderNumber', $this->master);
    }

    function _afterUpdate()
    {
        $this->olvidarReportes();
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
        $this->olvidarReportes();
    }

    function _afterDelete()
    {
        $this->olvidarReportes();
    }

    function _afterRestore(array $record)
    {
        $this->olvidarReportes();
    }

    /**
     * Las ventas cambiaron: borra los reportes guardados por getCachedData()
     * (las claves sql_* son las automáticas). No cache()->clean(): vacía la
     * caché entera, con los contadores de intentos de contraseña.
     */
    private function olvidarReportes(): void
    {
        $cache = \Config\Services::cache();
        $cache->deleteMatching('sql_*');
        $cache->delete('estadosdecuenta');
        $cache->delete('ventaspais');
    }
}
