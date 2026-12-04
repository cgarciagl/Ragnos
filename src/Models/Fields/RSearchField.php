<?php

namespace Ragnos\Models\Fields;

use Ragnos\Models\Fields\RFieldDecorator;
use CodeIgniter\HTTP\IncomingRequest;

class RSearchField extends RFieldDecorator
{

    protected $fieldtoshow;
    protected $controller;
    protected $filter;
    protected $callback;
    protected $idvalue;
    protected mixed $default;



    protected $sqlForSearch;

    public $tablesearch;

    public function getIdValue()
    {
        return $this->idvalue;
    }


    public function setIdValue($idvalue)
    {
        $this->idvalue = $idvalue;
    }

    public function getController()
    {
        return $this->controller ?? '';
    }

    public function setController($controller)
    {
        $this->controller = $controller;
    }

    public function getFilter()
    {
        return $this->filter ?? '';
    }

    public function setFilter($filter)
    {
        $this->filter = $filter;
    }

    public function getCallback()
    {
        return $this->callback ?? '';
    }

    public function setCallback($Jscallback)
    {
        $this->callback = $Jscallback;
    }


    public function getFieldToShow()
    {
        return $this->fieldtoshow ?? '';
    }

    public function setFieldToShow($fieldtoshow)
    {
        $this->fieldtoshow = $fieldtoshow;
    }

    public function constructControl(): string
    {
        $loadedVars                = $this->loadVars();
        $loadedVars['fieldtoshow'] = $this->getFieldToShow() ?? '';
        $loadedVars['controller']  = $this->getController() ?? '';
        $loadedVars['idvalue']     = $this->getIdValue() ?? '';
        $loadedVars['filter']      = $this->getFilter() ?? '';
        $loadedVars['callback']    = $this->getCallback() ?? '';
        $loadedVars['isRequired']  = $this->isRequired();
        $this->checkDefault($loadedVars);
        return view('Ragnos\Views\rfield/searchfield', $loadedVars);
    }

    function checkDefault(&$inputArray)
    {
        if (isset($this->default)) {
            if (!isset($inputArray['idvalue'])) {
                if (is_array($this->default)) {
                    $inputArray['value']   = $this->default['text'];
                    $inputArray['idvalue'] = $this->default['id'];
                } else {
                    $inputArray['value'] = $this->default;
                }
            }
        }
    }

    public function checkRelation(&$model, $tablefield)
    {
        $mock              = importModelFromController($this->getController());
        $tablename         = $mock->table;
        $joincondition     = "{$tablename}.{$mock->primaryKey} = {$tablefield}.{$this->getFieldName()}";
        $this->tablesearch = $tablename;

        $mock->completeFieldList();
        $fieldToShow = $mock->tablefields[0];
        $this->setFieldToShow($fieldToShow);

        $sql     = $mock->fieldByName($fieldToShow)->getQuery();
        $baseSQL = $mock->baseQuerySQL ?? null;
        unset($mock);

        $db = $model->builder();

        // Si el controlador es un RQueryController (tiene baseQuerySQL), se usa
        // un subquery JOIN en lugar de un JOIN a una tabla que no existe.
        if ($baseSQL) {
            $db->join("({$baseSQL}) AS {$tablename}", $joincondition, 'left');
        } else {
            $db->join($tablename, $joincondition, 'left');
        }

        if ($sql) {
            $this->setSQLforSearch($sql);
            $db->select("($sql) as " . $model->qi("{$fieldToShow}_{$this->getFieldName()}"), false);
            $this->setFieldToShow("{$fieldToShow}_{$this->getFieldName()}");
        } else {
            $alias = "{$fieldToShow}_{$this->getFieldName()}";
            // Identificadores citados: PostgreSQL pasa a minúsculas los que no lo están.
            $db->select($model->qi("{$tablename}.{$fieldToShow}") . ' as ' . $model->qi($alias), false);
            $this->setSQLforSearch($model->qi("{$tablename}.{$fieldToShow}"));
            $this->setFieldToShow($alias);
        }
    }

    public function setSQLforSearch($sql)
    {
        $this->sqlForSearch = $sql;
    }

    public function getSQLforSearch()
    {
        return $this->sqlForSearch ?? '';
    }

    public function isInRequest(): bool
    {
        return parent::isInRequest()
            || getInputValue('Ragnos_id_' . $this->getFieldName()) !== null;
    }

    public function getDataFromInput(IncomingRequest $request): mixed
    {
        $val = getInputValue('Ragnos_id_' . $this->getFieldName());
        if ($val === null && isApiCall()) {
            $val = getInputValue($this->getFieldName());
        }
        return $val;
    }
}
