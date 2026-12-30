<?php

namespace Ragnos\Models\Traits;

use CodeIgniter\Database\Exceptions\DatabaseException;
use Ragnos\Database\DbErrorMessage;
use Ragnos\Models\Fields\RSearchField;
use Ragnos\Models\Fields\RSwitchField;

trait CrudOperationsTrait
{
    /** @var array<string, bool>|null columna => ¿es de texto? (PostgreSQL y SQLite) */
    private ?array $textColumnsCache = null;

    /** @var array<string, bool> columna => ¿admite NULL? (se llena con textColumnsOfTable()) */
    private array $nullableColumns = [];

    /** @var array<string, int> columna DECIMAL/NUMERIC => decimales (se llena con textColumnsOfTable()) */
    private array $decimalScales = [];

    /** Veces que se intenta un alta cuyo número calculado por un hook ya tomó otra persona. */
    private const INSERT_ATTEMPTS = 100;

    /** Segundos que se insiste, como mucho, cuando otras personas guardan lo mismo a la vez. */
    private const RETRY_SECONDS = 30;

    /** @var list<string> bloqueos que pidió la transacción actual, en orden (Firebird) */
    private array $firebirdLocks = [];

    /** Verbosidad de errores de PostgreSQL antes de un guardado (ver DbErrorMessage::prepare()). */
    private ?int $pgErrorVerbosity = null;

    /** Error de la última sentencia propia que falló (ver runWriteStatement()). */
    private ?array $lastWriteError = null;

    /**
     * Campos que entran en el INSERT de una fila importada (ver importRecord()).
     * null = todos, como en el formulario. Así una columna que el archivo no trae
     * conserva el valor por defecto de la base en lugar de recibir NULL.
     *
     * @var list<string>|null
     */
    private ?array $restrictInputTo = null;

    /** @var list<string> tras restoreDeleted(): campos que apuntan a un registro que ya no existe o no se ve */
    public array $restoreDangling = [];

    private function performInsert(): void
    {
        if (!$this->canInsert) {
            $this->errors['general_error'] = lang('Ragnos.Ragnos_no_permission_create');
            return;
        }

        try {
            $this->assertMasterVisible();
            $inputDataArray = $this->createInputDataArray(false);
            if (!$this->enforceLockedFields($inputDataArray, null) || !$this->checkSearchKeys($inputDataArray, null)) {
                return;
            }
            if ($this->usesAutoIncrement()) {
                // Con clave autoincremental la genera el motor. Se quita aunque
                // venga en null: PostgreSQL rechaza un NULL explícito en una
                // columna SERIAL/IDENTITY (SQLite y MySQL lo toleran).
                unset($inputDataArray[$this->primaryKey]);
            }

            [$primaryKey, $inputDataArray] = $this->insertWithRetries($inputDataArray);
            if ($primaryKey === false) {
                throw $this->dbFailure(DbErrorMessage::SAVE, lang('Ragnos.Ragnos_insert_failed'));
            }
            $this->assertStaysWithMaster($this->usesAutoIncrement() || !isset($inputDataArray[$this->primaryKey]) ? $primaryKey : $inputDataArray[$this->primaryKey]);

            setInputOverride($this->primaryKey, $primaryKey);
            $this->insertedId         = $primaryKey;
            $this->logAudit('INSERT', $primaryKey, ['new' => $inputDataArray]);
            $this->controller->_afterInsert();

            $this->commitWriteTransaction(DbErrorMessage::SAVE, lang('Ragnos.Ragnos_commit_insert_failed'));
        } catch (\Throwable $e) {
            $this->db->transRollback();
            $this->insertedId = null;
            log_message('error', '[CrudOperationsTrait::performInsert] ' . $e->getMessage());
            $this->errors['general_error'] = $this->messageForUser($e, DbErrorMessage::SAVE);
        } finally {
            $this->endWriteTransaction();
        }
    }

    /**
     * Abre la transacción, llama a _beforeInsert() e inserta. Un hook que
     * calcula "el siguiente número" (MAX + 1) da el mismo a dos personas que
     * guardan a la vez, y a la segunda la rechaza la llave única. Si el valor
     * repetido lo pudo poner el hook, se deshace todo y se le pide otro.
     *
     * No se reintenta dentro de una transacción ajena (una importación), ni
     * si el hook vuelve a dar los mismos valores: ahí el repetido es del usuario.
     *
     * @return array{0: mixed, 1: array} la llave (false si falló) y lo que se insertó.
     */
    private function insertWithRetries(array $input): array
    {
        $outermost = (int) $this->db->transDepth === 0;
        $previous  = null;
        $deadline  = microtime(true) + self::RETRY_SECONDS;
        $this->exposeSearchKeys();
        for ($attempt = 1;; $attempt++) {
            $this->beginWriteTransaction();
            $data = $input;
            $this->controller->_beforeInsert($data);
            $generated = array_filter($data, static fn ($value, $name) => !array_key_exists($name, $input) || $input[$name] !== $value, ARRAY_FILTER_USE_BOTH);
            $data      = $this->withoutUnsentNulls($data);
            $this->allowHookColumns($data);

            $key = $this->runWriteStatement(fn () => $this->insert($data));
            if ($key !== false || !$outermost || $attempt >= self::INSERT_ATTEMPTS || microtime(true) > $deadline) {
                return [$key, $data];
            }
            $kind  = DbErrorMessage::classify($this->lastWriteError ?? DbErrorMessage::capture($this->db));
            $retry = $kind === 'busy' || ($kind === 'unique' && $generated !== [] && $generated !== $previous);
            if (!$retry) {
                return [$key, $data];
            }

            $previous = $generated;
            if ((int) $this->db->transDepth > 0) {
                $this->db->transRollback();
            }
            $this->endWriteTransaction();
            usleep(random_int(1, min(200, 10 * $attempt)) * 1000);
        }
    }

    /**
     * En un alta por API puede faltar un campo: se usa el 'default' de
     * addField(), el mismo que el formulario web muestra ya escrito (y que
     * aplican la importación y MCP), y los hooks lo ven en newValue(). La
     * validación de CodeIgniter solo lee la petición, así que estos campos no
     * se validan: el valor lo escribió quien programó el dataset.
     *
     * @return list<string> campos que tomaron su valor por defecto.
     */
    private function applyDeclaredDefaults(): array
    {
        $applied = [];
        foreach ($this->ofieldlist as $name => $field) {
            $default = $field->getDefault();
            if ($default === null || $default === '' || is_object($default)
                || $field->getQuery() != ''
                || $field->getType() === 'password'
                || $field instanceof \Ragnos\Models\Fields\RFileUploadField
                || $field->isInRequest()) {
                continue;
            }

            setInputOverride($name, $default);
            if ($field instanceof RSearchField) {
                setInputOverride('Ragnos_id_' . $name, $default);
            }
            $applied[] = $name;
        }

        return $applied;
    }

    /**
     * Un hook puede llenar en $data una columna que no está en el formulario
     * (quién creó el registro, un folio…). El modelo de CodeIgniter descarta en
     * silencio lo que no esté en allowedFields, que solo trae los campos
     * declarados. La petición no puede colar columnas por aquí:
     * createInputDataArray() solo lee los campos declarados.
     */
    private function allowHookColumns(array $data): void
    {
        $extra = array_diff(array_keys($data), $this->allowedFields);
        if ($extra !== []) {
            $extra               = array_intersect($extra, array_keys($this->textColumnsOfTable()));
            $this->allowedFields = array_values(array_merge($this->allowedFields, $extra));
        }
    }

