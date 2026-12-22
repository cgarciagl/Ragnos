/**
 * Accesibilidad y uso en celular de la demo.
 *
 * 1. Teclado: elegir y abrir registros con flechas y Enter, el foco vuelve a su
 *    lugar al cerrar, Escape no descarta cambios sin preguntar.
 * 2. Nombres: ningún botón, enlace o campo visible se queda sin nombre para un
 *    lector de pantalla.
 * 3. Celular (360 px): ninguna pantalla se sale a lo ancho; el doble toque abre
 *    el renglón correcto.
 *
 * No guarda nada en la base. Se corre como las demás:
 *
 *   RAGNOS_BASE_URL=http://localhost:8080/ node tests/e2e/demo-a11y.cjs
 */
const { chromium } = require('playwright');

const BASE = (process.env.RAGNOS_BASE_URL || 'http://localhost:8080/').replace(/\/?$/, '/');

const CATALOGS = ['tienda/clientes', 'tienda/empleados', 'tienda/productos', 'tienda/ordenes', 'usuarios', 'gruposdeusuarios'];
const PAGES = [
  'admin/index', 'tienda/tablero', 'admin/perfil', 'auditoria', 'tienda/proceso/showprogress',
  'tienda/reportes/ventaspormes', 'tienda/reportes/ventasporpais', 'tienda/reportes/reporte_avanzado',
];

const problems = [];
let checks = 0;
const check = (name, passed, detail = '') => {
  checks += 1;
  if (!passed) problems.push(`${name}${detail ? ` (${detail})` : ''}`);
};

const session = async (browser, options) => {
  const context = await browser.newContext({ reducedMotion: 'reduce', ...options });
  const page = await context.newPage();
  page.on('pageerror', (e) => problems.push(`JS: ${e.message}`));
  await page.goto(BASE + 'admin/login');
  await page.fill('#usuario', 'admin');
  await page.fill('#pword', 'admin');
  await Promise.all([page.waitForLoadState('networkidle'), page.click('button[type=submit]')]);
  if (page.url().includes('admin/login')) {
    console.error('No se pudo entrar como admin/admin');
    process.exit(1);
  }
  return page;
};

const open = async (page, url) => {
  const response = await page.goto(BASE + url, { waitUntil: 'networkidle' });
  if (response && !response.ok()) problems.push(`${url} respondió ${response.status()}`);
};
const SELECTED = '.Ragnos-widget tbody tr.Ragnos_selected_row';
const DRAWER = '#ragnosDetailDrawer';
const FORM = '.Ragnos-formcontent form';

const openForm = async (page) => {
  await page.waitForSelector(SELECTED);
  await page.locator('[id^=tab_][id$=_Form]').first().click();
  await page.waitForSelector(FORM);
  await page.waitForLoadState('networkidle');
};

/** Espera a que el elemento con foco cumpla el selector. */
const focusIs = (page, selector) => page
  .waitForFunction((s) => document.activeElement?.matches(s), selector, { timeout: 6000 })
  .then(() => true, () => false);

/** Controles visibles sin nombre accesible (texto, etiqueta, aria-label o title). */
const nameless = (page) => page.evaluate(() => {
  const text = (node) => {
    if (node.nodeType === Node.TEXT_NODE) return node.textContent;
    if (node.nodeType !== Node.ELEMENT_NODE || node.getAttribute('aria-hidden') === 'true') return '';
    // El glifo de un icono sin aria-hidden cuenta como nombre y tapa el title.
    if (node.matches('i.bi')) return node.getAttribute('aria-label') || '';
    return node.getAttribute('alt') || Array.from(node.childNodes).map(text).join('');
  };
  return Array.from(document.querySelectorAll('button, a[href], [role="button"], input:not([type="hidden"]), select, textarea'))
    .filter((e) => e.offsetParent !== null && e.tabIndex >= 0 && !e.closest('[aria-hidden="true"]'))
    .filter((e) => {
      if (e.querySelector('i.bi:not([aria-hidden]):not([aria-label])')) return true;
      return !(e.getAttribute('aria-label') || e.title || Array.from(e.labels || []).map(text).join('')
        || (e.getAttribute('aria-labelledby') && document.getElementById(e.getAttribute('aria-labelledby').split(' ')[0]))
        || (e.matches('input[type=submit]') && e.value) || (!e.matches('input, select, textarea') && text(e))).trim?.();
    })
    .map((e) => e.outerHTML.slice(0, 110));
});

