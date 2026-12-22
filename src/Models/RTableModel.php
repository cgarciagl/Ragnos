<?php

namespace Ragnos\Models;

use CodeIgniter\Model;

abstract class RTableModel extends Model
{
    public $table = '';
    public $primaryKey = 'id';

    protected $returnType = 'array';
    protected $useSoftDeletes = false;
    protected $useTimestamps = false;

    public $canInsert = TRUE;
    /** Importar CSV/XLSX (ver RDataset::setCanImport()); apagado por defecto. */
    public $canImport = FALSE;
    /** Modos de importación (ver RDataset::setImportModes()). */
    public const IMPORT_TYPES = ['append', 'update', 'append_update', 'append_without_update', 'delete', 'copy'];
    /** Modos que se ofrecen sin setImportModes(): borrar y copiar hay que pedirlos. */
    public const DEFAULT_IMPORT_TYPES = ['append', 'update', 'append_update', 'append_without_update'];
    /** @var list<string>|null Modos que ofrece el dataset; null = DEFAULT_IMPORT_TYPES. */
    public $importTypes = null;
    /** Máximo de filas por archivo importado. */
    public $importLimit = 5000;
    /** Máximo de filas del reporte avanzado; 0 = sin tope (ver RDataset::setReportLimit()). */
    public int $reportLimit = 20000;
    /** Acciones masivas (setBulkActions / addBulkAction del dataset). */
    public $bulkActions = FALSE;
    /** @var array<string, array{label: string, handler: callable, icon: string, confirm: ?string}> */
    public $customBulkActions = [];
    /** @var list<string>|null Acciones permitidas por setPermissions(); null = sin restricción. */
    public $grantedActions = null;
    public $canUpdate = TRUE;
    public $canDelete = TRUE;

    function __construct()
    {
        parent::__construct();
    }

    /**
     * Modos de importación que el usuario puede usar: los del dataset que
     * permiten sus permisos (insert, update, delete).
     *
     * @return list<string>
     */
    public function allowedImportTypes(): array
    {
        if (!$this->canImport) {
            return [];
        }
        $needs = [
            'append'                => [$this->canInsert],
            'update'                => [$this->canUpdate],
            'append_update'         => [$this->canInsert, $this->canUpdate],
            'append_without_update' => [$this->canInsert],
            'delete'                => [$this->canDelete],
            'copy'                  => [$this->canDelete, $this->canInsert],
        ];
        $result = [];
        foreach ($this->importTypes ?? self::DEFAULT_IMPORT_TYPES as $type) {
            if (isset($needs[$type]) && !in_array(false, array_map('boolval', $needs[$type]), true)) {
                $result[] = $type;
            }
        }

        return $result;
    }

    /**
     * Devuelve los registros de la tabla ordenados por un criterio
     *
     * @param string $order_by
     * @return object
     */
    function listAll($order_by = NULL)
    {
        if ($order_by == NULL) {
            $order_by = $this->primaryKey;
        }
        return $this->builder()->orderBy($order_by, 'asc')
            ->get();
    }

    /**
     * Asigna una condición al modelo para filtrar los resultados
     *
     */
    function setWhere()
    {
        if (func_num_args() == 2) {
            $field = func_get_arg(0);
            $value = func_get_arg(1);
            $this->builder()->where($field, $value);
        }
        return $this;
    }

    /**
     *  Pega una tabla adicional a la consulta
     *
     * @param $table
     * @param $cond
     * @param string $type
     * @return mixed
     */
    function join($table, $cond, $type = 'INNER')
    {
        $this->builder()->join($table, $cond, $type);
        return $this;
    }


    public function setOrderByField(string $field, string $direction = 'ASC')
    {
        $allowedDirections = ['ASC', 'DESC'];
        if (in_array($field, $this->allowedFields) && in_array(strtoupper($direction), $allowedDirections)) {
            $this->builder()->orderBy($field, strtoupper($direction));
        } else {
            throw new \InvalidArgumentException(lang('Ragnos.Ragnos_bad_order'));
        }
    }

    /**
     * Agrega un campo a la selección
     *
     * @param string $select valor a agregar a la selección
     */
    function select($select = '*')
    {
        $this->builder()->select($select);
        return $this;
    }

    /**
     * Determina el número de registros a devolver
     *
     * @param int $value número de registros
     */
    function limit($value)
    {
        $this->builder()->limit($value);
        return $this;
    }

    /**
     * Devuelve los registros de la tabla
     *
     * @return object
     */
    function get()
    {
        return $this->builder()->get();
    }

    function setUseTimeStamps($value)
    {
        $this->useTimestamps = (bool) $value;
    }

    function setUseSoftDeletes($value)
    {
        $this->useSoftDeletes = (bool) $value;
        // CodeIgniter copia useSoftDeletes en tempUseSoftDeletes al construir el
        // modelo y la usa en la siguiente consulta. Como Ragnos activa el borrado
        // lógico después, hay que sincronizarla para que la primera find()/findAll()
        // ya excluya los registros marcados.
        $this->tempUseSoftDeletes = $this->useSoftDeletes;
    }

    function usesSoftDeletes(): bool
    {
        return (bool) $this->useSoftDeletes;
    }

    function setCreatedFieldName($value)
    {
        $this->createdField = (string) $value;
    }

    function setUpdatedFieldName($value)
    {
        $this->updatedField = (string) $value;
    }

    function setDeletedFieldName($value)
    {
        $this->deletedField = (string) $value;
    }

    function getDeletedField(): string
    {
        return (string) $this->deletedField;
    }

    public function setAutoIncrement(bool $value): void
    {
        $this->useAutoIncrement = $value;
    }

    public function usesAutoIncrement(): bool
    {
        return $this->useAutoIncrement;
    }
}
