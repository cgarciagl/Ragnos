<?php

namespace Tests\Ragnos\Support\SqlsrvTest;

use Ragnos\Database\SQLSRV\Connection as RagnosSqlsrvConnection;

/**
 * Conexión de SQL Server SOLO para la suite de pruebas (RAGNOS_TEST_DB=sqlsrv).
 * Traduce el DDL de las pruebas (escrito para SQLite/PostgreSQL/MySQL).
 */
class Connection extends RagnosSqlsrvConnection
{
    protected function execute(string $sql)
    {
        // SQL Server no permite indexar NVARCHAR(MAX): si una prueba crea un
        // índice sobre una columna TEXT traducida a NVARCHAR(MAX), se acota a 450.
        if (preg_match('/^\s*CREATE\s+(?:UNIQUE\s+)?INDEX\s+\S+\s+ON\s+[`"\[]?([^\s(`"\]]+)[`"\]]?\s*\(\s*[`"\[]?([^\s)`"\]]+)[`"\]]?\s*\)/i', $sql, $m) === 1) {
            $eTable = str_replace("'", "''", $m[1]);
            $eCol   = str_replace("'", "''", $m[2]);
            $qTable = '"' . str_replace('"', '""', $m[1]) . '"';
            $qCol   = '"' . str_replace('"', '""', $m[2]) . '"';
            parent::execute(
                "IF EXISTS (SELECT 1 FROM sys.columns c INNER JOIN sys.tables t ON c.object_id = t.object_id "
                . "WHERE t.name = '{$eTable}' AND c.name = '{$eCol}' AND c.max_length = -1) "
                . "ALTER TABLE {$qTable} ALTER COLUMN {$qCol} NVARCHAR(450)"
            );
        }

        return parent::execute(self::translateTestDdl($sql));
    }

    public static function translateTestDdl(string $sql): string
    {
        $trimmed = rtrim(ltrim($sql), "; \n\t");

        if (preg_match('/^(CREATE|ALTER|DROP)\s+TABLE\b/i', $trimmed) !== 1) {
            return $sql;
        }

        // ALTER TABLE tabla RENAME COLUMN viejo TO nuevo → EXEC sp_rename 'tabla.viejo', 'nuevo', 'COLUMN'
        if (preg_match('/^ALTER\s+TABLE\s+[`"\[]?([^\s`"\]]+)[`"\]]?\s+RENAME\s+COLUMN\s+[`"\[]?([^\s`"\]]+)[`"\]]?\s+TO\s+[`"\[]?([^\s`"\]]+)[`"\]]?$/i', $trimmed, $m) === 1) {
            $eTarget = str_replace("'", "''", $m[1] . '.' . $m[2]);
            $eNew    = str_replace("'", "''", $m[3]);

            return "EXEC sp_rename '{$eTarget}', '{$eNew}', 'COLUMN'";
        }

        $identity     = 'INT IDENTITY(1,1) PRIMARY KEY';
        $replacements = [
            '/`([^`]*)`/'                                                          => '"$1"',
            '/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\b/i'                             => 'CREATE TABLE',
            '/\bINTEGER\s+PRIMARY\s+KEY\s+AUTOINCREMENT\b/i'                       => $identity,
            '/\bINTEGER\s+PRIMARY\s+KEY\b/i'                                       => $identity,
            '/\bINT(?:EGER)?\s+(?:NOT\s+NULL\s+)?AUTO_INCREMENT\s+PRIMARY\s+KEY\b/i' => $identity,
            '/\bINT(?:EGER)?\s+PRIMARY\s+KEY\s+AUTO_INCREMENT\b/i'                 => $identity,
            '/\bSERIAL\s+PRIMARY\s+KEY\b/i'                                        => $identity,
            '/\bSERIAL\b/i'                                                        => 'INT IDENTITY(1,1)',
            '/\bTEXT\b/i'                                                          => 'NVARCHAR(MAX)',
            '/\bCLOB\b/i'                                                          => 'NVARCHAR(MAX)',
            '/\bVARCHAR\b/i'                                                       => 'NVARCHAR',
            '/\bTIMESTAMP\b/i'                                                     => 'DATETIME2',
            '/\bDATETIME\b/i'                                                      => 'DATETIME2',
            '/\bBOOLEAN\b/i'                                                       => 'BIT',
            '/\bTINYINT\s*\(\s*1\s*\)/i'                                           => 'BIT',
            '/\bDOUBLE\s+PRECISION\b/i'                                            => 'FLOAT',
            '/\bREAL\b/i'                                                          => 'FLOAT',
            '/\bINT\s*\(\s*\d+\s*\)/i'                                             => 'INT',
            '/\bUNSIGNED\b/i'                                                      => '',
        ];

        return preg_replace(array_keys($replacements), array_values($replacements), $trimmed) ?? $sql;
    }

    /** @internal Para RagnosTestCase: base vacía antes de cada prueba. */
    public function wipe(): void
    {
        $this->resetIdentityCache();
        $this->query("DECLARE @s NVARCHAR(MAX) = N'';
            SELECT @s += N'ALTER TABLE ' + QUOTENAME(OBJECT_SCHEMA_NAME(parent_object_id)) + N'.' + QUOTENAME(OBJECT_NAME(parent_object_id)) + N' DROP CONSTRAINT ' + QUOTENAME(name) + N'; ' FROM sys.foreign_keys;
            SELECT @s += N'DROP VIEW ' + QUOTENAME(SCHEMA_NAME(schema_id)) + N'.' + QUOTENAME(name) + N'; ' FROM sys.views WHERE is_ms_shipped = 0;
            SELECT @s += N'DROP TABLE ' + QUOTENAME(SCHEMA_NAME(schema_id)) + N'.' + QUOTENAME(name) + N'; ' FROM sys.tables WHERE is_ms_shipped = 0;
            EXEC sp_executesql @s;");
    }
}
