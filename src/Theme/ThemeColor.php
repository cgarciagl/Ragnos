<?php

declare(strict_types=1);

namespace Ragnos\Theme;

/**
 * Color principal de la interfaz (RagnosConfig::$Ragnos_theme_color).
 *
 * Acepta un nombre de la paleta de Bootstrap ('teal', 'indigo', 'success'...)
 * o un color hexadecimal ('#0f766e'). De ese color salen los tonos de botones,
 * enlaces, foco, selección, paginación y pestañas, en tema claro y oscuro.
 *
 * El texto sobre el color (blanco o negro) y el tono de los enlaces se eligen
 * midiendo el contraste, así que un amarillo o un azul muy oscuro también se
 * leen. Con 'primary', el valor de fábrica, no se agrega ningún estilo.
 */
final class ThemeColor
{
    public const DEFAULT = '#0d6efd';

    private const NAMES = [
        'primary' => self::DEFAULT, 'blue' => self::DEFAULT, 'indigo' => '#6610f2', 'purple' => '#6f42c1',
        'pink'    => '#d63384', 'red' => '#dc3545', 'danger' => '#dc3545', 'orange' => '#fd7e14',
        'yellow'  => '#ffc107', 'warning' => '#ffc107', 'green' => '#198754', 'success' => '#198754',
        'teal'    => '#20c997', 'cyan' => '#0dcaf0', 'info' => '#0dcaf0', 'gray' => '#6c757d',
        'secondary' => '#6c757d', 'dark' => '#212529',
    ];

    /** Fondo de la página en cada tema (Bootstrap), para medir el contraste. */
    private const LIGHT = '#ffffff';
    private const DARK  = '#212529';

    /** El color configurado como '#rrggbb'. Un valor que no se entiende da el de fábrica. */
    public static function hex(?string $color = null): string
    {
        $color = strtolower(trim($color ?? (string) (config('RagnosConfig')->Ragnos_theme_color ?? '')));
        if (isset(self::NAMES[$color])) {
            return self::NAMES[$color];
        }
        if (preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/', $color, $m) !== 1) {
            return self::DEFAULT;
        }

        return '#' . (strlen($m[1]) === 3 ? preg_replace('/(.)/', '$1$1', $m[1]) : $m[1]);
    }

    /** Etiqueta <style> con los tonos del color configurado; '' con el de fábrica. */
    public static function styleTag(?string $color = null): string
    {
        $hex = self::hex($color);

        return $hex === self::DEFAULT ? '' : '<style id="ragnos-theme-color">' . self::css($hex) . "</style>\n";
    }

    private static function css(string $hex): string
    {
        // En tema oscuro, un color casi negro no se distinguiría del fondo.
        $dark = self::readable($hex, self::DARK, 2.5);

        return self::scope(':root:root', $hex, self::readable($hex, self::LIGHT, 4.5), false)
            . self::scope(':root:root[data-bs-theme="dark"]', $dark, self::readable($hex, self::DARK, 4.5), true);
    }

