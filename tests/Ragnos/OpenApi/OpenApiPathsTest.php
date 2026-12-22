<?php

namespace Tests\Ragnos\OpenApi;

use CodeIgniter\Router\AutoRouter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Ragnos\RagnosTestCase;

/**
 * Las rutas que publica OpenAPI deben existir. El Auto Routing solo pone en
 * mayúscula la primera letra de cada segmento: /tienda/clientesordenes busca
 * Tienda/Clientesordenes.php. Con otra mayúscula en el nombre del archivo la
 * ruta funciona en Windows y macOS, pero da 404 en Linux.
 */
final class OpenApiPathsTest extends RagnosTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function entries(): iterable
    {
        foreach ((new \Config\RagnosConfig())->Ragnos_openapi_controllers as $entry) {
            yield $entry['id'] ?? $entry['path'] => [$entry['path'], $entry['class']];
        }
    }

    #[DataProvider('entries')]
    public function testLaRutaPublicadaLlegaASuControlador(string $path, string $class): void
    {
        $router = new AutoRouter([], 'App\\Controllers\\', 'Home', 'index', false);

        $this->assertSame('\\' . $class, $router->getRoute(trim($path, '/'), 'GET')[1]);
    }

    /** Compara contra el nombre real en disco: detecta el fallo también en Windows y macOS. */
    public function testLosControladoresSeAbrenConLaRutaEnMinusculas(): void
    {
        $root  = APPPATH . 'Controllers' . DIRECTORY_SEPARATOR;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $wrong = [];
        foreach ($files as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
            // Clases de apoyo y controladores con ruta propia en Routes.php.
            if ($file->getExtension() !== 'php' || in_array($relative, ['BaseController.php', 'OpenApi.php'], true)) {
                continue;
            }
            $expected = implode('/', array_map('ucfirst', explode('/', strtolower(substr($relative, 0, -4))))) . '.php';
            if ($relative !== $expected) {
                $wrong[] = $relative;
            }
        }

        $this->assertSame([], $wrong);
    }
}
