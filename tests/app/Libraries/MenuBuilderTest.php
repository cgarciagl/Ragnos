<?php

namespace Tests\App\Libraries;

use CodeIgniter\Test\CIUnitTestCase;
use App\Libraries\MenuBuilder;

/**
 * Pruebas para MenuBuilder.
 *
 * MenuBuilder genera la estructura del menú de navegación
 * de forma estática, sin dependencias externas.
 */
class MenuBuilderTest extends CIUnitTestCase
{
    /** Menús que solo aparecen con la base de demostración instalada. */
    private const MENUS_DEMO = ['Catálogos', 'Reportes', 'Procesos'];

    private MenuBuilder $menuBuilder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->menuBuilder = new MenuBuilder($this->authorization(false), true);
    }

    private function authorization(bool $administrator): object
    {
        return new class ($administrator) {
            public function __construct(private bool $administrator) {}

            public function isUserInGroup(string $group): bool
            {
                return $this->administrator && strtolower($group) === 'administrador';
            }
        };
    }

    public function testGetTopMenuDevuelveArray(): void
    {
        $menu = $this->menuBuilder->getTopMenu();
        $this->assertIsArray($menu);
        $this->assertNotEmpty($menu);
    }

    public function testMenuTieneElementoInicio(): void
    {
        $menu    = $this->menuBuilder->getTopMenu();
        $titulos = array_column($menu, 'title');
        $this->assertContains('Inicio', $titulos);
    }

    public function testElMenuBuilderNoDuplicaElPerfilDelTopbar(): void
    {
        $menu    = $this->menuBuilder->getTopMenu();
        $titulos = array_column($menu, 'title');
        $this->assertNotContains('Mi perfil', $titulos);
        $this->assertNotContains('Perfil de Usuario', $titulos);
    }

    public function testCatalogosTieneSubmenu(): void
    {
        $menu      = $this->menuBuilder->getTopMenu();
        $catalogos = array_values(array_filter($menu, fn($item) => ($item['title'] ?? '') === 'Catálogos'));
        $this->assertNotEmpty($catalogos);
        $this->assertArrayHasKey('children', $catalogos[0]);
        $this->assertNotEmpty($catalogos[0]['children']);
    }

    public function testCatalogosSubmenuContieneOficinas(): void
    {
        $menu         = $this->menuBuilder->getTopMenu();
        $catalogos    = array_values(array_filter($menu, fn($item) => ($item['title'] ?? '') === 'Catálogos'));
        $hijos        = $catalogos[0]['children'];
        $hijosTitulos = array_filter(array_column($hijos, 'title'));
        $this->assertContains('Oficinas', $hijosTitulos);
    }

    public function testCatalogosTieneDivider(): void
    {
        $menu       = $this->menuBuilder->getTopMenu();
        $catalogos  = array_values(array_filter($menu, fn($item) => ($item['title'] ?? '') === 'Catálogos'));
        $hijos      = $catalogos[0]['children'];
        $hasDivider = false;
        foreach ($hijos as $item) {
            if (isset($item['divider']) && $item['divider'] === true) {
                $hasDivider = true;
                break;
            }
        }
        $this->assertTrue($hasDivider, 'Catálogos debe contener un divider');
    }

    public function testReportesTieneSubmenu(): void
    {
        $menu     = $this->menuBuilder->getTopMenu();
        $reportes = array_values(array_filter($menu, fn($item) => ($item['title'] ?? '') === 'Reportes'));
        $this->assertNotEmpty($reportes);
        $this->assertArrayHasKey('children', $reportes[0]);
        $this->assertNotEmpty($reportes[0]['children']);
    }

    public function testTodosLosItemsTienenIcono(): void
    {
        $menu = $this->menuBuilder->getTopMenu();
        foreach ($menu as $item) {
            if (isset($item['title'])) {
                $this->assertArrayHasKey('icon', $item, "Item '{$item['title']}' debe tener icono");
                $this->assertNotEmpty($item['icon'], "Item '{$item['title']}' debe tener icono no vacío");
            }
            if (isset($item['children'])) {
                foreach ($item['children'] as $child) {
                    if (isset($child['title'])) {
                        $this->assertArrayHasKey('icon', $child, "Subitem '{$child['title']}' debe tener icono");
                    }
                }
            }
        }
    }

    public function testMenuTieneEstructuraCompletaParaUsuarioNormal(): void
    {
        $titulos = array_column($this->menuBuilder->getTopMenu(), 'title');

        // Sin contar las entradas: cada proyecto agrega las suyas a MenuBuilder.
        foreach (['Inicio', ...self::MENUS_DEMO] as $titulo) {
            $this->assertContains($titulo, $titulos);
        }
        $this->assertNotContains('Administración', $titulos);
    }

    public function testMenuAdministradorIncluyeAdministracion(): void
    {
        $menu = (new MenuBuilder($this->authorization(true), true))->getTopMenu();
        $titulos = array_column($menu, 'title');

        $this->assertContains('Administración', $titulos);

        $administracion = array_values(array_filter(
            $menu,
            static fn(array $item): bool => ($item['title'] ?? '') === 'Administración',
        ))[0];
        $adminChildren = array_column($administracion['children'], 'title');
        $this->assertContains('Usuarios', $adminChildren);
        $this->assertContains('Grupos de Usuarios', $adminChildren);
    }

    public function testSinDemoInstaladaSoloMuestraInicio(): void
    {
        $menu = (new MenuBuilder($this->authorization(false), false))->getTopMenu();
        $titulos = array_column($menu, 'title');

        $this->assertSame('Inicio', $titulos[0]);
        $this->assertSame([], array_intersect([...self::MENUS_DEMO, 'Administración'], $titulos));
    }

    public function testSinDemoElAdministradorConservaAdministracion(): void
    {
        $menu = (new MenuBuilder($this->authorization(true), false))->getTopMenu();
        $titulos = array_column($menu, 'title');

        $this->assertSame('Inicio', $titulos[0]);
        $this->assertContains('Administración', $titulos);
        $this->assertSame([], array_intersect(self::MENUS_DEMO, $titulos));
    }

    private function configured(array $items, bool $administrator = false, bool $demo = true): array
    {
        $config = new class ($items) {
            public function __construct(public array $items) {}
        };

        return (new MenuBuilder($this->authorization($administrator), $demo, $config))->getTopMenu();
    }

    public function testRagnosMenuAgregaAUnDesplegableExistente(): void
    {
        $menu      = $this->configured([['title' => 'Proveedores', 'url' => 'tienda/proveedores', 'parent' => 'Catálogos']]);
        $catalogos = $menu[array_search('Catálogos', array_column($menu, 'title'), true)];

        $this->assertSame('Proveedores', end($catalogos['children'])['title']);
        $this->assertStringEndsWith('tienda/proveedores', end($catalogos['children'])['url']);
        $this->assertSame('bi-table', end($catalogos['children'])['icon']);
    }

    public function testRagnosMenuCreaDesplegableYEntradaSueltaAntesDeAdministracion(): void
    {
        $menu = $this->configured([
            ['title' => 'Alumnos', 'url' => 'escuela/alumnos', 'icon' => 'bi-people', 'parent' => 'Escuela', 'parentIcon' => 'bi-mortarboard'],
            ['title' => 'Grupos', 'url' => 'escuela/grupos', 'parent' => 'Escuela'],
            ['title' => 'Ayuda', 'url' => 'https://ragnos.build/docs/'],
        ], true, false);
        $titles = array_column($menu, 'title');

        $escuela = $menu[array_search('Escuela', $titles, true)];
        $this->assertSame('bi-mortarboard', $escuela['icon']);
        $this->assertSame(['Alumnos', 'Grupos'], array_column($escuela['children'], 'title'));
        $this->assertSame('https://ragnos.build/docs/', $menu[array_search('Ayuda', $titles, true)]['url']);
        $administracion = array_search('Administración', $titles, true);
        $this->assertLessThan($administracion, array_search('Escuela', $titles, true));
        $this->assertLessThan($administracion, array_search('Ayuda', $titles, true));
    }

    public function testRagnosMenuRespetaGruposYEntradasIncompletas(): void
    {
        $items = [
            ['title' => 'Nómina', 'url' => 'rh/nomina', 'groups' => ['Administrador', 'RH']],
            ['title' => 'Sin url'],
            'basura',
        ];

        $this->assertNotContains('Nómina', array_column($this->configured($items), 'title'));
        $this->assertContains('Nómina', array_column($this->configured($items, true), 'title'));
        $this->assertNotContains('Sin url', array_column($this->configured($items, true), 'title'));
    }
}
