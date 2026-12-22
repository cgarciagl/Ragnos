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

    /** El texto que muestra es una columna de texto de la otra tabla (lo llena checkRelation()). */
    public bool $displayIsText = false;

    /** @var array{0: string, 1: string}|null Tabla y llave unidas con JOIN (lo llena checkRelation()). */
    public ?array $joined = null;

    /** Lo que checkRelation() necesita del otro dataset (ver relatedDataset()). */
    private ?array $related = null;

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
        $this->related    = null;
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
        $related           = $this->related ??= $this->relatedDataset();
        $tablename         = $related['table'];
        $primaryKey        = $related['primaryKey'];
        $fieldToShow       = $related['fieldToShow'];
        $sql               = $related['query'];
        $baseSQL           = $related['baseSQL'];
        $joincondition     = "{$tablename}.{$primaryKey} = {$tablefield}.{$this->getFieldName()}";
        $this->tablesearch = $tablename;
        $this->setFieldToShow($fieldToShow);
        // Para ordenar sin distinguir mayúsculas (ver JsonResultTrait::addPortableOrderBy()).
        $this->displayIsText = $related['isText'];
        $this->joined        = null;

        $db = $model->builder();

        // La misma tabla no puede unirse dos veces con su nombre: una búsqueda a
        // la propia tabla (employees.reportsTo → employees) o dos búsquedas a la
        // misma tabla (created_by y approved_by → usuarios) daban "Not unique
        // table/alias". En esos casos el texto sale de una subconsulta
        // correlacionada con alias propio, sin JOIN.
        if (! $baseSQL && $this->tableAlreadyUsed($model, $tablename, $tablefield)) {
            $inner   = 'rs_' . $this->getFieldName();
            $expr    = $sql ? "({$sql})" : $model->qi("{$inner}.{$fieldToShow}");
            // Alias de tabla sin AS: Oracle no lo acepta y los demás motores no lo piden.
            $display = "(SELECT {$expr} FROM " . $model->qi($tablename) . ' ' . $model->qi($inner)
                . ' WHERE ' . $model->qi("{$inner}.{$primaryKey}") . ' = ' . $model->qi("{$tablefield}.{$this->getFieldName()}") . ')';
            $alias   = "{$fieldToShow}_{$this->getFieldName()}";
            $db->select("{$display} as " . $model->qi($alias), false);
            $this->setSQLforSearch($display);
            $this->setFieldToShow($alias);

            return;
        }

        // Si el controlador es un RQueryController (tiene baseQuerySQL), se usa
        // un subquery JOIN en lugar de un JOIN a una tabla que no existe.
        if ($baseSQL) {
            $db->join("({$baseSQL}) {$tablename}", $joincondition, 'left');
        } else {
            $db->join($tablename, $joincondition, 'left');
            $this->joined = [$tablename, $primaryKey];
        }

        if ($sql) {
            // Sin registro relacionado (LEFT JOIN vacío) el texto es NULL en
            // todos los motores: CONCAT(NULL, ', ', NULL) da NULL en MySQL,
            // pero ', ' en PostgreSQL y SQLite, y la grilla mostraba ", ".
            $sql = 'CASE WHEN ' . $model->qi("{$tablename}.{$primaryKey}") . " IS NULL THEN NULL ELSE ({$sql}) END";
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

    /**
     * Construye el otro dataset una sola vez por campo: una importación o una
     * acción masiva arman la misma consulta en cada fila.
     *
     * @return array{table: string, primaryKey: string, fieldToShow: string, query: mixed, baseSQL: ?string, isText: bool}
     */
    private function relatedDataset(): array
    {
        $mock = importModelFromController($this->getController());
        $mock->completeFieldList();
        $fieldToShow = $mock->tablefields[0];
        $query       = $mock->fieldByName($fieldToShow)->getQuery();

        return [
            'table'       => $mock->table,
            'primaryKey'  => $mock->primaryKey,
            'fieldToShow' => $fieldToShow,
            'query'       => $query,
            'baseSQL'     => $mock->baseQuerySQL ?? null,
            'isText'      => method_exists($mock, 'isTextColumn') && $query == '' && $mock->isTextColumn($fieldToShow),
        ];
    }

    /** ¿La tabla ya está en la consulta (es la del dataset o la une otra búsqueda anterior)? */
    private function tableAlreadyUsed($model, string $tablename, string $tablefield): bool
    {
        if (strcasecmp($tablename, $tablefield) === 0) {
            return true;
        }
        foreach ($model->ofieldlist ?? [] as $field) {
            if ($field === $this) {
                break;
            }
            if ($field instanceof self && strcasecmp((string) $field->tablesearch, $tablename) === 0) {
                return true;
            }
        }

        return false;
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

    /**
     * El formulario web envía la llave nueva y la anterior: se comparan ellas y
     * no los textos, porque dos registros distintos pueden llamarse igual.
     */
    public function hasChanged(): bool
    {
        $name = $this->getFieldName();
        if (getInputValue('Ragnos_id_' . $name) !== null
            && getInputValue('Ragnos_value_ant_Ragnos_id_' . $name) !== null) {
            return fieldHasChanged($name);
        }

        return parent::hasChanged();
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
