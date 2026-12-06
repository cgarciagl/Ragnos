<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Generators\ControllerGenerator;
use Tests\Ragnos\RagnosTestCase;

/**
 * ragnos:make con una columna ENUM de MySQL/MariaDB: getFieldData() da
 * "enum" sin valores y el dropdown salía sin 'options' ni in_list
 * (RAGNOS_TEST_DB=mysql; en los otros motores se omite).
 */
class GeneratorEnumTest extends RagnosTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! str_contains(strtolower((string) $this->db->DBDriver), 'mysql')) {
            $this->markTestSkipped('ENUM solo existe en MySQL/MariaDB.');
        }
        $this->db->query('DROP TABLE IF EXISTS tallasEnum');
        $this->db->query("CREATE TABLE tallasEnum (id INT AUTO_INCREMENT PRIMARY KEY, talla ENUM('chica','mediana','grande') NULL, nombre VARCHAR(20) NOT NULL)");
    }

    protected function tearDown(): void
    {
        if (str_contains(strtolower((string) $this->db->DBDriver), 'mysql')) {
            $this->db->query('DROP TABLE IF EXISTS tallasEnum');
        }
        parent::tearDown();
    }

    public function testEnumBecomesDropdownWithItsOptions(): void
    {
        $generator = new ControllerGenerator();
        $fields    = $generator->withEnumTypes($this->db, 'tallasEnum', $this->db->getFieldData('tallasEnum'));
        $talla     = array_values(array_filter($fields, static fn ($f) => $f->name === 'talla'))[0];
        $config    = $generator->mapDatasetField($talla);

        $this->assertSame('dropdown', $config['type']);
        $this->assertSame(['chica' => 'Chica', 'mediana' => 'Mediana', 'grande' => 'Grande'], $config['options']);
        $this->assertSame('permit_empty|in_list[chica,mediana,grande]', $config['rules']);
    }
}
