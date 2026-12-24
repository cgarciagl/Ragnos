<?php

namespace Ragnos\Controllers;

class RagnosRules
{
    /**
     * Unicidad de un campo sin armar la regla como cadena con datos de la
     * petición. $params son identificadores del programador:
     * "tabla.columna,llavePrimaria". El id del registro actual (para no
     * compararlo consigo mismo) lo manda el cliente en Ragnos_value_ant_<pk>,
     * pero aquí se LIGA como parámetro en la consulta (where), nunca se
     * interpola en la cadena de la regla: así ningún dato de la petición puede
     * inyectar una regla nueva (antes se lograba ejecución de código) y una
     * llave de texto con caracteres especiales tampoco rompe la comprobación.
     *
     * Mensaje: Validation.is_unique_Ragnos (usa la etiqueta {field}).
     */
    public function is_unique_Ragnos($value, $params = null, $data = [], &$error = null, $field = null): bool
    {
        [$tableField, $pk] = array_pad(explode(',', (string) $params), 2, '');
        // La columna va tras el último punto: la tabla puede ser "esquema.tabla".
        $dot = strrpos((string) $tableField, '.');
        if ($dot === false || $dot === 0) {
            return true;
        }
        if (is_array($value) || is_object($value)) {
            return false;
        }
        $table  = substr($tableField, 0, $dot);
        $column = substr($tableField, $dot + 1);

        $builder = db_connect()->table($table)->where($column, $value);

        // La llave anterior se compara ligada como parámetro, no en la cadena.
        $ignore = oldValue($pk);
        if ($pk !== '' && $ignore !== null && $ignore !== '') {
            $builder->where($pk . ' !=', $ignore);
        }

        return $builder->countAllResults() === 0;
    }

    public function readonly_Ragnos($value, $params, $data, &$error = null)
    {
        $isChanged = fieldHasChanged($params);
        if ($isChanged) {
            $error = lang('Ragnos.form_validation_readonly_Ragnos');
            return FALSE;
        }
        return TRUE;
    }

    /**
     * Fecha real en formato ISO: AAAA-MM-DD, con hora opcional (HH:MM o
     * HH:MM:SS, separada por espacio o T). Es la regla que Ragnos agrega a los
     * campos date/datetime. A diferencia de valid_date sin formato, rechaza
     * días que no existen (2024-02-30), que PostgreSQL rechaza, MySQL sin modo
     * estricto guarda como 0000-00-00 y SQLite guarda tal cual.
     */
    public function valid_date_Ragnos($value): bool
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $value, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && (!isset($m[4]) || ((int) $m[4] < 24 && (int) $m[5] < 60 && (int) ($m[6] ?? 0) < 60))) {
            return true;
        }
        // Mensaje: Validation.valid_date_Ragnos (app/Language/es|en/Validation.php).
        return false;
    }
}
