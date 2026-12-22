<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Generators\ControllerGenerator;
use Ragnos\Generators\Msg;

class MakeQuery extends BaseCommand
{
    /**
     * El grupo bajo el que aparecerá el comando al ejecutar 'php spark list'
     */
    protected $group = 'Ragnos';

    /**
     * El nombre del comando para ejecutar en terminal
     */
    protected $name = 'ragnos:make:query';

    /**
     * Descripción corta
     */
    protected $description = 'Genera un RQueryController a partir de una consulta SQL.';

    /**
     * Definición de argumentos y opciones
     */
    protected $usage = 'ragnos:make:query [ControllerName] [options]';
    protected $arguments = [
        'name' => 'El nombre de la clase del controlador (ej. Dashboard/Ventas)',
    ];
    protected $options = [
        '-query' => 'La consulta SQL (entre comillas)',
    ];

    /** La ayuda de `php spark help ragnos:make:query` sale en el idioma de la aplicación. */
    public function __construct(...$args)
    {
        parent::__construct(...$args);
        $this->description = Msg::t('descQuery');
        $this->arguments   = ['name' => Msg::t('argQueryName')];
        $this->options     = ['-query' => Msg::t('optQuery')];
    }

    public function run(array $params)
    {
        $generator = new ControllerGenerator();

        // 1. Obtener nombre del controlador
        $controllerName = array_shift($params);

        if (empty($controllerName)) {
            $controllerName = CLI::prompt(Msg::t('promptQueryController'));
        }

        // Normalizar rutas y namespaces
        $pathParts       = explode('/', str_replace('\\', '/', $controllerName));
        $className       = array_pop($pathParts);
        $namespaceSuffix = implode('\\', $pathParts);
        $namespace       = 'App\\Controllers' . ($namespaceSuffix ? '\\' . $namespaceSuffix : '');

        // 2. Obtener Query
        $sql = CLI::getOption('query');
        if (empty($sql)) {
            $sql = CLI::prompt(Msg::t('promptQuery'));
        }

        // 3. Conectar a BD y validar query (obtener metadata)
        $db = \Config\Database::connect();

        try {
            // Límite 0: solo el esquema. SQLite necesita una fila para dar los tipos.
            $limit       = $db->getPlatform() === 'SQLite3' ? 1 : 0;
            // Con nombres entre acentos graves (esquemas camelCase), PostgreSQL
            // necesita la traducción a comillas dobles; el archivo generado
            // conserva la consulta original (setQuery() la traduce al correr).
            $metadataSql = \Ragnos\Database\PortableSql::translate($generator->normalizeMetadataQuery($sql, $limit), $db);
            $queryResult = $db->query($metadataSql);
            $fields      = $queryResult->getFieldData();
            $sampleRow   = $limit > 0 ? ($queryResult->getRowArray() ?? []) : [];
        } catch (\Throwable $th) {
            CLI::error(Msg::t('queryError', $th->getMessage()));
            return;
        }

        CLI::write(Msg::t('analyzingQuery'), 'yellow');

        $primaryKey      = 'id'; // Placeholder o intentar detectar
        $generatedFields = [];
        $gridFields      = [];

        // 4. Lógica de Mapeo
        foreach ($fields as $field) {

            // Para queries, no siempre hay primary_key marcada en el metadata del result set
            // pero si existe la propiedad, la usamos.
            if (isset($field->primary_key) && $field->primary_key) {
                $primaryKey = $field->name;
            }

            $generatedFields[] = [
                'name'   => $field->name,
                'config' => $generator->mapQueryField($field, $sampleRow[$field->name] ?? null),
            ];

            // Agregar a la grilla por defecto (los primeros 5)
            if (count($gridFields) < 5) {
                $gridFields[] = $field->name;
            }
        }

        // PostgreSQL y SQLite no marcan la clave en el resultado de una
        // consulta (MySQL sí, por la tabla de origen): se usa una columna "id"
        // o, si no hay, la primera, igual en los tres motores.
        if ($primaryKey === 'id' && $fields !== [] && !in_array('id', array_column($fields, 'name'), true)) {
            $primaryKey = $fields[0]->name;
            CLI::write(Msg::t('queryKey', $primaryKey), 'yellow');
        }

        // 5. Generar el contenido del archivo
        $template = $this->generateControllerSource(
            $namespace,
            $className,
            $sql,
            $primaryKey,
            $generatedFields,
            $gridFields,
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
            CLI::write(Msg::t('successQuery'), 'green');
            CLI::write($filePath);
            CLI::write(Msg::t('adjustLabels'), 'white');
            foreach ($generator->routeWarnings(APPPATH . 'Controllers', $namespaceSuffix, $className) as $warning) {
                CLI::write($warning, 'yellow');
            }
        } else {
            CLI::error(Msg::t('writeError'));
        }
    }

    public function generateControllerSource(
        string $namespace,
        string $className,
        string $query,
        string $primaryKey,
        array $fields,
        array $gridFields,
    ): string {
        return (new ControllerGenerator())->renderQueryController(
            $namespace,
            $className,
            $query,
            $primaryKey,
            $fields,
            $gridFields,
        );
    }

}
