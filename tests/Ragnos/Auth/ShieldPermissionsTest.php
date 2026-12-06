<?php

namespace App\Controllers\RagnosTestFixtures {

    /** Usuario de Shield de prueba: un grupo y permisos propios. */
    final class FakeShieldAuth implements \Ragnos\Auth\RagnosAuthInterface
    {
        /** @param list<string> $own permisos asignados al usuario */
        public function __construct(private string $group, private array $own = [])
        {
        }

        public function hasUserPermission(string $permission): bool { return in_array(strtolower($permission), $this->own, true); }
        public function checkLogin(): bool { return true; }
        public function isUserInGroup(string $group): bool { return strcasecmp($group, $this->group) === 0; }
        public function getUserId(): ?int { return 5; }
        public function getUserName(): ?string { return 'shield'; }
        public function getUserEmail(): ?string { return null; }
        public function logout(): void {}
        public function checkApiToken(string $token): bool { return true; }
        public function isLoggedIn(): bool { return true; }
        public function name(): ?string { return 'shield'; }
        public function getField(string $field): mixed { return null; }
        public function checkUserInGroup(string|array $grupos): void {}
    }
}

namespace Tests\Ragnos\Auth {

    use App\Controllers\RagnosTestFixtures\FakeShieldAuth;
    use App\Controllers\RagnosTestFixtures\PedidosPermisos;
    use CodeIgniter\Config\Services;
    use CodeIgniter\HTTP\Exceptions\RedirectException;
    use Ragnos\Auth\PermissionStore;
    use Ragnos\Auth\ShieldPermissionMatrix;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    require_once dirname(__DIR__) . '/Controllers/PermissionsTest.php';

    /**
     * Permisos por dataset con Shield: los ajustes son permisos
     * ragnos.<dataset>.<acción> en la matriz de Shield (AuthGroups.matrix).
     */
    final class ShieldPermissionsTest extends RagnosTestCase
    {
        use RequestSimulator;

        private const DATASET = 'RagnosTestFixtures\PedidosPermisos';

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
        }

        protected function tearDown(): void
        {
            PermissionStore::useShieldMatrix(null);
            Services::reset(true);
            parent::tearDown();
        }

        private function matrix(array $matrix): ShieldPermissionMatrix
        {
            $m = new ShieldPermissionMatrix($matrix, [
                'superadmin' => ['title' => 'Super'], 'ventas' => ['title' => 'Ventas'], 'consulta' => ['title' => 'Consulta'],
            ]);
            PermissionStore::useShieldMatrix($m);

            return $m;
        }

        public function testPermissionNames(): void
        {
            $this->assertSame('ragnos.tienda.productos.export', ShieldPermissionMatrix::permission('Tienda\Productos', 'export'));
            $this->assertSame('ragnos.clientes.read', ShieldPermissionMatrix::permission('Clientes', 'READ'));
        }

        public function testMatrixEntriesBecomeAdjustments(): void
        {
            $m = $this->matrix([
                'ventas'     => ['users.edit', 'ragnos.ragnostestfixtures.pedidospermisos.read', 'ragnos.ragnostestfixtures.pedidospermisos.export'],
                'consulta'   => ['ragnos.ragnostestfixtures.pedidospermisos.none'],
                'beta'       => ['ragnos.ragnostestfixtures.*'],
                'superadmin' => ['ragnos.*'],
            ]);

            $this->assertSame(['read', 'export'], $m->actionsFor('ventas', self::DATASET));
            $this->assertSame([], $m->actionsFor('consulta', self::DATASET), 'none: ajuste sin acciones');
            $this->assertSame(\Ragnos\Controllers\RDataset::PERMISSION_ACTIONS, $m->actionsFor('beta', self::DATASET), 'Comodín de Shield');
            $this->assertNull($m->actionsFor('ventas', 'Otro\Dataset'), 'Sin permisos ragnos.* que lo cubran: manda el código');

            $rows = (new PermissionStore())->rowsFor(self::DATASET);
            $this->assertSame(['ventas' => 'read,export', 'consulta' => '', 'beta' => implode(',', \Ragnos\Controllers\RDataset::PERMISSION_ACTIONS)], $rows,
                'superadmin está protegido: usa siempre el código');
        }

        public function testDatasetsUseTheShieldAdjustments(): void
        {
            $this->matrix(['ventas' => ['ragnos.ragnostestfixtures.pedidospermisos.read', 'ragnos.ragnostestfixtures.pedidospermisos.update']]);
            Services::injectMock('Admin_aut', new FakeShieldAuth('ventas'));
            $c = new PedidosPermisos();
            $this->assertTrue($c->canUpdate(), 'El ajuste da update aunque el código no');
            $this->assertFalse($c->canInsert(), 'y reemplaza el insert que daba el código');
            $this->assertFalse($c->isAllowed('export'));
        }

        public function testAUserPermissionAddsToTheGroup(): void
        {
            $this->matrix([]);
            Services::injectMock('Admin_aut', new FakeShieldAuth('consulta', ['ragnos.ragnostestfixtures.pedidospermisos.export']));
            $c = new PedidosPermisos();
            $this->assertTrue($c->isAllowed('read'));
            $this->assertTrue($c->isAllowed('export'), 'Permiso propio del usuario ($user->addPermission)');
            $this->assertFalse($c->canInsert());
        }

        public function testNoneTakesAwayAccess(): void
        {
            $this->matrix(['consulta' => ['ragnos.ragnostestfixtures.pedidospermisos.none']]);
            Services::injectMock('Admin_aut', new FakeShieldAuth('consulta'));
            $this->expectException(RedirectException::class);
            new PedidosPermisos();
        }

        public function testSavingKeepsScreenAdjustmentsApartFromTheMatrix(): void
        {
            $m     = $this->matrix(['ventas' => ['users.edit', 'ragnos.ragnostestfixtures.pedidospermisos.read']]);
            $store = new PermissionStore();
            $this->assertTrue($store->usesShield());

            $store->save('Ventas', self::DATASET, ['read', 'bogus', 'export']);
            $this->assertSame(['ventas' => ['ragnostestfixtures.pedidospermisos' => ['read', 'export']]], $m->overrides());
            $this->assertSame(['users.edit', 'ragnos.ragnostestfixtures.pedidospermisos.read'], $m->matrix()['ventas'], 'AuthGroups.matrix no se toca');
            $this->assertSame(['read', 'export'], $m->actionsFor('ventas', self::DATASET), 'Lo de la pantalla gana');

            $store->save('consulta', self::DATASET, []);
            $this->assertSame([], $m->actionsFor('consulta', self::DATASET));
            $this->assertSame(['ventas' => 'read,export', 'consulta' => ''], $store->rowsFor(self::DATASET));

            $store->save('ventas', self::DATASET, null);
            $this->assertSame(['read'], $m->actionsFor('ventas', self::DATASET), 'Sin ajuste vuelve a los permisos ragnos.* de AuthGroups.php');
            $this->assertArrayNotHasKey('ventas', $m->overrides());

            $this->expectException(\InvalidArgumentException::class);
            $store->save('superadmin', self::DATASET, ['read']);
        }
    }
}
