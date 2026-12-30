<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    final class PedidosPermisos extends RDatasetController
    {
        public function __construct(?array $permissions = null, bool $canDelete = true)
        {
            parent::__construct();
            $this->setEnableAudit(false);
            $this->setTableName('pedidosPermisos');
            $this->setIdField('id');
            $this->addField('cliente', ['label' => 'Cliente', 'rules' => 'required']);
            $this->setTableFields(['cliente']);
            $this->setCanImport(true);
            $this->addBulkAction('enviar', 'Enviar', static fn () => null);
            $this->setPermissions($permissions ?? [
                'Administrador' => 'all',
                'Ventas'        => 'read, insert, export',
                'Consulta'      => ['read'],
            ]);
            // Después de setPermissions: no puede dar más de lo que permite el grupo.
            $this->setCanDelete($canDelete);
        }
    }

    /** Usuario de prueba con un solo grupo. */
    final class FakeAuth implements \Ragnos\Auth\RagnosAuthInterface
    {
        public function __construct(private ?string $group, private bool $logged = true)
        {
        }

        public function checkLogin(): bool { return $this->logged; }
        public function isUserInGroup(string $group): bool { return $this->group !== null && strcasecmp($group, $this->group) === 0; }
        public function getUserId(): ?int { return $this->logged ? 1 : null; }
        public function getUserName(): ?string { return 'prueba'; }
        public function getUserEmail(): ?string { return null; }
        public function logout(): void {}
        public function checkApiToken(string $token): bool { return $this->logged; }
        public function isLoggedIn(): bool { return $this->logged; }
        public function name(): ?string { return 'prueba'; }
        public function getField(string $field): mixed { return null; }
        public function checkUserInGroup(string|array $grupos): void {}
    }
}

namespace Tests\Ragnos\Controllers {

    use App\Controllers\RagnosTestFixtures\FakeAuth;
    use App\Controllers\RagnosTestFixtures\PedidosPermisos;
    use CodeIgniter\Config\Services;
    use CodeIgniter\Events\Events;
    use CodeIgniter\HTTP\Exceptions\RedirectException;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    /**
     * setPermissions(): permisos por grupo y acción, combinados con setCan*().
     */
    final class PermissionsTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
        }

        protected function tearDown(): void
        {
            Services::reset(true);
            parent::tearDown();
        }

        private function as(?string $group, bool $logged = true): void
        {
            Services::injectMock('Admin_aut', new FakeAuth($group, $logged));
        }

        public function testAdministratorGetsEverything(): void
        {
            $this->as('ADMINISTRADOR');
            $c = new PedidosPermisos();

            $this->assertTrue($c->canInsert() && $c->canUpdate() && $c->canDelete() && $c->canImport());
            $this->assertSame(['delete', 'export', 'enviar'], array_keys($c->bulkActions()));
            $this->assertTrue($c->isAllowed('export'));
        }

        public function testSalesGroupGetsOnlyItsActions(): void
        {
            $this->as('Ventas');
            $c = new PedidosPermisos();

            $this->assertTrue($c->canInsert());
            $this->assertFalse($c->canUpdate());
            $this->assertFalse($c->canDelete(), 'setCanDelete(true) después no da más de lo permitido');
            $this->assertFalse($c->canImport());
            $this->assertSame(['export'], array_keys($c->bulkActions()));
        }

        public function testSetCanStillRestrictsAnAllowedAction(): void
        {
            $this->as('Administrador');
            $c = new PedidosPermisos(null, false);

            $this->assertFalse($c->canDelete());
            $this->assertArrayNotHasKey('delete', $c->bulkActions());
        }

        public function testUserWithoutReadIsForbidden(): void
        {
            $this->as('Almacén');
            try {
                new PedidosPermisos();
                $this->fail('Debía negar el acceso');
            } catch (RedirectException $e) {
                // Igual que checkUserInGroup(): de vuelta al inicio.
                $this->assertStringContainsString('admin/index', $e->getResponse()->getHeaderLine('Location'));
            }
        }

        /** El motivo se queda dentro del servidor y la decisión no cambia. */
        public function testGroupDenialIsAnnouncedOnlyInsideTheServer(): void
        {
            $denied = [];
            Events::on('ragnos_group_denied', static function (array $groups) use (&$denied): bool {
                $denied[] = $groups;

                return true;
            });

            try {
                $page = new class extends \Ragnos\Controllers\BaseController {};

                $this->as('Gerencia');
                $page->checkUserInGroup(['Administrador', 'Gerencia']);
                $this->assertSame([], $denied, 'Quien puede entrar no dispara el aviso');

                $this->as('Almacén');
                foreach (['Administrador', ['Administrador', 'Gerencia']] as $groups) {
                    try {
                        $page->checkUserInGroup($groups);
                        $this->fail('Debía negar el acceso');
                    } catch (RedirectException $e) {
                        $response = $e->getResponse();
                        $sent     = $response->getBody() . json_encode($response->getHeaderLine('Location'));
                        $this->assertStringContainsString('admin', $sent);
                        $this->assertStringNotContainsString('Administrador', $sent);
                        $this->assertStringNotContainsString('Gerencia', $sent);
                    }
                }
                $this->assertSame([['Administrador'], ['Administrador', 'Gerencia']], $denied);
            } finally {
                Events::removeAllListeners('ragnos_group_denied');
            }
        }

        public function testAnonymousUserIsSentToLogin(): void
        {
            $this->as(null, false);
            try {
                new PedidosPermisos();
                $this->fail('Debía pedir sesión');
            } catch (RedirectException $e) {
                $this->assertStringContainsString('admin/login', $e->getResponse()->getHeaderLine('Location'));
            }
        }

        public function testWildcardGroupAndReportPermission(): void
        {
            $this->as('Cualquiera');
            $c = new PedidosPermisos(['*' => 'read']);

            $this->assertFalse($c->canInsert());
            $this->assertFalse($c->isAllowed('export'));
            $this->assertSame([], $c->bulkActions(), 'Sin export ni bulk ni delete no hay acciones masivas');

            $this->expectException(RedirectException::class);
            $c->genericAdvancedReport();
        }

        public function testInsertIsRejectedByTheModelEvenIfRequestedDirectly(): void
        {
            $this->as('Consulta');
            $c = new PedidosPermisos();

            $this->assertFalse($c->modelo->canInsert);
            $this->assertFalse($c->modelo->canUpdate);
            $this->assertFalse($c->modelo->canDelete);
            $this->assertFalse($c->modelo->performDelete(1));
            $this->assertNotEmpty($c->modelo->errors['general_error']);
        }

        public function testUnknownActionIsAProgrammingError(): void
        {
            $this->as('Ventas');
            $this->expectException(\InvalidArgumentException::class);
            new PedidosPermisos(['Ventas' => 'read,borrar']);
        }
    }
}