    /** @param string $link tono del color que se lee como texto sobre el fondo del tema */
    private static function scope(string $root, string $main, string $link, bool $isDark): string
    {
        $on     = self::textOn($main);
        $toward = $on === '#ffffff' ? '#000000' : '#ffffff';
        $hover  = self::mix($main, $toward, 0.15);
        $active = self::mix($main, $toward, 0.2);
        $rgb    = self::rgb($main);
        $focus  = self::mix($main, '#ffffff', 0.5);
        $ring   = "0 0 0 .25rem rgba({$rgb},.25)";
        $linkOn = self::mix($link, $isDark ? '#ffffff' : '#000000', 0.2);
        $subtle = self::mix($main, $isDark ? '#000000' : '#ffffff', 0.8);
        $edge   = self::mix($main, $isDark ? '#000000' : '#ffffff', $isDark ? 0.4 : 0.6);
        $strong = self::readable($link, $subtle, 7.0);

        $rules = [
            '' => "--bs-primary:{$main};--bs-primary-rgb:{$rgb};--bs-primary-text-emphasis:{$strong};--bs-primary-bg-subtle:{$subtle};"
                . "--bs-primary-border-subtle:{$edge};--bs-link-color:{$link};--bs-link-color-rgb:" . self::rgb($link) . ';'
                . "--bs-link-hover-color:{$linkOn};--bs-link-hover-color-rgb:" . self::rgb($linkOn) . ";--bs-focus-ring-color:rgba({$rgb},.25);"
                . "--dt_background-selected:{$rgb};--dt_color-selected:" . self::rgb($on) . ';'
                . "--login-orange:{$link};--login-orange-dark:{$linkOn};--login-button:{$main}",
            '.btn-primary' => "--bs-btn-color:{$on};--bs-btn-bg:{$main};--bs-btn-border-color:{$main};--bs-btn-hover-color:{$on};--bs-btn-hover-bg:{$hover};"
                . "--bs-btn-hover-border-color:{$active};--bs-btn-focus-shadow-rgb:{$rgb};--bs-btn-active-color:{$on};--bs-btn-active-bg:{$active};"
                . "--bs-btn-active-border-color:{$active};--bs-btn-disabled-color:{$on};--bs-btn-disabled-bg:{$main};--bs-btn-disabled-border-color:{$main}",
            '.btn-outline-primary' => "--bs-btn-color:{$link};--bs-btn-border-color:{$link};--bs-btn-hover-color:{$on};--bs-btn-hover-bg:{$main};"
                . "--bs-btn-hover-border-color:{$main};--bs-btn-focus-shadow-rgb:{$rgb};--bs-btn-active-color:{$on};--bs-btn-active-bg:{$main};"
                . "--bs-btn-active-border-color:{$main};--bs-btn-disabled-color:{$link};--bs-btn-disabled-border-color:{$link}",
            '.Ragnos-widget .toolbtn.btn-primary'       => "background:{$main};color:{$on};box-shadow:0 2px 5px rgba({$rgb},.25)",
            '.Ragnos-widget .toolbtn.btn-primary:hover' => "background:{$hover};box-shadow:0 4px 12px rgba({$rgb},.4)!important",
            '.login-box .btn-primary'                   => "color:{$on};box-shadow:0 .65rem 1.25rem rgba({$rgb},.2)",
            '.login-box .btn-primary:hover|.login-box .btn-primary:focus-visible' => "background:{$hover};box-shadow:0 .85rem 1.5rem rgba({$rgb},.24)",
            '.form-control:focus|.form-select:focus|.focus .ts-control|.plugin-dropdown_input.focus .ts-dropdown .dropdown-input' => "border-color:{$focus};box-shadow:{$ring}",
            '.form-check-input:focus' => "border-color:{$focus};box-shadow:{$ring}",
            '.form-check-input:checked|.form-check-input[type=checkbox]:indeterminate' => "background-color:{$main};border-color:{$main}",
            '.form-range::-webkit-slider-thumb' => "background-color:{$main}",
            '.form-range::-moz-range-thumb'     => "background-color:{$main}",
            '.dropdown-menu'                    => "--bs-dropdown-link-active-bg:{$main};--bs-dropdown-link-active-color:{$on}",
            '.nav-pills'                        => "--bs-nav-pills-link-active-bg:{$main};--bs-nav-pills-link-active-color:{$on}",
            '.nav-link:focus-visible'           => "box-shadow:{$ring}",
            '.accordion'                        => "--bs-accordion-btn-focus-box-shadow:{$ring};--bs-accordion-active-color:{$strong};--bs-accordion-active-bg:{$subtle}",
            '.pagination'                       => "--bs-pagination-active-bg:{$main};--bs-pagination-active-border-color:{$main};--bs-pagination-active-color:{$on};--bs-pagination-focus-box-shadow:{$ring}",
            '.progress|.progress-stacked'       => "--bs-progress-bar-bg:{$main};--bs-progress-bar-color:{$on}",
            '.list-group'                       => "--bs-list-group-active-bg:{$main};--bs-list-group-active-border-color:{$main};--bs-list-group-active-color:{$on}",
            '.table-primary'                    => "--bs-table-bg:{$subtle};--bs-table-color:" . ($isDark ? '#ffffff' : '#000000'),
            '.card-primary|.bg-primary|.text-bg-primary' => "--lte-card-variant-bg:{$main};--lte-card-variant-bg-rgb:{$rgb};--lte-card-variant-color:{$on}",
            '.toast-primary'                    => "--bs-toast-header-bg:{$main};--bs-toast-header-border-color:{$main};--bs-toast-border-color:{$main}",
            '.text-bg-primary|.bg-primary.text-white|.bg-primary .text-white|.ts-dropdown .active|.dt-container .dt-paging .dt-paging-button.current' => "color:{$on}!important",
            // Texto con el color del tema: el tono que se lee, no el del botón.
            '.text-primary|.link-primary|.navbar-nav .nav-link:hover|.navbar-nav .nav-link:focus|.dropdown-item:not(.active):hover|.Ragnos-widget .toolbtn.btn-outline-secondary:hover' => "color:{$link}!important",
            '.ligacliente|.ligaproducto|.card-tools a|.btn-link' => "color:{$link}!important",
            // SweetAlert2: solo el botón que usa el color del tema, no los rojos.
            '.swal2-popup .swal2-confirm[style*="--bs-primary"]' => "color:{$on}!important",
            '.ts-wrapper.multi .ts-control>div.active' => "background:{$main};color:{$on}",
        ];
        if ($isDark) {
            // ragnos.css y custom.css fijan un azul claro para los enlaces en tema oscuro.
            $rules += [
                ' a:not(.btn):not(.dropdown-item):not(.nav-link):not(.navbar-brand):not(.page-link)' => "color:{$link}!important;text-decoration-color:rgba(" . self::rgb($link) . ',.4)!important',
                ' a:not(.btn):not(.dropdown-item):not(.nav-link):not(.navbar-brand):not(.page-link):hover' => "color:{$linkOn}!important;text-decoration-color:{$linkOn}!important",
                '.input-group-text .bi-calendar-event' => "color:{$link}!important",
            ];
        }

        $css = '';
        foreach ($rules as $selectors => $body) {
            // La plantilla repite data-bs-theme en <body>, donde Bootstrap vuelve a fijar sus variables.
            $list = $selectors === ''
                ? [$root, ':root [data-bs-theme="' . ($isDark ? 'dark' : 'light') . '"]']
                : array_map(static fn (string $s): string => $root . ' ' . ltrim($s), explode('|', $selectors));
            $css .= implode(',', $list) . '{' . $body . '}';
        }

        return $css;
    }

