<?php

declare(strict_types=1);

namespace App\Libraries;

class MenuBuilder
{
    private ?object $authorization;
    private ?bool $demoInstalled;
    private ?object $menuConfig;

    /**
     * @param object|null $authorization Servicio de autorización (por defecto Admin_aut).
     * @param bool|null   $demoInstalled Fuerza si la demo está instalada; null la detecta.
     * @param object|null $menuConfig    Menú declarativo (por defecto config('RagnosMenu')).
     */
    public function __construct(?object $authorization = null, ?bool $demoInstalled = null, ?object $menuConfig = null)
    {
        $this->authorization = $authorization;
        $this->demoInstalled = $demoInstalled;
        $this->menuConfig    = $menuConfig;
    }

    private function isDemoInstalled(): bool
    {
        return $this->demoInstalled ?? DemoData::isInstalled();
    }

    /**
     * Construye la lista de elementos de navegación principal para la barra superior (Topbar).
     * Incluye catálogos, reportes y procesos de la demo (solo si está instalada)
     * y las opciones de administración según permisos.
     */
    public function getTopMenu(): array
    {
        $auth = $this->authorization ?? service('Admin_aut');
        $menu = [];

        // 1. Inicio / Dashboard
        $menu[] = [
            'title' => 'Inicio',
            'url'   => site_url('admin'),
            'icon'  => 'bi-house-door',
        ];

        // 2-4. Módulos de la demo Classicmodels (solo si sus tablas existen)
        if ($this->isDemoInstalled()) {
            // 2. Catálogos
            $menu[] = [
                'title'    => 'Catálogos',
                'icon'     => 'bi-file-spreadsheet-fill',
                'children' => [
                    [
                        'title' => 'Oficinas',
                        'url'   => site_url('tienda/oficinas'),
                        'icon'  => 'bi-building',
                    ],
                    [
                        'title' => 'Empleados',
                        'url'   => site_url('tienda/empleados'),
                        'icon'  => 'bi-person-badge',
                    ],
                    [
                        'title' => 'Líneas',
                        'url'   => site_url('tienda/lineas'),
                        'icon'  => 'bi-tags',
                    ],
                    [
                        'title' => 'Productos',
                        'url'   => site_url('tienda/productos'),
                        'icon'  => 'bi-car-front',
                    ],
                    [
                        'title' => 'Clientes',
                        'url'   => site_url('tienda/clientes'),
                        'icon'  => 'bi-person',
                    ],
                    ['divider' => true],
                    [
                        'title' => 'Pagos',
                        'url'   => site_url('tienda/pagos'),
                        'icon'  => 'bi-cash',
                    ],
                    [
                        'title' => 'Órdenes',
                        'url'   => site_url('tienda/ordenes'),
                        'icon'  => 'bi-send',
                    ],
                ],
            ];

            // 3. Reportes
            $menu[] = [
                'title'    => 'Reportes',
                'icon'     => 'bi-graph-up',
                'children' => [
                    [
                        'title' => 'Tablero de ventas',
                        'url'   => site_url('tienda/tablero'),
                        'icon'  => 'bi-speedometer2',
                    ],
                    ['divider' => true],
                    [
                        'title' => 'Ventas por Mes',
                        'url'   => site_url('tienda/reportes/ventaspormes'),
                        'icon'  => 'bi-calendar2-week',
                    ],
                    [
                        'title' => 'Ventas por País',
                        'url'   => site_url('tienda/reportes/ventasporpais'),
                        'icon'  => 'bi-globe-americas',
                    ],
                    [
                        'title' => 'Ventas por Línea',
                        'url'   => site_url('tienda/reportes/ventasporlinea'),
                        'icon'  => 'bi-box-seam',
                    ],
                    [
                        'title' => 'Margen de Ganancia',
                        'url'   => site_url('tienda/reportes/margenporlinea'),
                        'icon'  => 'bi-graph-up-arrow',
                    ],
                    [
                        'title' => 'Estados de Cuenta',
                        'url'   => site_url('tienda/reportes/estadosdecuenta'),
                        'icon'  => 'bi-cash-coin',
                    ],
                    [
                        'title' => 'Mejores Empleados',
                        'url'   => site_url('tienda/reportes/mejoresempleados'),
                        'icon'  => 'bi-person-check',
                    ],
                    [
                        'title' => 'Prod. Menor Rotación',
                        'url'   => site_url('tienda/reportes/menorrotacion'),
                        'icon'  => 'bi-hourglass-bottom',
                    ],
                    ['divider' => true],
                    [
                        'title' => 'Reporte de Pagos Avanzado',
                        'url'   => site_url('tienda/reportes/reporte_avanzado'),
                        'icon'  => 'bi-sliders',
                    ],
                ],
            ];

            // 4. Procesos
            $menu[] = [
                'title'    => 'Procesos',
                'icon'     => 'bi-gear-wide-connected',
                'children' => [
                    [
                        'title' => 'Ajuste de Precios',
                        'url'   => site_url('proceso/showprogress'),
                        'icon'  => 'bi-arrow-repeat',
                    ],
                ],
            ];
        }

        // 5. Entradas de tu aplicación (app/Config/RagnosMenu.php)
        $menu = $this->appendConfiguredItems($menu, $auth);

        // 6. Administración (Solo para grupo administrador)
        $adminGroups = \Ragnos\Auth\Drivers\ShieldAuthDriver::isActive() ? \Ragnos\Auth\PermissionStore::shieldAdminGroups() : ['administrador'];
        if (array_filter($adminGroups, static fn ($g) => $auth->isUserInGroup($g)) !== []) {
            $menu[] = [
                'title'    => 'Administración',
                'icon'     => 'bi-shield-lock',
                'children' => [
                    [
                        'title' => 'Usuarios',
                        'url'   => site_url('usuarios'),
                        'icon'  => 'bi-person-circle',
                    ],
                    \Ragnos\Auth\Drivers\ShieldAuthDriver::isActive()
                        ? [
                            'title' => 'Permisos por dataset',
                            'url'   => site_url('permisos'),
                            'icon'  => 'bi-shield-check',
                        ]
                        : [
                            'title' => 'Grupos de Usuarios',
                            'url'   => site_url('gruposdeusuarios'),
                            'icon'  => 'bi-people',
                        ],
                    [
                        'title' => lang('Admin.audit_menu'),
                        'url'   => site_url('auditoria'),
                        'icon'  => 'bi-clock-history',
                    ],
                    ['divider' => true],
                    [
                        'title' => 'Perfil de Usuario',
                        'url'   => site_url('admin/perfil'),
                        'icon'  => 'bi-person-badge-fill',
                    ],
                ],
            ];
        }

        return $menu;
    }

