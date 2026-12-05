<?php

namespace Tests\Ragnos\Integration;

use Ragnos\Generators\ControllerGenerator;
use Tests\Ragnos\RagnosTestCase;

/**
 * ragnos:make convierte las llaves foráneas en addSearch() igual en los tres
 * motores, y deja la sugerencia comentada si la tabla referida no tiene dataset.
 */
class GeneratorForeignKeyTest extends RagnosTestCase
{
    private string $controllers;

    private function q(string $id): string
    {
        return $this->db->escapeIdentifiers($id);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->tearDownTables();
        $this->db->query('CREATE TABLE ' . $this->q('gruposFk') . ' (' . $this->q('idGrupo') . ' INTEGER PRIMARY KEY, nombre VARCHAR(30))');
        $this->db->query('CREATE TABLE ' . $this->q('turnosFk') . ' (' . $this->q('idTurno') . ' INTEGER PRIMARY KEY, nombre VARCHAR(30))');
        $this->db->query('CREATE TABLE ' . $this->q('alumnosFk') . ' ('
            . self::autoIncrementPk($this->q('idAlumno')) . ', '
            . 'nombre VARCHAR(40) NOT NULL, '
            . $this->q('idGrupo') . ' INTEGER NOT NULL, '
            . $this->q('idTurno') . ' INTEGER NULL, '
            . 'FOREIGN KEY (' . $this->q('idGrupo') . ') REFERENCES ' . $this->q('gruposFk') . ' (' . $this->q('idGrupo') . '), '
            . 'FOREIGN KEY (' . $this->q('idTurno') . ') REFERENCES ' . $this->q('turnosFk') . ' (' . $this->q('idTurno') . '))');

        $this->controllers = sys_get_temp_dir() . '/ragnos-fk-' . bin2hex(random_bytes(4));
        mkdir($this->controllers . '/Escuela', 0777, true);
        file_put_contents(
            $this->controllers . '/Escuela/Grupos.php',
            "<?php\nnamespace App\\Controllers\\Escuela;\nuse Ragnos\\Controllers\\RDatasetController;\n"
            . "class Grupos extends RDatasetController { function __construct() { parent::__construct(); \$this->setTableName('gruposFk'); } }\n"
        );
    }

    protected function tearDown(): void
    {
        $this->tearDownTables();
        exec('rm -rf ' . escapeshellarg($this->controllers));
        parent::tearDown();
    }

    private function tearDownTables(): void
    {
        foreach (['alumnosFk', 'gruposFk', 'turnosFk'] as $t) {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->q($t));
        }
    }

    public function testForeignKeysBecomeSearches(): void
    {
        $generator = new ControllerGenerator();

        $this->assertSame(['idGrupo' => 'gruposFk', 'idTurno' => 'turnosFk'], $this->sorted($generator->foreignKeys($this->db, 'alumnosFk')));

        $fields = $this->db->getFieldData('alumnosFk');
        $pk     = $generator->detectPrimaryKey($this->db, 'alumnosFk', $fields);
        $built  = $generator->buildDatasetFields($this->db, 'alumnosFk', $fields, $pk, $this->controllers, 'Escuela');

        $this->assertSame(['idGrupo' => 'Escuela\\Grupos', 'idTurno' => null], $this->sorted($built['searches']));

        $source = $generator->renderDatasetController('App\\Controllers\\Escuela', 'Alumnos', 'alumnosFk', $pk['name'], $built['fields'], $built['grid'], $pk['autoIncrement']);

        $this->assertStringContainsString("\$this->addSearch('idGrupo', 'Escuela\\\\Grupos');", $source);
        $this->assertStringContainsString('php spark ragnos:make Escuela/TurnosFk --table turnosFk', $source);
        $this->assertStringContainsString("// \$this->addSearch('idTurno', 'Escuela\\\\TurnosFk');", $source);
        // El campo relacionado no lleva tipo numérico ni regla integer.
        $this->assertMatchesRegularExpression("/addField\\('idGrupo', \\[\\n\\s+'label' => 'IdGrupo',\\n\\s+'rules' => 'required',\\n\\s+\\]\\);\\n\\s+\\\$this->addSearch/", $source);

        $tmp = tempnam(sys_get_temp_dir(), 'fk') . '.php';
        file_put_contents($tmp, $source);
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
        unlink($tmp);
        $this->assertSame(0, $status, implode("\n", $out));
    }

    private function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
