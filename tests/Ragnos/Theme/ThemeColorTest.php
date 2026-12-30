<?php

namespace Tests\Ragnos\Theme;

use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Theme\ThemeColor;

final class ThemeColorTest extends CIUnitTestCase
{
    public function testNamesHexAndInvalidValues(): void
    {
        $this->assertSame('#20c997', ThemeColor::hex('teal'));
        $this->assertSame('#0f766e', ThemeColor::hex(' #0F766E '));
        $this->assertSame('#aabbcc', ThemeColor::hex('abc'));
        foreach (['primary', '', 'nada', '#12345', 'red;}</style><script>'] as $value) {
            $this->assertSame(ThemeColor::DEFAULT, ThemeColor::hex($value), $value);
            $this->assertSame('', ThemeColor::styleTag($value), 'El azul de fábrica no agrega estilos');
        }
    }

    public function testEveryToneKeepsTheTextReadable(): void
    {
        foreach (['teal', 'yellow', 'red', '#0f766e', '#001f3f', '#ffffff', '#000000', '#808080', '#fde68a'] as $color) {
            $css = ThemeColor::styleTag($color);
            foreach (['light' => [':root:root,', '#ffffff'], 'dark' => [':root:root[data-bs-theme="dark"],', '#212529']] as $theme => [$scope, $page]) {
                $block = substr($css, (int) strpos($css, $scope));
                preg_match('/--bs-link-color:(#\w{6})/', $block, $link);
                preg_match('/--bs-btn-color:(#\w{6});--bs-btn-bg:(#\w{6}).*?--bs-btn-hover-bg:(#\w{6})/', $block, $button);
                $this->assertGreaterThanOrEqual(4.5, ThemeColor::contrast($link[1], $page), "{$color}: enlace en {$theme}");
                $this->assertGreaterThanOrEqual(4.5, ThemeColor::contrast($button[1], $button[2]), "{$color}: botón en {$theme}");
                $this->assertGreaterThanOrEqual(4.5, ThemeColor::contrast($button[1], $button[3]), "{$color}: botón al pasar en {$theme}");
            }
        }
    }
}
