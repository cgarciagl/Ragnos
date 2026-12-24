<?php

namespace Tests\Ragnos\Database;

use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Ragnos\Database\DbErrorMessage;

/**
 * Mensajes reales de los tres motores (MySQL/MariaDB, PostgreSQL con
 * SQLSTATE y sin él, SQLite) y el tipo de error que se reconoce.
 */
final class DbErrorMessageTest extends CIUnitTestCase
{
    public static function samples(): array
    {
        $d = DbErrorMessage::DELETE;
        $s = DbErrorMessage::SAVE;

        return [
            'mysql fk borrar'    => [1451, 'Cannot delete or update a parent row: a foreign key constraint fails (`ragnos`.`orders`, ...)', $d, 'referenced'],
            'mysql fk alta'      => [1452, 'Cannot add or update a child row: a foreign key constraint fails', $s, 'missing_ref'],
            'mysql duplicado'    => [1062, "Duplicate entry 'x' for key 'nombre'", $s, 'unique'],
            'mysql nulo'         => [1048, "Column 'nombre' cannot be null", $s, 'not_null'],
            'mysql largo'        => [1406, "Data too long for column 'checkNumber' at row 1", $s, 'too_long'],
            'mysql rango'        => [1264, "Out of range value for column 'amount' at row 1", $s, 'range'],
            'mysql fecha'        => [1292, "Incorrect date value: 'mañana' for column 'paymentDate'", $s, 'format'],
            'pg fk borrar'       => ['', 'ERROR:  23503: update or delete on table "customers" violates foreign key constraint "orders_ibfk_1" on table "orders" DETAIL:  Key ("customerNumber")=(103) is still referenced from table "orders".', $d, 'referenced'],
            'pg fk alta'         => ['', 'ERROR:  insert or update on table "payments" violates foreign key constraint "payments_ibfk_1" DETAIL:  Key ("customerNumber")=(99999) is not present in table "customers".', $s, 'missing_ref'],
            'pg fk español'      => ['', 'ERROR:  23503: inserción o actualización en la tabla «payments» viola la llave foránea «payments_ibfk_1»', $s, 'missing_ref'],
            'pg duplicado'       => ['', 'ERROR:  23505: duplicate key value violates unique constraint "x"', $s, 'unique'],
            'pg nulo'            => ['', 'ERROR:  null value in column "nombre" of relation "t" violates not-null constraint', $s, 'not_null'],
            'pg largo'           => ['', 'ERROR:  22001: value too long for type character varying(50)', $s, 'too_long'],
            'pg rango'           => ['', 'ERROR:  numeric field overflow DETAIL:  A field with precision 10, scale 2 must round to an absolute value less than 10^8.', $s, 'range'],
            'pg fecha'           => ['', 'ERROR:  22008: date/time field value out of range: "2024-02-30"', $s, 'format'],
            'pg sintaxis'        => ['', 'ERROR:  invalid input syntax for type date: "mañana"', $s, 'format'],
            'pg check'           => ['', 'ERROR:  23514: new row for relation "t" violates check constraint "c"', $s, 'check'],
            'sqlite fk borrar'   => [19, 'FOREIGN KEY constraint failed', $d, 'referenced'],
            'sqlite fk alta'     => [19, 'FOREIGN KEY constraint failed', $s, 'missing_ref'],
            'sqlite duplicado'   => [19, 'UNIQUE constraint failed: t.nombre', $s, 'unique'],
            'sqlite nulo'        => [19, 'NOT NULL constraint failed: t.nombre', $s, 'not_null'],
            'sqlite check'       => [19, 'CHECK constraint failed: precio > 0', $s, 'check'],
            'mysql interbloqueo' => [1213, 'Deadlock found when trying to get lock; try restarting transaction', $s, 'busy'],
            'mysql espera'       => [1205, 'Lock wait timeout exceeded; try restarting transaction', $s, 'busy'],
            'pg interbloqueo'    => ['', 'ERROR:  40P01: deadlock detected DETAIL:  Process 1 waits for ShareLock', $s, 'busy'],
            'sqlite ocupada'     => [5, 'database is locked', $s, 'busy'],
            'oracle interbloqueo' => [60, 'ORA-00060: deadlock detected while waiting for resource', $s, 'busy'],
            'firebird choque'    => [-913, 'deadlock update conflicts with concurrent update', $s, 'busy'],
            'sqlsrv interbloqueo' => ['40001/1205', 'Transaction was deadlocked on lock resources and has been chosen as the deadlock victim.', $s, 'busy'],
            'valor 40001'        => [1062, "Duplicate entry '40001' for key 'PRIMARY'", $s, 'unique'],
            'desconocido'        => [0, 'algo raro', $s, null],
        ];
    }

    #[DataProvider('samples')]
    public function testClasifica(int|string $code, string $message, string $operation, ?string $expected): void
    {
        $this->assertSame($expected, DbErrorMessage::classify(['code' => $code, 'message' => $message], $operation));
    }

    public function testSinCoincidenciaUsaElMensajeGenerico(): void
    {
        $this->assertSame('No se pudo.', DbErrorMessage::friendly(['code' => 0, 'message' => ''], DbErrorMessage::SAVE, 'No se pudo.'));
    }
}
