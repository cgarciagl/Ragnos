<?php

namespace App\Controllers\RagnosTestFixtures {

    use Ragnos\Controllers\RDatasetController;

    /** Ficha con campos agrupados (setFieldGroups). */
    final class FichaAgrupada extends RDatasetController
    {
        public function __construct(string $layout = 'tabs')
        {
            parent::__construct();
            $this->setTableName('fichas');
            $this->setIdField('id');
            $this->addField('notas', ['label' => 'Notas']);
            $this->addField('oculto', ['label' => 'Oculto', 'type' => 'hidden']);
            $this->addField('nombre', ['label' => 'Nombre']);
            $this->addField('limite', ['label' => 'Límite']);
            $this->addField('telefono', ['label' => 'Teléfono', 'tab' => 'Extra']);
            $this->setFieldGroups([
                'Crédito <b>' => ['limite'],
                'Datos'       => ['nombre'],
            ], $layout);
        }
    }
}

namespace Tests\Ragnos\Controllers {

    use App\Controllers\RagnosTestFixtures\FakeAuth;
    use App\Controllers\RagnosTestFixtures\FichaAgrupada;
    use CodeIgniter\Config\Services;
    use Tests\Ragnos\RagnosTestCase;
    use Tests\Support\RequestSimulator;

    require_once __DIR__ . '/PermissionsTest.php';

    /**
     * setFieldGroups(): campos del formulario en pestañas o secciones, con el
     * orden declarado, compatibles con la opción 'tab' de addField().
     */
    final class FieldGroupsTest extends RagnosTestCase
    {
        use RequestSimulator;

        protected function setUp(): void
        {
            parent::setUp();
            $this->loadRagnosHelpers();
            $this->resetRequest();
            Services::injectMock('Admin_aut', new FakeAuth('Administrador'));
        }

        protected function tearDown(): void
        {
            Services::reset(true);
            parent::tearDown();
        }

        private function render(FichaAgrupada $ficha): string
        {
            $model = $ficha->modelo;

            return view('Ragnos\Views\rdatasetmodel/form_data', [
                'fields' => $model->ofieldlist, 'detailsController' => null, 'primaryKey' => 'id', 'primaryKeyValue' => 'new',
                'detailTabs' => [], 'summaryTab' => null, 'groupOrder' => $model->fieldGroupOrder, 'groupLayout' => $model->fieldGroupLayout,
            ]);
        }

        public function testTabsFollowTheDeclaredOrderAfterGeneral(): void
        {
            $html = $this->render(new FichaAgrupada());
            preg_match_all('/role="tab"\s+aria-controls="[^"]+"\s+aria-selected="\w+">([^<]+(?:&lt;b&gt;)?)</', $html, $tabs);
            $this->assertSame(['General', 'Crédito &lt;b&gt;', 'Datos', 'Extra'], $tabs[1], 'General, luego el orden de setFieldGroups y al final los tab sueltos');
            $this->assertStringNotContainsString('Crédito <b>', $html, 'El título se escapa');
            $this->assertLessThan(strpos($html, 'data-role="ragnos-field-tabs"'), strpos($html, "name='oculto'"), 'Un oculto sin grupo va fuera de las pestañas');
        }

        public function testSectionsStackEveryGroupWithItsTitle(): void
        {
            $html = $this->render(new FichaAgrupada('sections'));
            $this->assertStringNotContainsString('data-role="ragnos-field-tabs"', $html);
            preg_match_all('/<legend[^>]*>([^<]+)</', $html, $titles);
            $this->assertSame(['Crédito &lt;b&gt;', 'Datos', 'Extra'], $titles[1], 'Los campos sin grupo van primero, sin título');
        }

        public function testUnknownFieldsAndLayoutsAreReported(): void
        {
            $ficha = new FichaAgrupada();
            try {
                $ficha->setFieldGroups(['A' => ['noexiste']]);
                $this->fail('Debía rechazar un campo inexistente');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString("'noexiste'", $e->getMessage());
            }
            $this->expectException(\InvalidArgumentException::class);
            $ficha->setFieldGroups(['A' => ['nombre']], 'acordeon');
        }

        public function testWithoutGroupsTheFormIsASingleGrid(): void
        {
            $ficha = new FichaAgrupada();
            foreach ($ficha->modelo->ofieldlist as $field) {
                $field->setTab('');
            }
            $ficha->modelo->fieldGroupOrder = [];
            $html = $this->render($ficha);
            $this->assertStringNotContainsString('nav-tabs', $html);
            $this->assertStringNotContainsString('<fieldset', $html);
        }
    }
}
