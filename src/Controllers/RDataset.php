<?php

namespace Ragnos\Controllers;

use CodeIgniter\Database\Exceptions\DatabaseException;
use Ragnos\Database\DbErrorMessage;
use Ragnos\Models\RConcreteDatasetModel;
use Ragnos\Models\Fields\RSearchField;
use Ragnos\Models\Fields\RSimpleTextField;


/**
 * Clase Base para los datasets de Ragnos
 */
abstract class RDataset extends RController
{

    protected $title = '';


    public $modelo = NULL;

    /**
     * Constructor de la clase
     */
    function __construct()
    {
        parent::__construct();
        $this->setModel($this->_getOrConstructModel());
    }

    public function __call($method, $args)
    {
        if (isset($this->$method)) {
            $func = $this->$method;
            return call_user_func_array($func, $args);
        } else {
            return NULL;
        }
    }

    public function getModel()
    {
        return $this->modelo instanceof RConcreteDatasetModel ? $this->modelo : new RConcreteDatasetModel();
    }

    public function setModel($model)
    {
        $this->modelo             = $model;
        $this->modelo->controller = $this;
    }

    /**
     * Retorna un objeto de la clase RDatasetModel y lo asigna a la propiedad "modelo"
     *
     * @return RConcreteDatasetModel
     */
    private function _getOrConstructModel()
    {
        if (!$this->modelo) {
            $this->modelo = new RConcreteDatasetModel();
        }
        return $this->modelo;
    }

    /**
     * Asigna el título de la relación
     *
     * @param string $title
     */
    function setTitle($title)
    {
        $this->title = $title;
    }

    /**
     * Retorna el título de la relación
     *
     * @return string
     */
    function getTitle()
    {
        return $this->title;
    }

    /**
     * Determina el nombre de la tabla a utilizar como base
     *
     * @param string $tableName Nombre de la tabla
     */
    function setTableName($tableName)
    {
        $this->modelo->table = $tableName;
    }

    /**
     * Determina que campo ha de usarse como llave primaria para la relación
     *
     * @param string $fieldName
     */
    function setIdField($fieldName)
    {
        \Ragnos\Database\OracleNames::rememberUpper((string) $fieldName);
        $this->modelo->primaryKey = $fieldName;
    }

    function setAutoIncrement($value)
    {
        $this->modelo->setAutoIncrement((bool) $value);
    }

    /**
     * Determina que campos se usaran para mostrar en la vista de tabla
     *
     * @param array $fieldNames Arreglo con los nombres de campos
     */
    function setTableFields($fieldNames = [])
    {
        $this->modelo->tablefields = $fieldNames;
    }

    /**
     * Agrega un campo a la lista de campos de la definición del modelo
     *
     * @param string $fieldName Nombre del campo a agregar
     * @param array $extraOptions Arreglo con las definiciones del campo "label" , "rules", "value"
     */
    function addField($fieldName, $extraOptions = [])
    {
        return $this->modelo->addFieldFromArray($fieldName, $extraOptions);
    }

    /**
     * Agrupa los campos del formulario en pestañas o en secciones con título.
     *
     *     $this->setFieldGroups([
     *         'Datos generales' => ['customerName', 'phone', 'city'],
     *         'Crédito'         => ['creditLimit', 'salesRepEmployeeNumber'],
     *     ]);                                  // pestañas
     *     $this->setFieldGroups([...], 'sections'); // secciones apiladas
     *
     * Es la forma declarativa de la opción 'tab' de addField(): asigna esa
     * opción a cada campo y fija el orden de los grupos. Los campos que no
     * aparecen en ningún grupo van en "General", al principio. Llámalo después
     * de declarar los campos.
     *
     * @param array<string, list<string>> $groups título del grupo => campos
     * @param string                      $layout 'tabs' o 'sections'
     */
    function setFieldGroups(array $groups, string $layout = 'tabs'): void
    {
        if (!in_array($layout, ['tabs', 'sections'], true)) {
            throw new \InvalidArgumentException("setFieldGroups(): el diseño debe ser 'tabs' o 'sections', no '{$layout}'.");
        }
        foreach ($groups as $title => $fields) {
            if (!is_string($title) || trim($title) === '' || !is_array($fields)) {
                throw new \InvalidArgumentException('setFieldGroups(): usa título del grupo => lista de campos.');
            }
            foreach ($fields as $fieldName) {
                if (!isset($this->modelo->ofieldlist[$fieldName])) {
                    throw new \InvalidArgumentException("setFieldGroups(): el campo '{$fieldName}' del grupo '{$title}' no existe; decláralo antes con addField().");
                }
                $this->modelo->ofieldlist[$fieldName]->setTab($title);
            }
        }
        $this->modelo->fieldGroupOrder  = array_keys($groups);
        $this->modelo->fieldGroupLayout = $layout;
    }

