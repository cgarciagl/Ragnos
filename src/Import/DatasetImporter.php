<?php

declare(strict_types=1);

namespace Ragnos\Import;

use Ragnos\Controllers\RDatasetController;
use Ragnos\Models\Fields\RField;
use Ragnos\Models\Fields\RSearchField;
use Ragnos\Models\Fields\RSwitchField;
use Ragnos\Models\RDatasetModel;
use Throwable;

/**
 * Importa filas de un archivo a un dataset.
 *
 * Cada fila pasa por lo mismo que el formulario: reglas de validación, hooks
 * dentro de la transacción y auditoría. Antes de guardar se adaptan los valores
 * que la gente escribe en una hoja de cálculo: la etiqueta de un dropdown en
 * lugar de su clave, el nombre de un cliente en lugar de su número (addSearch),
 * "Sí"/"No" en un switch, fechas DD/MM/AAAA y montos con $ y separador de miles.
 *
 * Modos:
 * - validate: revisa todas las filas y no guarda nada.
 * - import:   revisa todas; si ninguna tiene errores, las guarda en una sola
 *             transacción. Si una falla al guardar (un hook con raise(), una
 *             llave duplicada), se deshace todo: o entran todas o ninguna.
 */
final class DatasetImporter
{
    public const MODE_VALIDATE = 'validate';
    public const MODE_IMPORT   = 'import';

    public const TYPE_APPEND                = 'append';
    public const TYPE_UPDATE                = 'update';
    public const TYPE_APPEND_UPDATE         = 'append_update';
    public const TYPE_APPEND_WITHOUT_UPDATE = 'append_without_update';
    public const TYPE_DELETE                = 'delete';
    public const TYPE_COPY                  = 'copy';

    /** @var array<string, array<string, string|null>> caché de búsquedas: campo => valor => clave */
    private array $searchCache = [];

    /** @var array<string, RDatasetController|null> datasets de los addSearch (null = sin acceso) */
    private array $relatedDatasets = [];

    public function __construct(private RDatasetModel $model)
    {
    }

