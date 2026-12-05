<?php

namespace Ragnos\Controllers;

class RagnosRules
{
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
