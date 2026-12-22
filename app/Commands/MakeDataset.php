<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Generators\ControllerGenerator;
use Ragnos\Generators\Msg;

class MakeDataset extends BaseCommand
{
    /**
     * El grupo bajo el que aparecerá el comando al ejecutar 'php spark list'
     */
    protected $group = 'Ragnos';

    /**
     * El nombre del comando para ejecutar en terminal
     */
    protected $name = 'ragnos:make';

    /**
     * Descripción corta
     */
    protected $description = 'Genera un RDatasetController a partir de una tabla de base de datos.';

    /**
     * Definición de argumentos y opciones
     */
    protected $usage = 'ragnos:make [ControllerName] [options]';
    protected $arguments = [
        'name' => 'El nombre de la clase del controlador (ej. Tienda/Productos)',
    ];
    protected $options = [
        '-table' => 'El nombre de la tabla en la BD (si es diferente al nombre del controlador)',
        '-from-spec' => 'Genera el dataset desde una spec JSON (docs/spec/dataset-spec.md), sin leer la tabla: --from-spec=productos.json',
        '-dry-run'   => 'Con --from-spec: valida la spec y muestra el PHP sin escribir nada',
        '-menu'  => 'Agrega el dataset al menú (app/Config/RagnosMenu.php); con valor, dentro de ese desplegable: --menu "Catálogos"',
    ];

    /** La ayuda de `php spark help ragnos:make` sale en el idioma de la aplicación. */
    public function __construct(...$args)
    {
        parent::__construct(...$args);
        $this->description = Msg::t('descDataset');
        $this->arguments   = ['name' => Msg::t('argName')];
        $this->options     = [
            '-table'     => Msg::t('optTable'),
            '-from-spec' => Msg::t('optFromSpec'),
            '-dry-run'   => Msg::t('optDryRun'),
            '-menu'      => Msg::t('optMenu'),
        ];
    }

    /** Valor de --menu: null si no se pidió, '' si va en la barra, o el título del desplegable. */
    private function menuOption(): ?string
    {
        foreach ($_SERVER['argv'] ?? [] as $arg) {
            if (preg_match('/^--?menu=(.*)$/u', (string) $arg, $m)) {
                return trim($m[1], " \"'");
            }
        }

        $value = CLI::getOption('menu');
        if ($value === null && !array_key_exists('menu', CLI::getOptions())) {
            return null;
        }

        return is_string($value) ? trim($value) : '';
    }

