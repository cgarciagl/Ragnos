<?php

namespace App\Controllers\SeguridadArchivos {

    use Ragnos\Controllers\RDatasetController;

    /**
     * Dataset con un campo de archivo privado y seguridad por fila: cada quien
     * ve solo sus expedientes. El login se verifica en otras pruebas, aquí se
     * neutraliza para centrarse en el permiso por registro y la ruta segura.
     */
    final class Expedientes extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('seg_expedientes');
            $this->setIdField('id');
            $this->addField('dueno', ['label' => 'Dueño']);
            $this->addField('archivo', ['label' => 'Documento', 'type' => 'fileupload', 'uploadPath' => '_exppoc', 'private' => true]);
            $this->addField('foto', ['label' => 'Foto', 'type' => 'imageupload', 'uploadPath' => '_exppoc', 'private' => true]);
        }

        public function checkLogin(): void
        {
            // Login cubierto por otras pruebas; aquí se da por hecho.
        }

        public function _filters()
        {
            $this->modelo->builder()->where('dueno', 'ana');
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\SeguridadArchivos\Expedientes;
    use CodeIgniter\Config\Services;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * La ruta de descarga de archivos privados (<dataset>/file/<id>?f=<campo>)
     * exige que el registro sea visible para el usuario y nunca sirve una ruta
     * que se salga de la carpeta del campo.
     */
    final class FilePrivacyScopeTest extends RagnosTestCase
    {
        use RequestSimulator;

        private string $privDir;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();

            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('seg_expedientes'));
            $this->db->query('CREATE TABLE seg_expedientes (' . self::autoIncrementPk('id') . ', dueno VARCHAR(20), archivo VARCHAR(255), foto VARCHAR(255))');

            $this->privDir = rtrim(WRITEPATH, '/\\') . '/uploads/_exppoc';
            if (! is_dir($this->privDir)) {
                mkdir($this->privDir, 0777, true);
            }
            file_put_contents($this->privDir . '/propio.pdf', "%PDF-1.4\nmío\n");
            file_put_contents($this->privDir . '/ajeno.pdf', "%PDF-1.4\najeno\n");
            $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
            file_put_contents($this->privDir . '/propio.png', $png);

            $this->db->table('seg_expedientes')->insertBatch([
                ['dueno' => 'ana', 'archivo' => '_exppoc/propio.pdf', 'foto' => '_exppoc/propio.png'],
                ['dueno' => 'luis', 'archivo' => '_exppoc/ajeno.pdf', 'foto' => ''],
            ]);
        }

        protected function tearDown(): void
        {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('seg_expedientes'));
            array_map('unlink', glob($this->privDir . '/{,.}[!.,!..]*', GLOB_BRACE) ?: []);
            @rmdir($this->privDir);
            Services::reset(true);
            parent::tearDown();
        }

        private function controller(): Expedientes
        {
            $ctrl = new Expedientes();
            $ctrl->initController(service('request'), service('response'), service('logger'));

            return $ctrl;
        }

        public function testSirveElArchivoDeUnRegistroVisible(): void
        {
            $resp = $this->controller()->file('1', 'archivo');

            $this->assertSame(200, $resp->getStatusCode());
            $this->assertStringContainsString('mío', $resp->getBody());
            $this->assertStringContainsString('attachment', $resp->getHeaderLine('Content-Disposition'));
            $this->assertSame('nosniff', $resp->getHeaderLine('X-Content-Type-Options'));
        }

        public function testUnaImagenPrivadaSeSirveEnLinea(): void
        {
            $resp = $this->controller()->file('1', 'foto');

            $this->assertSame(200, $resp->getStatusCode());
            $this->assertStringStartsWith('image/', $resp->getHeaderLine('Content-Type'));
            $this->assertSame('inline', $resp->getHeaderLine('Content-Disposition'));
        }

        public function testNoSirveElArchivoDeUnRegistroAjeno(): void
        {
            // El registro 2 es de 'luis'; _filters() lo oculta para este usuario.
            $resp = $this->controller()->file('2', 'archivo');

            $this->assertSame(404, $resp->getStatusCode());
            $this->assertEmpty($resp->getBody());
        }

        public function testCampoInexistenteONoDeArchivoDa404(): void
        {
            $this->assertSame(404, $this->controller()->file('1', 'dueno')->getStatusCode());
            $this->assertSame(404, $this->controller()->file('1', 'noexiste')->getStatusCode());
        }

        public function testRutaManipuladaEnLaColumnaNoSeSirve(): void
        {
            // Simula un valor alterado (p. ej. por la API) que intenta salir de la carpeta.
            $this->db->table('seg_expedientes')->where('id', 1)->update(['archivo' => '../../../../etc/passwd']);

            $resp = $this->controller()->file('1', 'archivo');
            $this->assertSame(404, $resp->getStatusCode());
        }
    }
}
