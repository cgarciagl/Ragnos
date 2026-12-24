<?php

namespace Tests\Ragnos\Regression;

use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Ragnos\Models\Fields\RFileUploadField;

/**
 * Regresión (revisión de seguridad, diciembre 2026): los campos de archivo e
 * imagen guardan dentro del webroot público, que sirve el servidor web sin
 * pasar por los filtros de CodeIgniter. Antes solo se bloqueaba código del
 * servidor (PHP, CGI…), pero un .svg o .html con <script> se guardaba y, al
 * abrirlo por su URL, ejecutaba código en el dominio de la aplicación (XSS
 * almacenado). Ahora se bloquean también esos tipos, por extensión y por el
 * tipo MIME real del contenido. Un archivo legítimo (p. ej. una imagen) sigue
 * guardándose.
 */
final class UploadFileTypeTest extends CIUnitTestCase
{
    private string $dir;
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = rtrim(sys_get_temp_dir(), '/') . '/ragnos_upl_' . uniqid();
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        if (is_dir(FCPATH . 'assets/_uplpoc')) {
            array_map('unlink', glob(FCPATH . 'assets/_uplpoc/*') ?: []);
            @rmdir(FCPATH . 'assets/_uplpoc');
        }
        // La petición de prueba no debe filtrar servicios compartidos a otras pruebas.
        \CodeIgniter\Config\Services::reset(true);
        parent::tearDown();
    }

    /** @return bool true si el archivo fue aceptado (guardado), false si se rechazó. */
    private function upload(string $clientName, string $content, string $clientMime): bool
    {
        $tmp = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($tmp, $content);
        $this->tmp[] = $tmp;

        $file    = new TestUploadedFile($tmp, $clientName, $clientMime, strlen($content), UPLOAD_ERR_OK);
        $request = new TestUploadRequest($file);

        $field = new RFileUploadField('archivo');
        $field->loadFromArray(['uploadPath' => 'assets/_uplpoc']);

        try {
            return $field->getDataFromInput($request) !== '';
        } catch (\RuntimeException) {
            return false;
        }
    }

    public function testBrowserRenderedFilesAreRejected(): void
    {
        $script = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.domain)</script></svg>';
        $this->assertFalse($this->upload('logo.svg', $script, 'image/svg+xml'), 'SVG con script debe rechazarse');
        $this->assertFalse($this->upload('p.html', '<html><script>alert(1)</script></html>', 'text/html'), 'HTML debe rechazarse');
        $this->assertFalse($this->upload('p.htm', '<html><script>alert(1)</script></html>', 'text/html'), 'HTM debe rechazarse');
        $this->assertFalse($this->upload('x.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml"><script>1</script></html>', 'application/xhtml+xml'), 'XHTML debe rechazarse');
    }

    public function testServerExecutableFilesAreRejected(): void
    {
        $this->assertFalse($this->upload('shell.php', "<?php system(\$_GET['c']); ?>", 'application/octet-stream'));
        $this->assertFalse($this->upload('shell.phtm', "<?php phpinfo(); ?>", 'application/octet-stream'));
    }

    public function testRealImageIsAccepted(): void
    {
        // PNG de 1x1 válido.
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $this->assertTrue($this->upload('foto.png', $png, 'image/png'), 'Una imagen PNG válida debe guardarse');
    }
}

/** UploadedFile de prueba: isValid()/move() sin una subida HTTP real. */
final class TestUploadedFile extends UploadedFile
{
    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK && is_file($this->getPathname());
    }

    public function move(string $targetPath, ?string $name = null, bool $overwrite = false)
    {
        if (! is_dir($targetPath)) {
            mkdir($targetPath, 0777, true);
        }
        $name ??= $this->getName();
        copy($this->getPathname(), rtrim($targetPath, '/') . '/' . $name);
        $this->hasMoved = true;

        return $this;
    }
}

/** Petición de prueba que devuelve el archivo subido indicado. */
final class TestUploadRequest extends IncomingRequest
{
    public function __construct(private UploadedFile $file)
    {
        $app = new App();
        parent::__construct($app, new \CodeIgniter\HTTP\SiteURI($app), null, new \CodeIgniter\HTTP\UserAgent());
    }

    public function getFile(string $name): ?UploadedFile
    {
        return $this->file->getName() !== '' ? $this->file : null;
    }

    public function getPost($index = null, $filter = null, $flags = null)
    {
        return null;
    }
}
