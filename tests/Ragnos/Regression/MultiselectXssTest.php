<?php

namespace Tests\Ragnos\Regression;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Regresión (revisión de seguridad, diciembre 2026): el valor de un campo
 * multiselect se guarda como las claves seleccionadas separadas por coma, pero
 * la API, MCP o un formulario alterado pueden guardar cualquier texto en esa
 * columna. Al abrir la ficha, ese texto se escribía sin escapar en el input
 * hidden del campo, de modo que un valor como "><script>...</script> ejecutaba
 * código en la sesión de quien abría el registro (XSS almacenado). Ahora el
 * valor pasa por esc(), igual que el resto de los campos.
 */
final class MultiselectXssTest extends CIUnitTestCase
{
    private const PAYLOAD = '"><script>alert(document.cookie)</script>';

    public function testMultiselectValueIsEscaped(): void
    {
        $html = view('Ragnos\Views\rfield/multiselectfield', [
            'name'             => 'canales',
            'label'            => 'Canales',
            'value'            => self::PAYLOAD,
            'options'          => ['WEB' => 'Web', 'TEL' => 'Teléfono'],
            'extra_attributes' => '',
        ]);

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('&lt;script&gt;alert', $html);
    }

    public function testSimpleTextFieldIsEscaped(): void
    {
        $html = view('Ragnos\Views\rfield/inputfield', [
            'name'             => 'x',
            'label'            => 'X',
            'value'            => self::PAYLOAD,
            'type'             => 'text',
            'placeholder'      => 'X',
            'extra_attributes' => '',
        ]);

        $this->assertStringNotContainsString('<script>alert', $html);
    }
}
