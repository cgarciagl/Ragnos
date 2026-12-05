<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Generators\ControllerGenerator;
use Tests\Ragnos\RagnosTestCase;

/**
 * ragnos:make detecta la clave primaria igual en los tres motores: clave
 * compuesta con una columna única aparte (como payments en classicmodels),
 * autonumérica o escrita a mano.
 */
class GeneratorPrimaryKeyTest extends RagnosTestCase
{
    private function q(string $id): string
    {
        return $this->db->escapeIdentifiers($id);
    }

    protected function tearDown(): void
    {
        foreach (['pagosGen', 'clavesGen', 'autoGen'] as $t) {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->q($t));
        }
        parent::tearDown();
    }

    private function detect(string $table): array
    {
        return (new ControllerGenerator())->detectPrimaryKey($this->db, $table, $this->db->getFieldData($table));
    }

    public function testClaveCompuestaUsaLaColumnaUnica(): void
    {
        $id = match (true) {
            self::isPostgresRun() => $this->q('idPago') . ' SERIAL UNIQUE',
            self::isMysqlRun()    => $this->q('idPago') . ' INT AUTO_INCREMENT UNIQUE',
            default               => $this->q('idPago') . ' INTEGER UNIQUE',
        };
        $this->db->query('CREATE TABLE ' . $this->q('pagosGen') . ' (' . $this->q('cliente') . ' INTEGER NOT NULL, '
            . $this->q('cheque') . ' VARCHAR(20) NOT NULL, ' . $id . ', PRIMARY KEY (' . $this->q('cliente') . ', ' . $this->q('cheque') . '))');

        $pk = $this->detect('pagosGen');
        $this->assertSame('idPago', $pk['name']);
        $this->assertSame(['cliente', 'cheque'], $pk['pkColumns']);
        $this->assertNotNull($pk['warning']);
    }

    public function testClaveDeTextoNoEsAutonumerica(): void
    {
        $this->db->query('CREATE TABLE ' . $this->q('clavesGen') . ' (' . $this->q('codigo') . ' VARCHAR(15) PRIMARY KEY, nombre VARCHAR(20))');

        $pk = $this->detect('clavesGen');
        $this->assertSame('codigo', $pk['name']);
        $this->assertFalse($pk['autoIncrement']);
        $this->assertNull($pk['warning']);
    }

    public function testClaveAutonumerica(): void
    {
        $this->db->query('CREATE TABLE ' . $this->q('autoGen') . ' (' . self::autoIncrementPk($this->q('folio')) . ', nombre VARCHAR(20))');

        $pk = $this->detect('autoGen');
        $this->assertSame('folio', $pk['name']);
        $this->assertTrue($pk['autoIncrement']);
    }
}