    /**
     * Quita del INSERT los campos que la petición no mencionó y que siguen en
     * NULL después de _beforeInsert(): así la columna recibe el DEFAULT de la
     * base, y una NOT NULL con DEFAULT no falla por un NULL que nadie envió.
     */
    private function withoutUnsentNulls(array $data): array
    {
        $result = $data;
        foreach ($this->ofieldlist as $name => $field) {
            if (array_key_exists($name, $result) && $result[$name] === null && !$field->isInRequest()) {
                unset($result[$name]);
            }
        }

        return $result === [] ? $data : $result;
    }

    private function performUpdate(): void
    {
        if (!$this->canUpdate) {
            $this->errors['general_error'] = lang('Ragnos.Ragnos_no_permission_update');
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
            if (!$this->enforceLockedFields($inputDataArray, (array) ($this->find($originalId) ?? []))
                || !$this->checkSearchKeys($inputDataArray, $originalId)) {
                return;
            }
            if (sizeof($inputDataArray) > 0) {
                $this->beginWriteTransaction();
                $inputDataArray = $this->detectConflicts($inputDataArray, $originalId);
                if ($this->conflicts !== []) {
                    $this->db->transRollback();
                    $this->reportConflicts($originalId);
                    return;
                }
                if ($inputDataArray === []) {
                    // Otra persona ya había guardado exactamente lo mismo.
                    $this->db->transCommit();
                    return;
                }
                $this->trustStoredValues($inputDataArray, $originalId);
                $this->exposeSearchKeys();
                $this->controller->_beforeUpdate($inputDataArray);

                if ($pkChanged) {
                    $id                                = $originalId;
                    $inputDataArray[$this->primaryKey] = newValue($this->primaryKey);
                }

                $this->allowHookColumns($inputDataArray);
                if (!$this->runWriteStatement(fn () => $this->update($id, $inputDataArray))) {
                    throw $this->dbFailure(DbErrorMessage::SAVE, lang('Ragnos.Ragnos_update_failed'));
                }
                $this->assertStaysWithMaster($inputDataArray[$this->primaryKey] ?? $id);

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

                $this->commitWriteTransaction(DbErrorMessage::SAVE, lang('Ragnos.Ragnos_commit_update_failed'));
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            log_message('error', '[CrudOperationsTrait::performUpdate] ' . $e->getMessage());
            $this->errors['general_error'] = $this->messageForUser($e, DbErrorMessage::SAVE);
        } finally {
            $this->endWriteTransaction();
        }
    }

    /**
     * Campos 'readonly' y 'disabled': el servidor decide su valor, no la
     * petición. La regla readonly_Ragnos compara con Ragnos_value_ant_, que
     * también manda el cliente; aquí se compara con la base ($record) o, en un
     * alta ($record null), con el valor por defecto del campo.
     *
     * Un control deshabilitado no lo envía el navegador: eso no lo borra.
     */
    private function enforceLockedFields(array &$data, ?array $record): bool
    {
        $valid = true;
        foreach ($data as $name => $value) {
            $field = $this->ofieldlist[$name] ?? null;
            if ($field === null || $name === $this->primaryKey
                || array_intersect(['readonly', 'disabled'], explode('|', (string) $field->getRules())) === []) {
                continue;
            }

            $default = $field->getDefault();
            if (is_array($default)) {
                $default = $default['id'] ?? null;
            }
            $empty   = $value === null || $value === '';
            $trusted = $record === null ? $default : ($record[$name] ?? null);

            if ($record === null && $default !== null && $default !== '') {
                // Alta: el valor por defecto, aunque la petición traiga otro
                // (un default como la hora actual ya no es el que se mostró).
                $data[$name] = $default;
                setInputOverride($field instanceof RSearchField ? 'Ragnos_id_' . $name : $name, $default);
                continue;
            }
            $same = $empty && ($trusted === null || $trusted === '')
                || !$empty && $this->sameStoredValue($field, $trusted, $value);
            // Un NULL guardado se muestra en el formulario con su valor por defecto.
            $shown = !$empty && $record !== null && ($trusted === null || $trusted === '')
                && is_scalar($default) && $this->sameStoredValue($field, $default, $value);
            $notSent = getInputValue($name) === null && getInputValue('Ragnos_id_' . $name) === null;

            if ($same || $shown || $notSent) {
                unset($data[$name]);
                continue;
            }
            $this->errors[$name] = lang('Ragnos.form_validation_readonly_Ragnos');
            $valid               = false;
        }

        return $valid;
    }

    /**
     * Desde aquí, oldValue() y fieldHasChanged() leen el registro de la base y
     * no los Ragnos_value_ant_ del cliente: una regla de negocio en un hook
     * (oldValue('bloqueado') == 1) no se salta alterando la petición, y la
     * bitácora anota el valor anterior real. Los campos que no se van a
     * guardar ($data no los trae) exponen también en newValue() lo que hay en
     * la base.
     */
    private function trustStoredValues(array $data, $id): void
    {
        $record = $this->find($id);
        if (!is_array($record)) {
            return;
        }

        foreach ($this->ofieldlist as $name => $field) {
            if (!array_key_exists($name, $record)) {
                continue;
            }
            $previous = getInputValue('Ragnos_value_ant_' . $name);
            if ($field->getType() === 'password' && $previous !== null) {
                // El formulario lo manda vacío: el hash no sale a hooks ni bitácora.
                $record[$name] = '';
                continue;
            }

            // Como en la petición del formulario: texto, y '' en lugar de NULL.
            $text = is_bool($record[$name]) ? (string) (int) $record[$name] : (is_scalar($record[$name]) ? (string) $record[$name] : '');
            if (getInputValue('Ragnos_value_ant_Ragnos_id_' . $name) !== null) {
                setInputOverride('Ragnos_value_ant_Ragnos_id_' . $name, $text);
                if (!array_key_exists($name, $data)) {
                    setInputOverride('Ragnos_id_' . $name, $text);
                }
            } elseif ($previous !== null && $name !== $this->primaryKey && !array_key_exists($name, $data)) {
                setInputOverride($name, $text);
            }
            if ($previous !== null && is_scalar($record[$name])) {
                $record[$name] = $text;
            }
        }
        setOldRecordCache($record, true);
    }

    /**
     * El formulario web manda de un campo addSearch su texto y, aparte, su
     * llave (Ragnos_id_). A los hooks les importa la llave, que es lo que se
     * guarda: newValue() la devuelve igual que oldValue() y que en la API.
     * En los demás campos un Ragnos_id_ solo puede ser inventado: se anula para
     * que fieldHasChanged() no lo crea en lugar del valor que se va a guardar.
     */
    private function exposeSearchKeys(): void
    {
        foreach ($this->ofieldlist as $name => $field) {
            $key = getInputValue('Ragnos_id_' . $name);
            if ($key === null) {
                continue;
            }
            if ($field instanceof RSearchField) {
                setInputOverride($name, $key);
            } else {
                setInputOverride('Ragnos_id_' . $name, []);
            }
        }
    }

    /**
     * Compara, campo por campo, lo que el usuario vio al abrir el formulario
     * (Ragnos_value_ant_) con lo que hay ahora en la base. Si otra persona
     * cambió el mismo campo, lo anota en $conflicts. Un campo que ya tiene en
     * la base el valor nuevo se quita: no hay nada que guardar ni auditar.
     *
     * Solo revisa los campos cuyo valor anterior viene en la petición: la API
     * y MCP, que no lo envían, guardan como siempre.
     */
    private function detectConflicts(array $data, $id): array
    {
        $this->conflicts = [];
        $seen            = [];
        foreach ($data as $name => $value) {
            $field = $this->ofieldlist[$name] ?? null;
            // Un password llega siempre vacío como valor anterior.
            if ($field === null || $field->getType() === 'password') {
                continue;
            }
            $previous = getInputValue('Ragnos_value_ant_' . ($field instanceof RSearchField ? 'Ragnos_id_' : '') . $name);
            if (is_scalar($previous)) {
                $seen[$name] = $previous;
            }
        }
        if (!$this->conflictCheck || $seen === []) {
            return $data;
        }

        $this->lockRecord($id);
        $record = $this->find($id);
        if (!is_array($record)) {
            return $data;
        }

        foreach ($seen as $name => $previous) {
            if (!array_key_exists($name, $record)) {
                continue;
            }
            $field   = $this->ofieldlist[$name];
            $current = $record[$name];
            if ($this->sameStoredValue($field, $current, $previous)) {
                continue;
            }
            // Un NULL se muestra con el valor por defecto del campo, y un
            // interruptor en NULL se muestra apagado: no es un cambio de nadie.
            $shownForNull = $field instanceof RSwitchField ? $field->getOffValue() : $field->getDefault();
            if (($current === null || $current === '') && is_scalar($shownForNull) && $this->sameStoredValue($field, $shownForNull, $previous)) {
                continue;
            }
            if ($this->sameStoredValue($field, $current, $data[$name])) {
                unset($data[$name]);
                continue;
            }
            $this->conflicts[$name] = ['current' => $current, 'value' => $data[$name]];
        }

        return $data;
    }

    /** ¿Son el mismo valor guardado, aunque uno haya pasado por el formulario? */
    private function sameStoredValue($field, mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            return $a === $b;
        }
        // El navegador envía los saltos de línea de un texto como CRLF.
        [$a, $b] = array_map(fn ($v) => str_replace(["\r\n", "\r"], "\n", (string) $this->normalizeDateValue($field, $v)), [$a, $b]);
        if ($a === $b) {
            return true;
        }

        return is_numeric($a) && is_numeric($b) && (float) $a === (float) $b
            && ($this->textColumnsOfTable()[$field->getFieldName()] ?? true) === false;
    }

