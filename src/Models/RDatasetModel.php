<?php

namespace Ragnos\Models;

use Ragnos\Models\Traits\CrudOperationsTrait;
use Ragnos\Models\Traits\FieldManagementTrait;
use Ragnos\Models\Traits\JsonResultTrait;
use Ragnos\Models\Traits\SearchFilterTrait;

abstract class RDatasetModel extends RTableModel
{
    public $ofieldlist = [];
    public $tablefields = [];
    public $controller = NULL;
    public $errors = [];
    public $insertedId = NULL;

    /**
     * SQL base para controladores RQueryController. Si está definido, el JOIN
     * con este modelo se realiza como subquery en lugar de JOIN a tabla real.
     */
    public $baseQuerySQL = null;

    protected $enableAudit = true;

    /** ¿Se avisa si otra persona cambió el mismo campo? Ver setConflictCheck(). */
    protected bool $conflictCheck = true;

    /** Campos que cambió otra persona mientras se editaba; vacío si no hubo choque. */
    public array $conflicts = [];

    /** Orden de los grupos de campos declarados con setFieldGroups(). */
    public array $fieldGroupOrder = [];

    /** Cómo se dibujan los grupos: 'tabs' (pestañas) o 'sections' (secciones con título). */
    public string $fieldGroupLayout = 'tabs';

    public $defaultSortingField = '';
    public $defaultSortingDir = 'asc';

    /**
     * Constructor de la clase
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Activa o desactiva la auditoría de este dataset (usado por
     * RDatasetController::setEnableAudit()). La propiedad es protegida y
     * CodeIgniter\Model no define __set(), así que no puede asignarse desde fuera.
     */
    public function setEnableAudit(bool $value): void
    {
        $this->enableAudit = $value;
    }

    public function setConflictCheck(bool $value): void
    {
        $this->conflictCheck = $value;
    }

    public function isAuditEnabled(): bool
    {
        return (bool) $this->enableAudit;
    }

    /**
     * Busca un registro por ID. Si es un RQueryController (tiene baseQuerySQL),
     * ejecuta la consulta con CTE en lugar de consultar una tabla física inexistente.
     */
    public function find($id = null)
    {
        if (!empty($this->baseQuerySQL) && $id !== null) {
            $builder = $this->builder();
            $builder->where($this->table . '.' . $this->primaryKey, $id);
            $builder->limit(1);
            $sqlCompiled = $builder->getCompiledSelect();
            $sqlCompiled = " WITH {$this->cteName()} AS ({$this->baseQuerySQL}) " . $sqlCompiled;
            $db          = db_connect();
            $query       = $db->query($sqlCompiled);
            $row         = $query ? $query->getRowArray() : null;
            return is_array($row) ? $this->normalizeSwitchValues($this->portableRow($row)) : $row;
        }

        $row = parent::find($id);
        return is_array($row) && $id !== null && !is_array($id) ? $this->normalizeSwitchValues($this->portableRow($row)) : $row;
    }

    /**
     * Pasa los campos switch de una fila leída de la base a su
     * onValue/offValue (ver RSwitchField::normalizeValue()).
     */
    public function normalizeSwitchValues(array $row): array
    {
        foreach ($this->ofieldlist ?? [] as $field) {
            if (!$field instanceof \Ragnos\Models\Fields\RSwitchField) {
                continue;
            }
            $col = $this->realField($field->getFieldName());
            if (array_key_exists($col, $row)) {
                $row[$col] = $field->normalizeValue($row[$col]);
            }
        }
        return $row;
    }

    use FieldManagementTrait;
    use SearchFilterTrait;
    use CrudOperationsTrait;
    use JsonResultTrait;
}
