<?php

namespace Tests\Ragnos\Audit;

use App\Controllers\RagnosTestFixtures\FakeAuth;
use CodeIgniter\Config\Services;
use Ragnos\Audit\AuditExplorer;
use Ragnos\Audit\AuditLabels;
use Ragnos\Auth\AuditAccess;
use Tests\Ragnos\RagnosTestCase;
use Tests\Support\RequestSimulator;

require_once dirname(__DIR__) . '/Controllers/PermissionsTest.php';

/**
 * Explorador de auditoría: filtros, paginación, detalle campo por campo,
 * etiquetas legibles y el ícono discreto de la ficha (solo administradores).
 */
final class AuditExplorerTest extends RagnosTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
        $this->dropTables();
        $this->db->query('CREATE TABLE gen_audit_logs (' . self::autoIncrementPk('id') . ', user_id INTEGER NULL, table_name VARCHAR(100) NOT NULL, record_id VARCHAR(50) NOT NULL, action VARCHAR(10) NOT NULL, changes TEXT NULL, ip_address VARCHAR(45) NULL, user_agent TEXT NULL, created_at ' . $this->columnType('DATETIME') . ' NULL)');
        $this->db->query('CREATE TABLE gen_usuarios (usu_id INTEGER PRIMARY KEY, usu_login VARCHAR(50), usu_nombre VARCHAR(100))');
        $this->db->table('gen_usuarios')->insertBatch([
            ['usu_id' => 1, 'usu_login' => 'admin', 'usu_nombre' => 'Administrador'],
            ['usu_id' => 2, 'usu_login' => 'ana', 'usu_nombre' => 'Ana López'],
        ]);
        $rows = [
            [1, 'customers', '103', 'INSERT', ['new' => ['customerName' => 'Atelier', 'usu_pword' => 'hash']], '2026-11-30 10:00:00'],
            [2, 'customers', '103', 'UPDATE', ['phone' => ['old' => '1', 'new' => '2']], '2026-12-01 09:00:00'],
            [2, 'customers', '104', 'UPDATE', ['bulk_action' => 'enviar'], '2026-12-02 23:59:59'],
            [1, 'orders', '10100', 'DELETE', ['deleted_data' => ['status' => 'Shipped']], '2026-12-03 08:00:00'],
        ];
        for ($i = 0; $i < 30; $i++) {
            $rows[] = [1, 'products', 'P' . $i, 'UPDATE', ['price' => ['old' => $i, 'new' => $i + 1]], '2026-12-04 10:00:' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)];
        }
        foreach ($rows as [$user, $table, $record, $action, $changes, $at]) {
            $this->db->table('gen_audit_logs')->insert([
                'user_id' => $user, 'table_name' => $table, 'record_id' => $record, 'action' => $action,
                'changes' => json_encode($changes), 'ip_address' => '127.0.0.1', 'created_at' => $at,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        AuditAccess::fake(null);
        Services::reset(true);
        parent::tearDown();
    }

    private function dropTables(): void
    {
        foreach (['gen_audit_logs', 'gen_usuarios'] as $table) {
            $this->db->query('DROP TABLE IF EXISTS ' . $table);
        }
    }

    private function search(array $input, int $page = 1): array
    {
        return (new AuditExplorer($this->db))->search(AuditExplorer::normalizeFilters($input), $page);
    }

    public function testFiltersByCatalogRecordUserActionAndDates(): void
    {
        $this->assertSame(2, $this->search(['tabla' => 'customers', 'registro' => '103'])['total']);
        $this->assertSame(2, $this->search(['usuario' => '2'])['total']);
        $this->assertSame(1, $this->search(['accion' => 'delete'])['total'], 'La acción no distingue mayúsculas');
        $this->assertSame(3, $this->search(['desde' => '2026-12-01', 'hasta' => '2026-12-03'])['total'], 'hasta incluye todo el día');
        $this->assertSame(2, $this->search(['desde' => '2026-12-02', 'hasta' => '2026-12-03'])['total']);
        $this->assertSame(34, $this->search(['accion' => 'DROP', 'desde' => '2026-13-40', 'usuario' => '1 OR 1=1'])['total'], 'Lo inválido se ignora');
    }

    public function testPaginatesNewestFirstWithUserNames(): void
    {
        $first = $this->search([]);
        $this->assertSame([34, 2, 1, 25], [$first['total'], $first['pages'], $first['page'], count($first['rows'])]);
        $this->assertSame('P29', $first['rows'][0]['record_id']);
        $this->assertSame('Administrador', $first['rows'][0]['user_name']);
        $last = $this->search([], 9);
        $this->assertSame([2, 9], [$last['page'], count($last['rows'])], 'Una página fuera de rango va a la última');
        $this->assertSame('Atelier', $this->search(['tabla' => 'customers', 'accion' => 'INSERT'])['rows'][0]['fields'][0]['after']);
    }

    public function testDescribesEachActionAndHidesSecrets(): void
    {
        $insert = AuditExplorer::describe('INSERT', json_encode(['new' => ['customerName' => 'Atelier', 'usu_pword' => 'hash']]));
        $this->assertSame([['field' => 'customerName', 'before' => null, 'after' => 'Atelier'], ['field' => 'usu_pword', 'before' => null, 'after' => '••••••']], $insert);
        $this->assertSame([['field' => 'phone', 'before' => '1', 'after' => '2']], AuditExplorer::describe('UPDATE', ['phone' => ['old' => '1', 'new' => '2']]));
        $this->assertSame([['field' => 'status', 'before' => 'Shipped', 'after' => null]], AuditExplorer::describe('DELETE', ['deleted_data' => ['status' => 'Shipped']]));
        $this->assertSame([['field' => 'bulk_action', 'before' => null, 'after' => 'enviar']], AuditExplorer::describe('UPDATE', ['bulk_action' => 'enviar']));
        $this->assertSame([], AuditExplorer::describe('UPDATE', 'no es json'));
    }

    public function testListsCatalogsAndUsersForTheFilters(): void
    {
        $explorer = new AuditExplorer($this->db);
        $this->assertSame(['customers', 'orders', 'products'], $explorer->tables());
        $this->assertSame([1 => 'Administrador', 2 => 'Ana López'], $explorer->users());
    }

    public function testLabelsComeFromTheDatasetsWithoutInstantiatingThem(): void
    {
        $root = sys_get_temp_dir() . '/ragnos_labels_' . uniqid();
        mkdir($root . '/Tienda', 0777, true);
        file_put_contents($root . '/Tienda/Clientes.php', "<?php\nclass Clientes {\n function __construct() {\n \$this->setTitle('Clientes');\n \$this->setTableName('customers');\n \$this->addField('phone', ['label' => 'Teléfono', 'rules' => 'required']);\n \$this->addField('creditLimit', [\n 'rules' => 'money',\n 'label' => 'Límite de crédito',\n ]);\n \$this->addField('state');\n \$this->addField('city', ['label' => lang('Demo.city')]);\n }\n}\n");
        file_put_contents($root . '/Tienda/Pagos.php', "<?php\nclass Pagos {\n function __construct() {\n \$this->setTitle(lang('Demo.payments'));\n \$this->setTableName('payments');\n \$this->addField('amount', ['label' => lang( 'Demo.amount' ), 'rules' => 'money']);\n }\n}\n");
        $labels = new AuditLabels($root);
        $this->assertSame('Clientes', $labels->title('customers'));
        $this->assertSame('Teléfono', $labels->field('customers', 'phone'));
        $this->assertSame('Límite de crédito', $labels->field('customers', 'creditLimit'));
        $this->assertNull($labels->field('customers', 'state'), 'Sin etiqueta: se muestra la columna');
        $this->assertSame(lang('Demo.city'), $labels->field('customers', 'city'), 'lang() se traduce al idioma de la interfaz');
        $this->assertSame(lang('Demo.payments'), $labels->title('payments'));
        $this->assertSame(lang('Demo.amount'), $labels->field('payments', 'amount'));
        $this->assertNotSame('Demo.amount', $labels->field('payments', 'amount'));
        $this->assertNull($labels->title('orders'));
        array_map('unlink', [$root . '/Tienda/Clientes.php', $root . '/Tienda/Pagos.php']);
        rmdir($root . '/Tienda');
        rmdir($root);
    }

    public function testOnlyAdministratorsCanExplore(): void
    {
        Services::injectMock('Admin_aut', new FakeAuth('Administrador'));
        $this->assertTrue(AuditAccess::canExplore());
        Services::injectMock('Admin_aut', new FakeAuth('Consulta'));
        $this->assertFalse(AuditAccess::canExplore());
        $this->assertSame(site_url('auditoria') . '?tabla=customers&registro=103', AuditAccess::recordUrl('customers', '103'));
    }

    public function testTheRecordIconIsADiscreetLinkOnlyForAdministrators(): void
    {
        $render = static fn (?string $url): string => view('Ragnos\Views\rdatasetmodel/form_data', [
            'fields' => [], 'detailsController' => null, 'primaryKey' => 'id', 'primaryKeyValue' => '7',
            'detailTabs' => [], 'summaryTab' => null, 'auditUrl' => $url,
        ]);
        $this->assertStringContainsString('data-role="ragnos-audit-link"', $render(AuditAccess::recordUrl('customers', '7')));
        $this->assertStringNotContainsString('ragnos-audit-link', $render(null));
    }
}
