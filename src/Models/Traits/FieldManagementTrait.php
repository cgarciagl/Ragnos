<?php

namespace Ragnos\Models\Traits;

use Ragnos\Models\Fields\RSimpleTextField;
use Ragnos\Models\Fields\RIdField;

trait FieldManagementTrait
{
    function realField($fieldName)
    {
        return $this->ofieldlist[$fieldName]->getFieldToShow();
    }
    function addFieldFromArray($fieldName, $array)
    {
        // Oracle: un campo declarado en MAYÚSCULAS ('MSRP') llega así en las filas.
        \Ragnos\Database\OCI8\Connection::rememberUpperName((string) $fieldName);
        $array    = $this->normalizeFieldType($array);
        $type     = $array['type'];
        $classMap = [
            'switch'      => \Ragnos\Models\Fields\RSwitchField::class,
            'pillbox'     => \Ragnos\Models\Fields\RPillboxField::class,
            'fileupload'  => \Ragnos\Models\Fields\RFileUploadField::class,
            'imageupload' => \Ragnos\Models\Fields\RImageUploadField::class,
        ];

        if (array_key_exists($type, $classMap)) {
            $className                    = $classMap[$type];
            $this->ofieldlist[$fieldName] = new $className($fieldName);
        } else {
            // Default to SimpleTextField for 'text', 'password', 'date', etc.
            $this->ofieldlist[$fieldName] = new RSimpleTextField($fieldName);
        }

        $this->ofieldlist[$fieldName]->loadFromArray($array);
        $this->ofieldlist[$fieldName]->setDefaults();
        return $this->ofieldlist[$fieldName];
    }

    /**
     * Normaliza la clave 'type' de la configuración de un campo:
     * acepta el enum RFieldType (convirtiéndolo al tipo interno de Ragnos)
     * y traduce el tipo 'money' a la regla 'money', que es la que da formato de moneda.
     */
    private function normalizeFieldType(array $array): array
    {
        $type = $array['type'] ?? 'text';

        if ($type instanceof \Ragnos\Models\Fields\RFieldType) {
            $isMoney = ($type === \Ragnos\Models\Fields\RFieldType::MONEY);
            $type    = $type->fieldType();
        } else {
            $type    = trim((string) $type);
            $isMoney = ($type === 'money');
            if ($isMoney) {
                $type = 'text';
            } elseif (($case = \Ragnos\Models\Fields\RFieldType::tryFrom($type)) !== null) {
                // Los valores del enum escritos como texto ('select', 'image',
                // 'file', 'checkbox') valen lo mismo que el enum: antes 'select'
                // se mostraba como caja de texto en lugar de lista.
                $type = $case->fieldType();
            }
        }

        if ($isMoney) {
            $rules = array_filter(explode('|', (string) ($array['rules'] ?? '')));
            if (!in_array('money', $rules, true)) {
                $rules[] = 'money';
            }
            $array['rules'] = implode('|', $rules);
        }

        $array['type'] = $type;
        return $array;
    }

    function completeFieldList()
    {
        $this->fillEmptyTablefields();
        $this->fillFieldlist();
        $this->addIdFieldToFieldlist();
        $this->setDefaults();
        $campos = [];
        foreach ($this->ofieldlist as $k => $f) {
            $campos[] = $k;
        }
        $this->allowedFields = $campos;
    }

    private function fillEmptyTablefields()
    {
        if (!count($this->tablefields)) {
            foreach ($this->ofieldlist as $k => $f) {
                $this->tablefields[] = $k;
            }
        }
    }

    private function fillFieldlist()
    {
        foreach ($this->tablefields as $field) {
            if (!(isset($this->ofieldlist[$field]))) {
                $this->ofieldlist[$field] = new RSimpleTextField($field);
            }
        }
    }

    private function addIdFieldToFieldlist()
    {
        if (!(isset($this->ofieldlist[$this->primaryKey]))) {
            $this->ofieldlist[$this->primaryKey] = new RIdField(new RSimpleTextField($this->primaryKey));
        }
    }

    private function setDefaults()
    {
        foreach ($this->ofieldlist as $k => $fieldItem) {
            $fieldItem->setDefaults();
        }
    }
    public function fieldByName($fieldname)
    {
        if (isset($this->ofieldlist[$fieldname])) {
            return $this->ofieldlist[$fieldname];
        }
        throw new \Exception("Field '$fieldname' not found in the field list.");
    }

    /**
     * Texto de un campo tal como se ve en la grilla. Con $truncate = false se
     * devuelve completo (el reporte avanzado lo usa para agrupar: truncado a 30
     * caracteres, dos valores distintos con el mismo inicio caían en un grupo).
     */
    function textForTable($values, $fieldname, bool $truncate = true)
    {
        $datasetField = $this->fieldByName($fieldname);
        $value        = $values[$this->realField($fieldname)] ?? '';

        switch ($datasetField->getType()) {
            case 'multiselect':
                // Se guarda como claves separadas por coma ("WEB,TEL"); se
                // muestra con sus etiquetas ("Tienda en línea, Teléfono").
                $keys   = array_filter(array_map('trim', explode(',', (string) $value)), fn($v) => $v !== '');
                $values = array_map(fn($v) => $datasetField->getOptions()[$v] ?? $v, $keys);
                $value  = implode(', ', $values);
                break;
            case 'dropdown':
                $value = $datasetField->getOptions()[$value] ?? $value;
                break;
            case 'date':
                // Una fecha vacía o inválida se muestra vacía (antes salía 01/01/1970).
                $timestamp = ($value !== '' && $value !== null) ? strtotime((string) $value) : false;
                $value     = $timestamp !== false ? date('d/m/Y', $timestamp) : '';
                break;
            case 'switch':
                /** @var \Ragnos\Models\Fields\RSwitchField $datasetField */
                $value = ($datasetField->normalizeValue($value) == $datasetField->getOnValue()) ? '✅' : '❌';
                break;
        }

        //si el campo tiene la regla "money" se formatea el valor
        // (un valor vacío o no numérico se deja tal cual: moneyFormat() exige float)
        if (substr_count((string) $datasetField->getRules(), 'money') && is_numeric($value)) {
            $value = moneyFormat((float) $value);
        }

        $text = strip_tags((string) $value);
        if ($truncate) {
            helper('text');
            $text = character_limiter($text, 30, '...');
        }
        return removeNewLines($text);
    }
}