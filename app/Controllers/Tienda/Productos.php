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
        $this->setTitle('Productos');
        $this->setTableName('products');
        $this->setIdField('productCode');
        $this->setAutoIncrement(false);
        $this->addField('productName', ['label' => 'Nombre', 'rules' => 'required']);
        $this->addField('productCode', ['label' => 'Código', 'rules' => 'required|is_unique']);
        $this->addField('productLine', ['label' => 'Línea', 'rules' => 'required']);
        $this->addSearch('productLine', 'Tienda\Lineas');
        $this->addField('productScale', ['label' => 'Escala', 'rules' => 'required']);
        $this->addField('productVendor', ['label' => 'Proveedor', 'rules' => 'required']);
        $this->addField('productDescription', ['label' => 'Descripción', 'rules' => 'required', 'type' => 'textarea']);
        $this->addField('quantityInStock', ['label' => 'Cantidad en stock', 'rules' => 'required|numeric']);
        $this->addField('buyPrice', ['label' => 'Precio de compra', 'rules' => 'required|numeric|money']);
        $this->addField('MSRP', ['label' => 'Precio de Venta Sugerido', 'rules' => 'required|numeric|money']);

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
            'Producto'             => ['productName', 'productCode', 'productLine', 'productScale', 'productVendor', 'productDescription'],
            'Inventario y precios' => ['quantityInStock', 'buyPrice', 'MSRP'],
        ], 'sections');
    }
}
