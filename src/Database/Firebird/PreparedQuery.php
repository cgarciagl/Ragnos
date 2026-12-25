<?php

namespace Ragnos\Database\Firebird;

use CodeIgniter\Database\BasePreparedQuery;
use CodeIgniter\Database\Exceptions\DatabaseException;
use PDO;
use PDOStatement;

/**
 * Consultas preparadas de Firebird con PDO. Igual que Connection, cada
 * ejecución fuera de una transacción corre en una transacción corta propia.
 *
 * @property PDOStatement|null $statement
 */
class PreparedQuery extends BasePreparedQuery
{
    private ?ResultSet $set = null;

    private string $sql = '';

    public function _prepare(string $sql, array $options = []): PreparedQuery
    {
        $sql = rtrim($sql, " ;\t\n\r");
        $this->sql = $sql;
        if (!$this->statement = $this->db->connID->prepare($sql)) {
            $this->errorCode   = 0;
            $this->errorString = 'Firebird: no se pudo preparar la consulta.';
            if ($this->db->DBDebug) {
                throw new DatabaseException($this->errorString);
            }
        }

        return $this;
    }

    public function _execute(array $data): bool
    {
        if (!isset($this->statement)) {
            throw new \BadMethodCallException('You must call prepare before trying to execute a prepared statement.');
        }

        /** @var PDO $pdo */
        $pdo = $this->db->connID;
        $own = !$pdo->inTransaction();
        try {
            if ($own) {
                $pdo->beginTransaction();
            }
            foreach (array_values($data) as $i => $value) {
                $type = match (true) {
                    is_int($value)  => PDO::PARAM_INT,
                    is_bool($value) => PDO::PARAM_BOOL,
                    $value === null => PDO::PARAM_NULL,
                    default         => PDO::PARAM_STR,
                };
                $this->statement->bindValue($i + 1, $value, $type);
            }
            $this->statement->execute();
            $this->set = ResultSet::fromStatement($this->statement, $this->sql, $this->db->fullColumnName(...));
            if ($own) {
                $pdo->commit();
            }

            return true;
        } catch (\PDOException $e) {
            if ($own && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->errorCode   = (int) ($e->errorInfo[1] ?? 0);
            $this->errorString = Connection::cleanMessage($e->getMessage());
            if ($this->db->DBDebug) {
                throw new DatabaseException($this->errorString, $this->errorCode, $e);
            }

            return false;
        }
    }

    public function _getResult()
    {
        return $this->set ?? new ResultSet();
    }

    protected function _close(): bool
    {
        $this->statement = null;

        return true;
    }
}
