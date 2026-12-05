<?php

namespace Tests\Ragnos\Integration;

use Tests\Ragnos\RagnosTestCase;
use Tests\Support\CrudTestSetup;

/**
 * Integridad de las transacciones de alta/edición/baja en los tres motores.
 *
 * Dentro de una transacción, una consulta que falla no lanza excepción en
 * CodeIgniter: devuelve false y marca transStatus(). En PostgreSQL, además,
 * la transacción queda abortada y el COMMIT final se convierte en ROLLBACK
 * sin error: el usuario veía "registro creado" y no se guardaba nada.
 */
class TransactionIntegrityTest extends RagnosTestCase
{
    use CrudTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $sessionConfig = config('Session');
        if ($sessionConfig !== null && property_exists($sessionConfig, 'driver')) {
            $sessionConfig->driver   = \CodeIgniter\Session\Handlers\FileHandler::class;
            $sessionConfig->savePath = WRITEPATH . 'session';
        }
        $this->initCrudTest('tx_items', ['nombre' => ['type' => 'TEXT']], ['nombre'], enableAudit: true);
        $this->controller->onBeforeInsert = static function (&$data): void {};
    }

    protected function tearDown(): void
    {
        $this->cleanupCrudTest();
        parent::tearDown();
    }

    private function rows(): int
    {
        return (int) $this->db->table('tx_items')->countAllResults();
    }

    public function testConsultaFallidaEnUnHookCancelaElAltaYAvisa(): void
    {
        $this->controller->onAfterInsert = function (): void {
            // Un hook que corre SQL que falla (dentro de la transacción no lanza).
            $this->db->query('INSERT INTO tabla_que_no_existe (x) VALUES (1)');
        };
        $this->setPost(['nombre' => 'Uno']);
        $this->model->processFormInput();

        $this->assertArrayHasKey('general_error', $this->model->errors);
        $this->assertNull($this->model->insertedId);
        $this->assertSame(0, $this->rows());
    }

    public function testFalloDeLaAuditoriaNoPierdeElAlta(): void
    {
        // Bitácora rota (p. ej. record_id demasiado largo o tabla mal creada):
        // el registro se guarda igual en los tres motores y no queda bloqueado.
        $this->db->query('DROP TABLE gen_audit_logs');
        $this->setPost(['nombre' => 'Dos']);
        $this->model->processFormInput();

        $this->assertSame([], $this->model->errors);
        $this->assertSame(1, $this->rows());

        // Y la conexión queda usable para el siguiente guardado.
        $this->setPost(['nombre' => 'Tres']);
        $this->model->processFormInput();
        $this->assertSame([], $this->model->errors);
        $this->assertSame(2, $this->rows());
    }

    private function createChildTable(): void
    {
        $pk = self::autoIncrementPk();
        $this->db->query("CREATE TABLE tx_children ({$pk}, item_id INTEGER NOT NULL REFERENCES tx_items(id))");
    }

    public function testBorrarConRegistrosDependientesDaUnMensajeClaro(): void
    {
        $this->createChildTable();
        try {
            $this->db->table('tx_items')->insert(['nombre' => 'Padre']);
            $id = $this->db->insertID();
            $this->db->table('tx_children')->insert(['item_id' => $id]);

            $this->assertFalse($this->model->performDelete($id));
            $this->assertSame(
                'No se puede eliminar: hay otros registros que dependen de este.',
                $this->model->errors['general_error'] ?? null,
            );
            $this->assertSame(1, $this->rows());
        } finally {
            $this->db->query('DROP TABLE tx_children');
        }
    }

    public function testValorDuplicadoDaUnMensajeClaro(): void
    {
        $this->db->query('CREATE UNIQUE INDEX tx_items_nombre ON tx_items (nombre)');
        $this->db->table('tx_items')->insert(['nombre' => 'Repetido']);

        $this->setPost(['nombre' => 'Repetido']);
        $this->model->processFormInput();

        $this->assertSame(
            'Ya existe un registro con ese valor; debe ser único.',
            $this->model->errors['general_error'] ?? null,
        );
        $this->assertSame(1, $this->rows());
    }
}
