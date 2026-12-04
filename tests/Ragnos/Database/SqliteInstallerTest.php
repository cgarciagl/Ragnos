<?php

namespace Tests\Ragnos\Database;

use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Database\SqliteInstaller;
use RuntimeException;
use SQLite3;

/**
 * Instalador de la base SQLite (php spark ragnos:sqlite) y scripts de
 * sampledatabase/sqlite/.
 */
class SqliteInstallerTest extends CIUnitTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ragnos_test_' . uniqid() . '.db';
    }

    protected function tearDown(): void
    {
        foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
            @unlink($this->file . $suffix);
        }
        parent::tearDown();
    }

    private function installer(): SqliteInstaller
    {
        return new SqliteInstaller(ROOTPATH . 'sampledatabase/sqlite');
    }

    public function testCreaLaBaseConElUsuarioAdmin(): void
    {
        $this->assertSame(['ragnos_base.sql'], $this->installer()->install($this->file));

        $db = new SQLite3($this->file);
        $this->assertSame('ADMIN', $db->querySingle('SELECT usu_login FROM gen_usuarios WHERE usu_id = 1'));
        $this->assertSame(3, $db->querySingle('SELECT COUNT(*) FROM gen_gruposdeusuarios'));
        $this->assertSame('wal', $db->querySingle('PRAGMA journal_mode'));
        $this->assertTrue(password_verify('admin', $db->querySingle('SELECT usu_pword FROM gen_usuarios WHERE usu_id = 1')));
        $db->close();
    }

    public function testConDemoCargaClassicmodelsSinRomperLlavesForaneas(): void
    {
        $this->installer()->install($this->file, true);

        $db = new SQLite3($this->file);
        $this->assertSame(122, $db->querySingle('SELECT COUNT(*) FROM customers'));
        $this->assertSame(2996, $db->querySingle('SELECT COUNT(*) FROM orderdetails'));
        $this->assertSame(273, $db->querySingle('SELECT COUNT(*) FROM payments'));
        $this->assertFalse($db->query('PRAGMA foreign_key_check')->fetchArray());

        // idPayment se numera solo, como el SERIAL de PostgreSQL.
        $db->exec("INSERT INTO payments (\"customerNumber\", \"checkNumber\", \"paymentDate\", amount) VALUES (103, 'NUEVO1', '2026-12-04', 10)");
        $this->assertGreaterThan(273, $db->lastInsertRowID());
        $db->close();
    }

    public function testNoReemplazaUnArchivoExistenteSinPermiso(): void
    {
        $this->installer()->install($this->file);

        $this->expectException(RuntimeException::class);
        $this->installer()->install($this->file);
    }

    public function testReemplazaConPermiso(): void
    {
        $this->installer()->install($this->file);
        $db = new SQLite3($this->file);
        $db->exec("INSERT INTO gen_gruposdeusuarios (gru_nombre) VALUES ('EXTRA')");
        $db->close();

        $this->installer()->install($this->file, false, true);

        $db = new SQLite3($this->file);
        $this->assertSame(3, $db->querySingle('SELECT COUNT(*) FROM gen_gruposdeusuarios'));
        $db->close();
    }

    public function testRutaComoLaResuelveCodeIgniter(): void
    {
        $this->assertSame('/app/writable' . DIRECTORY_SEPARATOR . 'ragnos.db', SqliteInstaller::resolvePath('ragnos.db', '/app/writable/'));
        $this->assertSame('/datos/app.db', SqliteInstaller::resolvePath('/datos/app.db', '/app/writable/'));
        $this->assertSame(':memory:', SqliteInstaller::resolvePath(':memory:', '/app/writable/'));
    }
}
