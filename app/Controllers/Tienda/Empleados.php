<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Empleados extends RDatasetController
{
    function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle(lang('Demo.employees'));
        $this->setTableName('employees');
        $this->setIdField('employeeNumber');
        $this->setAutoIncrement(false);

        $this->initializeFields();
        $this->initializeSearch();
        $this->initializeDropdown();
    }

    private function initializeFields()
    {
        $this->addField(
            'nombreCompleto',
            [
                'label' => lang('Demo.full_name'),
                'rules' => 'readonly',
                'query' => "concat(`lastName`, ', ', `firstName`)",
                'type'  => 'hidden'
            ]
        );

        $this->addField('employeeNumber', ['label' => lang('Demo.employee_number'), 'rules' => 'required|is_unique']);
        $this->addField('lastName', ['label' => lang('Demo.last_name'), 'rules' => 'required']);
        $this->addField('firstName', ['label' => lang('Demo.name'), 'rules' => 'required']);
        $this->addField('extension', ['label' => lang('Demo.extension'), 'rules' => '']);
        $this->addField('email', ['label' => lang('Demo.email'), 'rules' => '', 'type' => 'email']);
        $this->addField('officeCode', ['label' => lang('Demo.office'), 'rules' => 'required', 'placeholder' => lang('Demo.select_office')]);
        $this->addField('jobTitle', ['label' => lang('Demo.job_title'), 'rules' => 'required']);
        $this->setTableFields(['nombreCompleto', 'employeeNumber', 'officeCode', 'reportsTo']);
    }

    private function initializeSearch()
    {
        $this->addSearch('officeCode', 'Tienda\Oficinas', '', 'pruebaBusquedaOffice');
    }

    private function initializeDropdown()
    {
        $empleados = queryToAssocArray(
            "SELECT `employeeNumber`, CONCAT(`lastName`, ', ', `firstName`) as name FROM employees ORDER BY `lastName`, `firstName`",
            'employeeNumber',
            'name'
        );
        $empleados = ['' => lang('Demo.nobody')] + $empleados;
        $this->addField(
            'reportsTo',
            [
                'label'   => lang('Demo.reports_to'),
                'type'    => 'dropdown',
                'options' => $empleados
            ]
        );
    }
}
