<?php

namespace Tests\App\Commands;

use Ragnos\Generators\ControllerGenerator;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;

final class ControllerGeneratorTest extends CIUnitTestCase
{
    private ControllerGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = new ControllerGenerator();
    }

    public function testDatasetFieldMappingCoversCommonTypes(): void
    {
        $boolean = $this->generator->mapDatasetField((object) [
            'name'       => 'enabled',
            'type'       => 'tinyint',
            'max_length' => 1,
        ]);
        $varchar = $this->generator->mapDatasetField((object) [
            'name'       => 'display_name',
            'type'       => 'varchar',
            'max_length' => 80,
        ]);
        $image   = $this->generator->mapDatasetField((object) [
            'name' => 'profile_image',
            'type' => 'varchar',
        ]);

        $this->assertSame('switch', $boolean['type']);
        $this->assertSame('permit_empty', $boolean['rules']);
        $this->assertStringContainsString('|max_length[80]', $varchar['rules']);
        $this->assertSame('imageupload', $image['type']);
        $this->assertSame('permit_empty', $image['rules']);
    }

    public function testQueryFieldMappingCoversReadOnlyTypes(): void
    {
        $this->assertSame('number', $this->generator->mapQueryField((object) ['name' => 'id', 'type' => 'int'])['type']);
        $this->assertSame('money', $this->generator->mapQueryField((object) ['name' => 'amount', 'type' => 'decimal'])['type']);
        $this->assertSame('date', $this->generator->mapQueryField((object) ['name' => 'created', 'type' => 'date'])['type']);
        $this->assertSame('datetime', $this->generator->mapQueryField((object) ['name' => 'updated', 'type' => 'timestamp'])['type']);
        $this->assertSame('textarea', $this->generator->mapQueryField((object) ['name' => 'notes', 'type' => 'text'])['type']);
    }

    public function testPostgresTypesMapLikeTheirMysqlEquivalents(): void
    {
        // getFieldData() de una tabla en PostgreSQL (information_schema)
        $map = fn (array $f) => $this->generator->mapDatasetField((object) ($f + ['name' => 'campo', 'nullable' => true]));
        $this->assertSame('number', $map(['type' => 'integer'])['type']);
        $this->assertSame('money', $map(['type' => 'numeric'])['type']);
        $this->assertSame('datetime', $map(['type' => 'timestamp without time zone'])['type']);
        $this->assertSame('switch', $map(['type' => 'boolean'])['type']);
        $this->assertStringContainsString('max_length[50]', $map(['type' => 'character varying', 'max_length' => 50])['rules']);

        // getFieldData() de un resultado en PostgreSQL: OID en type, nombre en type_name
        $query = fn (string $t) => $this->generator->mapQueryField((object) ['name' => 'x', 'type' => 23, 'type_name' => $t])['type'];
        $this->assertSame('number', $query('int4'));
        $this->assertSame('money', $query('numeric'));
        $this->assertSame('datetime', $query('timestamptz'));
        $this->assertSame('date', $query('date'));
    }

    public function testOracleTypesMapLikeTheirMysqlEquivalents(): void
    {
        $map = fn (array $f) => $this->generator->mapDatasetField((object) ($f + ['name' => 'campo', 'nullable' => true]));

        $this->assertSame('switch', $map(['type' => 'NUMBER', 'max_length' => 1, 'scale' => 0])['type']);
        $this->assertSame('number', $map(['type' => 'NUMBER', 'max_length' => 8, 'scale' => 0])['type']);
        $this->assertSame('number', $map(['type' => 'INTEGER', 'max_length' => 22, 'scale' => null])['type']);
        $this->assertSame('money', $map(['type' => 'NUMBER', 'max_length' => 10, 'scale' => 2])['type']);
        $this->assertSame('money', $map(['type' => 'NUMBER', 'max_length' => 22, 'scale' => null])['type'], 'NUMBER a secas admite decimales');
        $this->assertSame('textarea', $map(['type' => 'CLOB', 'max_length' => 4000])['type']);
        $this->assertSame('date', $map(['type' => 'DATE', 'max_length' => 7])['type']);
        $this->assertSame('datetime', $map(['type' => 'TIMESTAMP(6)', 'max_length' => 11])['type']);
        $varchar = $map(['type' => 'VARCHAR2', 'max_length' => 60]);
        $this->assertSame('text', $varchar['type']);
        $this->assertStringContainsString('max_length[60]', $varchar['rules']);
    }

    public function testSqliteTypesMapLikeTheirMysqlEquivalents(): void
    {
        // getFieldData() de una tabla en SQLite: tipo declarado, sin max_length
        $map = fn (array $f) => $this->generator->mapDatasetField((object) ($f + ['name' => 'campo', 'nullable' => true, 'max_length' => null]));
        $this->assertSame('number', $map(['type' => 'INTEGER'])['type']);
        $this->assertSame('money', $map(['type' => 'DECIMAL(10,2)'])['type']);
        $this->assertSame('money', $map(['type' => 'REAL'])['type']);
        $this->assertSame('date', $map(['type' => 'DATE'])['type']);
        $this->assertSame('datetime', $map(['type' => 'DATETIME'])['type']);
        $this->assertSame('textarea', $map(['type' => 'TEXT'])['type']);
        $varchar = $map(['type' => 'VARCHAR(50)']);
        $this->assertSame('text', $varchar['type']);
        $this->assertStringContainsString('max_length[50]', $varchar['rules']);

        // getFieldData() de un resultado en SQLite: clase de almacenamiento
        $query = fn (string $t) => $this->generator->mapQueryField((object) ['name' => 'x', 'type' => 1, 'type_name' => $t])['type'];
        $this->assertSame('number', $query('integer'));
        $this->assertSame('money', $query('float'));

        // SQLite: "text" es cualquier texto; una fecha se reconoce por el valor de la primera fila.
        $sqliteText = fn ($sample) => $this->generator->mapQueryField((object) ['name' => 'x', 'type' => SQLITE3_TEXT, 'type_name' => 'text'], $sample)['type'];
        $this->assertSame('text', $sqliteText('Atelier graphique'));
        $this->assertSame('date', $sqliteText('2003-01-06'));
        $this->assertSame('datetime', $sqliteText('2003-01-06 10:30:00'));

        // getFieldData() de un resultado en MySQLi: nombres de tipo del protocolo
        $mysql = fn (string $t, int $code) => $this->generator->mapQueryField((object) ['name' => 'x', 'type' => $code, 'type_name' => $t, 'primary_key' => 0])['type'];
        $this->assertSame('number', $mysql('long', 3));
        $this->assertSame('money', $mysql('newdecimal', 246));
        $this->assertSame('text', $mysql('var_string', 253));
        $this->assertSame('textarea', $mysql('blob', 252));

        $this->assertSame('SELECT 1 LIMIT 1', $this->generator->normalizeMetadataQuery('SELECT 1;', 1));
    }

    public function testGeneratedDatasetControllerIsValidPhp(): void
    {
        $fields = [
            ['name' => 'title', 'config' => ['label' => 'Title', 'type' => 'text', 'rules' => 'required']],
            ['name' => 'active', 'config' => ['label' => 'Active', 'type' => 'checkbox', 'rules' => 'permit_empty']],
        ];
        $source = $this->generator->renderDatasetController(
            'App\\Controllers\\Demo',
            'Tasks',
            'tasks',
            'id_task',
            $fields,
            ['title', 'active'],
        );

        $this->assertGeneratedPhp($source);
        $this->assertStringContainsString("setTableName('tasks')", $source);
        $this->assertStringContainsString("setTableFields(['title', 'active'])", $source);
    }

    public function testEnumBecomesDropdownWithOptionsThatRenderAsPhp(): void
    {
        $config = $this->generator->mapDatasetField((object) ['name' => 'estado', 'type' => "enum('activo','baja')"]);
        $this->assertSame('dropdown', $config['type']);
        $this->assertSame(['activo' => 'Activo', 'baja' => 'Baja'], $config['options']);
        $this->assertStringContainsString('in_list[activo,baja]', $config['rules']);

        // Antes las opciones salían como 'Array' en el controlador generado.
        $statement = $this->generator->renderFieldStatement('estado', $config);
        $this->assertStringNotContainsString('Array', $statement);
        $this->assertStringContainsString("'baja' => 'Baja'", $statement);
        $this->assertGeneratedPhp($this->generator->renderDatasetController('App\\Controllers', 'Altas', 'altas', 'id', [['name' => 'estado', 'config' => $config]], ['estado']));
    }

    public function testPostgresEnumValuesBecomeTheSameDropdownAsAMysqlEnum(): void
    {
        // information_schema reporta un enum de PostgreSQL como USER-DEFINED;
        // los valores llegan aparte (postgresEnumValues()).
        $values = ['small', 'medium', 'large'];
        $size   = $this->generator->mapDatasetField((object) ['name' => 'size', 'type' => 'USER-DEFINED', 'nullable' => true], $values);
        $mood   = $this->generator->mapDatasetField((object) ['name' => 'mood', 'type' => 'USER-DEFINED', 'nullable' => false], $values);

        $expected = [
            'label'   => 'Size',
            'type'    => 'dropdown',
            'rules'   => 'permit_empty|in_list[small,medium,large]',
            'options' => ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large'],
        ];
        $this->assertSame($expected, $size);
        $this->assertEquals(['label' => 'Mood', 'rules' => 'required|in_list[small,medium,large]'] + $expected, $mood);
        $this->assertSame('required|in_list[small,medium,large]', $mood['rules']);

        // Igual que enum('small','medium','large') de MySQL.
        $mysql = $this->generator->mapDatasetField((object) ['name' => 'size', 'type' => "enum('small','medium','large')", 'nullable' => true]);
        $this->assertSame($mysql, $size);

        // Sin valores (dominios u otros tipos): sigue como texto.
        foreach ([null, []] as $none) {
            $other = $this->generator->mapDatasetField((object) ['name' => 'size', 'type' => 'USER-DEFINED', 'nullable' => true], $none);
            $this->assertSame(['label' => 'Size', 'type' => 'text', 'rules' => 'permit_empty'], $other);
        }

        // La regla de imagen/foto sigue teniendo prioridad.
        $foto = $this->generator->mapDatasetField((object) ['name' => 'foto', 'type' => 'USER-DEFINED'], $values);
        $this->assertSame('imageupload', $foto['type']);
    }

    public function testIdSuffixWithoutForeignKeyIsANumberNotABrokenSearch(): void
    {
        $this->assertSame('number', $this->generator->mapDatasetField((object) ['name' => 'cliente_id', 'type' => 'int'])['type']);
    }

    public function testSearchStatementWithAndWithoutDataset(): void
    {
        $this->assertSame(
            "        \$this->addSearch('cliente', 'Tienda\\\\Clientes');",
            $this->generator->renderSearchStatement('cliente', 'customers', 'Tienda\\Clientes', 'Tienda\\Customers')
        );

        $todo = $this->generator->renderSearchStatement('linea', 'product_lines', null, 'Tienda\\Productlines');
        $this->assertStringContainsString('php spark ragnos:make Tienda/Productlines --table product_lines', $todo);
        $this->assertStringContainsString("// \$this->addSearch('linea', 'Tienda\\\\Productlines');", $todo);
        $this->assertSame('Tienda\\Productlines', $this->generator->suggestDatasetName('product_lines', 'Tienda'));
        $this->assertSame('Grupos', $this->generator->suggestDatasetName('grupos'));
    }

    public function testFindDatasetForTableScansControllers(): void
    {
        $dir = sys_get_temp_dir() . '/ragnos-gen-' . bin2hex(random_bytes(4));
        mkdir($dir . '/Escuela', 0777, true);
        file_put_contents($dir . '/Escuela/Grupos.php', "<?php\nclass Grupos extends RDatasetController {\n function __construct() { \$this->setTableName('grupos'); }\n}\n");
        file_put_contents($dir . '/Reporte.php', "<?php\nclass Reporte extends RQueryController {\n function __construct() { \$this->setTableName('alumnos'); }\n}\n");

        try {
            $this->assertSame('Escuela\\Grupos', $this->generator->findDatasetForTable('grupos', $dir));
            $this->assertNull($this->generator->findDatasetForTable('alumnos', $dir), 'Solo cuenta un RDatasetController');
            $this->assertNull($this->generator->findDatasetForTable('nada', $dir));
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    public function testAddMenuEntryInsertsAboveTheMarkerOnce(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'menu') . '.php';
        copy(APPPATH . 'Config/RagnosMenu.php', $file);

        try {
            $entry = ['title' => 'Alumnos', 'url' => 'escuela/alumnos', 'icon' => 'bi-table', 'parent' => 'Escuela'];
            $this->assertSame('added', $this->generator->addMenuEntry($file, $entry));
            $this->assertSame('exists', $this->generator->addMenuEntry($file, $entry));
            $this->assertSame('added', $this->generator->addMenuEntry($file, ['title' => 'Grupos', 'url' => 'escuela/grupos', 'parent' => '']));
            $this->assertSame('added', $this->generator->addMenuEntry($file, ['title' => 'Notas', 'url' => 'escuela/notas', 'groups' => ['Docentes', 'Administrador']]));

            $code = (string) file_get_contents($file);
            $this->assertStringContainsString("['title' => 'Alumnos', 'url' => 'escuela/alumnos', 'icon' => 'bi-table', 'parent' => 'Escuela'],", $code);
            $this->assertStringNotContainsString("'parent' => ''", $code);
            $this->assertStringContainsString("['title' => 'Notas', 'url' => 'escuela/notas', 'groups' => ['Docentes', 'Administrador']],", $code);
            $this->assertLessThan(strpos($code, '// ragnos:make agrega'), strpos($code, 'escuela/grupos'));
            $this->assertGeneratedPhp($code);

            file_put_contents($file, "<?php\n// sin marcador\n");
            $this->assertSame('no-marker', $this->generator->addMenuEntry($file, $entry));
        } finally {
            unlink($file);
        }
    }

    public function testGeneratedQueryEscapesComplexSqlAndIsValidPhp(): void
    {
        $sql    = "SELECT name, '\$value', 'C:\\\\reports' FROM tasks -- keep this comment";
        $source = $this->generator->renderQueryController(
            'App\\Controllers\\Reports',
            'TaskReport',
            $sql,
            'id_task',
            [['name' => 'name', 'config' => ['label' => 'Name', 'type' => 'text']]],
            ['name'],
        );

        $this->assertGeneratedPhp($source);
        $this->assertStringContainsString("setQuery('SELECT name", $source);
        $this->assertStringContainsString("setIdField('id_task')", $source);
    }

    public function testMetadataQueryRemovesTrailingSemicolon(): void
    {
        $this->assertSame('SELECT * FROM tasks LIMIT 0', $this->generator->normalizeMetadataQuery(" SELECT * FROM tasks; \n"));
    }

    public function testEmptyMetadataQueryIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->generator->normalizeMetadataQuery(' ; ');
    }

    private function assertGeneratedPhp(string $source): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ragnos-generator-') . '.php';
        file_put_contents($path, $source);

        try {
            $command = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1';
            $output  = shell_exec($command) ?? '';
            $this->assertStringContainsString('No syntax errors detected', $output);
        } finally {
            @unlink($path);
        }
    }

    public function testRouteWarningsDetectsShadowedFoldersAndSecondCapital(): void
    {
        $dir = sys_get_temp_dir() . '/ragnos_rutas_' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/Proceso.php', '<?php');

        try {
            $this->assertSame([], $this->generator->routeWarnings($dir, 'Tienda', 'Productos'));
            $this->assertStringContainsString('Proceso.php', $this->generator->routeWarnings($dir, 'Proceso', 'Tareas')[0]);
            $this->assertStringContainsString('Inventario/Activosfijos', $this->generator->routeWarnings($dir, 'Inventario', 'ActivosFijos')[0]);
        } finally {
            unlink($dir . '/Proceso.php');
            rmdir($dir);
        }
    }

    /** Un controlador con el nombre de una carpeta la dejaría sin URLs. */
    public function testLaAplicacionNoOcupaNombresDeCarpetasComunes(): void
    {
        foreach (['Proceso', 'Process', 'Catalogos', 'Reportes', 'Ventas'] as $folder) {
            $this->assertFileDoesNotExist(APPPATH . 'Controllers/' . $folder . '.php');
        }
    }
}
