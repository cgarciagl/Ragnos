<?php

namespace Ragnos\Database;

use CodeIgniter\Database\ConnectionInterface;

/**
 * Traduce los errores de la base de datos a un mensaje para el usuario, igual
 * en MySQL/MariaDB, PostgreSQL y SQLite.
 *
 * Dentro de una transacción, CodeIgniter no lanza excepción cuando una
 * consulta falla: devuelve false. Ragnos mostraba entonces "No se pudo
 * insertar el registro." sin decir por qué. Con esta clase, una llave foránea,
 * un valor duplicado o un dato demasiado largo dan el mismo mensaje claro en
 * los tres motores. Lo que no se reconoce conserva el mensaje genérico.
 *
 * Se reconoce por código (MySQL), por SQLSTATE (PostgreSQL, ver prepare()),
 * por el código ORA-NNNNN (Oracle) y por el texto en inglés del motor
 * (SQLite y PostgreSQL sin SQLSTATE).
 */
final class DbErrorMessage
{
    public const SAVE   = 'save';
    public const DELETE = 'delete';

    /**
     * En PostgreSQL pide errores detallados: el texto incluye el SQLSTATE
     * ("ERROR:  23503: ..."), que no cambia con el idioma del servidor.
     * Devuelve la verbosidad anterior para restore(), o null si no aplica.
     */
    public static function prepare(ConnectionInterface $db): ?int
    {
        if ($db->getPlatform() !== 'Postgre' || !function_exists('pg_set_error_verbosity')) {
            return null;
        }
        try {
            if ($db->connID === false) {
                $db->initialize();
            }
            return pg_set_error_verbosity($db->connID, PGSQL_ERRORS_VERBOSE);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function restore(ConnectionInterface $db, ?int $previous): void
    {
        if ($previous === null) {
            return;
        }
        try {
            pg_set_error_verbosity($db->connID, $previous);
        } catch (\Throwable) {
            // Sin conexión no hay nada que restaurar.
        }
    }

    /**
     * Último error de la conexión: ['code' => ..., 'message' => ...].
     */
    public static function capture(ConnectionInterface $db): array
    {
        try {
            $error = $db->error();
        } catch (\Throwable) {
            $error = [];
        }

        return [
            'code'    => $error['code'] ?? 0,
            'message' => (string) ($error['message'] ?? ''),
        ];
    }

    /**
     * Mensaje para el usuario. $operation es SAVE (alta o edición) o DELETE.
     */
    public static function friendly(array $error, string $operation, string $fallback): string
    {
        $kind = self::classify($error, $operation);

        if ($kind === 'application') {
            // Oracle: RAISE_APPLICATION_ERROR(-20xxx, 'texto') de un trigger o
            // paquete PL/SQL. El texto lo escribió el sistema para el usuario.
            $text = self::applicationMessage((string) ($error['message'] ?? ''));
            if ($text !== '') {
                return $text;
            }
        }

        return match ($kind) {
            'referenced'  => $operation === self::DELETE
                ? lang('Ragnos.Ragnos_db_referenced_delete')
                : lang('Ragnos.Ragnos_db_referenced_key'),
            'missing_ref' => lang('Ragnos.Ragnos_db_missing_ref'),
            'unique'      => lang('Ragnos.Ragnos_db_unique'),
            'not_null'    => lang('Ragnos.Ragnos_db_not_null'),
            'too_long'    => lang('Ragnos.Ragnos_db_too_long'),
            'range'       => lang('Ragnos.Ragnos_db_range'),
            'format'      => lang('Ragnos.Ragnos_db_format'),
            'check'       => lang('Ragnos.Ragnos_db_check'),
            'busy'        => lang('Ragnos.Ragnos_db_busy'),
            default       => $fallback,
        };
    }

    /**
     * Texto de un RAISE_APPLICATION_ERROR: lo que sigue a "ORA-20xxx: ", sin
     * las líneas de la pila (ORA-06512: at ...).
     */
    public static function applicationMessage(string $message): string
    {
        if (preg_match('/\bORA-20\d{3}:\s*(.*?)(?=\s*(?:\bORA-\d{5}|$))/s', $message, $m) !== 1) {
            return '';
        }

        return trim($m[1]);
    }

    /**
     * Tipo de error, o null si no se reconoce.
     */
    public static function classify(array $error, string $operation = self::SAVE): ?string
    {
        $code    = (string) ($error['code'] ?? '');
        $message = (string) ($error['message'] ?? '');
        $lower   = strtolower($message);

        // Dos personas guardaban lo mismo y el motor canceló a una: interbloqueo,
        // espera agotada o base ocupada (SQLite). Va primero porque algunos
        // códigos se repiten entre motores con otro significado.
        if (in_array($code, ['1213', '1205', '1020', '-913', '40001/1205', 'HYT00/1222'], true)
            || preg_match('/:\s+(?:40P01|40001|55P03):\s|^\W*(?:\S+ )?ORA-(?:00060|00054|08177):/', $message) === 1
            || preg_match('/deadlock (?:found when|detected|victim)|update conflicts with concurrent update|lock conflict on no wait|database (?:table )?is locked/', $lower) === 1) {
            return 'busy';
        }

        // Oracle: el texto empieza con ORA-NNNNN, que no cambia con el idioma.
        if (preg_match('/\bORA-(\d{5})\b/', $message, $ora) === 1) {
            if (str_starts_with($ora[1], '20')) {
                return 'application';
            }
            $byOra = [
                '00001' => 'unique',
                '02292' => 'referenced',
                '02291' => 'missing_ref',
                '01400' => 'not_null',
                '01407' => 'not_null',
                '12899' => 'too_long',
                '01401' => 'too_long',
                '01438' => 'range',
                '01426' => 'range',
                '01722' => 'format',
                '01858' => 'format',
                '01861' => 'format',
                '01830' => 'format',
                '01839' => 'format',
                '01840' => 'format',
                '01841' => 'format',
                '01843' => 'format',
                '01847' => 'format',
                '02290' => 'check',
            ];
            if (isset($byOra[$ora[1]])) {
                return $byOra[$ora[1]];
            }
        }

        // SQLSTATE que PostgreSQL pone en el texto con prepare().
        $state = preg_match('/\b(23503|23505|23502|23514|22001|22003|22007|22008|22P02)\b/', $message, $m) ? $m[1] : '';

        // Firebird: códigos SQL negativos y mensajes en inglés de libfbclient.
        if (str_contains($lower, 'foreign key references are present')) {
            return 'referenced';
        }
        if (str_contains($lower, 'foreign key reference target does not exist')) {
            return 'missing_ref';
        }
        if ($code === '-530' || str_contains($lower, 'violation of foreign key constraint')) {
            return $operation === self::DELETE ? 'referenced' : 'missing_ref';
        }
        if ($code === '-803' || str_contains($lower, 'violation of primary or unique key constraint')) {
            return 'unique';
        }
        if (($code === '-625' || str_contains($lower, 'validation error for column')) && str_contains($lower, '*** null ***')) {
            return 'not_null';
        }
        if ($code === '-297' || str_contains($lower, 'operation violates check constraint')) {
            return 'check';
        }
        if ($code === '-303' || str_contains($lower, 'string right truncation')) {
            return str_contains($lower, 'string right truncation') ? 'too_long' : 'range';
        }
        if ($code === '-413' || str_contains($lower, 'conversion error from string')) {
            return 'format';
        }

        // SQL Server: CI4 entrega code como "SQLSTATE/código" (p. ej. "23000/2627", "23000/547").
        // En una excepción el código viene solo en el texto ("SQLSTATE: 22018, code: 245").
        $sqlsrvCode = str_contains($code, '/') ? substr($code, (int) strrpos($code, '/') + 1) : $code;
        if (preg_match('/SQLSTATE: \w+, code: (\d+)/', $message, $m) === 1) {
            $sqlsrvCode = $m[1];
        }
        if (in_array($sqlsrvCode, ['2627', '2601'], true)) {
            return 'unique';
        }
        if ($sqlsrvCode === '547') {
            if (str_contains($lower, 'check constraint')) {
                return 'check';
            }
            if (str_contains($lower, 'reference constraint') || str_contains($lower, 'delete statement conflicted')) {
                return 'referenced';
            }
            if (str_contains($lower, 'foreign key constraint')) {
                return $operation === self::DELETE ? 'referenced' : 'missing_ref';
            }

            return $operation === self::DELETE ? 'referenced' : 'missing_ref';
        }
        if ($sqlsrvCode === '515') {
            return 'not_null';
        }
        if (in_array($sqlsrvCode, ['8152', '2628'], true)) {
            return 'too_long';
        }
        if (in_array($sqlsrvCode, ['8115', '220', '232'], true)) {
            return 'range';
        }
        if (in_array($sqlsrvCode, ['245', '241', '242', '8114'], true)) {
            return 'format';
        }

        // Llave foránea: MySQL distingue los dos casos por código, PostgreSQL
        // por el texto; SQLite da el mismo mensaje para ambos, así que se
        // decide por la operación (al borrar, otro registro depende de este).
        if ($code === '1451' || str_contains($lower, 'is still referenced')) {
            return 'referenced';
        }
        if ($code === '1452' || str_contains($lower, 'is not present in table')) {
            return 'missing_ref';
        }
        if ($state === '23503' || str_contains($lower, 'foreign key constraint')) {
            return $operation === self::DELETE ? 'referenced' : 'missing_ref';
        }

        $byState = [
            '23505' => 'unique', '23502' => 'not_null', '22001' => 'too_long', '22003' => 'range',
            '22007' => 'format', '22008' => 'format', '22P02' => 'format', '23514' => 'check',
        ];
        if (isset($byState[$state])) {
            return $byState[$state];
        }

        return match (true) {
            str_contains($lower, 'date/time field value') => 'format',
            in_array($code, ['1062', '1586'], true) || $state === '23505'
                || str_contains($lower, 'unique constraint failed') || str_contains($lower, 'duplicate key') => 'unique',
            in_array($code, ['1048', '1364'], true) || $state === '23502'
                || str_contains($lower, 'not null constraint failed') || str_contains($lower, 'not-null constraint') => 'not_null',
            $code === '1406' || $state === '22001' || str_contains($lower, 'value too long') => 'too_long',
            in_array($code, ['1264', '1690'], true) || $state === '22003'
                || str_contains($lower, 'out of range') || str_contains($lower, 'numeric field overflow') => 'range',
            in_array($code, ['1292', '1366'], true) || in_array($state, ['22007', '22008', '22P02'], true)
                || str_contains($lower, 'invalid input syntax') || str_contains($lower, 'invalid input value') => 'format',
            in_array($code, ['3819', '4025'], true) || $state === '23514'
                || str_contains($lower, 'check constraint') => 'check',
            default => null,
        };
    }
}
