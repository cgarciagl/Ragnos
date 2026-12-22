<?php

namespace Tests\App\Commands;

use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;
use Ragnos\Generators\ControllerGenerator;
use Ragnos\Generators\DatasetSpec;

/**
 * Spec JSON de dataset v1 (docs/spec/) y ragnos:make --from-spec.
 */
final class DatasetSpecTest extends CIUnitTestCase
{
    private const EXAMPLE = ROOTPATH . 'docs/spec/ejemplos/productos.json';
    private const SCHEMA  = ROOTPATH . 'docs/spec/ragnos-dataset-spec-1.schema.json';

    private function minimal(array $extra = []): array
    {
        return array_replace([
            'ragnosSpec' => 1,
            'controller' => 'Escuela/Alumnos',
            'table'      => 'alumnos',
            'primaryKey' => ['name' => 'id'],
            'fields'     => [['name' => 'nombre', 'rules' => 'required']],
        ], $extra);
    }

    /** El paquete de Composer no trae docs/: ahí no hay spec que comparar. */
    private function requireSpecDocs(): void
    {
        if (!is_file(self::EXAMPLE)) {
            $this->markTestSkipped('La carpeta docs/ solo está en el repositorio de Ragnos.');
        }
    }

    private function errorsOf(array $data): string
    {
        try {
            DatasetSpec::fromArray($data);
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }
        $this->fail('La spec debía ser rechazada.');
    }

    public function testExampleIsValidAndRendersTheDemoDataset(): void
    {
        $this->requireSpecDocs();

        $spec   = DatasetSpec::fromJson((string) file_get_contents(self::EXAMPLE));
        $result = (new ControllerGenerator())->renderFromSpec($spec, APPPATH . 'Controllers');
        $code   = $result['source'];

        $this->assertSame('Tienda/Productos', $spec->controllerPath());
        $this->assertStringContainsString("namespace App\\Controllers\\Tienda;", $code);
        $this->assertStringContainsString("class Productos extends RDatasetController", $code);
        $this->assertStringContainsString("// Generado con ragnos:make desde una spec de PyroStudio 2.0.0.", $code);
        $this->assertStringContainsString("\$this->setAutoIncrement(false);", $code);
        $this->assertStringContainsString("\$this->setCanImport(true);", $code);
        $this->assertStringContainsString("\$this->addSearch('productLine', 'Tienda\\\\Lineas');", $code);
        $this->assertStringContainsString("'1:700' => '1:700',", $code);
        $this->assertStringContainsString("\$this->setSortingField('productName', 'asc');", $code);
        $this->assertSame(['productLine' => 'Tienda\\Lineas'], $result['searches']);

        $file = tempnam(sys_get_temp_dir(), 'spec') . '.php';
        file_put_contents($file, $code);
        exec(PHP_BINARY . ' -l ' . escapeshellarg($file), $out, $exit);
        unlink($file);
        $this->assertSame(0, $exit, implode("\n", $out));
    }

    public function testDefaultsMatchRagnosMake(): void
    {
        $d = DatasetSpec::fromArray($this->minimal())->data;

        $this->assertSame('Alumnos', $d['title']);
        $this->assertSame('Escuela', $d['namespaceSuffix']);
        $this->assertTrue($d['autoIncrement']);
        $this->assertSame(['nombre'], $d['grid']);
        $this->assertSame('Nombre', $d['fields'][0]['label']);
        $this->assertNull($d['menu']);

        $code = (new ControllerGenerator())->renderFromSpec(DatasetSpec::fromArray($this->minimal()), sys_get_temp_dir() . '/no-existe')['source'];
        $this->assertStringContainsString('$this->checkLogin();', $code);
        $this->assertStringNotContainsString('setCan', $code);
        $this->assertStringNotContainsString('Generado con', $code);
    }

    public function testAccessGroupsOperationsAndMenu(): void
    {
        $spec = DatasetSpec::fromArray($this->minimal([
            'access' => ['groups' => ['Admin', 'Escolar'], 'canDelete' => false, 'canUpdate' => true],
            'menu'   => ['title' => 'Alumnos', 'parent' => 'Escuela'],
        ]));
        $code = (new ControllerGenerator())->renderFromSpec($spec, sys_get_temp_dir())['source'];

        $this->assertStringContainsString("\$this->checkUserInGroup(['Admin', 'Escolar']);", $code);
        $this->assertStringContainsString('$this->setCanDelete(false);', $code);
        $this->assertStringNotContainsString('setCanUpdate', $code);
        $this->assertSame(['title' => 'Alumnos', 'icon' => 'bi-table', 'parent' => 'Escuela'], $spec->data['menu']);
    }

