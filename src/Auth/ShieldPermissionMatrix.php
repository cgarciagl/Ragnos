<?php

declare(strict_types=1);

namespace Ragnos\Auth;

/**
 * Permisos por dataset con CodeIgniter Shield, guardados en la propia matriz
 * de Shield (AuthGroups.matrix), con nombres de permiso de Shield:
 *
 *   ragnos.<dataset>.<acción>   p. ej. ragnos.tienda.productos.export
 *   ragnos.<dataset>.*          todas las acciones
 *   ragnos.<dataset>.none       el grupo no tiene acceso (Personalizado sin casillas)
 *
 * El dataset es la clase sin App\Controllers\, en minúsculas y con puntos.
 * Dos lugares, de mayor a menor prioridad:
 *
 * 1. Lo que se guarda desde la pantalla de Ragnos: setting('RagnosConfig.shieldPermissions'),
 *    grupo => [dataset => acciones], en la tabla settings que Shield ya trae. Se
 *    guarda aparte de AuthGroups.matrix a propósito: si se guardara la matriz
 *    completa en settings, los cambios posteriores a $matrix en AuthGroups.php
 *    dejarían de tener efecto.
 * 2. Los permisos ragnos.* que escribas en $matrix de app/Config/AuthGroups.php
 *    (en el código, con control de versiones).
 *
 * Un permiso ragnos.* también se puede dar a un usuario concreto con
 * $user->addPermission() (declarándolo en AuthGroups::$permissions).
 */
final class ShieldPermissionMatrix
{
    public const PREFIX = 'ragnos.';

    /** Clave de settings con los ajustes de la pantalla. */
    public const SETTING = 'RagnosConfig.shieldPermissions';

    /**
     * @param array<string, list<string>>|null                 $matrix    grupo => permisos; null lee setting('AuthGroups.matrix')
     * @param array<string, array<string, mixed>>|null         $groups    grupo => ['title' => ...]; null lee setting('AuthGroups.groups')
     * @param array<string, array<string, list<string>>>|null  $overrides grupo => [dataset => acciones]; null lee setting(SETTING)
     */
    public function __construct(private ?array $matrix = null, private ?array $groups = null, private ?array $overrides = null)
    {
        // Matriz en memoria (pruebas): los ajustes también.
        if ($matrix !== null) {
            $this->overrides ??= [];
        }
    }

    /** ¿Se puede leer la matriz? (Shield instalado, con su paquete de settings). */
    public function isAvailable(): bool
    {
        if ($this->matrix !== null) {
            return true;
        }
        if (! function_exists('setting')) {
            try {
                helper('setting');
            } catch (\Throwable) {
                return false;
            }
        }

        return function_exists('setting');
    }

    /** Nombre del permiso de Shield de un dataset y una acción. */
    public static function permission(string $datasetKey, string $action): string
    {
        return self::PREFIX . self::slug($datasetKey) . '.' . strtolower($action);
    }

    /** Tienda\Productos → tienda.productos */
    public static function slug(string $datasetKey): string
    {
        return strtolower(str_replace(['\\', '/'], '.', trim($datasetKey, '\\/')));
    }

    /** @return array<string, list<string>> */
    public function matrix(): array
    {
        if ($this->matrix !== null) {
            return $this->matrix;
        }

        return function_exists('setting') ? (array) (setting('AuthGroups.matrix') ?? []) : [];
    }

    /** @return array<string, string> grupo => título */
    public function groups(): array
    {
        $groups = $this->groups ?? (function_exists('setting') ? (array) (setting('AuthGroups.groups') ?? []) : []);
        $result = [];
        foreach ($groups as $key => $info) {
            $result[strtolower((string) $key)] = (string) ($info['title'] ?? $key);
        }

        return $result;
    }

    /** @return array<string, array<string, list<string>>> grupo => [dataset => acciones] */
    public function overrides(): array
    {
        if ($this->overrides !== null) {
            return $this->overrides;
        }

        return function_exists('setting') ? (array) (setting(self::SETTING) ?? []) : [];
    }

    /**
     * Acciones de un grupo en un dataset: lo guardado desde la pantalla o, si
     * no hay, los permisos ragnos.* de la matriz. null = usa lo del código.
     *
     * @return list<string>|null
     */
    public function actionsFor(string $group, string $datasetKey): ?array
    {
        $saved = $this->overrides()[strtolower($group)][self::slug($datasetKey)] ?? null;
        if (is_array($saved)) {
            return array_values(array_intersect(\Ragnos\Controllers\RDataset::PERMISSION_ACTIONS, $saved));
        }

        return $this->matrixActionsFor($group, $datasetKey);
    }

    /**
     * Lo que dan los permisos ragnos.* de AuthGroups.matrix, o null si ninguno lo cubre.
     *
     * @return list<string>|null
     */
    public function matrixActionsFor(string $group, string $datasetKey): ?array
    {
        $base     = self::PREFIX . self::slug($datasetKey) . '.';
        $covering = false;
        $actions  = [];
        foreach ((array) ($this->matrix()[strtolower($group)] ?? []) as $permission) {
            $permission = strtolower(trim((string) $permission));
            if (! str_starts_with($permission, self::PREFIX)) {
                continue;
            }
            if (str_starts_with($permission, $base)) {
                $covering = true;
                $action   = substr($permission, strlen($base));
                if ($action === '*') {
                    $actions = array_merge($actions, \Ragnos\Controllers\RDataset::PERMISSION_ACTIONS);
                } elseif (in_array($action, \Ragnos\Controllers\RDataset::PERMISSION_ACTIONS, true)) {
                    $actions[] = $action;
                }
                // 'none' (u otra palabra) marca el ajuste sin dar acciones.
            } elseif (str_ends_with($permission, '.*') && str_starts_with($base, substr($permission, 0, -1))) {
                // ragnos.* o ragnos.tienda.*: todas las acciones de esos datasets.
                $covering = true;
                $actions  = array_merge($actions, \Ragnos\Controllers\RDataset::PERMISSION_ACTIONS);
            }
        }

        return $covering ? array_values(array_unique($actions)) : null;
    }

    /** Grupos con algo que ajustar: los de la matriz y los guardados desde la pantalla. */
    public function adjustedGroups(): array
    {
        return array_values(array_unique(array_map('strtolower', array_merge(array_keys($this->matrix()), array_keys($this->overrides())))));
    }

    /**
     * Guarda el ajuste de un grupo en un dataset (setting(SETTING)). null lo
     * quita: el grupo vuelve a los permisos ragnos.* de AuthGroups.php, o al código.
     *
     * @param list<string>|null $actions
     */
    public function save(string $group, string $datasetKey, ?array $actions): void
    {
        $group     = strtolower($group);
        $slug      = self::slug($datasetKey);
        $overrides = $this->overrides();
        if ($actions === null) {
            unset($overrides[$group][$slug]);
            if (($overrides[$group] ?? null) === []) {
                unset($overrides[$group]);
            }
        } else {
            $overrides[$group][$slug] = array_values(array_intersect(\Ragnos\Controllers\RDataset::PERMISSION_ACTIONS, $actions));
        }

        if ($this->overrides !== null) {
            $this->overrides = $overrides;

            return;
        }
        if (! function_exists('setting')) {
            throw new \RuntimeException('Falta el helper setting() de CodeIgniter Settings (lo instala Shield).');
        }
        setting()->set(self::SETTING, $overrides);
    }
}
