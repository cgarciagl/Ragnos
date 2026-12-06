/**
 * Recorrido rápido de la demo en el navegador.
 *
 * Entra como admin, abre el tablero, cada catálogo (grilla, búsqueda y
 * formulario del primer registro) y cada reporte. Falla si alguna respuesta
 * da 500 o más, si la página lanza un error de JavaScript o si aparece un
 * error de PHP/SQL en pantalla.
 *
 * Lo corre CI contra PostgreSQL y SQLite (jobs demo-postgres y demo-sqlite en
 * .github/workflows/tests.yml),
 * pero sirve con cualquier motor:
 *
 *   php spark serve --port 8080 &
 *   RAGNOS_BASE_URL=http://localhost:8080/ node tests/e2e/demo-smoke.cjs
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
const ERROR_TEXT = /(DatabaseException|ErrorException|Fatal error|SQLSTATE|pg_query|Undefined (index|array key|variable)|Whoops!)/;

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

  await browser.close();

  if (problems.length) {
    console.error('\nProblemas encontrados:\n' + problems.join('\n'));
    process.exit(1);
  }
  console.log('\nDemo OK');
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
