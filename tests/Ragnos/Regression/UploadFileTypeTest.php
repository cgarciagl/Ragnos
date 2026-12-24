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
            array_map('unlink', glob(FCPATH . 'assets/_uplpoc/{,.}[!.,!..]*', GLOB_BRACE) ?: []);
            @unlink(FCPATH . 'assets/_uplpoc/.htaccess');
            @rmdir(FCPATH . 'assets/_uplpoc');
        }
        // La petición de prueba no debe filtrar servicios compartidos a otras pruebas.
        \CodeIgniter\Config\Services::reset(true);
        parent::tearDown();
    }

    /**
     * @param list<string> $downloadExtensions extensiones permitidas como descarga en este campo.
     * @return bool true si el archivo fue aceptado (guardado), false si se rechazó.
     */
    private function upload(string $clientName, string $content, string $clientMime, array $downloadExtensions = []): bool
    {
        $tmp = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($tmp, $content);
        $this->tmp[] = $tmp;

        $file    = new TestUploadedFile($tmp, $clientName, $clientMime, strlen($content), UPLOAD_ERR_OK);
        $request = new TestUploadRequest($file);

        $field = new RFileUploadField('archivo');
        $config = ['uploadPath' => 'assets/_uplpoc'];
        if ($downloadExtensions !== []) {
            $config['downloadExtensions'] = $downloadExtensions;
        }
        $field->loadFromArray($config);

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

    /**
     * Un campo con downloadExtensions=['xml'] (p. ej. facturas CFDI) acepta el
     * XML y deja en la carpeta el .htaccess que lo entrega como descarga.
     */
    public function testXmlAcceptedOnOptInFieldAndGuardWritten(): void
    {
        $cfdi = '<?xml version="1.0"?><cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4"></cfdi:Comprobante>';
        $this->assertTrue(
            $this->upload('factura.xml', $cfdi, 'application/xml', ['xml']),
            'Un XML debe aceptarse en un campo que lo permite como descarga',
        );

        $htaccess = FCPATH . 'assets/_uplpoc/.htaccess';
        $this->assertFileExists($htaccess, 'Debe dejarse el .htaccess de descarga');
        $contents = (string) file_get_contents($htaccess);
        $this->assertStringContainsString('Content-Disposition attachment', $contents);
        $this->assertStringContainsString('X-Content-Type-Options nosniff', $contents);
        $this->assertStringContainsString('ForceType application/octet-stream', $contents);
    }

    /**
     * El opt-in es por extensión: permitir 'xml' no abre la puerta a PHP, HTML
     * ni SVG en ese mismo campo (renombrar un .php a .xml tampoco sirve, porque
     * se revisan todas las extensiones del archivo).
     */
    public function testOptInFieldStillRejectsOtherDangerousTypes(): void
    {
        $this->assertFalse(
            $this->upload('shell.php', "<?php system(\$_GET['c']); ?>", 'application/octet-stream', ['xml']),
            'PHP debe seguir rechazándose aunque el campo permita XML',
        );
        $this->assertFalse(
            $this->upload('p.html', '<html><script>alert(1)</script></html>', 'text/html', ['xml']),
            'HTML debe seguir rechazándose aunque el campo permita XML',
        );
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $this->assertFalse(
            $this->upload('logo.svg', $svg, 'image/svg+xml', ['xml']),
            'SVG debe seguir rechazándose aunque el campo permita XML',
        );
    }

    /**
     * Si un programador pone por error un ejecutable del servidor en
     * downloadExtensions, NO debe entrar: el .htaccess de descarga no protege
     * en Nginx. Se descarta de la lista y, aun forzándolo, se rechaza.
     */
    public function testServerExecutablesNeverAllowedEvenIfListed(): void
    {
        $field = new RFileUploadField('archivo');
        $field->setDownloadExtensions(['php', 'phtml', 'htaccess', 'xml']);
        // Los ejecutables se descartan; solo queda el interpretable.
        $this->assertSame(['xml'], $field->getDownloadExtensions());

        $this->assertFalse(
            $this->upload('shell.php', "<?php system(\$_GET['c']); ?>", 'application/octet-stream', ['php']),
            'PHP debe rechazarse aunque se liste en downloadExtensions',
        );
        $this->assertFalse(
            $this->upload('shell.phtml', "<?php phpinfo(); ?>", 'application/octet-stream', ['phtml']),
            'phtml debe rechazarse aunque se liste en downloadExtensions',
        );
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
