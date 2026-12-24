<?php

declare(strict_types=1);

namespace Tests\Ragnos\Regression;

use CodeIgniter\Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Ragnos\Models\Fields\HtmlCleaner;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\CrudTestSetup;

/**
 * El HTML de un htmltextarea se limpia también en el servidor: la API, la
 * importación o una petición alterada no pasan por el editor del navegador.
 */
final class RichTextCleaningTest extends RagnosTestCase
{
    use CrudTestSetup;

    private const DIRTY = '<p>ok</p><img src=x onerror=alert(1)><script>alert(2)</script>';
    private const CLEAN = '<p>ok</p><img src="x">';

    protected function setUp(): void
    {
        parent::setUp();
        $this->initCrudTest('notas_html', [
            'titulo' => ['type' => 'TEXT', 'null' => true],
            'nota'   => ['type' => 'TEXT', 'null' => true],
        ], ['titulo']);
        $this->mockSession();
        $this->controller->onBeforeInsert = static function (&$data): void {};
        $this->model->addFieldFromArray('titulo', ['label' => 'Título']);
        $this->model->addFieldFromArray('nota', ['label' => 'Nota', 'type' => 'htmltextarea']);
    }

    protected function tearDown(): void
    {
        $this->cleanupCrudTest();
        Services::reset(true);
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string}> */
    public static function dangerous(): iterable
    {
        yield 'script' => ['a<script>alert(1)</script>b', 'ab'];
        yield 'script sin cerrar' => ['a<script>alert(1)', 'a'];
        yield 'mayúsculas' => ['<ScRiPt>alert(1)</sCrIpT>', ''];
        yield 'evento' => ['<b onclick="alert(1)">x</b>', '<b>x</b>'];
        yield 'evento pegado a una barra' => ['<img/src=x/onerror=alert(1)>', '<img src="x/onerror=alert(1)">'];
        yield 'javascript:' => ['<a href="javascript:alert(1)">x</a>', '<a>x</a>'];
        yield 'javascript: con entidades' => ['<a href="&#106;ava&Tab;script&colon;alert(1)">x</a>', '<a>x</a>'];
        yield 'javascript: con salto y espacio' => ["<a href=\" java\nscript:alert(1)\">x</a>", '<a>x</a>'];
        yield 'data: en enlace' => ['<a href="data:text/html,<script>1</script>">x</a>', '<a>x</a>'];
        yield 'data: svg en imagen' => ['<img src="data:image/svg+xml;base64,AA">', '<img>'];
        yield 'svg' => ['<svg><a onload=alert(1)>z</a></svg>b', 'b'];
        yield 'iframe' => ['<iframe srcdoc="<script>1</script>"></iframe>b', 'b'];
        yield 'formulario' => ['<form action="//x"><input name=q>texto</form>', 'texto'];
        yield 'etiqueta partida' => ['<scr<script>ipt>alert(1)</script>', '&lt;scr'];
        yield 'comentario' => ['a<!-- <b> --><i>b</i>', 'a<i>b</i>'];
        yield 'comilla que escapa' => ['<p title=\'"><img src=x onerror=alert(1)>\'>x', '<p title="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;">x'];
        yield 'tapar la página' => ['<div style="position:fixed;top:0;color:red">x</div>', '<div style="color:red">x</div>'];
        yield 'url en estilo' => ['<p style="background-color:url(//x)">x</p>', '<p>x</p>'];
        yield 'cierre ajeno' => ['</div></td>x', 'x'];
        yield 'sin cerrar' => ['<div><b>x', '<div><b>x</b></div>'];
        yield 'destino nuevo' => ['<a href="https://x.mx" target="_blank">x</a>', '<a href="https://x.mx" target="_blank" rel="noopener noreferrer">x</a>'];
    }

    #[DataProvider('dangerous')]
    public function testDangerousHtmlIsRemoved(string $html, string $expected): void
    {
        $this->assertSame($expected, HtmlCleaner::clean($html));
        $this->assertSame($expected, HtmlCleaner::clean($expected), 'Limpiar dos veces da lo mismo');
    }