    /**
     * Columnas del archivo que corresponden a cada campo, comparando el
     * encabezado con el nombre y la etiqueta (sin mayúsculas ni acentos).
     *
     * @param list<string> $headers
     *
     * @return array<string, int> campo => índice de columna
     */
    public function suggestMapping(array $headers): array
    {
        $normalized = array_map(self::normalize(...), $headers);
        $mapping    = [];

        foreach ($this->keyableFields() as $name => $field) {
            foreach ([$name, (string) $field->getLabel()] as $candidate) {
                $index = array_search(self::normalize($candidate), $normalized, true);
                if ($index !== false && ! in_array($index, $mapping, true)) {
                    $mapping[$name] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * Campos que se pueden importar, con su etiqueta, para el paso de mapeo.
     * keyOnly: la llave autonumérica, que solo sirve para encontrar el
     * registro (no se escribe). unique: tiene is_unique (buena clave).
     *
     * @return list<array{name: string, label: string, required: bool, keyOnly: bool, unique: bool}>
     */
    public function describeFields(): array
    {
        $result     = [];
        $importable = $this->fields();
        foreach ($this->keyableFields() as $name => $field) {
            $rules    = (string) $field->getRules();
            $result[] = [
                'name'     => $name,
                'label'    => (string) $field->getLabel(),
                'required' => isset($importable[$name]) && in_array('required', explode('|', $rules), true),
                'keyOnly'  => ! isset($importable[$name]),
                'unique'   => $name === $this->model->primaryKey || preg_match('/(^|\|)is_unique(\||\[|$)/', $rules) === 1,
            ];
        }

        return $result;
    }

    /**
     * @param list<list<string>> $rows
     * @param array<string, int> $mapping campo => índice de columna
     * @param string             $type    modo de importación (RTableModel::IMPORT_TYPES)
     * @param list<string>       $keys    campos que identifican al registro (modos que buscan)
     *
     * @return array{ok: bool, total: int, imported: int, inserted: int, updated: int, deleted: int, skipped: int, errors: list<array{row: int, field: string, message: string}>}
     */
    public function run(array $rows, array $mapping, string $mode, string $type = self::TYPE_APPEND, array $keys = []): array
    {
        $fields  = $this->fields();
        $keyable = $this->keyableFields();
        $mapping = array_filter($mapping, static fn ($i, $f) => isset($keyable[$f]) && is_int($i) && $i >= 0, ARRAY_FILTER_USE_BOTH);
        $total   = count($rows);

        $general = $this->checkType($type, $mapping, $keys);
        if ($general !== null) {
            return $this->report(false, $total, [['row' => 0, 'field' => 'general_error', 'message' => $general]]);
        }
        $keys = $this->needsKeys($type) ? $this->effectiveKeys($mapping, $keys) : [];

        // 1. Revisar todas las filas sin guardar. En copy se vacía primero, dentro
        //    de una transacción que se deshace, para validar contra la tabla vacía.
        $check = $this->process($rows, $mapping, $fields, $type, $keys, false);
        if ($mode !== self::MODE_IMPORT || $check['errors'] !== []) {
            return $this->report($check['errors'] === [], $total, $check['errors'], $check['counts'], false);
        }

        // 2. Guardar todo en una transacción: o todo o nada.
        $result = $this->process($rows, $mapping, $fields, $type, $keys, true);

        return $this->report($result['errors'] === [], $total, $result['errors'], $result['counts'], $result['errors'] === []);
    }

    /** Modos que necesitan campos clave para encontrar el registro de cada fila. */
    public function needsKeys(string $type): bool
    {
        return in_array($type, [self::TYPE_UPDATE, self::TYPE_APPEND_UPDATE, self::TYPE_APPEND_WITHOUT_UPDATE, self::TYPE_DELETE], true);
    }

    /**
     * Campos clave propuestos para el mapeo: la llave primaria si el archivo
     * la trae; si no, los campos con is_unique que vienen en el archivo.
     *
     * @param array<string, int> $mapping
     *
     * @return list<string>
     */
    public function suggestKeys(array $mapping): array
    {
        $pk = $this->model->primaryKey;
        if (isset($mapping[$pk])) {
            return [$pk];
        }
        foreach ($this->fields() as $name => $field) {
            if (isset($mapping[$name]) && preg_match('/(^|\|)is_unique(\||\[|$)/', (string) $field->getRules()) === 1) {
                return [$name];
            }
        }

        return [];
    }

    /** null si el modo se puede usar con esa relación de columnas; si no, el mensaje. */
    private function checkType(string $type, array $mapping, array $keys): ?string
    {
        if (! in_array($type, \Ragnos\Models\RTableModel::IMPORT_TYPES, true)) {
            return lang('Ragnos.Ragnos_import_bad_type', [$type]);
        }
        if (! in_array($type, $this->model->allowedImportTypes(), true)) {
            return lang('Ragnos.Ragnos_import_type_not_allowed', [lang('Ragnos.Ragnos_import_type_' . $type)]);
        }
        if (! $this->needsKeys($type)) {
            return null;
        }
        $effective = $this->effectiveKeys($mapping, $keys);
        if ($effective === []) {
            return lang('Ragnos.Ragnos_import_no_keys');
        }
        foreach ($effective as $key) {
            if (! isset($mapping[$key])) {
                return lang('Ragnos.Ragnos_import_key_unmapped', [$this->label($key)]);
            }
        }

        return null;
    }

    /** @return list<string> */
    private function effectiveKeys(array $mapping, array $keys): array
    {
        $keyable = $this->keyableFields();
        $keys    = array_values(array_unique(array_filter(array_map('strval', $keys), static fn ($k) => isset($keyable[$k]))));

        return $keys !== [] ? $keys : $this->suggestKeys($mapping);
    }

    /**
     * Recorre las filas: decide qué hacer con cada una según el modo, la
     * valida y, con $save, la guarda. Sin $save, copy deshace lo que vació.
     *
     * @return array{errors: list<array{row: int, field: string, message: string}>, counts: array<string, int>}
     */
    private function process(array $rows, array $mapping, array $fields, string $type, array $keys, bool $save): array
    {
        $errors     = [];
        $counts     = ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => 0];
        $db         = $this->model->db;
        $controller = $this->model->controller;
        $inTx       = $save || $type === self::TYPE_COPY;
        $seen       = [];
        $rowNumber  = 0;

        if ($inTx) {
            $db->transBegin();
        }

        try {
            if ($type === self::TYPE_COPY) {
                foreach ($controller->_visibleKeys() as $id) {
                    $this->model->errors = [];
                    if (! $this->model->performDelete($id)) {
                        $errors[] = ['row' => 0, 'field' => 'general_error', 'message' => lang('Ragnos.Ragnos_import_copy_failed', [$id, $this->model->errors['general_error'] ?? ''])];
                        break;
                    }
                    $counts['deleted']++;
                }
            }

            foreach ($errors === [] ? $rows : [] as $i => $row) {
                $rowNumber = $i + 2; // fila 1 = encabezados
                // ¿Qué registro es? Solo en los modos que buscan.
                $id = null;
                if ($keys !== []) {
                    [$id, $keyError] = $this->findRecord($row, $mapping, $keys, $seen);
                    if ($keyError !== null) {
                        $errors[] = ['row' => $rowNumber, 'field' => $keyError[0], 'message' => $keyError[1]];
                        if ($save) {
                            break;
                        }
                        continue;
                    }
                }

                $action    = $this->actionFor($type, $id);
                $rowErrors = [];
                if ($action === 'skip') {
                    $counts['skipped']++;
                    continue;
                }
                if ($action === 'insert') {
                    [$values, $rowErrors] = $this->rowValues($row, $mapping, $fields, true);
                    $rowErrors += $this->model->importRecord($values, $save && $rowErrors === []);
                } elseif ($action === 'update') {
                    [$changes, $rowErrors] = $this->rowValues($row, $mapping, $fields, false);
                    $rowErrors += $this->model->importUpdateRecord($id, $changes, $save && $rowErrors === []);
                } elseif ($save) { // delete
                    $this->model->errors = [];
                    if (! $this->model->performDelete($id)) {
                        $rowErrors['general_error'] = $this->model->errors['general_error'] ?? lang('Ragnos.Ragnos_import_rolled_back');
                    }
                }

                foreach ($rowErrors as $field => $message) {
                    $errors[] = ['row' => $rowNumber, 'field' => (string) $field, 'message' => (string) $message];
                }
                if ($rowErrors !== []) {
                    if ($save) {
                        break; // al guardar, el primer error deshace todo
                    }
                    continue;
                }
                $counts[['insert' => 'inserted', 'update' => 'updated', 'delete' => 'deleted'][$action]]++;
            }
        } catch (Throwable $e) {
            $errors[] = ['row' => $rowNumber, 'field' => 'general_error', 'message' => $e->getMessage()];
        }

        if ($inTx) {
            if (! $save || $errors !== [] || ! $db->transStatus()) {
                $db->transRollback();
                if ($save && $errors === []) {
                    $errors[] = ['row' => 0, 'field' => 'general_error', 'message' => lang('Ragnos.Ragnos_import_rolled_back')];
                }
            } else {
                $db->transCommit();
                \Ragnos\Cache\ResultCache::noteWrite();
            }
        }

        return ['errors' => $errors, 'counts' => $counts];
    }

    /** insert, update, delete o skip, según el modo y si la fila ya existe. */
    private function actionFor(string $type, ?string $id): string
    {
        $exists = $id !== null;

        return match ($type) {
            self::TYPE_UPDATE                => $exists ? 'update' : 'skip',
            self::TYPE_APPEND_UPDATE         => $exists ? 'update' : 'insert',
            self::TYPE_APPEND_WITHOUT_UPDATE => $exists ? 'skip' : 'insert',
            self::TYPE_DELETE                => $exists ? 'delete' : 'skip',
            default                          => 'insert', // append, copy
        };
    }

    /**
     * Busca, entre lo que el usuario ve, el registro de la fila por sus campos
     * clave (un addSearch se resuelve antes: puede venir por su texto).
     *
     * @param array<string, true> $seen claves ya vistas en el archivo
     *
     * @return array{0: string|null, 1: array{0: string, 1: string}|null} [id, [campo, error]]
     */
    private function findRecord(array $row, array $mapping, array $keys, array &$seen): array
    {
        $keyable = $this->keyableFields();
        $where   = [];
        foreach ($keys as $key) {
            $raw = trim((string) ($row[$mapping[$key]] ?? ''));
            if ($raw === '') {
                return [null, [$key, lang('Ragnos.Ragnos_import_key_empty', [$this->label($key)])]];
            }
            try {
                $where[$key] = (string) $this->convert($keyable[$key], $raw);
            } catch (ImportValueException $e) {
                return [null, [$key, $e->getMessage()]];
            }
        }

        $signature = json_encode(array_values($where));
        if (isset($seen[$signature])) {
            return [null, [implode(', ', $keys), lang('Ragnos.Ragnos_import_key_repeated', [$seen[$signature]])]];
        }

        $found = $this->model->controller->_visibleKeys($where, 2);
        $seen[$signature] = implode(' / ', $where);

        return match (count($found)) {
            0       => [null, null],
            1       => [$found[0], null],
            default => [null, [implode(', ', $keys), lang('Ragnos.Ragnos_import_key_ambiguous')]],
        };
    }

    /** @param array<array{row: int, field: string, message: string}> $errors */
    private function report(bool $ok, int $total, array $errors, array $counts = [], bool $saved = false): array
    {
        $counts += ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'skipped' => 0];

        return [
            'ok'       => $ok,
            'total'    => $total,
            'imported' => $saved ? $counts['inserted'] + $counts['updated'] : 0,
            'inserted' => $counts['inserted'],
            'updated'  => $counts['updated'],
            'deleted'  => $counts['deleted'],
            'skipped'  => $counts['skipped'],
            'saved'    => $saved,
            'errors'   => $errors,
        ];
    }

    /**
     * Valores de una fila, ya convertidos al formato que espera cada campo.
     *
     * @param list<string>          $row
     * @param array<string, int>    $mapping
     * @param array<string, RField> $fields
     * @param bool                  $withDefaults false al actualizar: solo las columnas del archivo
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function rowValues(array $row, array $mapping, array $fields, bool $withDefaults = true): array
    {
        $values = [];
        $errors = [];

        foreach ($fields as $name => $field) {
            $default = $field->getDefault();
            $raw     = isset($mapping[$name]) ? trim((string) ($row[$mapping[$name]] ?? '')) : '';
            if ($withDefaults && $raw === '' && $default !== null && $default !== '') {
                // Al dar de alta, una celda vacía o una columna que no viene
                // toma el valor por defecto del campo. Al actualizar, no: solo
                // cambian las columnas del archivo.
                $values[$name] = $default;
            } elseif (isset($mapping[$name])) {
                try {
                    $values[$name] = $this->convert($field, $raw);
                } catch (ImportValueException $e) {
                    $errors[$name] = $e->getMessage();
                    $values[$name] = $raw;
                }
            }
        }

        return [$values, $errors];
    }

    private function convert(RField $field, string $raw): mixed
    {
        if ($raw === '') {
            return '';
        }

        if ($field instanceof RSearchField) {
            return $this->resolveSearch($field, $raw);
        }
        if ($field instanceof RSwitchField) {
            $on  = ['1', 'si', 'sí', 's', 'sim', 'yes', 'y', 'true', 'verdadero', 'verdadeiro', 'x', (string) $field->getOnValue()];
            $off = ['0', 'no', 'n', 'não', 'nao', 'false', 'falso', (string) $field->getOffValue()];
            $key = mb_strtolower($raw);
            if (in_array($key, array_map('mb_strtolower', $on), true)) {
                return $field->getOnValue();
            }
            if (in_array($key, array_map('mb_strtolower', $off), true)) {
                return $field->getOffValue();
            }
            throw new ImportValueException(lang('Ragnos.Ragnos_import_bad_switch', [$raw]));
        }

        $type = $field->getType();
        if ($type === 'dropdown') {
            return $this->optionKey($field->getOptions(), $raw);
        }
        if ($type === 'multiselect') {
            $keys = [];
            foreach (preg_split('/\s*[,;]\s*/', $raw) ?: [] as $part) {
                if ($part !== '') {
                    $keys[] = $this->optionKey($field->getOptions(), $part);
                }
            }

            return implode(',', $keys);
        }
        if ($type === 'date' || $type === 'datetime') {
            return self::isoDate($raw);
        }
        if (in_array('money', explode('|', (string) $field->getRules()), true)) {
            return self::plainNumber($raw);
        }