const keyboard = async (browser) => {
  const page = await session(browser, { viewport: { width: 1280, height: 900 } });
  const press = (key) => page.keyboard.press(key);

  await open(page, 'tienda/clientes');
  await page.waitForSelector(SELECTED);
  await press('Tab');
  await press('Enter');
  check('el primer Tab lleva al contenido', await focusIs(page, '#contenido'));
  check('la pestaña del navegador dice en qué pantalla estás', / · /.test(await page.title()), await page.title());

  // Grilla
  await page.focus('.dt-search input');
  await press('ArrowDown');
  check('flecha abajo pasa del buscador al renglón', await focusIs(page, 'tr.Ragnos_selected_row'));
  await press('ArrowDown');
  await press('ArrowDown');
  const third = (await page.locator('.Ragnos-widget tbody tr').nth(2).locator('td').first().innerText()).trim();
  await press('Enter');
  check('Enter abre el formulario y enfoca el primer campo', await focusIs(page, '#customerName'));
  check('se abre el renglón elegido', (await page.inputValue('#customerName')) === third, third);

  // Error ligado a su campo
  await page.fill('#customerName', '');
  await page.focus('[id$=btn_ok]');
  await press('Enter');
  check('el foco va al campo con error', await focusIs(page, '#customerName[aria-invalid="true"]'));
  check('el error se lee con el campo', await page.evaluate(() => {
    const id = document.getElementById('customerName').getAttribute('aria-describedby');
    return Boolean(id && document.getElementById(id)?.textContent.trim());
  }));
  await page.focus('[id$=btn_cancel]');
  await press('Enter');
  check('Cancelar devuelve el foco al renglón', await focusIs(page, 'tr.Ragnos_selected_row'));

  // Panel de detalle
  await open(page, 'tienda/ordenes');
  await openForm(page);
  await page.waitForSelector('[id^=detalle] tbody tr.Ragnos_selected_row');
  const drawerOpen = () => page.locator(`${DRAWER}.show`).isVisible();
  const quantity = page.locator(`${DRAWER} [name=quantityOrdered]`);
  await page.focus('[id^=detalle] [id$=_New]');
  await press('Enter');
  check('el detalle nuevo enfoca su primer campo', await focusIs(page, `${DRAWER} #productCode`));
  await quantity.fill('5');
  await press('Escape');
  check('Escape con cambios pregunta', await page.waitForSelector('.swal2-popup.swal2-show', { timeout: 4000 }).then(() => true, () => false));
  await press('Tab');
  check('el aviso se puede usar con Tab', await focusIs(page, '.swal2-container *'));
  await page.click('.swal2-cancel');
  await page.waitForSelector('.swal2-container', { state: 'detached' });
  // El aviso devuelve el foco un instante después de cerrarse.
  check('seguir editando devuelve el foco al campo', await focusIs(page, `${DRAWER} [name=quantityOrdered]`));
  check('seguir editando conserva los cambios', (await drawerOpen()) && (await quantity.inputValue()) === '5');

  // Búsqueda dentro del panel
  const searchButton = `${DRAWER} #inputgroup_productCode button`;
  await page.focus(searchButton);
  await press('Enter');
  check('la búsqueda enfoca el primer resultado', await focusIs(page, `${DRAWER} tr.Ragnos_selected_row`));
  await press('Escape');
  check('Escape cierra solo la búsqueda y vuelve al botón', (await focusIs(page, searchButton)) && (await quantity.isVisible()) && (await quantity.inputValue()) === '5');
  await press('Enter');
  await focusIs(page, `${DRAWER} tr.Ragnos_selected_row`);
  await page.focus(`${DRAWER} [id$=btn_cancel_search]`);
  await press('Enter');
  await quantity.waitFor({ state: 'visible' });
  check('Enter en Cancelar cancela (no elige)', (await page.inputValue(`${DRAWER} #productCode`)) === '');
  await page.focus(searchButton);
  await press('Enter');
  await focusIs(page, `${DRAWER} tr.Ragnos_selected_row`);
  await press('ArrowDown');
  const product = (await page.locator(`${DRAWER} tr.Ragnos_selected_row td`).first().innerText()).trim();
  await press('Enter');
  await quantity.waitFor({ state: 'visible' });
  check('Enter elige el resultado', (await page.inputValue(`${DRAWER} #productCode`)).trim() === product, product);

  await page.mouse.click(10, 400);
  check('el clic fuera del panel también pregunta', await page.waitForSelector('.swal2-popup.swal2-show', { timeout: 4000 }).then(() => true, () => false));
  await page.click('.swal2-confirm');
  await page.waitForSelector(`${DRAWER}.show`, { state: 'hidden' });
  await page.context().close();
};

