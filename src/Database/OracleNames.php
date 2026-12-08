<?php

namespace Ragnos\Database;

/**
 * Regla de nombres de Oracle en Ragnos (sin depender de la extensión oci8,
 * para que la declaración de campos funcione igual en cualquier motor).
 *
 *  - Nombre todo en minúsculas en Ragnos → MAYÚSCULAS en Oracle
 *    ("gen_usuarios" → "GEN_USUARIOS"), como un nombre sin comillas.
 *  - Mayúsculas y minúsculas mezcladas → se cita tal cual ("customerNumber").
 *  - Una clave de fila toda en MAYÚSCULAS llega en minúsculas, salvo que la
 *    aplicación haya declarado ese nombre en MAYÚSCULAS ('MSRP').
 */
final class OracleNames
{
    /**
     * Nombres que la aplicación escribió en MAYÚSCULAS.
     *
     * @var array<string, true>
     */
    private static array $upperNames = [];

    /**
     * Nombre tal como lo guarda Oracle: "gen_usuarios" → "GEN_USUARIOS";
     * "customerNumber" → "customerNumber".
     */
    public static function stored(string $name): string
    {
        return preg_match('/^[a-z_][a-z0-9_$#]*$/', $name) === 1 ? strtoupper($name) : $name;
    }

    /**
     * Nombre tal como lo ve Ragnos: "GEN_USUARIOS" → "gen_usuarios";
     * "customerNumber" → "customerNumber".
     */
    public static function ragnos(string $name): string
    {
        if (isset(self::$upperNames[$name])) {
            return $name;
        }

        return preg_match('/^[A-Z_][A-Z0-9_$#]*$/', $name) === 1 ? strtolower($name) : $name;
    }

    /**
     * Anota un nombre que la aplicación declaró en MAYÚSCULAS (un campo
     * 'MSRP' o 'SPRIDEN_PIDM'): las filas lo devuelven así, no en minúsculas.
     */
    public static function rememberUpper(string $name): void
    {
        if (preg_match('/^[A-Z_][A-Z0-9_$#]*$/', $name) === 1 && preg_match('/[A-Z]/', $name) === 1 && count(self::$upperNames) < 10000) {
            self::$upperNames[$name] = true;
        }
    }

    /** @internal Para las pruebas. */
    public static function forgetUpper(): void
    {
        self::$upperNames = [];
    }

    /**
     * Pasa a la forma de Oracle cada identificador entre comillas dobles de
     * un texto ya citado ("gen_usuarios"."usu_id" → "GEN_USUARIOS"."USU_ID").
     */
    public static function foldQuoted(string $sql): string
    {
        return preg_replace_callback(
            '/"((?:[^"]|"")+)"/',
            static fn (array $m): string => '"' . str_replace('"', '""', self::stored(str_replace('""', '"', $m[1]))) . '"',
            $sql
        ) ?? $sql;
    }
}