        return $raw;
    }

    /** Clave de una opción a partir de su clave o de su etiqueta. @param array<string|int, string> $options */
    private function optionKey(array $options, string $raw): string
    {
        foreach ($options as $key => $label) {
            if ((string) $key === $raw) {
                return (string) $key;
            }
        }
        foreach ($options as $key => $label) {
            if (self::normalize((string) $label) === self::normalize($raw) || self::normalize((string) $key) === self::normalize($raw)) {
                return (string) $key;
            }
        }

        return $raw; // la regla in_list (si la hay) lo reportará
    }

    /**
     * Clave del registro relacionado: el valor tal cual si es una clave
     * existente, o el registro cuya descripción (primer campo de la grilla del
     * otro dataset) coincide.
     */
    private function resolveSearch(RSearchField $field, string $raw): string
    {
        $name = $field->getFieldName();
        if (array_key_exists($raw, $this->searchCache[$name] ?? [])) {
            $key = $this->searchCache[$name][$raw];
        } else {
            $key = $this->lookup($field->getController(), $raw);
            $this->searchCache[$name][$raw] = $key;
        }

        if ($key === null) {
            throw new ImportValueException(lang('Ragnos.Ragnos_import_not_found', [$raw]));
        }
        if ($key === '') {
            throw new ImportValueException(lang('Ragnos.Ragnos_import_ambiguous', [$raw]));
        }

        return $key;
    }

    /** @return string|null clave; null = no existe; '' = varios coinciden */
    private function lookup(string $controller, string $raw): ?string
    {
        // El otro dataset, construido como lo vería el usuario: sin su permiso
        // de lectura no hay coincidencias, y solo cuentan los registros que
        // sus _filters() dejan ver (igual que la ventana de búsqueda del
        // formulario). Así un archivo no revela ni enlaza registros ocultos.
        if (! array_key_exists($controller, $this->relatedDatasets)) {
            $this->relatedDatasets[$controller] = RDatasetController::probeDataset(
                'App\\Controllers\\' . $controller,
                static fn (RDatasetController $c) => $c->isAllowed('read') ? $c : null,
            );
        }
        $dataset = $this->relatedDatasets[$controller];
        if ($dataset === null) {
            return null;
        }
        $other = $dataset->modelo;
        $other->completeFieldList();
        $db    = $other->db;
        $pk    = $other->primaryKey;
        $from  = $other->baseQuerySQL ? '(' . $other->baseQuerySQL . ') ' . $db->escapeIdentifiers('ragnos_import_src') : $db->escapeIdentifiers($other->table);
        $pkCol = $db->escapeIdentifiers($pk);

        // PostgreSQL no compara una clave numérica con texto ("Lucía" = 103 es
        // un error que aborta la transacción): ahí se compara como texto.
        $pkText = $db->getPlatform() === 'Postgre' ? "CAST({$pkCol} AS TEXT)" : $pkCol;
        $byKey  = $db->query("SELECT {$pkCol} AS k FROM {$from} WHERE {$pkText} = ?", [$raw]);
        if ($byKey !== false && $byKey->getRowArray() !== null) {
            return $dataset->_isRecordVisible($raw) ? $raw : null;
        }

        $display = $other->tablefields[0] ?? null;
        if ($display === null) {
            return null;
        }
        $query = (string) $other->fieldByName($display)->getQuery();
        $expr  = $query !== '' ? '(' . $query . ')' : $db->escapeIdentifiers($display);
        if ($other->baseQuerySQL && $query !== '') {
            return null;
        }

        $rows = $db->query("SELECT {$pkCol} AS k FROM {$from} WHERE UPPER({$expr}) = UPPER(?)", [$raw]);
        $keys = $rows === false ? [] : array_column($rows->getResultArray(), 'k');
        $keys = array_values(array_filter($keys, static fn ($k) => $dataset->_isRecordVisible($k)));

        return match (count($keys)) {
            0       => null,
            1       => (string) $keys[0],
            default => '',
        };
    }

    /** DD/MM/AAAA, DD-MM-AAAA o AAAA-MM-DD (con hora opcional) → ISO. */
    public static function isoDate(string $raw): string
    {
        if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$#', $raw, $m)) {
            $date = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);

            return isset($m[4]) && $m[4] !== '' ? sprintf('%s %02d:%02d:%02d', $date, $m[4], $m[5], $m[6] ?? 0) : $date;
        }

        return $raw;
    }

    /** "$1,234.50", "1.234,50", "R$ 1.234,50", "1 234" → "1234.50", "1234.50", "1234.50", "1234". */
    public static function plainNumber(string $raw): string
    {
        $value = preg_replace('/R\$|[\s$€£]|MXN|USD|BRL/u', '', $raw) ?? $raw;
        if (! preg_match('/^-?[\d.,]+$/', $value)) {
            return $raw;
        }
        $lastComma = strrpos($value, ',');
        $lastDot   = strrpos($value, '.');
        if ($lastComma !== false && $lastDot !== false) {
            $decimal = $lastComma > $lastDot ? ',' : '.';
            $value   = str_replace($decimal === ',' ? '.' : ',', '', $value);
            $value   = str_replace(',', '.', $value);
        } elseif ($lastComma !== false) {
            // 1,234 o 1,234,567 → miles; 12,5 → decimal
            $value = preg_match('/^-?\d{1,3}(,\d{3})+$/', $value) ? str_replace(',', '', $value) : str_replace(',', '.', $value);
        } elseif (substr_count($value, '.') > 1 || (preg_match('/R\$|BRL/', $raw) === 1 && preg_match('/^-?\d{1,3}\.\d{3}$/', $value) === 1)) {
            // 1.234.567 → miles; en reales, también R$ 1.234
            $value = preg_match('/^-?\d{1,3}(\.\d{3})+$/', $value) === 1 ? str_replace('.', '', $value) : $value;
        }

        return $value;
    }

    /**
     * Campos que pueden servir de clave: los importables y la llave primaria
     * (aunque sea autonumérica, para encontrar el registro por su número).
     *
     * @return array<string, RField>
     */
    private function keyableFields(): array
    {
        $result = $this->fields();
        $pk     = $this->model->primaryKey;
        if (! isset($result[$pk]) && isset($this->model->ofieldlist[$pk])) {
            $result[$pk] = $this->model->ofieldlist[$pk];
        }

        return $result;
    }

    private function label(string $name): string
    {
        $field = $this->model->ofieldlist[$name] ?? null;

        return $field !== null ? (string) $field->getLabel() : $name;
    }

    /** @return array<string, RField> */
    private function fields(): array
    {
        $result = [];
        foreach ($this->model->importableFields() as $name) {
            $result[$name] = $this->model->ofieldlist[$name];
        }

        return $result;
    }

    private static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return (string) preg_replace('/[^a-z0-9]/', '', $text);
    }
}
