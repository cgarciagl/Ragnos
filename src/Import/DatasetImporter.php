<?php

declare(strict_types=1);

namespace Ragnos\Import;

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

    /** @var array<string, array<string, string|null>> caché de búsquedas: campo => valor => clave */
    private array $searchCache = [];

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

        foreach ($this->fields() as $name => $field) {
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
     *
     * @return list<array{name: string, label: string, required: bool}>
     */
    public function describeFields(): array
    {
        $result = [];
        foreach ($this->fields() as $name => $field) {
            $result[] = [
                'name'     => $name,
                'label'    => (string) $field->getLabel(),
                'required' => in_array('required', explode('|', (string) $field->getRules()), true),
            ];
        }

        return $result;
    }

    /**
     * @param list<list<string>> $rows
     * @param array<string, int> $mapping campo => índice de columna
     *
     * @return array{ok: bool, total: int, imported: int, errors: list<array{row: int, field: string, message: string}>}
     */
    public function run(array $rows, array $mapping, string $mode): array
    {
        $fields  = $this->fields();
        $mapping = array_filter($mapping, static fn ($i, $f) => isset($fields[$f]) && is_int($i) && $i >= 0, ARRAY_FILTER_USE_BOTH);
        $errors  = [];
        $prepared = [];

        // 1. Validar todas las filas sin guardar.
        foreach ($rows as $i => $row) {
            $rowNumber = $i + 2; // fila 1 = encabezados
            [$values, $conversionErrors] = $this->rowValues($row, $mapping, $fields);
            $rowErrors = $conversionErrors + $this->model->importRecord($values, false);
            foreach ($rowErrors as $field => $message) {
                $errors[] = ['row' => $rowNumber, 'field' => (string) $field, 'message' => (string) $message];
            }
            $prepared[$rowNumber] = $values;
        }

        if ($mode !== self::MODE_IMPORT || $errors !== []) {
            return ['ok' => $errors === [], 'total' => count($rows), 'imported' => 0, 'errors' => $errors];
        }

        // 2. Guardar todas en una transacción.
        $db = $this->model->db;
        $db->transBegin();
        $imported = 0;
        try {
            foreach ($prepared as $rowNumber => $values) {
                $rowErrors = $this->model->importRecord($values, true);
                if ($rowErrors !== []) {
                    foreach ($rowErrors as $field => $message) {
                        $errors[] = ['row' => $rowNumber, 'field' => (string) $field, 'message' => (string) $message];
                    }
                    break;
                }
                $imported++;
            }
        } catch (Throwable $e) {
            $errors[] = ['row' => $rowNumber ?? 0, 'field' => 'general_error', 'message' => $e->getMessage()];
        }

        if ($errors !== [] || ! $db->transStatus()) {
            $db->transRollback();
            if ($errors === []) {
                $errors[] = ['row' => 0, 'field' => 'general_error', 'message' => lang('Ragnos.Ragnos_import_rolled_back')];
            }

            return ['ok' => false, 'total' => count($rows), 'imported' => 0, 'errors' => $errors];
        }

        $db->transCommit();

        return ['ok' => true, 'total' => count($rows), 'imported' => $imported, 'errors' => []];
    }

    /**
     * Valores de una fila, ya convertidos al formato que espera cada campo.
     *
     * @param list<string>          $row
     * @param array<string, int>    $mapping
     * @param array<string, RField> $fields
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function rowValues(array $row, array $mapping, array $fields): array
    {
        $values = [];
        $errors = [];

        foreach ($fields as $name => $field) {
            $default = $field->getDefault();
            $raw     = isset($mapping[$name]) ? trim((string) ($row[$mapping[$name]] ?? '')) : '';
            if ($raw === '' && $default !== null && $default !== '') {
                // Celda vacía o columna que no viene: el valor por defecto del campo.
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
            $on  = ['1', 'si', 'sí', 's', 'yes', 'y', 'true', 'verdadero', 'x', (string) $field->getOnValue()];
            $off = ['0', 'no', 'n', 'false', 'falso', (string) $field->getOffValue()];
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
        helper('ragnos');
        $other = importModelFromController($controller);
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
            return $raw;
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

    /** "$1,234.50", "1.234,50", "1 234" → "1234.50", "1234.50", "1234". */
    public static function plainNumber(string $raw): string
    {
        $value = preg_replace('/[\s$€£]|MXN|USD/u', '', $raw) ?? $raw;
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
        }

        return $value;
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
