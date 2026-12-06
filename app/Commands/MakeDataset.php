<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Generators\ControllerGenerator;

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
            'added'  => CLI::write("Menú: '{$title}' agregado en app/Config/RagnosMenu.php" . ($parent !== '' ? " (dentro de '{$parent}')" : ''), 'green'),
            'exists' => CLI::write("Menú: ya había una entrada para {$url}.", 'yellow'),
            default  => CLI::write('Menú: no encontré app/Config/RagnosMenu.php o su línea "// ragnos:make agrega..."; agrega la entrada a mano.', 'yellow'),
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
            $controllerName = CLI::prompt('Nombre del Controlador (ej. Tienda/Clientes)');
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
            $tableName = CLI::prompt('Nombre de la Tabla en BD', strtolower($className));
        }

        // 3. Conectar a BD y obtener metadata
        $db = \Config\Database::connect();

        if (!$db->tableExists($tableName)) {
            CLI::error("Error: La tabla '{$tableName}' no existe en la base de datos.");
            return;
        }

        CLI::write("Analizando esquema de la tabla '{$tableName}'...", 'yellow');

        $fields          = $generator->withEnumTypes($db, $tableName, $db->getFieldData($tableName));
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
                ? "Relación: {$column} → addSearch('{$column}', '{$controller}')"
                : "Relación: {$column} apunta a una tabla sin dataset; quedó comentada con el comando para crearlo.", 'light_gray');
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
            CLI::error("Error: El archivo ya existe en {$filePath}");
            return;
        }

        helper('file');
        if (write_file($filePath, $template)) {
            CLI::write('¡Éxito! Dataset creado en:', 'green');
            CLI::write($filePath);
            CLI::write('Recuerda ajustar las etiquetas y reglas según sea necesario.', 'white');
            $this->addToMenu($generator, $className, $namespaceSuffix);
        } else {
            CLI::error("Error al escribir el archivo.");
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
            CLI::error("No encuentro la spec '{$specFile}'.");

            return EXIT_ERROR;
        }

        try {
            $spec = \Ragnos\Generators\DatasetSpec::fromJson((string) file_get_contents($specFile));
            if ($controllerName !== null && $controllerName !== '') {
                $spec = $spec->withController($controllerName);
            }
            $result = $generator->renderFromSpec($spec, APPPATH . 'Controllers');
        } catch (\InvalidArgumentException $e) {
            CLI::error("La spec '{$specFile}' tiene errores:");
            foreach (explode("\n", $e->getMessage()) as $line) {
                CLI::write('  - ' . $line, 'red');
            }

            return EXIT_ERROR;
        }

        $d = $spec->data;
        foreach ($result['searches'] as $column => $controller) {
            CLI::write($controller !== null
                ? "Relación: {$column} → addSearch('{$column}', '{$controller}')"
                : "Relación: {$column} apunta a una tabla sin dataset; quedó comentada con el comando para crearlo.", 'light_gray');
        }

        // Aviso, no error: la spec puede generarse antes de crear la tabla.
        try {
            $db = \Config\Database::connect();
            if (! $db->tableExists($d['table'])) {
                CLI::write("Aviso: la tabla '{$d['table']}' no existe en la base de datos configurada.", 'yellow');
            }
        } catch (\Throwable) {
            CLI::write('Aviso: sin conexión a la base de datos; no pude comprobar la tabla.', 'yellow');
        }

        $savePath = APPPATH . 'Controllers/' . ($d['namespaceSuffix'] !== '' ? str_replace('\\', '/', $d['namespaceSuffix']) . '/' : '');
        $filePath = $savePath . $d['className'] . '.php';

        if ($this->hasFlag('dry-run')) {
            CLI::write("Spec válida. Se crearía {$filePath}" . (is_file($filePath) ? ' (ya existe: no se sobrescribiría)' : '') . ':', 'green');
            CLI::write($result['source']);

            return is_file($filePath) ? EXIT_ERROR : EXIT_SUCCESS;
        }

        if (is_file($filePath)) {
            CLI::error("Error: El archivo ya existe en {$filePath}");

            return EXIT_ERROR;
        }
        if (! is_dir($savePath)) {
            mkdir($savePath, 0755, true);
        }
        if (file_put_contents($filePath, $result['source']) === false) {
            CLI::error('Error al escribir el archivo.');

            return EXIT_ERROR;
        }

        CLI::write('¡Éxito! Dataset creado en:', 'green');
        CLI::write($filePath);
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
