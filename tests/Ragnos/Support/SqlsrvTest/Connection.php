<?php

namespace Tests\Ragnos\Support\SqlsrvTest;

use CodeIgniter\Database\SQLSRV\Connection as CiSqlsrvConnection;

/**
 * Conexión de SQL Server SOLO para la suite de pruebas (RAGNOS_TEST_DB=sqlsrv).
 * Traduce el DDL de las pruebas (escrito para SQLite/PostgreSQL/MySQL).
 */
class Connection extends CiSqlsrvConnection
{
    protected function execute(string $sql)
    {
        return parent::execute(self::translateTestDdl($sql));
    }

    public static function translateTestDdl(string $sql): string
    {
        $trimmed = rtrim(ltrim($sql), "; \n\t");

        if (preg_match('/^(CREATE|ALTER|DROP)\s+TABLE\b/i', $trimmed) !== 1) {
            return $sql;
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
        $this->query("DECLARE @s NVARCHAR(MAX) = N'';
            SELECT @s += N'ALTER TABLE ' + QUOTENAME(OBJECT_SCHEMA_NAME(parent_object_id)) + N'.' + QUOTENAME(OBJECT_NAME(parent_object_id)) + N' DROP CONSTRAINT ' + QUOTENAME(name) + N'; ' FROM sys.foreign_keys;
            SELECT @s += N'DROP VIEW ' + QUOTENAME(SCHEMA_NAME(schema_id)) + N'.' + QUOTENAME(name) + N'; ' FROM sys.views WHERE is_ms_shipped = 0;
            SELECT @s += N'DROP TABLE ' + QUOTENAME(SCHEMA_NAME(schema_id)) + N'.' + QUOTENAME(name) + N'; ' FROM sys.tables WHERE is_ms_shipped = 0;
            EXEC sp_executesql @s;");
    }
}