    public function testSearchWithoutDatasetIsLeftCommented(): void
    {
        $spec = DatasetSpec::fromArray($this->minimal(['fields' => [
            ['name' => 'grupo_id', 'type' => 'number', 'rules' => 'required|integer', 'search' => ['table' => 'grupos_escolares']],
        ]]));
        $result = (new ControllerGenerator())->renderFromSpec($spec, sys_get_temp_dir() . '/no-existe');

        $this->assertSame(['grupo_id' => null], $result['searches']);
        $this->assertStringContainsString("//   php spark ragnos:make Escuela/Gruposescolares --table grupos_escolares", $result['source']);
        $this->assertStringContainsString("'rules' => 'required',", $result['source']);
        $this->assertStringNotContainsString("'type' => 'number'", $result['source']);
    }

    public function testExtensionsAndNumericOptionKeysAreAccepted(): void
    {
        $spec = DatasetSpec::fromJson(json_encode($this->minimal([
            'x-pyrostudio' => ['connection' => 'dev'],
            'fields'       => [[
                'name' => 'activo', 'type' => 'dropdown', 'options' => ['0' => 'No', '1' => 'Sí'], 'x-comment' => 'columna',
            ]],
        ])));

        $this->assertArrayNotHasKey('x-comment', $spec->data['fields'][0]);
        $code = (new ControllerGenerator())->renderFromSpec($spec, sys_get_temp_dir())['source'];
        $this->assertStringContainsString("'1' => 'Sí',", $code);
    }

    public function testEveryProblemIsReportedWithItsPath(): void
    {
        $errors = $this->errorsOf([
            'ragnosSpec' => 2,
            'controller' => 'escuela/alumnos',
            'table'      => '',
            'primaryKey' => ['name' => 'id', 'autoIncrement' => 'si'],
            'fields'     => [
                ['name' => 'nombre', 'type' => 'combo'],
                ['name' => 'nombre'],
                ['name' => 'estado', 'type' => 'dropdown'],
                ['name' => 'grupo', 'search' => ['controller' => 'Grupos']],
            ],
            'grid'    => ['nombre', 'fantasma'],
            'sorting' => ['field' => 'nombre', 'direction' => 'up'],
            'menu'    => ['icon' => 'table'],
            'extra'   => true,
        ]);

        foreach ([
            'extra: propiedad desconocida',
            'ragnosSpec: versión 2 no soportada',
            "controller: valor 'escuela/alumnos' no válido",
            'table: debe ser un texto no vacío',
            'primaryKey.autoIncrement: debe ser true o false',
            'fields[0].type: valor "combo" no válido',
            "fields[1].name: campo 'nombre' repetido",
            "fields[2].options: es obligatorio con type 'dropdown'",
            'fields[3].search.table: es obligatorio',
            'grid[1]: campo "fantasma" que no está en fields',
            "sorting.direction: debe ser 'asc' o 'desc'",
            'menu.title: es obligatorio',
            "menu.icon: valor 'table' no válido",
        ] as $expected) {
            $this->assertStringContainsString($expected, $errors);
        }
    }

    public function testPrimaryKeyPlacementDependsOnAutoIncrement(): void
    {
        $this->assertStringContainsString(
            "la clave autoincremental 'id' no va en fields",
            $this->errorsOf($this->minimal(['fields' => [['name' => 'id'], ['name' => 'nombre']]])),
        );
        $this->assertStringContainsString(
            "la clave 'clave' debe estar en fields",
            $this->errorsOf($this->minimal(['primaryKey' => ['name' => 'clave', 'autoIncrement' => false]])),
        );
        $this->expectException(InvalidArgumentException::class);
        DatasetSpec::fromJson('[1, 2]');
    }

    public function testWithControllerChangesClassAndDefaultTitle(): void
    {
        $spec = DatasetSpec::fromArray($this->minimal())->withController('Catalogo/Estudiantes');

        $this->assertSame('Catalogo/Estudiantes', $spec->controllerPath());
        $this->assertSame('Estudiantes', $spec->data['title']);

        $titled = DatasetSpec::fromArray($this->minimal(['title' => 'Alumnado']))->withController('Estudiantes');
        $this->assertSame('Alumnado', $titled->data['title']);
        $this->assertSame('', $titled->data['namespaceSuffix']);
    }

    public function testValidatorAndJsonSchemaStayInSync(): void
    {
        $this->requireSpecDocs();

        $schema = json_decode((string) file_get_contents(self::SCHEMA), true, 64, JSON_THROW_ON_ERROR);

        $this->assertSame(DatasetSpec::VERSION, $schema['properties']['ragnosSpec']['const']);
        $this->assertSame(DatasetSpec::FIELD_TYPES, $schema['$defs']['field']['properties']['type']['enum']);

        $root = (new \ReflectionClassConstant(DatasetSpec::class, 'ROOT_KEYS'))->getValue();
        $this->assertSame($root, array_keys($schema['properties']));
        $fieldKeys = (new \ReflectionClassConstant(DatasetSpec::class, 'FIELD_KEYS'))->getValue();
        $this->assertSame($fieldKeys, array_keys($schema['$defs']['field']['properties']));
        $accessKeys = (new \ReflectionClassConstant(DatasetSpec::class, 'ACCESS_KEYS'))->getValue();
        $this->assertSame($accessKeys, array_keys($schema['properties']['access']['properties']));
    }
}
