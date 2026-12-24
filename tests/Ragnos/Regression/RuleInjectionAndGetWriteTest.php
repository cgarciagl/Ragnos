<?php

namespace App\Controllers\SeguridadReglas {

    use Ragnos\Controllers\RDatasetController;

    /**
     * Dataset mínimo con un campo is_unique. El login se da por hecho (se
     * verifica en otras pruebas) para centrarse en dos fallas de seguridad:
     * la inyección de reglas de validación y los cambios de estado por GET.
     */
    final class Cuentas extends RDatasetController
    {
        public function __construct()
        {
            parent::__construct();
            $this->setTableName('seg_cuentas');
            $this->setIdField('id');
            $this->addField('codigo', ['label' => 'Código', 'rules' => 'required|is_unique']);
            $this->addField('nombre', ['label' => 'Nombre']);
        }

        public function checkLogin(): void
        {
            // Cubierto por otras pruebas.
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\SeguridadReglas\Cuentas;
    use CodeIgniter\Config\Services;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * Revisión de seguridad (diciembre 2026). Dos fallas confirmadas en el
     * laboratorio y corregidas:
     *
     * 1) RCE por inyección de regla de validación: el id del registro (que el
     *    cliente manda en Ragnos_value_ant_<pk>) se interpolaba en la cadena de
     *    la regla is_unique. Un valor como "0]|passthru|max_length[9" inyectaba
     *    una regla nueva, y como CodeIgniter ejecuta como callable cualquier
     *    regla que sea una función de PHP, se lograba ejecución de código.
     *
     * 2) CSRF por GET: save/delete/bulk/import respondían a peticiones GET; el
     *    token CSRF solo se exige en métodos inseguros, así que un GET cambiaba
     *    datos sin token (un enlace o <img src> bastaba). Ahora devuelven 405.
     */
    final class RuleInjectionAndGetWriteTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();

            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('seg_cuentas'));
            $this->db->query('CREATE TABLE seg_cuentas (' . self::autoIncrementPk('id') . ', codigo VARCHAR(80), nombre VARCHAR(80))');
        }

        protected function tearDown(): void
        {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('seg_cuentas'));
            Services::reset(true);
            parent::tearDown();
        }

        private function controller(): Cuentas
        {
            $ctrl = new Cuentas();
            $ctrl->initController(service('request'), service('response'), service('logger'));

            return $ctrl;
        }

        public function testInyeccionDeReglaNoEjecutaCodigo(): void
        {
            $sentinel = rtrim(WRITEPATH, '/\\') . '/seg_rce_' . bin2hex(random_bytes(4));
            @unlink($sentinel);

            // El valor del campo es lo que recibiría la función inyectada; el
            // id anterior lleva el payload que intenta inyectar |passthru|.
            $this->setPost([
                'Ragnos_action'           => 'update',
                'id'                      => '1',
                'Ragnos_value_ant_id'     => "0]|passthru|max_length[200",
                'codigo'                  => 'touch ' . $sentinel,
                'nombre'                  => 'x',
            ]);

            $this->controller()->modelo->processFormInput();

            $this->assertFileDoesNotExist($sentinel, 'La regla inyectada NO debe ejecutarse (RCE).');
            @unlink($sentinel);
        }

        public function testIsUniqueSigueFuncionando(): void
        {
            $this->db->table('seg_cuentas')->insert(['codigo' => 'ABC', 'nombre' => 'Primero']);

            // Alta de otro registro con el mismo código: debe fallar la unicidad.
            $this->resetRequest();
            $this->setPost(['Ragnos_action' => 'insert', 'codigo' => 'ABC', 'nombre' => 'Segundo']);
            $model = $this->controller()->modelo;
            $model->processFormInput();

            $this->assertArrayHasKey('codigo', $model->errors);
            $this->assertSame(1, $this->db->table('seg_cuentas')->where('codigo', 'ABC')->countAllResults());
        }

        public function testLlaveDeTextoConCaracteresEspecialesNoDaFalsoDuplicado(): void
        {
            // La unicidad se valida ligando la llave como parámetro, así que una
            // PK de texto con caracteres especiales identifica bien al registro:
            // editarlo no debe reportar que su propio valor está duplicado.
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('seg_cuentas'));
            $this->db->query('CREATE TABLE seg_cuentas (id VARCHAR(40) PRIMARY KEY, codigo VARCHAR(80), nombre VARCHAR(80))');
            $this->db->table('seg_cuentas')->insert(['id' => 'a]b|c', 'codigo' => 'UNICO', 'nombre' => 'x']);

            $this->injectMethod('POST');
            $this->setPost([
                'Ragnos_action'       => 'update',
                'id'                  => 'a]b|c',
                'Ragnos_value_ant_id' => 'a]b|c',
                'codigo'              => 'UNICO',
                'nombre'              => 'y',
            ]);
            $model = $this->controller()->modelo;
            $model->processFormInput();

            $this->assertArrayNotHasKey('codigo', $model->errors, 'Editar el propio registro no es un duplicado.');
        }

        public function testGuardarPorGetSeRechaza(): void
        {
            $this->injectMethod('GET');
            $resp = $this->controller()->save();

            $this->assertSame(405, $resp->getStatusCode());
            $this->assertSame(0, $this->db->table('seg_cuentas')->countAllResults());
        }

        public function testBorrarPorGetSeRechaza(): void
        {
            $this->db->table('seg_cuentas')->insert(['codigo' => 'DEL', 'nombre' => 'x']);

            $this->injectMethod('GET');
            $resp = $this->controller()->delete('1');

            $this->assertSame(405, $resp->getStatusCode());
            $this->assertSame(1, $this->db->table('seg_cuentas')->countAllResults(), 'El GET no debe borrar.');
        }

        public function testGuardarPorPostSiFunciona(): void
        {
            $this->injectMethod('POST');
            $this->setPost(['Ragnos_action' => 'insert', 'codigo' => 'POSTOK', 'nombre' => 'ok']);
            $resp = $this->controller()->save();

            $this->assertNotSame(405, $resp->getStatusCode());
            $this->assertSame(1, $this->db->table('seg_cuentas')->where('codigo', 'POSTOK')->countAllResults());
        }

        /** Reemplaza la petición activa por una con el método HTTP indicado. */
        private function injectMethod(string $method): void
        {
            $request = Services::incomingrequest(null, false)->withMethod($method);
            Services::injectMock('request', $request);
        }
    }
}