    /**
     * Asocia una búsqueda con un campo específico
     *
     * @param string $fieldName
     * @param string $controllerclassname
     * @param string $Jsonfilter
     */
    function addSearch($fieldName, $controllerclassname, $Jsonfilter = '', $Jscallback = '')
    {
        if (!array_key_exists($fieldName, $this->modelo->ofieldlist)) {
            $this->modelo->ofieldlist[$fieldName] = new RSimpleTextField($fieldName);
        }
        $field                                = $this->modelo->ofieldlist[$fieldName];
        $this->modelo->ofieldlist[$fieldName] = new RSearchField($field);
        $this->modelo->ofieldlist[$fieldName]->setController($controllerclassname);
        $this->modelo->ofieldlist[$fieldName]->setFilter($Jsonfilter);
        $this->modelo->ofieldlist[$fieldName]->setCallback($Jscallback);
        return $this->modelo->ofieldlist[$fieldName];
    }

    function removeField($fieldName)
    {
        if (array_key_exists($fieldName, $this->modelo->ofieldlist)) {
            unset($this->modelo->ofieldlist[$fieldName]);
        }
    }

    /**
     * Determina la etiqueta que ha de tener un campo los formularios y tablas
     *
     * @param string $fieldName Campo a actualizar
     * @param string $label Etiqueta que mostrar
     */
    function addLabel($fieldName, $label)
    {
        $this->modelo->ofieldlist[$fieldName]->setLabel($label);
    }

    /**
     * Asigna las reglas de validación para el campo especificado
     *
     * @param string $fieldName Campo a actualizar
     * @param string $rules Reglas a aplicar
     */
    function addRules($fieldName, $rules)
    {
        $this->modelo->ofieldlist[$fieldName]->setRules($rules);
    }

    function addDefault($fieldName, $default)
    {
        $this->modelo->ofieldlist[$fieldName]->setDefault($default);
    }

    /**
     * Setter para la propiedad canInsert del modelo
     *
     * @param bool $value
     */
    function setCanInsert($value)
    {
        // Con setPermissions(), no se puede dar más de lo que permite el grupo.
        $this->modelo->canInsert = (bool) $value && $this->isAllowed('insert');
    }

    /**
     * Setter para la propiedad canUpdate del modelo
     *
     * @param bool $value
     */
    function setCanUpdate($value)
    {
        // Con setPermissions(), no se puede dar más de lo que permite el grupo.
        $this->modelo->canUpdate = (bool) $value && $this->isAllowed('update');
    }

    /**
     * Setter para la propiedad canDelete del modelo
     *
     * @param bool $value
     */
    function setCanDelete($value)
    {
        // Con setPermissions(), no se puede dar más de lo que permite el grupo.
        $this->modelo->canDelete = (bool) $value && $this->isAllowed('delete');
    }

    /**
     * Getter para la propiedad canInsert del modelo
     *
     */
    function canInsert()
    {
        return (bool) $this->modelo->canInsert;
    }

    /**
     * Muestra el botón "Importar" (CSV o Excel) en la grilla y habilita la
     * acción import. Cada modo exige además su permiso (ver setImportModes()).
     */
    function setCanImport(bool $value = true): void
    {
        $this->modelo->canImport = $value && $this->isAllowed('import');
    }

    /** Acciones que reconoce setPermissions(). */
    public const PERMISSION_ACTIONS = ['read', 'insert', 'update', 'delete', 'export', 'import', 'bulk'];

