<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Lineas extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle(lang('Demo.product_lines'));
        $this->setTableName('productlines');
        $this->setIdField('productLine');
        $this->setAutoIncrement(false);
        $this->addField('productLine', ['label' => lang('Demo.product_line'), 'rules' => 'required|is_unique']);
        $this->addField('textDescription', ['label' => lang('Demo.description'), 'rules' => 'required', 'type' => 'textarea']);
        $this->addField('htmlDescription', ['label' => lang('Demo.html_description'), 'rules' => '', 'type' => 'htmltextarea']);

        $this->setTableFields(['productLine', 'textDescription']);
    }

    function _beforeDelete()
    {
        raise(lang('Demo.lines_no_delete'));
    }

}