    /** @return iterable<string, array{string}> */
    public static function formatting(): iterable
    {
        yield 'texto' => ["Precio: 5 > 3 & más\r\n\"comillas\" ñ 漢 &nbsp;&lt;b&gt;"];
        yield 'editor' => ['<h2 style="text-align: center;">T</h2><ul style="list-style-type: square"><li>a<br>b</li></ul>'
            . '<table class="table table-bordered"><tbody><tr><td colspan="2" style="margin-left: 40px">x</td></tr></tbody></table>'
            . '<blockquote>c</blockquote><pre>d  e</pre><hr>'];
        yield 'enlaces' => ['<a href="https://x.mx/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">x</a>'
            . '<a href="mailto:a@b.mx">m</a><a href="tel:+52">t</a><a href="#s">s</a><a href="/r">r</a><a href="r.html">h</a>'];
        yield 'otros sistemas' => ['<figure><img src="https://x.mx/a.png" alt="A" width="10"><figcaption>f</figcaption></figure>'
            . '<p style="color: #333; font-size: 12px">x<sup>2</sup> <font color="red">y</font></p>'
            . '<img src="data:image/png;base64,iVBORw0KGgo=">'];
        yield 'cierres opcionales' => ['<p>uno<p>dos<ul><li>a<li>b</ul>'];
    }

    #[DataProvider('formatting')]
    public function testFormattingIsKeptByteByByte(string $html): void
    {
        $this->assertSame($html, HtmlCleaner::clean($html));
    }

    public function testLooseSignIsKeptAsText(): void
    {
        $this->assertSame('a &lt; b', HtmlCleaner::clean('a < b'));
    }

    public function testMalformedInputTakesLinearTime(): void
    {
        $start = microtime(true);
        foreach (['<a ', '<a "', "<a '\"", '<b></i>', '<!--', '<svg>', '</p>', '<', '<a x=', '<p a="'] as $piece) {
            HtmlCleaner::clean(str_repeat($piece, 50000));
        }
        $this->assertLessThan(5.0, microtime(true) - $start);
    }

    private function send(array $post): void
    {
        $this->setPost($post);
        $this->model->processFormInput();
        $this->assertSame([], $this->model->errors);
    }

    private function stored(int $id = 1): string
    {
        return (string) $this->db->table('notas_html')->where('id', $id)->get()->getRow()->nota;
    }

    public function testInsertStoresCleanHtmlAndHooksSeeIt(): void
    {
        $seen = null;
        $this->controller->onBeforeInsert = static function (&$data) use (&$seen): void {
            $seen = [$data['nota'], newValue('nota')];
        };
        $this->send(['titulo' => self::DIRTY, 'nota' => self::DIRTY]);

        $this->assertSame(self::CLEAN, $this->stored());
        $this->assertSame([self::CLEAN, self::CLEAN], $seen);
        // Un campo de texto normal no es HTML: se guarda tal cual y se escapa al mostrarlo.
        $this->assertSame(self::DIRTY, $this->db->table('notas_html')->get()->getRow()->titulo);
    }

    public function testUpdateCleansOnlyWhatChanges(): void
    {
        $this->db->table('notas_html')->insert(['titulo' => 'a', 'nota' => self::DIRTY]);

        // Lo guardado antes no se toca mientras nadie edite ese campo.
        $this->send(['id' => 1, 'Ragnos_action' => 'update', 'titulo' => 'b', 'nota' => self::DIRTY]);
        $this->assertSame(self::DIRTY, $this->stored());

        $this->send(['id' => 1, 'Ragnos_action' => 'update', 'nota' => self::DIRTY . '<i>n</i>']);
        $this->assertSame(self::CLEAN . '<i>n</i>', $this->stored());
    }

    public function testImportStoresCleanHtml(): void
    {
        $this->assertSame([], $this->model->importRecord(['titulo' => 'a', 'nota' => self::DIRTY], true));
        $this->assertSame(self::CLEAN, $this->stored());
    }
}