    /**
     * Bloquea la fila hasta el final de la transacción, para que nadie la
     * cambie entre la comparación y el UPDATE. En los demás motores ese margen
     * es de milisegundos; si el bloqueo no se puede (una vista, por ejemplo),
     * se guarda sin él.
     */
    private function lockRecord($id): void
    {
        $this->lockRow($this->table, $this->primaryKey, $id);
    }

    /** @param string $postgresMode en PostgreSQL, 'FOR NO KEY UPDATE' no estorba a quien solo enlaza la fila. */
    private function lockRow(string $table, string $key, $id, string $postgresMode = 'FOR UPDATE'): void
    {
        if ($this->db->getPlatform() === 'Firebird') {
            $this->lockFirebirdRow($table, $key, $id);
            return;
        }
        $postgres = $this->isPostgres();
        if (!$postgres && $this->db->DBDriver !== 'MySQLi') {
            return;
        }
        $sql = $this->db->table($table)->select($key)->where($key, $id)->getCompiledSelect() . ' ' . ($postgres ? $postgresMode : 'FOR UPDATE');
        try {
            // simpleQuery(): un fallo aquí no debe marcar la transacción.
            if ($postgres) {
                $this->db->simpleQuery('SAVEPOINT ragnos_lock');
            }
            $ok = $this->db->simpleQuery($sql) !== false;
        } catch (\Throwable) {
            $ok = false;
        }
        if (!$ok && $postgres) {
            $this->db->simpleQuery('ROLLBACK TO SAVEPOINT ragnos_lock');
        }
    }

    /**
     * En Firebird cada transacción ve la base como estaba al empezar
     * (SNAPSHOT; pdo_firebird no deja elegir otro aislamiento en PHP 8.3).
     * Si otra persona guardó la fila mientras se esperaba el bloqueo, el motor
     * lo niega ("update conflicts with concurrent update") y la transacción ya
     * no puede escribirla: hay que empezar otra, que sí ve lo que se guardó.
     * Se puede repetir porque los bloqueos son lo primero de la transacción.
     */
    private function lockFirebirdRow(string $table, string $key, $id): void
    {
        $this->firebirdLocks[] = $this->db->table($table)->select($key)->where($key, $id)->getCompiledSelect() . ' WITH LOCK';

        $pending  = array_slice($this->firebirdLocks, -1);
        $deadline = microtime(true) + self::RETRY_SECONDS;
        while ($this->firebirdLocksAreTaken($pending)) {
            if ((int) $this->db->transDepth !== 1) {
                return; // Transacción ajena (una importación): no se puede reiniciar.
            }
            if (microtime(true) > $deadline) {
                throw new \RuntimeException(lang('Ragnos.Ragnos_db_busy'));
            }
            $this->db->transRollback();
            usleep(random_int(1, 20) * 1000);
            $this->db->transBegin();
            $this->db->resetTransStatus();
            $pending = $this->firebirdLocks;
        }
    }

    /** ¿Otra persona guardó alguna de estas filas? Si no, quedan bloqueadas. */
    private function firebirdLocksAreTaken(array $locks): bool
    {
        foreach ($locks as $sql) {
            try {
                // simpleQuery(): un fallo aquí no debe marcar la transacción.
                $error = $this->db->simpleQuery($sql) === false ? DbErrorMessage::capture($this->db) : null;
            } catch (DatabaseException $e) {
                $error = ['code' => $e->getCode(), 'message' => $e->getMessage()];
            }
            // Otro error (una vista, por ejemplo): se guarda sin el bloqueo.
            if ($error !== null && DbErrorMessage::classify($error) === 'busy') {
                return true;
            }
        }

        return false;
    }

    /** Prepara los conflictos para el usuario: etiqueta y textos como en la grilla. */
    private function reportConflicts($id): void
    {
        $lookups = array_filter(array_keys($this->conflicts), fn ($name) => $this->ofieldlist[$name] instanceof RSearchField);
        if ($lookups !== []) {
            // Lee el texto actual de los campos addSearch en la otra tabla.
            $this->getValuesFor($id);
        }

        $text = function (string $name, mixed $value): string {
            $text = $this->textForTable([$this->realField($name) => $value], $name, false);

            return mb_strimwidth($text, 0, 300, '...');
        };

        $labels = [];
        foreach ($this->conflicts as $name => $conflict) {
            $field    = $this->ofieldlist[$name];
            $isLookup = $field instanceof RSearchField;
            $current  = (string) ($conflict['current'] ?? '');
            $labels[] = $field->getLabel();

            $this->conflicts[$name] = [
                'field'       => $name,
                'label'       => $field->getLabel(),
                'current'     => $current,
                'currentText' => $isLookup ? ($current === '' ? '' : (string) $field->getValue()) : $text($name, $current),
                'yoursText'   => $isLookup ? (string) getInputValue($name, '') : $text($name, $conflict['value']),
            ];
        }
        $this->conflicts               = array_values($this->conflicts);
        $this->errors['general_error'] = lang('Ragnos.Ragnos_conflict_error', [implode(', ', $labels)]);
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
                    throw new \RuntimeException(lang('Ragnos.Ragnos_record_id_not_found', [$id]));
                }
                // En un borrado, oldValue() devuelve lo que hay en la base de
                // datos y no los Ragnos_value_ant_ que mande el cliente.
                setOldRecordCache($currentRecord, true);

                $this->beginWriteTransaction();
                $this->controller->_beforeDelete();
                if ($this->enableAudit) {
                    $this->logAudit('DELETE', $id, ['deleted_data' => $currentRecord, 'dataset' => $this->controller::class]);
                }

