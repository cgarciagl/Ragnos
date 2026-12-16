<?php

namespace Tests\Ragnos\Controllers;

use App\Controllers\RagnosTestFixtures\FakeAuth;
use App\Controllers\RagnosTestFixtures\MaestroConPestanas;
use CodeIgniter\Config\Services;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

require_once __DIR__ . '/DetailTabsTest.php';

/**
 * En un maestro con detalles, _customFormDataFooter() se muestra como la
 * primera pestaña ("Resumen"), antes de los detalles.
 */
final class FooterTabTest extends RagnosTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        Services::injectMock('Admin_aut', new FakeAuth('Consulta'));
    }

    protected function tearDown(): void
    {
        Services::reset(true);
        parent::tearDown();
    }

    private function render(?array $summary, array $detailTabs): string
    {
        return view('Ragnos\Views\rdatasetmodel/form_data', [
            'fields' => [], 'detailsController' => null, 'primaryKey' => 'id', 'primaryKeyValue' => '7',
            'detailTabs' => $detailTabs, 'summaryTab' => $summary,
        ]);
    }

    public function testTheFooterTabTitleIsConfigurable(): void
    {
        $master = new MaestroConPestanas();
        $this->assertSame(lang('Ragnos.summary'), $master->footerTabTitle());
        $master->setFooterTab('Estadísticas');
        $this->assertSame('Estadísticas', $master->footerTabTitle());
        $master->setFooterTab(false);
        $this->assertNull($master->footerTabTitle(), 'false: el footer queda debajo del formulario');
    }

    public function testSummaryIsTheFirstTabBeforeTheDetails(): void
    {
        $html = $this->render(['title' => 'Resumen', 'html' => '<p id="stats">Ventas</p>'], [
            ['controller' => 'A', 'url' => 'a', 'title' => 'Órdenes'],
            ['controller' => 'B', 'url' => 'b', 'title' => 'Pagos'],
        ]);
        preg_match_all('/data-kind="(\w+)"/', $html, $kinds);
        $this->assertSame(['summary', 'detail', 'detail'], $kinds[1]);
        $this->assertMatchesRegularExpression('/tab-pane fade show active[^>]*>\s*<div data-role="ragnos-summary-tab"><p id="stats">/', $html, 'El resumen es la pestaña activa');
        $this->assertMatchesRegularExpression("/showControllerTableIn\('#detalle_[a-f0-9]+_1', 'b'/", $html);
    }

    public function testWithoutVisibleDetailsTheSummaryStandsAlone(): void
    {
        $html = $this->render(['title' => 'Resumen', 'html' => '<p id="stats">Ventas</p>'], []);
        $this->assertStringNotContainsString('data-role="ragnos-detail-tabs"', $html, 'Una sola sección, sin pestañas');
        $this->assertStringContainsString('<strong>Resumen</strong>', $html);
        $this->assertStringContainsString('<p id="stats">Ventas</p>', $html);
    }

    public function testNothingToShowNoPanel(): void
    {
        $this->assertStringNotContainsString('id="panel_', $this->render(null, []));
    }
}
