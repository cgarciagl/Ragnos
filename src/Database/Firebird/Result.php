<?php

namespace Ragnos\Database\Firebird;

use CodeIgniter\Database\BaseResult;
use CodeIgniter\Entity\Entity;
use PDO;
use stdClass;

/**
 * Resultados de Firebird con las claves que espera Ragnos: una clave toda
 * en MAYÚSCULAS (TOTAL, USU_LOGIN) llega en minúsculas; las demás
 * (customerNumber), tal cual. Ver Connection::ragnosName().
 *
 * @property ResultSet $resultID
 */
class Result extends BaseResult
{
    /** @var list<string>|null */
    private ?array $keys = null;

    /** @return list<string> */
    private function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }

        $this->keys = [];
        $seen       = [];
        foreach ($this->resultID->columns as $i => $column) {
            $key = Connection::ragnosName($column['name']);
            // Dos columnas con el mismo nombre (SELECT a.id, b.id): la última gana, como en los otros motores.
            $seen[$key]   = $i;
            $this->keys[] = $key;
        }

        return $this->keys;
    }

    public function getFieldCount(): int
    {
        return count($this->resultID->columns);
    }

    public function getFieldNames(): array
    {
        return $this->keys();
    }

    /**
     * Tipo aproximado de cada columna: pdo_firebird no informa el tipo SQL.
     * Enteros y booleanos se reconocen; un texto con decimales ("precision")
     * es NUMERIC; un BLOB de texto trae precision negativa.
     */
    public function getFieldData(): array
    {
        $retVal = [];
        foreach ($this->resultID->columns as $i => $column) {
            $field             = new stdClass();
            $field->name       = $this->keys()[$i];
            $field->max_length = $column['len'];
            $field->length     = $column['len'];
            $field->scale      = null;

            if ($column['pdo_type'] === PDO::PARAM_BOOL) {
                $field->type = 'BOOLEAN';
            } elseif ($column['pdo_type'] === PDO::PARAM_INT) {
                $field->type = $column['len'] <= 2 ? 'SMALLINT' : ($column['len'] <= 4 ? 'INTEGER' : 'BIGINT');
            } elseif ($column['precision'] > 0) {
                $field->type  = 'NUMERIC';
                $field->scale = $column['precision'];
            } elseif ($column['precision'] < 0) {
                $field->type = 'BLOB SUB_TYPE TEXT';
            } else {
                $field->type = $this->guessType($i, $column['len']);
            }
            $field->type_name = $field->type;
            $retVal[]         = $field;
        }

        return $retVal;
    }

    /** Fecha, fecha y hora o texto, según los valores de la columna. */
    private function guessType(int $index, int $length): string
    {
        foreach ($this->resultID->rows as $row) {
            $value = $row[$index] ?? null;
            if ($value === null) {
                continue;
            }
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                return 'DATE';
            }
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?/', $value) === 1) {
                return 'TIMESTAMP';
            }
            if (is_float($value) || (is_string($value) && $length === 8 && is_numeric($value))) {
                return 'DOUBLE PRECISION';
            }

            return 'VARCHAR';
        }

        return 'VARCHAR';
    }

    public function freeResult()
    {
        $this->resultID = new ResultSet();
    }

    public function dataSeek(int $n = 0)
    {
        $this->resultID->position = max(0, $n);

        return $n < count($this->resultID->rows);
    }

    /** @return array<string, mixed>|false */
    protected function fetchAssoc()
    {
        $set = $this->resultID;
        if (!isset($set->rows[$set->position])) {
            return false;
        }
        $raw = $set->rows[$set->position++];

        $row = [];
        foreach ($this->keys() as $i => $key) {
            $row[$key] = $raw[$i] ?? null;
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

    public function getNumRows(): int
    {
        return count($this->resultID->rows);
    }
}
