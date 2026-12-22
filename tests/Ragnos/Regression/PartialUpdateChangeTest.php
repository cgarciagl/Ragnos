<?php

namespace App\Controllers\CambiosParciales {

    use Ragnos\Controllers\RDatasetController;

    /** Una orden cuyo vehículo no se cambia: la regla usa fieldHasChanged(). */
    final class Ordenes extends RDatasetController
    {
        /** @var array<string, bool> lo que respondió fieldHasChanged() en los hooks */
        public static array $changed = [];

        public function __construct()
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('cambio_ordenes');
            $this->setIdField('id');
            $this->addField('placas', ['label' => 'Placas']);
            $this->addField('estado', ['label' => 'Estado']);
            $this->addField('folio', ['label' => 'Folio', 'rules' => 'readonly']);
            $this->setTableFields(['placas', 'estado']);
        }

        public function _beforeUpdate(&$data)
        {
            if (fieldHasChanged('placas')) {
                raise('El vehículo no se cambia.');
            }
        }

        public function _afterUpdate()
        {
            foreach (['placas', 'estado', 'folio'] as $field) {
                self::$changed[$field] = fieldHasChanged($field);
            }
        }
    }
}

namespace Tests\Ragnos\Regression {

    use App\Controllers\CambiosParciales\Ordenes;
    use CodeIgniter\HTTP\Files\UploadedFile;
    use CodeIgniter\HTTP\IncomingRequest;
    use Config\Services;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * La API y MCP permiten enviar solo los campos que cambian. Para
     * fieldHasChanged(), un campo que la petición no menciona no cambió.
     */
    final class PartialUpdateChangeTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            Ordenes::$changed = [];
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('cambio_ordenes'));
            $this->db->query('CREATE TABLE cambio_ordenes (' . self::autoIncrementPk('id') . ', placas VARCHAR(10), estado VARCHAR(10), folio VARCHAR(10))');
            $this->db->table('cambio_ordenes')->insert(['placas' => 'TRV-002', 'estado' => 'A', 'folio' => 'F1']);
        }

        protected function tearDown(): void
        {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('cambio_ordenes'));
            $this->resetRequest();
            parent::tearDown();
        }

        /** @return array<string, string> errores */
        private function save(array $post): array
        {
            $dataset = new Ordenes();
            $this->setPost($post);
            $dataset->modelo->processFormInput();

            return $dataset->modelo->errors;
        }

        private function row(): array
        {
            return $this->db->table('cambio_ordenes')->select('placas, estado, folio')->where('id', 1)->get()->getRowArray();
        }

        public function testUnCampoQueNoSeEnvioNoCambio(): void
        {
            $this->assertSame([], $this->save(['id' => '1', 'estado' => 'E']));
            $this->assertSame(['placas' => 'TRV-002', 'estado' => 'E', 'folio' => 'F1'], $this->row());
            $this->assertSame(['placas' => false, 'estado' => true, 'folio' => false], Ordenes::$changed);
        }

        public function testReenviarElMismoValorNoEsUnCambio(): void
        {
            $this->assertSame([], $this->save(['id' => '1', 'placas' => 'TRV-002', 'estado' => 'E', 'folio' => 'F1']));
            $this->assertSame('E', $this->row()['estado']);
        }

        public function testUnCambioRealSeDetectaYSeRechaza(): void
        {
            $this->assertSame('El vehículo no se cambia.', $this->save(['id' => '1', 'placas' => 'XXX-999'])['general_error'] ?? null);
            $this->assertNotSame([], $this->save(['id' => '1', 'placas' => '']), 'Vaciar el campo también es cambiarlo');
            $this->assertSame('TRV-002', $this->row()['placas']);
        }

        public function testReadonlySigueProtegidoEnActualizacionesParciales(): void
        {
            $this->assertArrayHasKey('folio', $this->save(['id' => '1', 'folio' => 'F9']));
            $this->assertArrayHasKey('folio', $this->save(['id' => '1', 'folio' => '']));
            $this->assertSame('F1', $this->row()['folio']);
        }

        public function testNingunDatoExtraDelClienteSaltaElReadonly(): void
        {
            foreach ([
                ['folio' => 'F9', 'Ragnos_current_folio' => 'F1'],
                ['Ragnos_value_ant_folio' => 'F1'],
                ['folio' => 'F9', 'Ragnos_value_ant_folio' => 'F9'],
            ] as $extra) {
                $this->save(['id' => '1', 'estado' => 'E'] + $extra);
                $this->assertSame('F1', $this->row()['folio'], json_encode($extra));
            }
        }

        public function testElFormularioWebSigueIgual(): void
        {
            $form = [
                'id' => '1', 'Ragnos_value_ant_id' => '1',
                'placas' => 'TRV-002', 'Ragnos_value_ant_placas' => 'TRV-002',
                'estado' => 'T', 'Ragnos_value_ant_estado' => 'A',
                'folio' => 'F1', 'Ragnos_value_ant_folio' => 'F1',
            ];
            $this->assertSame([], $this->save($form));
            $this->assertSame('T', $this->row()['estado']);

            // El formulario conocía el campo (mandó su valor anterior) y llegó sin él.
            unset($form['placas']);
            $this->assertArrayHasKey('general_error', $this->save($form));
        }

        public function testCuerpoJsonParcial(): void
        {
            foreach (['{"id":1,"estado":"E"}' => false, '{"id":1,"placas":"X"}' => true, '{"id":1,"placas":null}' => false] as $json => $expected) {
                $this->resetRequest();
                $request = Services::incomingrequest(null, false)->setBody($json);
                $request->setHeader('Content-Type', 'application/json');
                Services::injectMock('request', $request);
                \setOldRecordCache(['id' => 1, 'placas' => 'TRV-002', 'estado' => 'A']);

                $this->assertSame($expected, \fieldHasChanged('placas'), $json);
            }
        }

        public function testUnBuscadorCuentaPorSuLlaveAunqueFalteElTexto(): void
        {
            \setOldRecordCache(['cliente' => 1]);
            $this->assertFalse(\fieldHasChanged('cliente'));

            $this->setPost(['Ragnos_id_cliente' => '2']);
            $this->assertTrue(\fieldHasChanged('cliente'));
        }

        public function testUnArchivoCambiaSiSeSubeOSeBorra(): void
        {
            \setOldRecordCache(['foto' => 'a.jpg']);
            $this->assertFalse(\fieldHasChanged('foto'));

            $this->setPost(['delete_foto' => '1']);
            $this->assertTrue(\fieldHasChanged('foto'));

            $file = $this->createMock(UploadedFile::class);
            $file->method('isValid')->willReturn(true);
            $request = $this->createMock(IncomingRequest::class);
            $request->method('getFile')->willReturn($file);
            Services::injectMock('request', $request);
            $this->assertTrue(\fieldHasChanged('foto'), 'Por la API llega solo el archivo');
        }
    }
}
