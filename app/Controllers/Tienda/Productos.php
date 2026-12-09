<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Productos extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        // Permisos por grupo; el administrador puede ajustarlos en Grupos de usuarios.
        $this->setPermissions([
            'Administrador' => 'all',
            'Capturista'    => 'read,insert,update,import,export',
            'Invitado'      => 'read',
        ]);
        $this->setTitle(lang('Demo.products'));
        $this->setTableName('products');
        $this->setIdField('productCode');
        $this->setAutoIncrement(false);
        $this->addField('productName', ['label' => lang('Demo.name'), 'rules' => 'required']);
        $this->addField('productCode', ['label' => lang('Demo.code'), 'rules' => 'required|is_unique']);
        $this->addField('productLine', ['label' => lang('Demo.line'), 'rules' => 'required']);
        $this->addSearch('productLine', 'Tienda\Lineas');
        $this->addField('productScale', ['label' => lang('Demo.scale'), 'rules' => 'required']);
        $this->addField('productVendor', ['label' => lang('Demo.vendor'), 'rules' => 'required']);
        $this->addField('productDescription', ['label' => lang('Demo.description'), 'rules' => 'required', 'type' => 'textarea']);
        $this->addField('quantityInStock', ['label' => lang('Demo.quantity_in_stock'), 'rules' => 'required|numeric']);
        $this->addField('buyPrice', ['label' => lang('Demo.buy_price'), 'rules' => 'required|numeric|money']);
        $this->addField('MSRP', ['label' => lang('Demo.msrp'), 'rules' => 'required|numeric|money']);

        // Botón "Importar": carga productos desde CSV o Excel (la línea puede venir por nombre).
        $this->setCanImport(true);
        // Modos de importación: los cuatro de siempre más Borrar y Copiar, que
        // quitan registros y por eso solo se ofrecen si el dataset los pide.
        $this->setImportModes(['append', 'update', 'append_update', 'append_without_update', 'delete', 'copy']);
        // Casillas de selección y menú "Seleccionados" (borrar y exportar).
        $this->setBulkActions();

        $this->setTableFields(['productName', 'productCode', 'productLine', 'productVendor', 'quantityInStock', 'MSRP']);

        // Secciones con título en lugar de pestañas: todo queda a la vista.
        $this->setFieldGroups([
            lang('Demo.group_product')   => ['productName', 'productCode', 'productLine', 'productScale', 'productVendor', 'productDescription'],
            lang('Demo.group_inventory') => ['quantityInStock', 'buyPrice', 'MSRP'],
        ], 'sections');
    }
}
