<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Oficinas extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle(lang('Demo.offices'));
        $this->setTableName('offices');
        $this->setIdField('officeCode');
        $this->setAutoIncrement(false);

        $this->addField(
            'nombreCiudad',
            [
                'label' => lang('Demo.city_name'),
                'rules' => 'readonly',
                'query' => "concat(city, ', ', country)",
                'type'  => 'hidden'
            ]
        );

        $this->addField('city', ['label' => lang('Demo.city'), 'rules' => 'required|is_unique']);
        $this->addField('officeCode', ['label' => lang('Demo.code'), 'rules' => 'required|is_unique']);
        $this->addField('phone', ['label' => lang('Demo.phone'), 'rules' => 'required']);
        $this->addField('addressLine1', ['label' => lang('Demo.address_1'), 'rules' => 'required']);
        $this->addField('addressLine2', ['label' => lang('Demo.address_2'), 'rules' => '']);
        $this->addField('state', ['label' => lang('Demo.state'), 'rules' => '', 'type' => 'pillbox']);
        $this->addField('country', ['label' => lang('Demo.country'), 'rules' => 'required']);
        $this->addField('postalCode', ['label' => lang('Demo.postal_code'), 'rules' => 'required']);
        $this->addField('territory', ['label' => lang('Demo.territory'), 'rules' => 'required']);

        $this->setTableFields(['nombreCiudad', 'state', 'territory']);
    }
}