    /**
     * Permisos por grupo y acción. Exige sesión (o token) como checkLogin();
     * un usuario sin 'read' en ninguno de sus grupos recibe 403.
     *
     *   $this->setPermissions([
     *       'Administrador' => 'all',
     *       'Ventas'        => 'read,insert,update,export',
     *       '*'             => 'read',   // cualquier usuario autenticado
     *   ]);
     *
     * Acciones: read, insert, update, delete, export (reporte avanzado y
     * exportar seleccionados), import, bulk (acciones masivas propias).
     * El administrador puede ajustar la matriz por grupo desde Grupos de
     * usuarios (tabla gen_permisos, ver Ragnos\Auth\PermissionStore).
     * Se combinan con setCan*(): una acción queda permitida solo si las dos
     * cosas la permiten, en cualquier orden.
     *
     * @param array<string, string|list<string>> $permissions grupo => acciones
     */
    function setPermissions(array $permissions): void
    {
        $this->checkLogin();
        if (\Ragnos\OpenApi\OpenApiDiscovery::isActive()) {
            return;
        }
        // Lo que el administrador ajustó en Grupos de usuarios (gen_permisos).
        // Si el grupo del usuario tiene fila, esa fila es todo lo que tiene:
        // tampoco cuenta la entrada '*' del código.
        $auth        = service('Admin_aut');
        $store       = new \Ragnos\Auth\PermissionStore();
        $storeKey    = \Ragnos\Auth\PermissionStore::datasetKey(static::class);
        $rows        = $store->rowsFor($storeKey);
        $permissions = $store->apply($storeKey, $permissions, $rows);
        $overridden  = false;
        foreach (array_keys($rows) as $rowGroup) {
            $overridden = $overridden || $auth->isUserInGroup((string) $rowGroup);
        }

        $granted = [];
        foreach ($permissions as $group => $actions) {
            if ($group === '*' ? $overridden : !$auth->isUserInGroup((string) $group)) {
                continue;
            }
            $list = is_array($actions) ? $actions : explode(',', (string) $actions);
            foreach ($list as $action) {
                $action = strtolower(trim((string) $action));
                if ($action === 'all' || $action === '*') {
                    $granted = array_merge($granted, self::PERMISSION_ACTIONS);
                } elseif (in_array($action, self::PERMISSION_ACTIONS, true)) {
                    $granted[] = $action;
                } elseif ($action !== '') {
                    throw new \InvalidArgumentException("Acción de permiso desconocida: {$action}. Usa: all, " . implode(', ', self::PERMISSION_ACTIONS));
                }
            }
        }

        // Con Shield, un permiso ragnos.<dataset>.<acción> dado a la persona
        // ($user->addPermission) se suma a lo de sus grupos.
        if (method_exists($auth, 'hasUserPermission')) {
            foreach (self::PERMISSION_ACTIONS as $action) {
                if (!in_array($action, $granted, true) && $auth->hasUserPermission(\Ragnos\Auth\ShieldPermissionMatrix::permission($storeKey, $action))) {
                    $granted[] = $action;
                }
            }
        }

        $this->modelo->grantedActions = array_values(array_unique($granted));
        if (!$this->isAllowed('read')) {
            $this->denyForbidden();
        }

        $this->modelo->canInsert = $this->modelo->canInsert && $this->isAllowed('insert');
        $this->modelo->canUpdate = $this->modelo->canUpdate && $this->isAllowed('update');
        $this->modelo->canDelete = $this->modelo->canDelete && $this->isAllowed('delete');
        $this->modelo->canImport = $this->modelo->canImport && $this->isAllowed('import');
    }

    /** ¿El usuario puede hacer esa acción? Sin setPermissions(), sí. */
    function isAllowed(string $action): bool
    {
        $granted = $this->modelo->grantedActions ?? null;

        return $granted === null || in_array($action, $granted, true);
    }

    /**
     * Botón "Importar" disponible: setCanImport(true) y al menos un modo de
     * importación que el usuario pueda usar con sus permisos.
     */
    function canImport(): bool
    {
        return (bool) $this->modelo->canImport && $this->modelo->allowedImportTypes() !== [];
    }

    /**
     * Elige los modos de importación que ofrece el dataset. Sin llamarlo se
     * ofrecen append, update, append_update y append_without_update; delete y
     * copy, que quitan registros, solo si los pides aquí. De la lista, cada
     * usuario ve los que permitan sus permisos:
     *
     * - append                 agregar: cada fila es un registro nuevo (insert).
     * - update                 actualizar los registros que existen; omite los demás (update).
     * - append_update          actualizar si existe, si no agregar (insert y update).
     * - append_without_update  agregar solo los que no existen; omite los demás (insert).
     * - delete                 borrar los registros que vienen en el archivo (delete).
     * - copy                   vaciar lo que el usuario ve y volver a llenar (delete e insert).
     *
     * @param list<string> $types
     */
    function setImportModes(array $types): void
    {
        foreach ($types as $type) {
            if (!in_array($type, \Ragnos\Models\RTableModel::IMPORT_TYPES, true)) {
                throw new \InvalidArgumentException("Modo de importación desconocido: {$type}. Usa: " . implode(', ', \Ragnos\Models\RTableModel::IMPORT_TYPES));
            }
        }
        $this->modelo->importTypes = array_values(array_unique($types));
    }

    /**
     * Acciones masivas: casillas de selección en la grilla y el menú
     * "Seleccionados" con Borrar (si se puede borrar), Exportar y las acciones
     * de addBulkAction().
     */
    function setBulkActions(bool $value = true): void
    {
        $this->modelo->bulkActions = $value;
    }

