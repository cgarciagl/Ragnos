<?php

namespace Tests\Ragnos\Auth;

use App\Controllers\RagnosTestFixtures\FakeAuth;
use App\Controllers\RagnosTestFixtures\PedidosPermisos;
use App\Database\Migrations\AddPermissionsTable;
use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\Exceptions\RedirectException;
use Config\Database;
use Ragnos\Auth\PermissionStore;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

require_once dirname(__DIR__) . '/Controllers/PermissionsTest.php';
require_once APPPATH . 'Database/Migrations/2026-12-06-000000_AddPermissionsTable.php';

/**
 * Tabla de permisos editable (gen_permisos): ajusta la matriz de setPermissions()
 * por grupo, sin tocar al grupo de administradores.
 */
final class PermissionStoreTest extends RagnosTestCase
{
    use RequestSimulator;

    private const DATASET = 'RagnosTestFixtures\PedidosPermisos';

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->dropTables();
        PermissionStore::reset();

        $this->db->query('CREATE TABLE gen_gruposdeusuarios (' . self::autoIncrementPk('gru_id') . ', gru_nombre VARCHAR(100) NOT NULL)');
        $this->db->table('gen_gruposdeusuarios')->insertBatch([
            ['gru_nombre' => 'ADMINISTRADOR'], ['gru_nombre' => 'VENTAS'], ['gru_nombre' => 'CONSULTA'], ['gru_nombre' => 'ALMACEN'],
        ]);
        $this->migration()->up();
        $this->migration()->up(); // idempotente
        PermissionStore::reset();
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        PermissionStore::reset();
        Services::reset(true);
        parent::tearDown();
    }

    private function migration(): AddPermissionsTable
    {
        return new AddPermissionsTable(Database::forge($this->db));
    }

    private function dropTables(): void
    {
        foreach (['gen_permisos', 'gen_gruposdeusuarios'] as $table) {
            $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers($table));
        }
    }

    private function as(string $group): void
    {
        Services::injectMock('Admin_aut', new FakeAuth($group));
    }

    public function testDatasetKeyDropsTheAppNamespace(): void
    {
        $this->assertSame(self::DATASET, PermissionStore::datasetKey(PedidosPermisos::class));
        $this->assertSame('Tienda\Productos', PermissionStore::datasetKey('\App\Controllers\Tienda\Productos'));
    }

    public function testWithoutRowsTheCodeDecides(): void
    {
        $this->as('Ventas');
        $c = new PedidosPermisos();
        $this->assertTrue($c->canInsert());
        $this->assertFalse($c->canUpdate());
    }

    public function testARowReplacesTheGroupsEntry(): void
    {
        (new PermissionStore($this->db))->save(2, self::DATASET, ['read', 'update', 'inventada']);
        $this->as('Ventas');
        $c = new PedidosPermisos();

        $this->assertFalse($c->canInsert(), 'La fila reemplaza lo del código');
        $this->assertTrue($c->canUpdate());
        $this->assertFalse($c->isAllowed('export'));
        $this->assertSame(['read', 'update'], (new PermissionStore($this->db))->forGroup(2)[self::DATASET], 'Solo acciones válidas');
    }

    public function testARowCanGrantAGroupTheCodeDidNotMention(): void
    {
        (new PermissionStore($this->db))->save(4, self::DATASET, ['read']);
        $this->as('Almacen');
        $c = new PedidosPermisos();
        $this->assertTrue($c->isAllowed('read'));
        $this->assertFalse($c->canInsert());
    }

    public function testAnEmptyRowTakesAwayAccess(): void
    {
        (new PermissionStore($this->db))->save(3, self::DATASET, []);
        $this->as('Consulta');
        $this->expectException(RedirectException::class);
        new PedidosPermisos();
    }

    public function testARowAlsoOverridesTheWildcardForThatGroup(): void
    {
        $store = new PermissionStore($this->db);
        $store->save(3, self::DATASET, ['read', 'export']);
        $this->as('Consulta');
        $c = new PedidosPermisos(['*' => 'read,insert', 'Administrador' => 'all']);
        $this->assertTrue($c->isAllowed('export'));
        $this->assertFalse($c->isAllowed('insert'), "La fila reemplaza también lo que daba '*'");

        // Los demás grupos siguen recibiendo lo de '*'.
        $this->as('Ventas');
        $this->assertTrue((new PedidosPermisos(['*' => 'read']))->isAllowed('read'));

        // Fila vacía: sin acceso, aunque '*' diera lectura.
        $store->save(3, self::DATASET, []);
        $this->as('Consulta');
        $this->expectException(RedirectException::class);
        new PedidosPermisos(['*' => 'read']);
    }

    public function testNullGoesBackToTheCode(): void
    {
        $store = new PermissionStore($this->db);
        $store->save(2, self::DATASET, ['read']);
        $store->save(2, self::DATASET, null);
        $this->assertSame([], $store->forGroup(2));
    }

    public function testAdministratorsAlwaysKeepTheCodePermissions(): void
    {
        $this->db->table(PermissionStore::TABLE)->insert(['per_grupo' => 1, 'per_dataset' => self::DATASET, 'per_acciones' => '']);
        $this->as('Administrador');
        $c = new PedidosPermisos();
        $this->assertTrue($c->canDelete());

        $this->expectException(\InvalidArgumentException::class);
        (new PermissionStore($this->db))->save(1, self::DATASET, []);
    }

    public function testEditableDatasetsAreThoseUsingSetPermissions(): void
    {
        $list = PermissionStore::editableDatasets();
        $this->assertContains('Tienda\Productos', $list);
        $this->assertContains('Tienda\Clientes', $list);
        $this->assertNotContains('Tienda\Lineas', $list);
    }

    public function testWithoutTheTableNothingChanges(): void
    {
        $this->db->query('DROP TABLE ' . $this->db->escapeIdentifiers('gen_permisos'));
        PermissionStore::reset();
        $this->assertFalse((new PermissionStore($this->db))->isAvailable());
        $this->as('Ventas');
        $this->assertTrue((new PedidosPermisos())->canInsert());
    }

    public function testARestoredGroupKeepsItsPermissions(): void
    {
        $store = new PermissionStore($this->db);
        $store->save(2, self::DATASET, ['read']);
        $store->save(3, self::DATASET, []);

        $store->setGroupAside(2);
        $this->assertSame([], $store->forGroup(2), 'Un grupo nuevo con ese número no los hereda');
        $this->assertArrayNotHasKey('VENTAS', $store->rowsFor(self::DATASET));

        $store->restoreGroup(2);
        $this->assertSame([self::DATASET => ['read']], $store->forGroup(2));
        $this->assertSame([self::DATASET => []], $store->forGroup(3), 'Los demás no cambian');

        $store->setGroupAside(2);
        $store->save(2, self::DATASET, ['read', 'delete']);
        $store->setGroupAside(2);
        $store->restoreGroup(2);
        $this->assertSame([self::DATASET => ['read', 'delete']], $store->forGroup(2), 'Vale la última baja');
    }
}
