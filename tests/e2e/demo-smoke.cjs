/**
 * Recorrido rápido de la demo en el navegador.
 *
 * Entra como admin, abre el tablero, cada catálogo (grilla, búsqueda y
 * formulario del primer registro) y cada reporte. Falla si alguna respuesta
 * da 500 o más, si la página lanza un error de JavaScript o si aparece un
 * error de PHP/SQL en pantalla.
 *
 * Lo corre CI contra PostgreSQL, SQLite y Oracle (jobs demo-postgres, demo-sqlite y demo-oracle en
 * .github/workflows/tests.yml),
 * pero sirve con cualquier motor:
 *
 *   php spark serve --port 8080 &
 *   RAGNOS_BASE_URL=http://localhost:8080/ node tests/e2e/demo-smoke.cjs
 *
 * La prueba de MCP corre `php spark ragnos:mcp` en la raíz del repositorio;
 * para probar otra instalación (un ZIP o un composer create-project), indica
 * su carpeta con RAGNOS_APP_DIR=/ruta/al/proyecto.
 */
const { chromium } = require('playwright');

const BASE = (process.env.RAGNOS_BASE_URL || 'http://localhost:8080/').replace(/\/?$/, '/');

const CATALOGS = [
  'tienda/clientes', 'tienda/empleados', 'tienda/lineas', 'tienda/oficinas',
  'tienda/ordenes', 'tienda/pagos', 'tienda/productos', 'usuarios', 'gruposdeusuarios',
];

const REPORTS = [
  'tienda/reportes/ventaspormes', 'tienda/reportes/estadosdecuenta',
  'tienda/reportes/ventasporlinea', 'tienda/reportes/mejoresempleados',
  'tienda/reportes/menorrotacion', 'tienda/reportes/margenporlinea',
  'tienda/reportes/ventasporpais', 'tienda/reportes/reporte_avanzado',
];

