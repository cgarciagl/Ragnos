<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Menú declarativo de tu aplicación.
 *
 * Cada entrada aparece en la barra superior, después de los menús de la demo
 * y antes de "Administración". `php spark ragnos:make ... --menu="Catálogos"`
 * agrega aquí la entrada del dataset que genera.
 *
 * Claves de cada entrada:
 * - title  (obligatoria) Texto del enlace.
 * - url    (obligatoria) Ruta relativa ('escuela/alumnos') o dirección completa (https://...).
 * - icon   Ícono de Bootstrap Icons (https://icons.getbootstrap.com), p. ej. 'bi-people'.
 * - parent Título del menú desplegable donde va. Si ya existe (por ejemplo, 'Catálogos'
 *          de la demo), se agrega ahí; si no, se crea. Sin parent, va en la barra.
 * - parentIcon Ícono del desplegable cuando se crea.
 * - groups Grupos que ven la entrada, p. ej. ['Administrador', 'Ventas']. Vacío = todos
 *          los usuarios con sesión. Ocultar una entrada no protege el módulo: usa
 *          setPermissions() o checkUserInGroup() en el controlador.
 */
class RagnosMenu extends BaseConfig
{
    /**
     * @var list<array{title: string, url: string, icon?: string, parent?: string, parentIcon?: string, groups?: list<string>}>
     */
    public array $items = [
        // ['title' => 'Alumnos', 'url' => 'escuela/alumnos', 'icon' => 'bi-people', 'parent' => 'Escuela'],
        // ragnos:make agrega las entradas nuevas arriba de esta línea (no la borres).
    ];
}