                $band = $this->runWriteStatement(fn () => $this->where($this->primaryKey, $id)->delete());
                if (!$band) {
                    throw $this->dbFailure(DbErrorMessage::DELETE, lang('Ragnos.Ragnos_delete_failed'));
                }

                $this->controller->_afterDelete();
                $this->commitWriteTransaction(DbErrorMessage::DELETE, lang('Ragnos.Ragnos_commit_delete_failed'));
            } catch (\Throwable $e) {
                $this->db->transRollback();
                $band = false;
                log_message('error', '[CrudOperationsTrait::performDelete] ' . $e->getMessage());
                $this->errors['general_error'] = $this->messageForUser($e, DbErrorMessage::DELETE);
            } finally {
                $this->endWriteTransaction();
            }
        } else {
            $this->errors['general_error'] = lang('Ragnos.Ragnos_no_permission_delete');
        }
        return $band;
    }

    /**
     * Devuelve a la tabla un registro borrado, con la copia que guardó la
     * bitácora (ver Ragnos\Audit\RecordRestorer). Escribe los valores tal como
     * estaban, con su llave: no llama a _beforeInsert() ni _afterInsert(), que
     * podrían darle otro número o contarlo dos veces. Lo que un hook deba
     * rehacer va en _afterRestore(), dentro de la misma transacción.
     *
     * Con borrado lógico la fila sigue en la tabla: solo se quita la marca.
     *
     * Como al editar o borrar, el registro debe ser visible con los _filters()
     * del dataset. Un detalle no se revisa: sus filtros piden un maestro que
     * aquí no hay. Los campos addSearch cuyo registro ya no existe (tablas sin
     * llave foránea) quedan en $restoreDangling, para avisar.
     *
     * @param array<string, mixed> $record
     *
     * @return list<string>|null columnas cuyo valor oculta la bitácora
     *                           (contraseñas, tokens) y quedaron vacías; null si
     *                           falló, con el motivo en errors['general_error'].
     */
    public function restoreDeleted($id, array $record, int $auditId): ?array
    {
        $this->errors          = [];
        $this->restoreDangling = [];
        $this->completeFieldList();
        try {
            $masked  = [];
            $columns = $this->db->getFieldNames($this->table);
            $record  = $columns ? array_intersect_key($record, array_flip($columns)) : $record;
            foreach ($record as $column => $value) {
                if ($value !== \Ragnos\Audit\AuditExplorer::MASK) {
                    continue;
                }
                $masked[] = (string) $column;
                $this->textColumnsOfTable();
                if ($this->nullableColumns[$column] ?? true) {
                    $record[$column] = null;
                } else {
                    // Obligatoria: un valor al azar que ninguna contraseña produce.
                    $record[$column] = '!' . bin2hex(random_bytes(16));
                }
            }
            $record[$this->primaryKey] ??= $id;
            foreach ($this->ofieldlist as $name => $field) {
                // Una copia anterior a la limpieza al guardar puede traer HTML peligroso.
                if ($field->getType() === 'htmltextarea' && is_string($record[$name] ?? null)) {
                    $record[$name] = \Ragnos\Models\Fields\HtmlCleaner::clean($record[$name]);
                }
            }

            $this->beginWriteTransaction();
            $table   = fn () => $this->db->table($this->table);
            $current = $table()->where($this->primaryKey, $record[$this->primaryKey])->get()->getRowArray();
            $deleted = $this->usesSoftDeletes() ? $this->getDeletedField() : null;
            if ($current !== null) {
                if ($deleted === null || ($current[$deleted] ?? null) === null) {
                    throw new \RuntimeException(lang('Ragnos.Ragnos_restore_exists', [(string) $record[$this->primaryKey]]));
                }
                // La fila conserva todo, también lo que la bitácora oculta.
                $masked = [];
                $ok     = $this->runWriteStatement(fn () => $table()->where($this->primaryKey, $record[$this->primaryKey])->update([$deleted => null]));
            } else {
                $ok = $this->runWriteStatement(fn () => $table()->insert($record));
            }
            if (!$ok) {
                throw $this->dbFailure(DbErrorMessage::SAVE, lang('Ragnos.Ragnos_restore_failed'));
            }
            $this->assertStillUnique($record, $masked);

            $isDetail = method_exists($this->controller, 'isDetailDataset') && $this->controller::isDetailDataset();
            if (!$isDetail) {
                $this->assertRecordVisible($record[$this->primaryKey]);
            }
            $this->restoreDangling = $this->danglingSearchFields($record);

            $this->logAudit('INSERT', $record[$this->primaryKey], ['new' => $record, 'restored_from' => $auditId]);
            $this->controller->_afterRestore($record);
            $this->commitWriteTransaction(DbErrorMessage::SAVE, lang('Ragnos.Ragnos_restore_failed'));

            return $masked;
        } catch (\Throwable $e) {
            if ((int) $this->db->transDepth > 0) {
                $this->db->transRollback();
            }
            log_message('error', '[CrudOperationsTrait::restoreDeleted] ' . $e->getMessage());
            $this->errors['general_error'] = $this->messageForUser($e, DbErrorMessage::SAVE);

            return null;
        } finally {
            $this->endWriteTransaction();
        }
    }

    /**
     * Mientras estuvo borrado, otro registro pudo tomar un valor is_unique. La
     * base no siempre tiene una llave única que lo impida.
     *
     * @param array<string, mixed> $record
     * @param list<string>         $masked columnas cuyo valor no guardó la bitácora
     */
    private function assertStillUnique(array $record, array $masked): void
    {
        foreach ($this->ofieldlist as $name => $field) {
            $value = $record[$name] ?? null;
            if ($value === null || $value === '' || in_array($name, $masked, true)
                || !in_array('is_unique', explode('|', (string) $field->getRules()), true)) {
                continue;
            }
            $others = $this->db->table($this->table)->where($name, $value)
                ->where($this->primaryKey . ' !=', $record[$this->primaryKey])->countAllResults();
            if ($others > 0) {
                throw new \RuntimeException($field->getLabel() . ': ' . lang('Ragnos.Ragnos_db_unique'));
            }
        }
    }

    /**
     * Campos addSearch de $record cuyo registro no existe o el usuario no ve.
     *
     * @param array<string, mixed> $record
     *
     * @return list<string>
     */
    private function danglingSearchFields(array $record): array
    {
        if (!method_exists($this->controller, '_isSearchKeyVisible')) {
            return [];
        }
        $dangling = [];
        foreach ($this->ofieldlist as $name => $field) {
            $key = $record[$name] ?? null;
            if ($field instanceof RSearchField && $key !== null && $key !== ''
                && !$this->controller->_isSearchKeyVisible((string) $name, $key)) {
                $dangling[] = (string) $name;
            }
        }

        return $dangling;
    }

    /**
     * Ejecuta una acción masiva propia sobre un registro, en su propia
     * transacción. Solo sobre registros visibles con los filtros del dataset.
     * $handler recibe ($id, $registro); raise(), una excepción, false o un
     * texto marcan la fila con error y deshacen lo que hizo.
     *
     * @return string|null null si salió bien; si no, el mensaje para el usuario.
     */
    public function runBulkRow(string $name, $id, callable $handler): ?string
    {
        $this->errors = [];
        try {
            $this->assertRecordVisible($id);
            $record = $this->find($id);
            if (!$record) {
                throw new \RuntimeException(lang('Ragnos.Ragnos_record_id_not_found', [$id]));
            }
            setOldRecordCache($record, true);

            $this->beginWriteTransaction();
            $result = $handler($id, $record);
            if ($result === false || (is_string($result) && $result !== '')) {
                throw new \RuntimeException(is_string($result) ? $result : lang('Ragnos.Ragnos_bulk_row_failed'));
            }
            if ($this->enableAudit) {
                $this->logAudit('UPDATE', $id, ['bulk_action' => $name]);
            }
            $this->commitWriteTransaction(DbErrorMessage::SAVE, lang('Ragnos.Ragnos_bulk_row_failed'));

            return null;
        } catch (\Throwable $e) {
            if ((int) $this->db->transDepth > 0) {
                $this->db->transRollback();
            }
            log_message('error', '[CrudOperationsTrait::runBulkRow] ' . $e->getMessage());

            return $this->messageForUser($e, DbErrorMessage::SAVE);
        } finally {
            $this->endWriteTransaction();
        }
    }

    /**
     * Abre la transacción de un guardado o borrado. Si es la transacción
     * exterior, limpia transStatus(): CodeIgniter no lo reinicia en
     * transBegin() y un fallo anterior de la misma petición la marcaría.
     */
    private function beginWriteTransaction(): void
    {
        $this->pgErrorVerbosity = DbErrorMessage::prepare($this->db);
        $this->db->transBegin();
        if ((int) $this->db->transDepth === 1) {
            $this->firebirdLocks = [];
            $this->db->resetTransStatus();
            if ($this->isSqlite()) {
                // Toma el turno de escritura desde el principio (como BEGIN
                // IMMEDIATE) con un DELETE que no borra nada. Si la transacción
                // empieza leyendo y otra guarda entretanto, SQLite la rechaza al
                // escribir ("database is locked") sin esperar busyTimeout.
                try {
                    $this->db->simpleQuery('DELETE FROM ' . $this->db->escapeIdentifiers($this->db->prefixTable($this->table)) . ' WHERE 1 = 0');
                } catch (\Throwable) {
                    // Una vista, por ejemplo: se guarda sin el turno.
                }
            }
            $this->lockMaster();
        }
    }

    /**
     * Los renglones de un mismo maestro se guardan de uno en uno: bloquea el
     * maestro hasta el final de la transacción. Sin esto, dos personas que
     * agregaban renglones a la misma orden recibían el mismo número de
     * renglón, y si un hook actualiza el maestro (un total), el motor cancelaba
     * a una por interbloqueo (deadlock). Renglones de maestros distintos no se
     * esperan entre sí.
     */
    private function lockMaster(): void
    {
        $master = $this->controller->master ?? null;
        if (!is_scalar($master) || (string) $master === '' || !method_exists($this->controller, '_masterSource')) {
            return;
        }
        $source = $this->controller->_masterSource();
        if ($source !== null) {
            $this->lockRow($source['table'], $source['key'], $master, 'FOR NO KEY UPDATE');
        }
    }

    /**
     * Confirma la transacción solo si ninguna consulta falló dentro de ella.
     *
     * Dentro de una transacción, una consulta que falla (por ejemplo, en un
     * hook) no lanza excepción: devuelve false. En MySQL y SQLite el COMMIT
     * guardaba el resto a medias; en PostgreSQL la transacción queda abortada
     * y el COMMIT se convierte en ROLLBACK sin error, así que el usuario veía
     * "registro guardado" y no se guardaba nada. Ahora, en los tres motores,
     * se deshace todo y se informa.
     */
    private function commitWriteTransaction(string $operation, string $fallback): void
    {
        if (!$this->db->transStatus()) {
            throw $this->dbFailure($operation, $fallback);
        }
        if (!$this->db->transCommit()) {
            throw $this->dbFailure($operation, $fallback);
        }
        if ((int) $this->db->transDepth === 0) {
            \Ragnos\Cache\ResultCache::noteWrite();
        }
    }

    /**
     * Ejecuta el INSERT/UPDATE/DELETE propio de Ragnos guardando el error si
     * falla. Con transException el driver entrega el error en la excepción:
     * SQLite3 lo borra de lastErrorMsg() antes de que se pueda leer con
     * error(), así que sin esto en SQLite solo quedaba el mensaje genérico.
     * Si la sentencia falla, CodeIgniter deshace la transacción.
     *
     * CodeIgniter solo lanza esa excepción con DBDebug activo; con
     * DBDebug = false en el .env se activa mientras dura la sentencia.
     */
    private function runWriteStatement(callable $statement): mixed
    {
        $setDebug = \Closure::bind(static function ($db, bool $debug): bool {
            $before      = (bool) $db->DBDebug;
            $db->DBDebug = $debug;

            return $before;
        }, null, \CodeIgniter\Database\BaseConnection::class);

        $this->lastWriteError = null;
        $debug                = $setDebug($this->db, true);
        $previous             = (bool) $this->db->transException;
        $this->db->transException(true);
        try {
            return $statement();
        } catch (DatabaseException $e) {
            $this->lastWriteError = ['code' => $e->getCode(), 'message' => $e->getMessage()];
            return false;
        } finally {
            $this->db->transException($previous);
            $setDebug($this->db, $debug);
        }
    }

    private function endWriteTransaction(): void
    {
        DbErrorMessage::restore($this->db, $this->pgErrorVerbosity);
        $this->pgErrorVerbosity = null;
    }

    /**
     * Excepción con el mensaje para el usuario del último error de la base
     * (llave foránea, duplicado, valor muy largo...); el texto original del
     * motor queda en el log.
     */
    private function dbFailure(string $operation, string $fallback): \RuntimeException
    {
        $error                = $this->lastWriteError ?? DbErrorMessage::capture($this->db);
        $this->lastWriteError = null;
        if ($error['message'] !== '') {
            log_message('error', '[Ragnos] Error de base de datos: ' . $error['message']);
        }

        return new \RuntimeException(DbErrorMessage::friendly($error, $operation, $fallback));
    }

    /**
     * Mensaje de una excepción para general_error. Los mensajes de los hooks
     * (raise()) pasan tal cual; una DatabaseException se traduce si se
     * reconoce el error.
     */
    private function messageForUser(\Throwable $e, string $operation): string
    {
        if ($e instanceof DatabaseException) {
            return DbErrorMessage::friendly(
                ['code' => $e->getCode(), 'message' => $e->getMessage()],
                $operation,
                $e->getMessage(),
            );
        }

        return $e->getMessage();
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

            if ($this->restrictInputTo !== null && !in_array($fieldItem->getFieldName(), $this->restrictInputTo, true)) {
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

            $fieldValue = $this->normalizeDateValue($fieldItem, $fieldItem->getDataFromInput($request));

            // Texto enriquecido: el editor limpia en el navegador, pero la API, la
            // importación y MCP no pasan por él. Los hooks ven lo ya limpio.
            if ($fieldItem->getType() === 'htmltextarea' && is_string($fieldValue) && $fieldValue !== '') {
                $clean = \Ragnos\Models\Fields\HtmlCleaner::clean($fieldValue);
                if ($clean !== $fieldValue) {
                    $fieldValue = $clean;
                    setInputOverride($fieldItem->getFieldName(), $clean);
                }
            }

            // Set NULL for empty RSearchField values
            if ($fieldItem instanceof RSearchField && $fieldValue === '') {
                $fieldValue = null;
            }

            $responseArray[$fieldItem->getFieldName()] = $fieldValue;
        }

        return $this->emptyStringsToNullForNonTextColumns($responseArray);
    }

    /**
     * Fechas en formato ISO: 'Y-m-d' (campo date) y 'Y-m-d H:i:s' (datetime).
     * MySQL y PostgreSQL convierten solos "2024-1-5" o "2024-01-05 10:30",
     * pero SQLite guarda el texto tal cual y luego ordena y compara mal
     * ("2024-1-5" > "2024-01-31"). Lo que no es una fecha se deja igual
     * (la validación valid_date ya lo rechazó).
     */
    private function normalizeDateValue($field, mixed $value): mixed
    {
        $type = $field->getType();
        if (!is_string($value) || trim($value) === '' || !in_array($type, ['date', 'datetime'], true)) {
            return $value;
        }

        $value = trim($value);
        if ($type === 'date' && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        }
        if ($type === 'datetime' && preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})[ T](\d{1,2}):(\d{2})(?::(\d{2}))?$/', $value, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6] ?? 0);
        }

        return $value;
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
        if (!in_array('', $data, true)) {
            return $data;
        }

        // En MySQL solo en columnas que admiten NULL: sin modo estricto un ''
        // se guardaba como 0 o como fecha 0000-00-00 (que la grilla mostraba
        // como 30/11/-0001) y, en una llave foránea, el 0 no apunta a nada.
        // En una columna NOT NULL se deja el comportamiento de siempre.
        $onlyNullable = !($this->isPostgres() || $this->isSqlite() || $this->isOracle() || $this->isFirebird() || $this->isSqlsrv());

        $textColumns = $this->textColumnsOfTable();
        foreach ($data as $column => $value) {
            if ($value !== '' || !isset($textColumns[$column]) || $textColumns[$column] !== false) {
                continue;
            }
            if ($onlyNullable && !($this->nullableColumns[$column] ?? false)) {
                continue;
            }
            $data[$column] = null;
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
                $this->nullableColumns[$field->name] = (bool) ($field->nullable ?? true);
                if (preg_match('/(?:decimal|numeric)\s*\(\s*\d+\s*,\s*(\d+)\s*\)/i', (string) $field->type, $m)) {
                    $this->decimalScales[$field->name] = (int) $m[1];
                } elseif (in_array($type, ['number', 'numeric', 'decimal'], true) && (int) ($field->scale ?? 0) > 0) {
                    // Oracle/Firebird: NUMBER(p,s) / NUMERIC(p,s) / DECIMAL(p,s) llegan con su escala aparte.
                    $this->decimalScales[$field->name] = (int) $field->scale;
                }
                $this->textColumnsCache[$field->name] = $type === ''
                    || str_contains($type, 'char') || str_contains($type, 'text') || str_contains($type, 'clob');
            }
        }

        return $this->textColumnsCache;
    }

    /**
     * En SQLite y Firebird los números llegan como int/float de PHP; MySQL y
     * PostgreSQL los entregan como texto ("103", "21000.00"). Para que la API,
     * el formulario y los hooks vean lo mismo en todos los motores, se pasan a
     * texto, con los decimales de su columna DECIMAL(p,s).
     */
    public function portableRow(array $row): array
    {
        if ($this->isOracle()) {
            return $this->portableOracleRow($row);
        }
        if (!$this->isSqlite() && !$this->isFirebird() && !$this->isSqlsrv()) {
            return $row;
        }
        try {
            $this->textColumnsOfTable();
        } catch (\Throwable) {
            // Sin tabla física (RQueryController): sin decimales declarados.
        }
        $sqlsrv = $this->isSqlsrv();
        foreach ($row as $column => $value) {
            if ($sqlsrv && is_string($value)) {
                // DATETIME y DATETIME2 llegan con fracción ("2025-03-15 10:00:00.0000000");
                // sin fracción real, igual que MySQL: "2025-03-15 10:00:00".
                if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\.0+$/', $value, $m) === 1) {
                    $row[$column] = $m[1];
                }
                continue;
            }
            if (!is_int($value) && !is_float($value)) {
                continue;
            }
            if (isset($this->decimalScales[$column])) {
                $row[$column] = number_format((float) $value, $this->decimalScales[$column], '.', '');
            } else {
                $row[$column] = (string) $value;
            }
        }
        return $row;
    }

    /**
     * Oracle entrega NUMBER(10,2) sin ceros a la derecha ("21000", "0.5");
     * MySQL y PostgreSQL, con los decimales de la columna ("21000.00").
     */
    private function portableOracleRow(array $row): array
    {
        try {
            $this->textColumnsOfTable();
        } catch (\Throwable) {
            // Sin tabla física (RQueryController): sin decimales declarados.
        }
        foreach ($row as $column => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (isset($this->decimalScales[$column]) && is_numeric($value)) {
                $row[$column] = number_format((float) $value, $this->decimalScales[$column], '.', '');
            } elseif (strlen($value) === 19 && str_ends_with($value, ' 00:00:00')
                && isset($this->ofieldlist[$column]) && $this->ofieldlist[$column]->getType() === 'date') {
                // DATE de Oracle siempre trae hora: un campo 'date' de Ragnos
                // la muestra y la recibe como AAAA-MM-DD, igual que en los otros motores.
                $row[$column] = substr($value, 0, 10);
            }
        }

        return $row;
    }

    /** @param array{title: string, html: string}|null $summary pestaña de resumen (footer) antes de los detalles */
    function getFormData($id = '', ?array $summary = null)
    {
        $this->completeFieldList();
        if ($id != 'new') {
            $this->getValuesFor($id);
        } else {
            $this->checkForDefaultValues();
        }
        $data['fields']            = $this->ofieldlist;
        $data['detailsController'] = $this->controller->detailsController;
        $data['detailTabs']        = $this->controller->hasDetails() ? $this->controller->detailTabs() : [];
        $data['detailAncestors']   = $this->controller->detailAncestorsForChildren();
        $data['primaryKey']        = $this->primaryKey;
        $data['primaryKeyValue']   = $id;
        $data['summaryTab']        = $summary;
        $data['groupOrder']        = $this->fieldGroupOrder;
        $data['groupLayout']       = $this->fieldGroupLayout;
        $data['canSave']           = (string) $id === 'new'
            ? (bool) ($this->canInsert ?? true)
            : (bool) ($this->canUpdate ?? true);
        // Ícono discreto hacia el explorador de auditoría: solo administradores,
        // registros existentes y datasets que auditan. Es un enlace; no consulta nada.
        $data['auditUrl'] = ($id !== 'new' && $id !== '' && $this->isAuditEnabled() && \Ragnos\Auth\AuditAccess::canExplore())
            ? \Ragnos\Auth\AuditAccess::recordUrl((string) $this->table, (string) $id)
            : null;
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
            $b = $this->normalizeSwitchValues($this->portableRow($b));
            foreach ($this->ofieldlist as $k => $fieldItem) {
                $fieldName = $this->realField($fieldItem->getFieldName());
                if (isset($b[$fieldName])) {
                    $fieldItem->setValue($b[$fieldName]);
                }
                if ($fieldItem instanceof RSearchField && isset($b[$fieldItem->getFieldName()])) {
                    $fieldItem->setIdValue($b[$fieldItem->getFieldName()]);
                }
            }
            $this->rewritePrivateFileFieldValues($id);
        }
    }

    /**
     * Un campo de archivo privado no tiene URL pública: en el formulario su
     * valor se cambia por la URL de la ruta de descarga (que exige sesión y
     * permisos), para que la vista muestre la imagen o el enlace correctos.
     */
    private function rewritePrivateFileFieldValues($id): void
    {
        if ($id === null || $id === '' || $id === 'new') {
            return;
        }
        helper(['url', 'Ragnos\Helpers\ragnos_helper']);
        $base = mapClassToURL(get_class($this->controller));
        foreach ($this->ofieldlist as $fieldItem) {
            if ($fieldItem instanceof \Ragnos\Models\Fields\RFileUploadField
                && $fieldItem->isPrivate()
                && ! empty($fieldItem->getValue())) {
                $fieldItem->setValue(site_url(
                    $base . '/file/' . rawurlencode((string) $id)
                    . '?f=' . rawurlencode((string) $fieldItem->getFieldName())
                ));
            }
        }
    }

    function processFormInput()
    {
        // Cada guardado parte de la petición actual, sin valores de uno previo.
        setInputOverride(null, null, true);
        setOldRecordCache([]);
        $this->conflicts = [];
        $this->completeFieldList();

        // En un update pre-cargamos el registro de la base: oldValue() lo usa en
        // las validaciones para todo campo cuyo Ragnos_value_ant_ no venga en
        // la petición (el modo API no los envía). En los hooks manda siempre la
        // base: ver trustStoredValues().
        $id = getInputValue('Ragnos_value_ant_' . $this->primaryKey) ?? getInputValue($this->primaryKey);
        if (is_scalar($id) && $id !== '') {
            try {
                $currentRecord = $this->find($id);
            } catch (\Throwable) {
                // PostgreSQL rechaza "abc" en una llave numérica: no hay registro.
                $currentRecord = null;
            }
            if ($currentRecord) {
                setOldRecordCache($currentRecord);
            }
        }

        $isUpdate  = $this->isUpdateRequest();
        $defaulted = $isUpdate ? [] : $this->applyDeclaredDefaults();
        $toCheck   = $defaulted === [] ? null : array_values(array_diff(array_keys($this->ofieldlist), $defaulted));

        $mustApplyValidations = $this->loadFieldValidationRules($isUpdate, $toCheck) > 0;
        $this->checkValidations($mustApplyValidations);
    }

    /**
     * Carga en el servicio de validación las reglas de cada campo (con
     * is_unique, readonly y las implícitas de su tipo). Devuelve cuántas.
     */
    private function loadFieldValidationRules(bool $isUpdate, ?array $onlyFields = null): int
    {
        $validation = \Config\Services::validation();
        $i          = 0;
        foreach ($this->ofieldlist as $k => $fieldItem) {
            if ($onlyFields !== null && !in_array($fieldItem->getFieldName(), $onlyFields, true)) {
                continue;
            }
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

        return $i;
    }

    /**
     * Valida e inserta una fila importada (ver Ragnos\Import\DatasetImporter)
     * con el mismo camino que el formulario: reglas, hooks dentro de la
     * transacción y auditoría. Los valores se exponen a getInputValue(),
     * newValue() y los hooks como si vinieran en la petición.
     *
     * @param array<string, mixed> $values campo => valor (las búsquedas, ya con su clave).
     * @param bool                 $save   false = solo validar.
     *
     * @return array<string, string> errores (campo => mensaje); vacío si salió bien.
     */
    /**
     * Campos que se pueden llenar desde un archivo: sin los calculados (query),
     * los de solo lectura o deshabilitados y los de archivo o imagen.
     *
     * @return list<string>
     */
    public function importableFields(): array
    {
        $this->completeFieldList();
        $result = [];
        foreach ($this->ofieldlist as $name => $field) {
            $rules = explode('|', (string) $field->getRules());
            if ($field->getQuery() != ''
                || $field instanceof \Ragnos\Models\Fields\RFileUploadField
                || in_array('readonly', $rules, true)
                || in_array('disabled', $rules, true)
                || ($name === $this->primaryKey && $this->usesAutoIncrement())) {
                continue;
            }
            $result[] = (string) $name;
        }

        return $result;
    }

    public function importRecord(array $values, bool $save): array
    {
        $this->errors     = [];
        $this->insertedId = null;
        setInputOverride(null, null, true);
        setOldRecordCache([]);
        $this->conflicts = [];
        $this->completeFieldList();

        setInputOverride('Ragnos_action', 'insert');
        foreach ($values as $name => $value) {
            setInputOverride($name, $value);
            if (isset($this->ofieldlist[$name]) && $this->ofieldlist[$name] instanceof RSearchField) {
                setInputOverride('Ragnos_id_' . $name, $value);
            }
        }

        // Se validan todos los campos importables, vengan o no en el archivo:
        // un campo obligatorio que falta debe reportarse en su fila.
        $fields     = array_keys($values);
        $validation = \Config\Services::validation();
        $validation->reset();
        if ($this->loadFieldValidationRules(false, $this->importableFields()) > 0 && !$validation->run($values)) {
            foreach ($validation->getErrors() as $field => $error) {
                $this->errors[$field] = $error;
            }
        }

        if ($this->errors === [] && $save) {
            $this->restrictInputTo = $fields;
            try {
                $this->performInsert();
            } finally {
                $this->restrictInputTo = null;
            }
        }

        return $this->errors;
    }

    /**
     * Valida y actualiza, desde una fila importada, el registro $id (ya
     * localizado por sus campos clave). Mismo camino que editar en el
     * formulario: reglas (is_unique excluye al propio registro), hooks
     * _beforeUpdate/_afterUpdate en la transacción y auditoría de lo que
     * cambia. Solo se tocan los campos de $values.
     *
     * @param array<string, mixed> $values campo => valor (las búsquedas, ya con su clave).
     *
     * @return array<string, string> errores (campo => mensaje); vacío si salió bien.
     */
    public function importUpdateRecord($id, array $values, bool $save): array
    {
        $this->errors = [];
        setInputOverride(null, null, true);
        $this->completeFieldList();
        $current = $this->find($id);
        if (!$current) {
            $this->errors['general_error'] = lang('Ragnos.Ragnos_record_id_not_found', [$id]);

            return $this->errors;
        }
        // oldValue() lee el registro de la base, no lo que diga el archivo.
        setOldRecordCache($current, true);

        unset($values[$this->primaryKey]);
        setInputOverride('Ragnos_action', 'update');
        setInputOverride($this->primaryKey, (string) $id);
        foreach ($values as $name => $value) {
            setInputOverride($name, $value);
            if (isset($this->ofieldlist[$name]) && $this->ofieldlist[$name] instanceof RSearchField) {
                setInputOverride('Ragnos_id_' . $name, $value);
            }
        }

        $validation = \Config\Services::validation();
        $validation->reset();
        if ($this->loadFieldValidationRules(true, array_keys($values)) > 0 && !$validation->run($values)) {
            foreach ($validation->getErrors() as $field => $error) {
                $this->errors[$field] = $error;
            }
        }

        if ($this->errors === [] && $save && $values !== []) {
            $this->restrictInputTo = array_keys($values);
            try {
                $this->performUpdate();
            } finally {
                $this->restrictInputTo = null;
            }
        }

        return $this->errors;
    }

    private function completeRules($field)
    {
        $validationRules = $field->getRules();

        $replacements = [
            // La unicidad se valida con una regla propia (RagnosRules::
            // is_unique_Ragnos) que liga la llave primaria como parámetro en la
            // consulta, en lugar de interpolar el id del registro —que manda el
            // cliente en Ragnos_value_ant_<pk>— en la cadena de la regla. Así
            // ningún dato de la petición se arma como regla (evita el RCE por
            // inyección de reglas de validación) y una llave de texto con
            // caracteres especiales tampoco rompe la comprobación. La tabla, el
            // campo y el nombre de la llave son identificadores del programador.
            'is_unique' => "is_unique_Ragnos[{$this->table}.{$field->getFieldName()},{$this->primaryKey}]",
            'readonly'  => 'readonly_Ragnos[' . $field->getFieldName() . ']',
            '|disabled' => '',
            'disabled'  => '',
            '|money'    => '',
            'money'     => ''
        ];

        $isMoney = in_array('money', explode('|', (string) $validationRules), true);

        foreach ($replacements as $search => $replace) {
            $validationRules = str_replace($search, $replace, $validationRules);
        }

        return $this->addImplicitTypeRules($field, trim($validationRules, " |"), $isMoney);
    }

    /**
     * Reglas que se deducen del tipo del campo, para que un valor inválido se
     * rechace igual en los tres motores. Sin ellas, una fecha "2024-02-30" o
     * un monto "12abc" daban error en PostgreSQL, en MySQL (sin modo estricto)
     * se guardaban como 0000-00-00 o 12, y en SQLite se guardaban tal cual
     * como texto. No se agregan si el campo ya trae su propia regla.
     */
    private function addImplicitTypeRules($field, string $rules, bool $isMoney): string
    {
        $list = $rules === '' ? [] : explode('|', $rules);
        $has  = static function (array $names) use ($list): bool {
            foreach ($list as $rule) {
                if (in_array(strtok($rule, '['), $names, true)) {
                    return true;
                }
            }
            return false;
        };

        $extra = [];
        if (in_array($field->getType(), ['date', 'datetime'], true) && !$has(['valid_date', 'valid_date_Ragnos'])) {
            $extra[] = 'valid_date_Ragnos';
        }
        if ($isMoney && !$has(['numeric', 'decimal', 'integer', 'is_natural', 'is_natural_no_zero'])) {
            $extra[] = 'numeric';
        }
        if ($extra === []) {
            return $rules;
        }

        // Un campo opcional vacío no debe fallar por estas reglas.
        if (!$has(['required', 'permit_empty']) && !str_starts_with($rules, 'required')) {
            array_unshift($extra, 'permit_empty');
        }

        return implode('|', array_merge($list, $extra));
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
    /** En un detalle, el maestro de Ragnos_master debe ser visible para el usuario. */
    private function assertMasterVisible(): void
    {
        if ($this->controller !== null && method_exists($this->controller, '_isMasterVisible') && !$this->controller->_isMasterVisible()) {
            throw new \RuntimeException(lang('Ragnos.Ragnos_master_not_accessible'));
        }
    }

    /**
     * En un detalle, lo que se acaba de guardar debe seguir perteneciendo al
     * maestro (la llave foránea oculta la manda el cliente: así no se cuelga
     * un renglón de otro maestro). Va dentro de la transacción: si no, se deshace.
     */
    private function assertStaysWithMaster($id): void
    {
        $master = $this->controller->master ?? null;
        if ($master === null || $master === '' || $id === null || $id === '' || $id === true) {
            return;
        }
        if (method_exists($this->controller, '_isRecordVisible') && !$this->controller->_isRecordVisible($id)) {
            throw new \RuntimeException(lang('Ragnos.Ragnos_master_not_accessible'));
        }
    }

    /**
     * Las llaves de los campos addSearch las manda el cliente: cada una debe
     * ser un registro que el usuario puede ver en el otro dataset (ver
     * RDatasetController::_isSearchKeyVisible()). Va antes de los hooks: lo
     * que un hook ponga en $data es código del servidor y no se revisa.
     *
     * No se revisan: la llave que el registro ya tenía en la base (así se
     * puede editar otro campo aunque hoy esté oculta), el valor por defecto
     * que declara el campo en un alta, ni la importación, que ya resolvió
     * cada llave con la misma regla (DatasetImporter::lookup()).
     *
     * @param mixed $id registro que se edita; null en un alta.
     */
    private function checkSearchKeys(array $data, $id): bool
    {
        if ($this->restrictInputTo !== null || $this->controller === null
            || !method_exists($this->controller, '_isSearchKeyVisible')) {
            return true;
        }

        $current = null;
        $valid   = true;
        foreach ($data as $name => $key) {
            $field = $this->ofieldlist[$name] ?? null;
            if (!$field instanceof RSearchField || $key === null || $key === '') {
                continue;
            }
            if ($id !== null) {
                // De la base, no de los Ragnos_value_ant_ que mande el cliente.
                $current ??= (array) ($this->find($id) ?? []);
                $trusted   = $current[$name] ?? null;
            } else {
                $default = $field->getDefault();
                $trusted = is_array($default) ? ($default['id'] ?? null) : $default;
            }
            if (is_scalar($key) && is_scalar($trusted) && (string) $trusted === (string) $key) {
                continue;
            }
            if (!is_scalar($key) || !$this->controller->_isSearchKeyVisible((string) $name, $key)) {
                $this->errors[$name] = lang('Ragnos.Ragnos_search_key_not_accessible', [(string) $field->getLabel()]);
                $valid               = false;
            }
        }

        return $valid;
    }

    private function assertRecordVisible($id): void
    {
        if ($this->controller !== null
            && method_exists($this->controller, '_isRecordVisible')
            && !$this->controller->_isRecordVisible($id)) {
            throw new \RuntimeException(lang('Ragnos.Ragnos_record_not_accessible', [(string) $id]));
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

            // La bitácora guarda que cambió una contraseña o un token, nunca su valor.
            if (is_array($changes)) {
                $secret = [];
                foreach ($this->ofieldlist as $name => $field) {
                    if ($field->getType() === 'password') {
                        $secret[] = (string) $name;
                        $secret[] = (string) $this->realField($name);
                    }
                }
                $changes = \Ragnos\Audit\AuditExplorer::redact((string) $action, $changes, $secret);
                // Un valor binario (una imagen en un BLOB) no cabe en el JSON:
                // sin esto json_encode() fallaba y se perdían todos los campos.
                array_walk_recursive($changes, static function (mixed &$value): void {
                    if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
                        $value = \Ragnos\Audit\AuditExplorer::MASK;
                    }
                });
            }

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
            $this->insertAuditRow($auditModel, $row);
        } catch (\Throwable $e) {
            log_message('error', '[CrudOperationsTrait::logAudit] ' . $e->getMessage());
        }
    }

    /**
     * Inserta la fila de auditoría sin poner en riesgo el guardado.
     *
     * Una bitácora que falla (tabla ausente, record_id demasiado largo...) no
     * debe impedir el guardado, igual que antes en MySQL. Dentro de la
     * transacción se usa un SAVEPOINT: en PostgreSQL un error sin él aborta la
     * transacción entera y el registro se perdía en silencio.
     */
    private function insertAuditRow(\Ragnos\Models\AuditLogModel $auditModel, array $row): void
    {
        $inTransaction = (int) $this->db->transDepth > 0;
        if (!$inTransaction) {
            $auditModel->insert($row);
            return;
        }

        $statusBefore = $this->db->transStatus();
        // Oracle y SQL Server no tienen RELEASE SAVEPOINT: el punto se libera al terminar la transacción.
        $isSqlsrv = $this->isSqlsrv();
        $release  = !$this->isOracle() && !$isSqlsrv;
        $this->db->simpleQuery($isSqlsrv ? 'SAVE TRANSACTION ragnos_audit' : 'SAVEPOINT ragnos_audit');
        $ok = false;
        try {
            $ok = $auditModel->insert($row) !== false;
        } finally {
            if ($ok) {
                $release && $this->db->simpleQuery('RELEASE SAVEPOINT ragnos_audit');
            } else {
                $error = DbErrorMessage::capture($this->db);
                $this->db->simpleQuery($isSqlsrv ? 'ROLLBACK TRANSACTION ragnos_audit' : 'ROLLBACK TO SAVEPOINT ragnos_audit');
                $release && $this->db->simpleQuery('RELEASE SAVEPOINT ragnos_audit');
                if ($statusBefore) {
                    $this->db->resetTransStatus();
                }
                log_message('error', '[CrudOperationsTrait::logAudit] No se guardó la auditoría: ' . $error['message']);
            }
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