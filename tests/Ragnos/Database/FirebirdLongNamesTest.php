<?php

namespace Tests\Ragnos\Database;

use PHPUnit\Framework\TestCase;
use Ragnos\Database\Firebird\ResultSet;

/** PDO entrega los nombres de columna de Firebird recortados a 31 bytes. */
class FirebirdLongNamesTest extends TestCase
{
    public function testRecuperaElNombreEscritoEnLaConsulta(): void
    {
        $sql = 'SELECT "ID", (CASE WHEN 1 = 1 THEN \'"nombreCompleto_salesRepEmployeeXX"\' END) as "nombreCompleto_salesRepEmployeeNumber" FROM t';

        $this->assertSame(['ID', 'nombreCompleto_salesRepEmployeeNumber'], ResultSet::fullNames(['ID', 'nombreCompleto_salesRepEmployee'], $sql));
        // El cliente de Firebird 3 deja basura después del byte 31.
        $this->assertSame(['nombreCompleto_salesRepEmployeeNumber'], ResultSet::fullNames(["nombreCompleto_salesRepEmployee\0\x8f  "], $sql));
    }

    public function testDosNombresConElMismoPrincipioVanEnOrden(): void
    {
        $sql = 'SELECT a AS "nombreCompleto_salesRepEmployeeNumber", b AS "nombreCompleto_salesRepEmployeeOther" FROM t';

        $this->assertSame(
            ['nombreCompleto_salesRepEmployeeNumber', 'nombreCompleto_salesRepEmployeeOther'],
            ResultSet::fullNames(array_fill(0, 2, 'nombreCompleto_salesRepEmployee'), $sql)
        );
    }

    public function testSinNombreEnLaConsultaLoBuscaEnLaTabla(): void
    {
        $short = str_repeat('A', 31);
        $this->assertSame([$short . 'BC'], ResultSet::fullNames([$short], 'SELECT * FROM t', static fn (string $start): string => $start . 'BC'));
        $this->assertSame([$short], ResultSet::fullNames([$short . "\0?"], 'SELECT * FROM t', static fn (string $start): ?string => null));
        // Un nombre sin comillas llega en mayúsculas.
        $this->assertSame([$short . '_X'], ResultSet::fullNames([$short], 'SELECT ' . strtolower($short) . '_x FROM t'));
    }
}