const names = async (browser) => {
  const page = await session(browser, { viewport: { width: 1280, height: 900 } });
  for (const url of CATALOGS) {
    await open(page, url);
    await page.waitForSelector(SELECTED);
    let found = await nameless(page);
    check(`${url}: controles sin nombre`, found.length === 0, found.join(' || '));
    await openForm(page);
    found = await nameless(page);
    check(`${url} (formulario): controles sin nombre`, found.length === 0, found.join(' || '));
  }
  for (const url of PAGES) {
    await open(page, url);
    const found = await nameless(page);
    check(`${url}: controles sin nombre`, found.length === 0, found.join(' || '));
  }
  await page.context().close();
};

const phone = async (browser) => {
  const page = await session(browser, { viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true });
  const fits = async (name) => {
    const size = await page.evaluate(() => ({ page: document.documentElement.scrollWidth, view: window.innerWidth }));
    check(`${name} cabe en 360 px`, size.page <= 361 && size.view <= 361, JSON.stringify(size));
  };
  for (const url of CATALOGS) {
    await open(page, url);
    await page.waitForSelector(SELECTED);
    await fits(url);
    const inside = await page.evaluate(() => {
      const box = document.querySelector('.dt-search').getBoundingClientRect();
      return Array.from(document.querySelectorAll('.dt-search input, .dt-search select')).every((e) => e.getBoundingClientRect().right <= box.right + 1);
    });
    check(`${url}: el buscador no se sale de su recuadro`, inside);
    await openForm(page);
    await fits(`${url} (formulario)`);
  }
  for (const url of PAGES) {
    await open(page, url);
    await fits(url);
  }

  await open(page, 'tienda/clientes');
  await page.waitForSelector(SELECTED);
  const rows = page.locator('.Ragnos-widget tbody tr');
  await rows.nth(2).scrollIntoViewIfNeeded();
  const second = await rows.nth(1).boundingBox();
  const third = await rows.nth(2).boundingBox();
  const name = (await rows.nth(1).locator('td').nth(1).innerText()).trim();
  const tap = (box) => page.touchscreen.tap(box.x + box.width * 0.7, box.y + box.height / 2);
  await tap(second);
  await tap(third);
  await page.waitForTimeout(700);
  check('tocar dos renglones distintos no abre ninguno', (await page.locator(FORM).count()) === 0);
  await tap(second);
  await tap(second);
  await page.waitForSelector('#customerName', { timeout: 6000 }).catch(() => {});
  check('el doble toque abre ese renglón', name.startsWith(await page.inputValue('#contactLastName').catch(() => '?')), name);
  await page.context().close();
};

(async () => {
  const browser = await chromium.launch();
  for (const part of [keyboard, names, phone]) {
    await part(browser).catch((e) => problems.push(`[${part.name}] ${e.message.split('\n')[0]}`));
  }
  await browser.close();
  if (problems.length) {
    console.error(`Accesibilidad: ${problems.length} problemas\n- ${problems.join('\n- ')}`);
    process.exit(1);
  }
  console.log(`Accesibilidad y celular: ${checks} comprobaciones correctas.`);
})();