    /**
     * Acción masiva propia. $handler recibe ($id, $registro) por cada fila
     * seleccionada, dentro de su propia transacción: raise() o devolver false
     * o un texto marca esa fila con error (y deshace lo que hizo en ella).
     * $handler puede ser un callable o el nombre de un método del dataset (mejor
     * protected; en cualquier caso, no responde por URL). Opciones: 'icon' (bi-*), 'confirm' (texto de confirmación).
     */
    function addBulkAction(string $name, string $label, callable|string $handler, array $options = []): void
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name) !== 1 || in_array($name, ['delete', 'export'], true)) {
            throw new \InvalidArgumentException("Nombre de acción masiva no válido: {$name}");
        }
        // Se recuerda el método para que no responda por URL: ver _isRoutable().
        $method = is_array($handler) && ($handler[0] ?? null) === $this ? (string) $handler[1] : null;
        if (is_string($handler) && (method_exists($this, $handler) || !is_callable($handler))) {
            if (!method_exists($this, $handler)) {
                throw new \InvalidArgumentException("El dataset no tiene el método {$handler}() para la acción masiva {$name}.");
            }
            $method  = $handler;
            $handler = fn (...$args) => $this->{$method}(...$args); // también si es protected
        }

        $this->modelo->bulkActions          = true;
        $this->modelo->customBulkActions[$name] = [
            'label'   => $label,
            'handler' => $handler,
            'method'  => $method,
            'icon'    => (string) ($options['icon'] ?? 'bi-lightning'),
            'confirm' => isset($options['confirm']) ? (string) $options['confirm'] : null,
        ];
    }

    /**
     * Acciones masivas disponibles, en orden: [nombre => [label, icon, confirm]].
     *
     * @return array<string, array{label: string, icon: string, confirm: ?string}>
     */
    function bulkActions(): array
    {
        if (!$this->modelo->bulkActions) {
            return [];
        }
        $actions = [];
        if ($this->modelo->canDelete) {
            $actions['delete'] = ['label' => lang('Ragnos.Ragnos_bulk_delete'), 'icon' => 'bi-trash', 'confirm' => lang('Ragnos.Ragnos_bulk_delete_confirm')];
        }
        if ($this->isAllowed('export')) {
            $actions['export'] = ['label' => lang('Ragnos.Ragnos_bulk_export'), 'icon' => 'bi-file-earmark-spreadsheet', 'confirm' => null];
        }
        if ($this->isAllowed('bulk')) {
            foreach ($this->modelo->customBulkActions as $name => $action) {
                $actions[$name] = ['label' => $action['label'], 'icon' => $action['icon'], 'confirm' => $action['confirm']];
            }
        }

        return $actions;
    }

    /** Máximo de filas por archivo importado (5000 por defecto). */
    function setImportLimit(int $rows): void
    {
        $this->modelo->importLimit = max(1, $rows);
    }

    /**
     * Máximo de filas del reporte avanzado (20 000 por defecto; 0 = sin tope).
     * El reporte se arma completo en memoria: con más filas, en lugar de
     * agotar la memoria de PHP, un aviso pide acotar los filtros.
     */
    function setReportLimit(int $rows): void
    {
        $this->modelo->reportLimit = max(0, $rows);
    }

    /**
     * Getter para la propiedad canUpdate del modelo
     *
     */
    function canUpdate()
    {
        return (bool) $this->modelo->canUpdate;
    }

    /**
     * Getter para la propiedad canDelete del modelo
     *
     */
    function canDelete()
    {
        return (bool) $this->modelo->canDelete;
    }

    /**
     * Función "abstracta" para aplicar filtros al catálogo
     */
    public function _filters()
    {
    }

    /**
     * Función que aplica los filtros usando la cache de querys de Codeigniter
     */
    protected function applyFilters()
    {
        // Con borrado lógico activo, ocultar los registros marcados como eliminados
        if (method_exists($this->modelo, 'usesSoftDeletes') && $this->modelo->usesSoftDeletes()) {
            $this->modelo->builder()->where(
                $this->modelo->table . '.' . $this->modelo->getDeletedField() . ' IS NULL',
                null,
                false
            );
        }
        $this->_filters();
    }

    /**
     * Aplica los filtros del dataset al Query Builder del modelo. Lo usan el
     * generador de reportes y la verificación de acceso por ID. El guion bajo
     * evita que se exponga como acción por URL.
     */
    public function _applyDatasetFilters(): void
    {
        $this->applyFilters();
    }

    /**
     * Indica si el registro con ese ID es visible con los filtros del dataset
     * (_filters(), maestro-detalle, borrado lógico). Arma la misma consulta que
     * la grilla, de modo que lo que no aparece en ella tampoco puede leerse,
     * editarse ni borrarse por ID.
     */
    public function _isRecordVisible($id): bool
    {
        if ($id === null || $id === '') {
            return false;
        }

        $model = $this->modelo;
        $model->discardBuilder();
        $this->applyFilters();
        $model->completeFieldList();
        $model->checkRelations();
        $model->builder()->where($model->table . '.' . $model->primaryKey, $id);

        try {
            if (!empty($model->baseQuerySQL)) {
                $sql   = " WITH {$model->cteName()} AS ({$model->baseQuerySQL}) " . $model->builder()->limit(1)->getCompiledSelect();
                $query = $model->db->query($sql);
                return $query && $query->getNumRows() > 0;
            }

            return $model->builder()->countAllResults() > 0;
        } catch (DatabaseException $e) {
            // Un ID que no es del tipo de la llave ("abc" en una numérica) no
            // existe. MySQL y SQLite responden eso; los demás motores fallan.
            $kind = DbErrorMessage::classify(['code' => $e->getCode(), 'message' => $e->getMessage()]);
            if ($kind === 'format' || $kind === 'range') {
                $model->discardBuilder();
                return false;
            }
            throw $e;
        }
    }

    /**
     * Llaves primarias de los registros visibles con los filtros del dataset
     * (_filters(), maestro-detalle, borrado lógico) que cumplen $where
     * (columna => valor). Lo usa la importación para encontrar el registro de
     * cada fila (modos de actualizar y borrar) y, sin $where, para saber qué
     * vacía el modo copy. Solo ve lo que el usuario ve en la grilla.
     *
     * @param array<string, mixed> $where
     *
     * @return list<string>
     */
    public function _visibleKeys(array $where = [], ?int $limit = null): array
    {
        $model = $this->modelo;
        $model->discardBuilder();
        $this->applyFilters();
        $model->completeFieldList();
        $model->checkRelations();
        $pk = $model->table . '.' . $model->primaryKey;
        foreach ($where as $column => $value) {
            $model->builder()->where($model->table . '.' . $column, $value);
        }
        $model->builder()->select($pk . ' AS ragnos_import_key');
        if ($limit !== null) {
            $model->builder()->limit($limit);
        }

        if (!empty($model->baseQuerySQL)) {
            $sql   = " WITH {$model->cteName()} AS ({$model->baseQuerySQL}) " . $model->builder()->getCompiledSelect();
            $query = $model->db->query($sql);
        } else {
            $query = $model->builder()->get();
        }
        $rows = $query ? $query->getResultArray() : [];

        return array_map(static fn (array $row): string => (string) $row['ragnos_import_key'], $rows);
    }

    /**
     * Disparador Callback (Trigger) para Antes de Insertar
     */
    function _beforeInsert(&$dataArray)
    {
    }

    /**
     * Disparador Callback (Trigger) para Después de Insertar
     */
    function _afterInsert()
    {
    }

    /**
     * Disparador Callback (Trigger) para Antes de Actualizar
     */
    function _beforeUpdate(&$dataArray)
    {
    }

    /**
     * Disparador Callback (Trigger) para Después de Actualizar
     */
    function _afterUpdate()
    {
    }

    /**
     * Disparador Callback (Trigger) para Antes de Borrar
     */
    function _beforeDelete()
    {
    }

    /**
     * Disparador Callback (Trigger) para Después de Borrar
     */
    function _afterDelete()
    {
    }

    /**
     * Disparador Callback (Trigger) para Después de Restaurar un registro
     * borrado desde la bitácora. $record es la fila que volvió a la tabla.
     */
    function _afterRestore(array $record)
    {
    }

    function setUseTimeStamps($value)
    {
        $this->modelo->setUseTimeStamps($value);
    }

    /**
     * @deprecated Usar setUseTimeStamps(). Se conserva por compatibilidad.
     */
    function setUseTimesStamps($value)
    {
        $this->setUseTimeStamps($value);
    }

    function setCreatedField($value)
    {
        $this->modelo->setCreatedFieldName($value);
    }

    function setUpdatedField($value)
    {
        $this->modelo->setUpdatedFieldName($value);
    }

    function setDeletedField($value)
    {
        $this->modelo->setDeletedFieldName($value);
    }

    function setUseSoftDeletes($value)
    {
        $this->modelo->setUseSoftDeletes($value);
    }
}
