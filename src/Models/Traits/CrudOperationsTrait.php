<?php

namespace Ragnos\Models\Traits;

use Ragnos\Models\Fields\RSearchField;

trait CrudOperationsTrait
{
    /** @var array<string, bool>|null columna => ¿es de texto? (PostgreSQL y SQLite) */
    private ?array $textColumnsCache = null;

    private function performInsert(): void
    {
        if (!$this->canInsert) {
            $this->errors['general_error'] = 'No tiene permisos para crear registros.';
            return;
        }

        try {
            $inputDataArray = $this->createInputDataArray(false);
            if ($this->usesAutoIncrement()) {
                // Con clave autoincremental la genera el motor. Se quita aunque
                // venga en null: PostgreSQL rechaza un NULL explícito en una
                // columna SERIAL/IDENTITY (SQLite y MySQL lo toleran).
                unset($inputDataArray[$this->primaryKey]);
            }

            $this->db->transBegin();
            $this->controller->_beforeInsert($inputDataArray);
            $primaryKey = $this->insert($inputDataArray);
            if ($primaryKey === false) {
                throw new \RuntimeException('No se pudo insertar el registro.');
            }

            setInputOverride($this->primaryKey, $primaryKey);
            $this->insertedId         = $primaryKey;
            $this->logAudit('INSERT', $primaryKey, ['new' => $inputDataArray]);
            $this->controller->_afterInsert();

            if (!$this->db->transCommit()) {
                throw new \RuntimeException('No se pudo confirmar la inserción.');
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            $this->insertedId = null;
            log_message('error', '[CrudOperationsTrait::performInsert] ' . $e->getMessage());
            $this->errors['general_error'] = $e->getMessage();
        }
    }

    private function performUpdate(): void
    {
        if (!$this->canUpdate) {
            $this->errors['general_error'] = 'No tiene permisos para actualizar registros.';
            return;
        }

        try {
            $id = getInputValue($this->primaryKey);
            if ($id === null || $id === '') {
                throw new \InvalidArgumentException('ID del registro a actualizar no proporcionado.');
            }

            $pkKeyAnt   = 'Ragnos_value_ant_' . $this->primaryKey;
            $pkChanged  = getInputValue($pkKeyAnt) !== null && fieldHasChanged($this->primaryKey);
            $originalId = $pkChanged ? oldValue($this->primaryKey) : $id;

            // Sólo se edita lo que el usuario puede ver con los filtros del dataset.
            $this->assertRecordVisible($originalId);

            $inputDataArray = $this->createInputDataArray(true);
            if (sizeof($inputDataArray) > 0) {
                $this->db->transBegin();
                $this->controller->_beforeUpdate($inputDataArray);

                if ($pkChanged) {
                    $id                                = $originalId;
                    $inputDataArray[$this->primaryKey] = newValue($this->primaryKey);
                }

                if (!$this->update($id, $inputDataArray)) {
                    throw new \RuntimeException('No se pudo actualizar el registro.');
                }

                $datosQueCambian = [];
                foreach ($inputDataArray as $fieldName => $newValue) {
                    $oldValue = oldValue($fieldName);
                    if ($oldValue != $newValue) {
                        $datosQueCambian[$fieldName] = [
                            'old' => $oldValue,
                            'new' => $newValue
                        ];
                    }
                }

                // Sin cambios reales no se escribe una fila de auditoría vacía.
                if ($this->enableAudit && $datosQueCambian !== []) {
                    $this->logAudit('UPDATE', $id, $datosQueCambian);
                }

                $this->controller->_afterUpdate();

                if (!$this->db->transCommit()) {
                    throw new \RuntimeException('No se pudo confirmar la actualización.');
                }
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[CrudOperationsTrait::performUpdate] ' . $e->getMessage());
            $this->errors['general_error'] = $e->getMessage();
        }
    }

    public function performDelete($pid = null): bool
    {
        $band = false;
        if ($this->canDelete) {
            try {
                $id = $pid ?? getInputValue('id');
                if ($id === null || $id === '') {
                    throw new \InvalidArgumentException('ID del registro a eliminar no proporcionado.');
                }

                // Sólo se borra lo que el usuario puede ver con los filtros del dataset.
                $this->assertRecordVisible($id);

                $currentRecord = $this->find($id);
                if (!$currentRecord) {
                    throw new \RuntimeException("El registro con ID {$id} no existe.");
                }
                // En un borrado, oldValue() devuelve lo que hay en la base de
                // datos y no los Ragnos_value_ant_ que mande el cliente.
                setOldRecordCache($currentRecord, true);

                $this->db->transBegin();
                $this->controller->_beforeDelete();
                if ($this->enableAudit) {
                    $this->logAudit('DELETE', $id, ['deleted_data' => $currentRecord]);
                }

                $band = $this->where($this->primaryKey, $id)->delete();
                if (!$band) {
                    throw new \RuntimeException('No se pudo eliminar el registro.');
                }

                $this->controller->_afterDelete();
                if (!$this->db->transCommit()) {
                    throw new \RuntimeException('No se pudo confirmar la eliminación.');
                }
            } catch (\Throwable $e) {
                $this->db->transRollback();
                $band = false;
                log_message('error', '[CrudOperationsTrait::performDelete] ' . $e->getMessage());
                $this->errors['general_error'] = $e->getMessage();
            }
        } else {
            $this->errors['general_error'] = 'No tiene permisos para eliminar registros.';
        }
        return $band;
    }

    /**
     * @param bool|null $isUpdate null = se deduce de la petición (compatibilidad).
     */
    function createInputDataArray(?bool $isUpdate = null): array
    {
        $responseArray = [];
        $request       = request();
        $isUpdate    ??= getInputValue($this->primaryKey) !== null;

        foreach ($this->ofieldlist as $k => $fieldItem) {
            // Skip fields with queries
            if ($fieldItem->getQuery() != '') {
                continue;
            }

            // En un update, un campo que la petición no menciona no se toca
            // (actualización parcial por API). El formulario web siempre envía
            // Ragnos_value_ant_<campo>, así que ahí se conserva el comportamiento.
            if ($isUpdate && !$fieldItem->isInRequest()) {
                continue;
            }

            // Check if the field has changed during an update
            if ($isUpdate && !$fieldItem->hasChanged()) {
                continue;
            }

            $fieldValue = $fieldItem->getDataFromInput($request);

            // Set NULL for empty RSearchField values
            if ($fieldItem instanceof RSearchField && $fieldValue === '') {
                $fieldValue = null;
            }

            $responseArray[$fieldItem->getFieldName()] = $fieldValue;
        }

        return $this->emptyStringsToNullForNonTextColumns($responseArray);
    }

    /**
     * En PostgreSQL, '' no es un valor válido para columnas numéricas, de
     * fecha o booleanas (MySQL sin modo estricto lo convierte a 0 o a fecha
     * cero). SQLite sí lo acepta, pero lo guarda como texto: ordena y compara
     * mal, y con llaves foráneas activas un '' en la columna de la llave no
     * apunta a nada y la escritura falla. En esos dos motores un campo vacío
     * se guarda como NULL. En MySQL no cambia nada.
     */
    private function emptyStringsToNullForNonTextColumns(array $data): array
    {
        if (!($this->isPostgres() || $this->isSqlite()) || !in_array('', $data, true)) {
            return $data;
        }

        $textColumns = $this->textColumnsOfTable();
        foreach ($data as $column => $value) {
            if ($value === '' && isset($textColumns[$column]) && $textColumns[$column] === false) {
                $data[$column] = null;
            }
        }

        return $data;
    }

    /**
     * Mapa columna => ¿es de texto?, leído una vez por modelo.
     *
     * @return array<string, bool>
     */
    private function textColumnsOfTable(): array
    {
        if ($this->textColumnsCache === null) {
            $this->textColumnsCache = [];
            foreach ($this->db->getFieldData($this->table) as $field) {
                $type = strtolower((string) $field->type);
                // Sin tipo declarado (posible en SQLite) se trata como texto.
                $this->textColumnsCache[$field->name] = $type === ''
                    || str_contains($type, 'char') || str_contains($type, 'text') || str_contains($type, 'clob');
            }
        }

        return $this->textColumnsCache;
    }

    function getFormData($id = '')
    {
        $this->completeFieldList();
        if ($id != 'new') {
            $this->getValuesFor($id);
        } else {
            $this->checkForDefaultValues();
        }
        $data['fields']            = $this->ofieldlist;
        $data['detailsController'] = $this->controller->detailsController;
        $data['primaryKey']        = $this->primaryKey;
        $data['primaryKeyValue']   = $id;
        return view('Ragnos\Views\rdatasetmodel/form_data', $data);
    }

    private function getValuesFor($id)
    {
        $a = array_keys($this->ofieldlist);
        $this->evaluaSelect($a, $this->table);
        if ($id != '') {
            $this->builder()->where($this->table . '.' . $this->primaryKey, $id);
        }
        $this->checkRelations();
        $this->builder()->limit(1);

        if (!empty($this->baseQuerySQL)) {
            $sqlCompiled = $this->builder()->getCompiledSelect();
            $sqlCompiled = " WITH {$this->cteName()} AS ({$this->baseQuerySQL}) " . $sqlCompiled;
            $db          = db_connect();
            $query       = $db->query($sqlCompiled);
        } else {
            $query = $this->builder()->get();
        }

        $b     = $query ? $query->getRowArray() : null;
        if (!empty($b)) {
            $b = $this->normalizeSwitchValues($b);
            foreach ($this->ofieldlist as $k => $fieldItem) {
                $fieldName = $this->realField($fieldItem->getFieldName());
                if (isset($b[$fieldName])) {
                    $fieldItem->setValue($b[$fieldName]);
                }
                if ($fieldItem instanceof RSearchField && isset($b[$fieldItem->getFieldName()])) {
                    $fieldItem->setIdValue($b[$fieldItem->getFieldName()]);
                }
            }
        }
    }

    function processFormInput()
    {
        // Cada guardado parte de la petición actual, sin valores de uno previo.
        setInputOverride(null, null, true);
        setOldRecordCache([]);
        $this->completeFieldList();

        // Si es un update y el cliente no envió campos Ragnos_value_ant_ (modo API),
        // pre-cargamos el registro actual desde la DB para que oldValue() funcione
        // en callbacks, validaciones is_unique y el audit log.
        $id = getInputValue($this->primaryKey);
        if ($id !== null && getInputValue('Ragnos_value_ant_' . $this->primaryKey) === null) {
            $currentRecord = $this->find($id);
            if ($currentRecord) {
                setOldRecordCache($currentRecord);
            }
        }

        $validation = \Config\Services::validation();
        $i          = 0;
        $isUpdate   = $this->isUpdateRequest();
        foreach ($this->ofieldlist as $k => $fieldItem) {
            // En una actualización parcial (API) sólo se validan los campos que
            // llegan; los demás conservan su valor y no deben exigirse.
            if ($isUpdate && !$fieldItem->isInRequest()) {
                continue;
            }
            // Un archivo que no se envía (p. ej. por API) sólo se valida si es
            // obligatorio ('uploaded'); las reglas de CI4 como is_image fallan
            // cuando el campo ni siquiera viene en la petición.
            if ($fieldItem instanceof \Ragnos\Models\Fields\RFileUploadField
                && request()->getFile($fieldItem->getFieldName()) === null
                && !in_array('uploaded', explode('|', (string) $fieldItem->getRules()), true)) {
                continue;
            }
            $rules = $this->completeRules($fieldItem);
            if ($rules != '') {
                $validation->setRule(
                    $fieldItem->getFieldName(),
                    $fieldItem->getLabel(),
                    $rules,
                );
                $i++;
            }
        }
        $mustApplyValidations = ($i > 0);
        $this->checkValidations($mustApplyValidations);
    }

    private function completeRules($field)
    {
        $validationRules = $field->getRules();
        $id              = oldValue($this->primaryKey);

        $replacements = [
            'is_unique' => "is_unique[{$this->table}.{$field->getFieldName()},{$this->primaryKey},{$id}]",
            'readonly'  => 'readonly_Ragnos[' . $field->getFieldName() . ']',
            '|disabled' => '',
            'disabled'  => '',
            '|money'    => '',
            'money'     => ''
        ];

        foreach ($replacements as $search => $replace) {
            $validationRules = str_replace($search, $replace, $validationRules);
        }

        return trim($validationRules);
    }

    private function checkValidations($mustApplyValidations)
    {
        $validation = \Config\Services::validation();
        $request    = request();
        if (
            ($validation->withRequest($request)
                ->run() == FALSE) && ($mustApplyValidations)
        ) {
            foreach ($this->ofieldlist as $k => $fieldItem) {
                $error = $validation->getError($fieldItem->getFieldName());
                if ($error != '') {
                    $this->errors[$fieldItem->getFieldName()] = $error;
                }
            }
        } else {
            $this->processFormAction();
        }
    }

    function processFormAction(): void
    {
        if ($this->isUpdateRequest()) {
            $this->performUpdate();
        } else {
            $this->performInsert();
        }
    }

    private function isUpdateRequest(): bool
    {
        $action = strtolower((string) getInputValue('Ragnos_action', ''));
        if ($action !== '') {
            return $action === 'update';
        }

        if (getInputValue('Ragnos_value_ant_' . $this->primaryKey) !== null) {
            return true;
        }

        if (in_array(strtoupper(request()->getMethod()), ['PUT', 'PATCH'], true)) {
            return true;
        }

        // Petición sin indicaciones (p. ej. POST /save por API): si trae la
        // clave primaria y el registro existe, es una actualización.
        $id = getInputValue($this->primaryKey);
        return $id !== null && $id !== '' && !empty($this->find($id));
    }

    /**
     * Lanza una excepción si el registro no es visible con los filtros del
     * dataset (_filters(), maestro-detalle, borrado lógico).
     */
    private function assertRecordVisible($id): void
    {
        if ($this->controller !== null
            && method_exists($this->controller, '_isRecordVisible')
            && !$this->controller->_isRecordVisible($id)) {
            throw new \RuntimeException("El registro con ID {$id} no existe o no tiene acceso a él.");
        }
    }

    private function checkForDefaultValues()
    {
        $this->checkRelations();
        foreach ($this->ofieldlist as $k => $fieldItem) {
            if ($fieldItem->getDefault() != NULL) {
                if (!$fieldItem->getValue()) {
                    $fieldItem->setValue($fieldItem->getDefault());
                }
            }
        }
    }

    protected function logAudit($action, $recordId, $changes = null)
    {
        if (!$this->enableAudit) {
            return;
        }

        try {
            // 1. Obtenemos el ID limpiamente (sin modificar la session global)
            $userId = $this->getCurrentUserId();

            $auditModel = new \Ragnos\Models\AuditLogModel($this->db ?? null);

            $row = [
                'user_id'    => $userId,
                'table_name' => $this->table,
                'record_id'  => $recordId,
                'action'     => $action,
                // 2. UNESCAPED_UNICODE para que guarde acentos y ñ correctamente en el JSON
                'changes'    => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => request()->getIPAddress(),
                'user_agent' => (string) request()->getUserAgent()
            ];
            // En SQLite CURRENT_TIMESTAMP siempre es UTC: la bitácora quedaba
            // desfasada de la hora de la aplicación (app.appTimezone) y de los
            // filtros "últimos 7 días" que se calculan en PHP. Ahí se manda la
            // hora desde PHP; MySQL y PostgreSQL siguen usando el valor de la BD.
            if ($this->isSqlite()) {
                $row['created_at'] = date('Y-m-d H:i:s');
            }
            $auditModel->insert($row);
        } catch (\Throwable $e) {
            log_message('error', '[CrudOperationsTrait::logAudit] ' . $e->getMessage());
        }
    }

    /**
     * Método auxiliar para resolver la identidad del usuario para auditoría
     */
    private function getCurrentUserId(): int
    {
        try {
            $auth = service('Admin_aut');
            return $auth->getUserId() ?? 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Método auxiliar para resolver el nombre del usuario para auditoría
     */
    private function getCurrentUserName(): ?string
    {
        try {
            $auth = service('Admin_aut');
            return $auth->getUserName();
        } catch (\Throwable) {
            return null;
        }
    }
}