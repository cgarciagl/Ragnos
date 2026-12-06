<?php

declare(strict_types=1);

namespace Ragnos\Audit;

/**
 * Nombres legibles para el explorador de auditoría: el título del dataset que
 * usa cada tabla y la etiqueta de cada campo.
 *
 * La bitácora guarda nombres de tabla y de columna. Para mostrar "Clientes" y
 * "Límite de crédito" en lugar de customers y creditLimit, se leen los
 * archivos de app/Controllers buscando setTableName(), setTitle() y las
 * etiquetas de addField(). No se instancia ningún dataset (eso dispararía sus
 * permisos y consultas): es una lectura de texto, y si algo no se reconoce se
 * muestra el nombre de la columna, como antes.
 */
final class AuditLabels
{
    /** @var array<string, array{title: string, fields: array<string, string>}>|null */
    private ?array $map = null;

    public function __construct(private ?string $root = null)
    {
    }

    public function title(string $table): ?string
    {
        $title = $this->map()[$table]['title'] ?? '';

        return $title !== '' ? $title : null;
    }

    public function field(string $table, string $field): ?string
    {
        return $this->map()[$table]['fields'][$field] ?? null;
    }

    /** @return array<string, array{title: string, fields: array<string, string>}> */
    private function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }
        $this->map = [];
        $root      = $this->root ?? APPPATH . 'Controllers';
        if (! is_dir($root)) {
            return $this->map;
        }

        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        foreach ($files as $path) {
            $code = (string) file_get_contents($path);
            if (! preg_match('/->setTableName\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $code, $table)) {
                continue;
            }
            $table = $table[1];
            $entry = $this->map[$table] ?? ['title' => '', 'fields' => []];

            if ($entry['title'] === '' && preg_match('/->setTitle\(\s*[\'"]([^\'"]+)[\'"]\s*\)/', $code, $title)) {
                $entry['title'] = $title[1];
            }
            if (preg_match_all('/->addField\(\s*[\'"](\w+)[\'"]\s*,/', $code, $fields, PREG_OFFSET_CAPTURE)) {
                foreach ($fields[1] as [$name, $offset]) {
                    // La etiqueta, dentro de las opciones de esa llamada (antes del siguiente addField).
                    $chunk = substr($code, $offset, 400);
                    $next  = strpos($chunk, '->addField(');
                    $chunk = $next === false ? $chunk : substr($chunk, 0, $next);
                    if (! isset($entry['fields'][$name]) && preg_match('/[\'"]label[\'"]\s*=>\s*[\'"]([^\'"]+)[\'"]/', $chunk, $label)) {
                        $entry['fields'][$name] = $label[1];
                    }
                }
            }
            $this->map[$table] = $entry;
        }

        return $this->map;
    }
}
