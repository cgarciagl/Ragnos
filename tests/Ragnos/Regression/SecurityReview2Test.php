<?php

namespace Tests\Ragnos\Regression;

use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Controllers\RDatasetController;
use Ragnos\Import\XlsxReader;

/**
 * Pruebas de regresión de la auditoría de seguridad de las funciones 2.0
 * (diciembre 2026).
 */
final class SecurityReview2Test extends CIUnitTestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /**
     * ZIP de una sola entrada comprimida con deflate cuyo directorio central
     * declara $declaredSize bytes (lo que quiera quien arma el archivo).
     */
    private function zipWithLyingSize(string $name, string $content, int $declaredSize): string
    {
        $packed = gzdeflate($content);
        $crc    = crc32($content);
        $local  = pack('VvvvvvVVVvv', 0x04034B50, 20, 0, 8, 0, 0, $crc, strlen($packed), $declaredSize, strlen($name), 0) . $name . $packed;
        $cd     = pack('VvvvvvvVVVvvvvvVV', 0x02014B50, 20, 20, 0, 8, 0, 0, $crc, strlen($packed), $declaredSize, strlen($name), 0, 0, 0, 0, 0, 0) . $name;
        $eocd   = pack('VvvvvVVv', 0x06054B50, 0, 0, 1, 1, strlen($cd), strlen($local), 0);

        $path          = tempnam(sys_get_temp_dir(), 'bomb') . '.xlsx';
        $this->files[] = $path;
        file_put_contents($path, $local . $cd . $eocd);

        return $path;
    }

    public function testXlsxQueMienteSobreSuTamanoNoSeInflaSinLimite(): void
    {
        // 1 MB de ceros comprime a ~1 KB y dice ocupar 10 bytes.
        $path = $this->zipWithLyingSize('xl/workbook.xml', str_repeat("\0", 1024 * 1024), 10);

        $this->expectException(\RuntimeException::class);
        new XlsxReader($path, 64 * 1024);
    }

    public function testXlsxDentroDelLimiteSeLee(): void
    {
        $path = $this->zipWithLyingSize('xl/workbook.xml', str_repeat('a', 1000), 1000);

        $this->assertInstanceOf(XlsxReader::class, new XlsxReader($path, 64 * 1024));
    }

    private function historyController(): RDatasetController
    {
        return new class extends RDatasetController {
            public function __construct()
            {
                parent::__construct();
                $this->setTableName('usuarios_hist');
                $this->setIdField('id');
                $this->addField('nombre', ['label' => 'Nombre']);
                $this->addField('clave', ['label' => 'Clave', 'type' => 'password']);
                $this->setTableFields(['nombre']);
            }

            public function fila(array $log, bool $admin): array
            {
                $this->modelo->completeFieldList();

                return $this->auditLogForClient($log, $admin);
            }

            public function limpiar(mixed $changes): mixed
            {
                $this->modelo->completeFieldList();

                return $this->auditChangesForClient($changes);
            }
        };
    }

    public function testHistorialNoMuestraColumnasNoDeclaradasNiSecretos(): void
    {
        $controller = $this->historyController();

        $deleted = json_decode($controller->limpiar(json_encode(['deleted_data' => [
            'id' => 7, 'nombre' => 'Ana', 'clave' => '$2y$10$hash', 'usu_token' => 'abc', 'sueldo' => 99000,
        ]])), true);
        $this->assertSame(['deleted_data' => ['id' => 7, 'nombre' => 'Ana', 'clave' => '••••••']], $deleted);

        $inserted = json_decode($controller->limpiar(json_encode(['new' => ['nombre' => 'Ana', 'clave' => 'x', 'interno' => 1]])), true);
        $this->assertSame(['new' => ['nombre' => 'Ana', 'clave' => '••••••']], $inserted);

        $updated = json_decode($controller->limpiar(json_encode([
            'nombre' => ['old' => 'Ana', 'new' => 'Ana María'],
            'clave'  => ['old' => 'h1', 'new' => 'h2'],
            'oculto' => ['old' => 1, 'new' => 2],
        ])), true);
        $this->assertSame([
            'nombre' => ['old' => 'Ana', 'new' => 'Ana María'],
            'clave'  => ['old' => '••••••', 'new' => '••••••'],
        ], $updated);

        $bulk = json_decode($controller->limpiar(json_encode(['bulk_action' => 'marcar'])), true);
        $this->assertSame(['bulk_action' => 'marcar'], $bulk);

        $this->assertNull($controller->limpiar(null));
    }

    public function testHistorialSinUsuarioIpNiNavegadorParaQuienNoEsAdministrador(): void
    {
        $controller = $this->historyController();
        $log        = ['id' => 1, 'user_id' => 3, 'action' => 'UPDATE', 'changes' => '{"nombre":{"old":"a","new":"b"}}', 'ip_address' => '10.0.0.5', 'user_agent' => 'Mozilla', 'created_at' => '2026-12-17 10:00:00'];

        $lector = $controller->fila($log, false);
        $this->assertSame(['id', 'action', 'changes', 'created_at'], array_keys($lector));

        $admin = $controller->fila($log, true);
        $this->assertSame(3, $admin['user_id']);
        $this->assertSame('10.0.0.5', $admin['ip_address']);
    }
}