// Texto que solo aparece cuando PHP o la base de datos fallan.
const ERROR_TEXT = /(DatabaseException|ErrorException|Fatal error|SQLSTATE|pg_query|ORA-\d{5}|oci_|Undefined (index|array key|variable)|Whoops!)/;

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage();
  const problems = [];
  let current = 'login';

  page.on('response', (r) => {
    if (r.status() >= 500) problems.push(`[${current}] HTTP ${r.status()} ${r.url()}`);
  });
  page.on('pageerror', (e) => problems.push(`[${current}] JS: ${e.message}`));

  const checkText = async () => {
    const text = await page.locator('body').innerText().catch(() => '');
    const m = text.match(ERROR_TEXT);
    if (m) problems.push(`[${current}] error en pantalla: ${m[0]}`);
  };

  // Login
  await page.goto(BASE + 'admin/login');
  await page.fill('#usuario', 'admin');
  await page.fill('#pword', 'admin');
  await Promise.all([page.waitForLoadState('networkidle'), page.click('button[type=submit]')]);
  if (page.url().includes('admin/login')) {
    console.error('No se pudo entrar como admin/admin');
    process.exit(1);
  }

  current = 'tablero';
  await page.goto(BASE + 'admin/index', { waitUntil: 'networkidle' });
  await checkText();

  for (const url of CATALOGS) {
    current = url;
    await page.goto(BASE + url, { waitUntil: 'networkidle' });
    const firstCell = page.locator('.Ragnos-widget table tbody tr td').first();
    try {
      await firstCell.waitFor({ timeout: 15000 });
    } catch {
      problems.push(`[${url}] la grilla no cargó filas`);
      continue;
    }
    await checkText();

    // Búsqueda (usa el filtro de la grilla, que en PostgreSQL compara como texto)
    const search = page.locator('.Ragnos-widget input[type=search]').first();
    if (await search.count()) {
      await search.fill('a');
      await page.waitForLoadState('networkidle');
      await page.waitForTimeout(500);
      await search.fill('');
      await page.waitForLoadState('networkidle');
    }

    // Formulario del primer registro
    const form = page.waitForResponse((r) => r.url().includes('/getFormData/'), { timeout: 15000 }).catch(() => null);
    await page.locator('.Ragnos-widget table tbody tr').first().dblclick();
    if (!(await form)) problems.push(`[${url}] doble clic no abrió el formulario`);
    await page.waitForLoadState('networkidle');
    await checkText();
    console.log(`ok  ${url}`);
  }

  for (const url of REPORTS) {
    current = url;
    const res = await page.goto(BASE + url, { waitUntil: 'networkidle' });
    if (!res || res.status() >= 400) problems.push(`[${url}] HTTP ${res ? res.status() : 'sin respuesta'}`);
    await checkText();
    console.log(`ok  ${url}`);
  }

  // Tablero declarativo (RDashboardController): indicadores con valor y gráficas dibujadas.
  current = 'tienda/tablero';
  {
    const res = await page.goto(BASE + current, { waitUntil: 'networkidle' });
    if (!res || res.status() >= 400) problems.push(`[${current}] HTTP ${res ? res.status() : 'sin respuesta'}`);
    await checkText();
    const kpis = await page.locator('[data-role=kpi-value]').allInnerTexts();
    if (kpis.length !== 4 || kpis.some((v) => v.trim() === '' || v.trim() === '—')) problems.push(`[${current}] indicadores: ${JSON.stringify(kpis)}`);
    const charts = await page.locator('[data-role=ragnos-dashboard] [_echarts_instance_]').count();
    if (charts !== 4) problems.push(`[${current}] se esperaban 4 gráficas, hay ${charts}`);
    const rows = await page.locator('[data-widget=topClientes] tbody tr').count();
    if (rows !== 10) problems.push(`[${current}] la tabla debía tener 10 filas, tiene ${rows}`);
    console.log(`ok  ${current}`);
  }

  // Tabla de permisos editable del grupo 2 (solo se abre, no se guarda).
  current = 'gruposdeusuarios/permisos/2';
  {
    const res = await page.goto(BASE + current, { waitUntil: 'networkidle' });
    if (!res || res.status() >= 400) problems.push(`[${current}] HTTP ${res ? res.status() : 'sin respuesta'}`);
    await checkText();
    const rows = await page.locator('[data-role=ragnos-permissions] tbody tr').count();
    if (rows < 2) problems.push(`[${current}] se esperaban al menos 2 datasets, hay ${rows}`);
    console.log(`ok  ${current}`);
  }

  // Maestro con dos detalles en pestañas: Clientes > Órdenes y Pagos.
  current = 'tienda/clientes (pestañas de detalle)';
  {
    await page.goto(BASE + 'tienda/clientes', { waitUntil: 'networkidle' });
    const search = page.locator('.Ragnos-widget input[type=search]').first();
    await search.fill('Atelier');
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(800);
    await page.locator('.Ragnos-widget table tbody tr').first().dblclick();
    const tabs = page.locator('[data-role=ragnos-detail-tabs] button');
    try {
      await tabs.first().waitFor({ timeout: 15000 });
    } catch {
      problems.push(`[${current}] no aparecieron las pestañas de detalle`);
    }
    const labels = (await tabs.allInnerTexts()).map((t) => t.trim());
    // El customFooter de Clientes (estadísticas) es la primera pestaña.
    if (JSON.stringify(labels) !== JSON.stringify(['Resumen', 'Órdenes', 'Pagos'])) problems.push(`[${current}] pestañas: ${JSON.stringify(labels)}`);
    if (!(await page.locator('[data-role=ragnos-summary-tab]').isVisible())) problems.push(`[${current}] el resumen no es la pestaña visible`);
    for (let i = 1; i < 3; i++) {
      await tabs.nth(i).click();
      const pane = page.locator(await tabs.nth(i).getAttribute('data-bs-target'));
      try {
        await pane.locator('table tbody tr td').first().waitFor({ timeout: 15000 });
      } catch {
        problems.push(`[${current}] la pestaña ${labels[i]} no cargó filas`);
      }
    }
    // Campos agrupados con setFieldGroups(): tres pestañas en el formulario.
    const fieldTabs = (await page.locator('[data-role=ragnos-field-tabs] button').allInnerTexts()).map((t) => t.trim());
    if (JSON.stringify(fieldTabs) !== JSON.stringify(['Datos generales', 'Dirección', 'Crédito'])) problems.push(`[${current}] pestañas de campos: ${JSON.stringify(fieldTabs)}`);
    await checkText();
    console.log(`ok  ${current}`);
  }

  // Explorador de auditoría (solo administradores).
  current = 'auditoria';
  {
    const res = await page.goto(BASE + 'auditoria', { waitUntil: 'networkidle' });
    if (res.status() !== 200 || !(await page.locator('[data-role=audit-table]').count())) problems.push(`[${current}] el explorador no abrió (HTTP ${res.status()})`);
    await checkText();
    console.log(`ok  ${current}`);
  }

  await browser.close();

  // Servidor MCP (php spark ragnos:mcp): mismo .env que la demo, solo lectura.
  current = 'ragnos:mcp';
  {
    const { spawnSync } = require('child_process');
    const path = require('path');
    const msgs = [
      { jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'e2e', version: '1' } } },
      { jsonrpc: '2.0', method: 'notifications/initialized' },
      { jsonrpc: '2.0', id: 2, method: 'tools/list' },
      { jsonrpc: '2.0', id: 3, method: 'tools/call', params: { name: 'ragnos_search', arguments: { dataset: 'productos', query: 'Ferrari', limit: 5 } } },
      { jsonrpc: '2.0', id: 4, method: 'tools/call', params: { name: 'ragnos_save_record', arguments: { dataset: 'lineas', record: {} } } },
    ];
    const run = spawnSync('php', ['spark', 'ragnos:mcp', '--no-header', '--user=admin'], {
      cwd: process.env.RAGNOS_APP_DIR || path.join(__dirname, '..', '..'),
      input: msgs.map((m) => JSON.stringify(m)).join('\n') + '\n',
      encoding: 'utf8',
      timeout: 60000,
    });
    let replies = [];
    try {
      replies = run.stdout.trim().split('\n').map((l) => JSON.parse(l));
    } catch (e) {
      problems.push(`[${current}] stdout no es JSON por línea: ${(run.stdout || '').slice(0, 200)} ${(run.stderr || String(run.error || '')).slice(0, 300)}`);
    }
    const byId = Object.fromEntries(replies.map((r) => [r.id, r]));
    if (replies.length !== 4) problems.push(`[${current}] se esperaban 4 respuestas, hubo ${replies.length}: ${run.stderr.slice(0, 300)}`);
    const tools = (byId[2]?.result?.tools || []).map((t) => t.name);
    if (!tools.includes('ragnos_search') || tools.includes('ragnos_save_record')) problems.push(`[${current}] herramientas: ${tools.join(', ')}`);
    const found = byId[3]?.result?.structuredContent;
    if (!found || found.total < 1 || !found.rows.every((r) => /Ferrari/.test(r.productName))) problems.push(`[${current}] búsqueda: ${JSON.stringify(byId[3]).slice(0, 300)}`);
    if (byId[4]?.error?.code !== -32602) problems.push(`[${current}] sin --write no debía existir ragnos_save_record`);
    console.log(`ok  ${current}`);
  }

  if (problems.length) {
    console.error('\nProblemas encontrados:\n' + problems.join('\n'));
    process.exit(1);
  }
  console.log('\nDemo OK');
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