    /**
     * Agrega las entradas de app/Config/RagnosMenu.php: en la barra o dentro del
     * desplegable `parent` (el existente con ese título, o uno nuevo).
     */
    private function appendConfiguredItems(array $menu, object $auth): array
    {
        $config = $this->menuConfig ?? config('RagnosMenu');
        $items  = is_object($config) && isset($config->items) && is_array($config->items) ? $config->items : [];

        foreach ($items as $item) {
            if (! is_array($item) || empty($item['title']) || empty($item['url'])) {
                continue;
            }

            $groups = (array) ($item['groups'] ?? []);
            if ($groups !== [] && ! $this->userInAnyGroup($auth, $groups)) {
                continue;
            }

            $url   = (string) $item['url'];
            $entry = [
                'title' => (string) $item['title'],
                'url'   => preg_match('#^https?://#i', $url) ? $url : site_url($url),
                'icon'  => (string) ($item['icon'] ?? 'bi-table'),
            ];

            $parent = isset($item['parent']) ? (string) $item['parent'] : '';
            if ($parent === '') {
                $menu[] = $entry;
                continue;
            }

            foreach ($menu as $i => $existing) {
                if (($existing['title'] ?? null) === $parent && isset($existing['children'])) {
                    $menu[$i]['children'][] = $entry;
                    continue 2;
                }
            }

            $menu[] = [
                'title'    => $parent,
                'icon'     => (string) ($item['parentIcon'] ?? 'bi-folder'),
                'children' => [$entry],
            ];
        }

        return $menu;
    }

    private function userInAnyGroup(object $auth, array $groups): bool
    {
        foreach ($groups as $group) {
            if ($auth->isUserInGroup((string) $group)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @deprecated La navegación ahora se gestiona globalmente en la barra superior con getTopMenu().
     */
    public function getSidebarMenu(): array
    {
        return [];
    }

    /**
     * Obtiene el ID del usuario actual a través del servicio de autenticación.
     */
    public function getUserId(): ?int
    {
        $auth = $this->authorization ?? service('Admin_aut');
        if (method_exists($auth, 'getUserId')) {
            return $auth->getUserId();
        }
        if (method_exists($auth, 'id')) {
            return $auth->id();
        }

        return null;
    }

    /**
     * Obtiene el nombre del usuario actual a través del servicio de autenticación.
     */
    public function getUserName(): ?string
    {
        $auth = $this->authorization ?? service('Admin_aut');
        if (method_exists($auth, 'getUserName')) {
            return $auth->getUserName();
        }
        if (method_exists($auth, 'name')) {
            return $auth->name();
        }

        return null;
    }
}