    /** Valor de una opción --nombre=valor (el CLI de CodeIgniter no separa el '='). */
    private function optionValue(string $name): ?string
    {
        foreach ($_SERVER['argv'] ?? [] as $arg) {
            if (preg_match('/^--?' . preg_quote($name, '/') . '=(.*)$/u', (string) $arg, $m)) {
                return trim($m[1], " \"'");
            }
        }
        $value = CLI::getOption($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function hasFlag(string $name): bool
    {
        return array_key_exists($name, CLI::getOptions()) || in_array('--' . $name, $_SERVER['argv'] ?? [], true);
    }

    /** @param array{title: string, icon: string, parent: string, groups?: list<string>}|null $fromSpec */
    private function addToMenu(ControllerGenerator $generator, string $className, string $namespaceSuffix, ?array $fromSpec = null): void
    {
        $parent = $this->menuOption();
        if ($parent === null && $fromSpec === null) {
            return;
        }

        // En minúsculas solo si la ruta no tiene mayúsculas internas: con el
        // autoruteo, 'tienda/prodspec' busca la clase Prodspec y no ProdSpec.
        $path = str_replace('\\', '/', ($namespaceSuffix !== '' ? $namespaceSuffix . '\\' : '') . $className);
        $url  = implode('/', array_map('ucfirst', explode('/', strtolower($path)))) === $path ? strtolower($path) : $path;
        $title  = $fromSpec['title'] ?? $className;
        $parent ??= $fromSpec['parent'];
        $result = $generator->addMenuEntry(APPPATH . 'Config/RagnosMenu.php', [
            'title'  => $title,
            'url'    => $url,
            'icon'   => $fromSpec['icon'] ?? 'bi-table',
            'parent' => $parent,
            'groups' => $fromSpec['groups'] ?? [],
        ]);

        match ($result) {
            'added'  => CLI::write(Msg::t('menuAdded', $title) . ($parent !== '' ? Msg::t('menuInside', $parent) : ''), 'green'),
            'exists' => CLI::write(Msg::t('menuExists', $url), 'yellow'),
            default  => CLI::write(Msg::t('menuMissing'), 'yellow'),
        };
    }

    public function run(array $params)
    {
        $generator = new ControllerGenerator();

        $specFile = $this->optionValue('from-spec');
        if ($specFile !== null) {
            return $this->runFromSpec($generator, $specFile, $params[0] ?? null);
        }

        // 1. Obtener nombre del controlador
        $controllerName = array_shift($params);

        if (empty($controllerName)) {
            $controllerName = CLI::prompt(Msg::t('promptController'));
        }

        // Normalizar rutas y namespaces
        $pathParts       = explode('/', str_replace('\\', '/', $controllerName));
        $className       = array_pop($pathParts);
        $namespaceSuffix = implode('\\', $pathParts);
        $namespace       = 'App\\Controllers' . ($namespaceSuffix ? '\\' . $namespaceSuffix : '');

        // 2. Obtener tabla de BD
        // optionValue(): con --table=nombre, CLI::getOption() no separa el '='
        // y la tabla indicada se ignoraba.
        $tableName = $this->optionValue('table');
        if (empty($tableName)) {
            // Intentar adivinar el nombre de la tabla (plural minúsculas) si no se provee
            $tableName = CLI::prompt(Msg::t('promptTable'), strtolower($className));
        }

        // 3. Conectar a BD y obtener metadata
        $db = \Config\Database::connect();

        if (!$generator->tableExists($db, $tableName)) {
            CLI::error(Msg::t('tableMissing', $tableName));
            return;
        }

        CLI::write(Msg::t('analyzingTable', $tableName), 'yellow');

        $fields          = $generator->withEnumTypes($db, $tableName, $generator->fieldData($db, $tableName));
        $pkInfo     = $generator->detectPrimaryKey($db, $tableName, $fields);
        $primaryKey = $pkInfo['name'];
        if ($pkInfo['warning'] !== null) {
            CLI::write($pkInfo['warning'], 'yellow');
        }
        // 4. Campos, grilla y relaciones (llaves foráneas → addSearch)
        $built           = $generator->buildDatasetFields($db, $tableName, $fields, $pkInfo, APPPATH . 'Controllers', $namespaceSuffix);
        $generatedFields = $built['fields'];
        $gridFields      = $built['grid'];

        foreach ($built['searches'] as $column => $controller) {
            CLI::write($controller !== null
                ? Msg::t('relation', $column, $controller)
                : Msg::t('relationNoDataset', $column), 'light_gray');
        }

        // 5. Generar el contenido del archivo
        $template = $this->generateControllerSource(
            $namespace,
            $className,
            $tableName,
            $primaryKey,
            $generatedFields,
            $gridFields,
            $pkInfo['autoIncrement'],
        );

        // 6. Guardar archivo
        $savePath = APPPATH . 'Controllers/' . ($namespaceSuffix ? $namespaceSuffix . '/' : '');

        if (!is_dir($savePath)) {
            mkdir($savePath, 0755, true);
        }

        $filePath = $savePath . $className . '.php';

        if (file_exists($filePath)) {
            CLI::error(Msg::t('fileExists', $filePath));
            return;
        }

        helper('file');
        if (write_file($filePath, $template)) {
            CLI::write(Msg::t('success'), 'green');
            CLI::write($filePath);
            CLI::write(Msg::t('adjustLabels'), 'white');
            foreach ($generator->routeWarnings(APPPATH . 'Controllers', $namespaceSuffix, $className) as $warning) {
                CLI::write($warning, 'yellow');
            }
            $this->addToMenu($generator, $className, $namespaceSuffix);
        } else {
            CLI::error(Msg::t('writeError'));
        }
    }

    /** ragnos:make --from-spec=archivo.json [--dry-run]: todo sale de la spec. */
    private function runFromSpec(ControllerGenerator $generator, string $specFile, ?string $controllerName): int
    {
        // spark cambia el directorio de trabajo a public/: una ruta relativa se
        // busca desde donde se escribió el comando y, si no, desde la raíz.
        if (! preg_match('#^([A-Za-z]:)?[/\\\\]#', $specFile)) {
            foreach ([getenv('PWD') ?: null, ROOTPATH] as $base) {
                if ($base !== null && is_file(rtrim($base, '/\\') . '/' . $specFile)) {
                    $specFile = rtrim($base, '/\\') . '/' . $specFile;
                    break;
                }
            }
        }
        if (! is_file($specFile) || ! is_readable($specFile)) {
            CLI::error(Msg::t('specMissing', $specFile));

            return EXIT_ERROR;
        }

        try {
            $spec = \Ragnos\Generators\DatasetSpec::fromJson((string) file_get_contents($specFile));
            if ($controllerName !== null && $controllerName !== '') {
                $spec = $spec->withController($controllerName);
            }
            $result = $generator->renderFromSpec($spec, APPPATH . 'Controllers');
        } catch (\InvalidArgumentException $e) {
            CLI::error(Msg::t('specErrors', $specFile));
            foreach (explode("\n", $e->getMessage()) as $line) {
                CLI::write('  - ' . $line, 'red');
            }

            return EXIT_ERROR;
        }

        $d = $spec->data;
        foreach ($result['searches'] as $column => $controller) {
            CLI::write($controller !== null
                ? Msg::t('relation', $column, $controller)
                : Msg::t('relationNoDataset', $column), 'light_gray');
        }

        // Aviso, no error: la spec puede generarse antes de crear la tabla.
        try {
            $db = \Config\Database::connect();
            if (! $generator->tableExists($db, $d['table'])) {
                CLI::write(Msg::t('tableMissingWarn', $d['table']), 'yellow');
            }
        } catch (\Throwable) {
            CLI::write(Msg::t('noDbWarn'), 'yellow');
        }

        $savePath = APPPATH . 'Controllers/' . ($d['namespaceSuffix'] !== '' ? str_replace('\\', '/', $d['namespaceSuffix']) . '/' : '');
        $filePath = $savePath . $d['className'] . '.php';

        if ($this->hasFlag('dry-run')) {
            CLI::write(Msg::t('dryRun', $filePath, is_file($filePath) ? Msg::t('dryRunExists') : ''), 'green');
            CLI::write($result['source']);

            return is_file($filePath) ? EXIT_ERROR : EXIT_SUCCESS;
        }

        if (is_file($filePath)) {
            CLI::error(Msg::t('fileExists', $filePath));

            return EXIT_ERROR;
        }
        if (! is_dir($savePath)) {
            mkdir($savePath, 0755, true);
        }
        if (file_put_contents($filePath, $result['source']) === false) {
            CLI::error(Msg::t('writeError'));

            return EXIT_ERROR;
        }

        CLI::write(Msg::t('success'), 'green');
        CLI::write($filePath);
        foreach ($generator->routeWarnings(APPPATH . 'Controllers', $d['namespaceSuffix'], $d['className']) as $warning) {
            CLI::write($warning, 'yellow');
        }
        // Con access.groups, la entrada del menú solo la ven esos grupos.
        $this->addToMenu($generator, $d['className'], $d['namespaceSuffix'], $d['menu'] !== null ? $d['menu'] + ['groups' => $d['groups']] : null);

        return EXIT_SUCCESS;
    }

    public function generateControllerSource(
        string $namespace,
        string $className,
        string $tableName,
        string $primaryKey,
        array $fields,
        array $gridFields,
        ?bool $autoIncrement = null,
    ): string {
        return (new ControllerGenerator())->renderDatasetController(
            $namespace,
            $className,
            $tableName,
            $primaryKey,
            $fields,
            $gridFields,
            $autoIncrement,
        );
    }

}