    /** Blanco si se lee sobre el color (4.5:1, como Bootstrap); si no, el que más contraste dé. */
    private static function textOn(string $hex): string
    {
        $white = self::contrast($hex, '#ffffff');

        return $white >= 4.5 || $white >= self::contrast($hex, '#000000') ? '#ffffff' : '#000000';
    }

    /** El mismo color, oscurecido o aclarado lo justo para leerse sobre $background. */
    private static function readable(string $hex, string $background, float $ratio): string
    {
        $toward = self::luminance($background) > 0.18 ? '#000000' : '#ffffff';
        for ($i = 0; $i <= 20; $i++) {
            $tone = self::mix($hex, $toward, $i / 20);
            if (self::contrast($tone, $background) >= $ratio) {
                return $tone;
            }
        }

        return $toward;
    }

    /** Contraste WCAG entre dos colores (1 a 21). */
    public static function contrast(string $a, string $b): float
    {
        $x = self::luminance($a);
        $y = self::luminance($b);

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(static function (int $c): float {
            $v = $c / 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** Mezcla $hex con $other: 0 = $hex, 1 = $other. */
    private static function mix(string $hex, string $other, float $weight): string
    {
        $o = self::channels($other);

        return '#' . implode('', array_map(
            static fn (int $c, int $i): string => sprintf('%02x', (int) round($c + ($o[$i] - $c) * $weight)),
            self::channels($hex),
            [0, 1, 2],
        ));
    }

    private static function rgb(string $hex): string
    {
        return implode(',', self::channels($hex));
    }

    /** @return array{int, int, int} */
    private static function channels(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }
}
