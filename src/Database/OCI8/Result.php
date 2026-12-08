<?php

namespace Ragnos\Database\OCI8;

use CodeIgniter\Database\OCI8\Result as BaseOCI8Result;
use CodeIgniter\Entity\Entity;
use stdClass;

/**
 * Resultados de Oracle con las claves y valores que espera Ragnos:
 *
 * - Claves todas en MAYÚSCULAS → minúsculas (TOTAL → total); las demás,
 *   tal cual (customerNumber). Ver Connection::ragnosName().
 * - Columnas NULL presentes en la fila (como en los otros motores).
 * - CLOB como texto, no como objeto OCILob.
 * - Números como texto con el cero inicial: Oracle entrega 0.5 como ".5".
 */
class Result extends BaseOCI8Result
{
    /** @var list<array{0: string, 1: bool}>|null [clave para Ragnos, ¿es NUMBER?] por columna */
    private ?array $columns = null;

    /** @return list<array{0: string, 1: bool}> */
    private function columns(): array
    {
        if ($this->columns !== null) {
            return $this->columns;
        }

        $this->columns = [];
        $count         = oci_num_fields($this->resultID);
        for ($i = 1; $i <= $count; $i++) {
            $this->columns[] = [
                Connection::ragnosName((string) oci_field_name($this->resultID, $i)),
                oci_field_type($this->resultID, $i) === 'NUMBER',
            ];
        }

        return $this->columns;
    }

    public function getFieldNames(): array
    {
        return array_map(static fn (array $c): string => $c[0], $this->columns());
    }

    public function getFieldData(): array
    {
        $data = parent::getFieldData();
        foreach ($data as $i => $field) {
            $field->name = Connection::ragnosName((string) $field->name);
            if ($field->type === 'NUMBER') {
                // NUMBER(p,s): el generador distingue enteros, decimales y NUMBER(1).
                $precision = (int) oci_field_precision($this->resultID, $i + 1);
                $scale     = (int) oci_field_scale($this->resultID, $i + 1);
                $field->max_length = $precision > 0 ? $precision : $field->max_length;
                $field->scale      = $precision > 0 && $scale >= 0 ? $scale : null;
            }
        }

        return $data;
    }

    /** @return array<string, mixed>|false */
    protected function fetchAssoc()
    {
        $raw = oci_fetch_array($this->resultID, OCI_NUM | OCI_RETURN_NULLS | OCI_RETURN_LOBS);
        if ($raw === false) {
            return false;
        }

        $row = [];
        foreach ($this->columns() as $i => [$key, $isNumber]) {
            $value = $raw[$i] ?? null;
            if ($isNumber && is_string($value)) {
                $value = self::fixNumber($value);
            }
            $row[$key] = $value;
        }

        return $row;
    }

    protected function fetchObject(string $className = stdClass::class)
    {
        $row = $this->fetchAssoc();
        if ($row === false) {
            return false;
        }
        if ($className === stdClass::class || $className === 'stdClass') {
            return (object) $row;
        }
        if (is_subclass_of($className, Entity::class)) {
            return (new $className())->injectRawData($row);
        }

        $instance = new $className();
        foreach ($row as $key => $value) {
            $instance->{$key} = $value;
        }

        return $instance;
    }

    /** ".5" → "0.5", "-.5" → "-0.5"; lo demás, igual. */
    public static function fixNumber(string $value): string
    {
        if ($value === '' || ($value[0] !== '.' && !str_starts_with($value, '-.'))) {
            return $value;
        }

        return $value[0] === '-' ? '-0' . substr($value, 1) : '0' . $value;
    }
}
