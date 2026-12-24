/**
 * Recorrido completo de la demo, con escrituras.
 *
 * A diferencia de demo-smoke.cjs (solo lectura), este guion da de alta, edita,
 * busca y borra registros en los catálogos desde la interfaz, prueba el
 * maestro-detalle, los reportes y su exportación, la API con token, la
 * auditoría y el cambio de contraseña. Todo lo que crea lleva el prefijo ZZ y
 * se borra al final, salvo las líneas de producto: la demo prohíbe borrarlas
 * (hook _beforeDelete), así que quedan "ZZ Linea ..." y "ZZ API ..." con un
 * sufijo distinto en cada corrida.
 *
 * Necesita la demo cargada en una base desechable:
 *
 *   php spark serve --port 8080 &
 *   RAGNOS_BASE_URL=http://localhost:8080/ node tests/e2e/demo-full.cjs
 */
const { chromium } = require('playwright');

// Una espera de respuesta que queda pendiente tras un fallo no debe tumbar el guion.
process.on('unhandledRejection', () => {});

const RUN = String(Date.now() % 100000);
const ORDER = String(900000 + Number(RUN));
const BASE = (process.env.RAGNOS_BASE_URL || 'http://localhost:8080/').replace(/\/?$/, '/');

// Cabecera con el token CSRF de la página (la protección CSRF está activa:
// los POST hechos fuera de las pantallas de Ragnos deben enviarlo).
const csrfHeaders = (pg) => pg.evaluate(() => {
  const c = globalThis.Ragnos_csrf_token;
  return c ? { [c.header]: c.hash } : {};
});
const ERROR_TEXT = /(DatabaseException|ErrorException|TypeError|Fatal error|SQLSTATE|pg_query|ORA-\d{5}|oci_|Undefined (index|array key|variable)|Whoops!)/;

const problems = [];
const passed = [];
let current = 'inicio';
let page;

const fail = (msg) => problems.push(`[${current}] ${msg}`);
const ok = (msg) => passed.push(`[${current}] ${msg}`);

async function step(name, fn) {
  current = name;
  try {
    await fn();
  } catch (e) {
    fail(`excepción: ${String(e.message || e).split('\n')[0]}`);
    // Cierra cualquier modal o alerta que haya quedado abierta.
    await page.keyboard.press('Escape').catch(() => {});
  }
}

async function checkText() {
  const text = await page.locator('body').innerText().catch(() => '');
  const m = text.match(ERROR_TEXT);
  if (m) fail(`error en pantalla: ${m[0]}`);
}

// Código TOTP (RFC 6238, SHA-1, 6 dígitos, 30 s) de un secreto Base32.
function totp(secret, time = Date.now()) {
  const crypto = require('crypto');
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of secret.toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, '0');
  const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(time / 30000)));
  const hash = crypto.createHmac('sha1', key).update(counter).digest();
  const offset = hash[19] & 0xf;
  return String((hash.readUInt32BE(offset) & 0x7fffffff) % 1000000).padStart(6, '0');
}

async function login(p, user, pass) {
  await p.goto(BASE + 'admin/login');
  await p.fill('#usuario', user);
  await p.fill('#pword', pass);
  await Promise.all([p.waitForLoadState('networkidle'), p.click('button[type=submit]')]);
  return !p.url().includes('admin/login');
}

// ---------- Ayudas para los catálogos ----------

async function openCatalog(url) {
  await page.goto(BASE + url, { waitUntil: 'networkidle' });
  const widget = page.locator('.Ragnos-widget').first();
  await widget.locator('table tbody tr td').first().waitFor({ timeout: 15000 });
  return await widget.getAttribute('id');
}

async function search(id, text) {
  // Un maestro con detalles se queda en el formulario después de un alta
  // (para capturar sus detalles): volver a la grilla antes de buscar.
  const tableTab = page.locator(`#tab_${id}_Table`);
  if (await tableTab.count() && !(await page.locator(`#${id}_Tablediv`).isVisible())) {
    await tableTab.click();
    await page.waitForTimeout(300);
  }
  const box = page.locator(`#${id}_Tablediv input[type=search]`).first();
  // Espera la respuesta de ESTA búsqueda: la grilla también se recarga después
  // de guardar, y con un motor más lento esa recarga llegaba primero.
  const resp = page.waitForResponse((r) => r.url().includes('getAjaxGridData')
    && decodeURIComponent((r.request().postData() || r.url()).replace(/\+/g, ' ')).includes(`search[value]=${text}`), { timeout: 15000 }).catch(() => null);
  await box.fill(text);
  await resp;
  await page.waitForTimeout(400);
}

async function rowCount(id) {
  const rows = page.locator(`#${id}_table tbody tr`);
  const n = await rows.count();
  if (n === 1 && (await rows.first().locator('td.dt-empty').count())) return 0;
  return n;
}

async function openNew(id) {
  const resp = page.waitForResponse((r) => r.url().includes('/getFormData/new'), { timeout: 15000 });
  await page.click(`#btn_${id}_New`);
  const r = await resp;
  if (r.status() >= 400) throw new Error(`getFormData/new HTTP ${r.status()}`);
  await page.locator(`#ragnosDetailDrawer.show .ragnos-drawer-frame:not([hidden]) form, #${id}_FormContent form`).first().waitFor({ timeout: 10000 });
}

async function openFirstRow(id) {
  const resp = page.waitForResponse((r) => r.url().includes('/getFormData/'), { timeout: 15000 });
  await page.locator(`#${id}_table tbody tr`).first().dblclick();
  const r = await resp;
  if (r.status() >= 400) throw new Error(`getFormData HTTP ${r.status()}`);
  await page.locator(`#ragnosDetailDrawer.show .ragnos-drawer-frame:not([hidden]) form, #${id}_FormContent form`).first().waitFor({ timeout: 10000 });
}

function field(id, name) {
  return page.locator(`#ragnosDetailDrawer.show .ragnos-drawer-frame:not([hidden]) [name="${name}"]:not([type=hidden]), #${id}_FormContent [name="${name}"]:not([type=hidden])`).first();
}

async function fillForm(id, values) {
  for (const [name, value] of Object.entries(values)) {
    const el = field(id, name);
    // Campos agrupados en pestañas (setFieldGroups): abre la pestaña del campo.
    await el.evaluate((e) => {
      const pane = e.closest('form [data-role="ragnos-field-tabs"] ~ .tab-content > .tab-pane');
      if (pane && !pane.classList.contains('active')) {
        e.closest('form').querySelector(`button[data-bs-target="#${CSS.escape(pane.id)}"]`)?.click();
      }
    });
    await page.waitForTimeout(200);
    const tag = await el.evaluate((e) => e.tagName.toLowerCase());
    const type = await el.getAttribute('type');
    if (tag === 'select') {
      await el.evaluate((e, v) => {
        if (e.tomselect) e.tomselect.setValue(v);
        else { e.value = v; e.dispatchEvent(new Event('change', { bubbles: true })); }
      }, value);
    } else if (type === 'checkbox') {
      await el.setChecked(Boolean(value));
    } else if (await el.evaluate((e) => e.classList.contains('Ragnosffied'))) {
      await pickSearch(id, name, value);
    } else {
      await el.fill(String(value));
    }
  }
}

// Campo de búsqueda (addSearch): escribe; si hay una sola coincidencia
// Ragnos la elige sola, si hay varias abre un modal y se elige la primera fila.
async function pickSearch(id, name, text) {
  const el = field(id, name);
  const hidden = page.locator(`#ragnosDetailDrawer.show .ragnos-drawer-frame:not([hidden]) [name="Ragnos_id_${name}"], #${id}_FormContent [name="Ragnos_id_${name}"]`).first();
  await el.fill(String(text));
  const deadline = Date.now() + 10000;
  while (Date.now() < deadline) {
    if (await hidden.inputValue()) return;
    const overlay = page.locator('#ragnosDetailDrawer.show .Ragnos-search-widget, .modal.show').first();
    if (await overlay.count()) {
      const row = overlay.locator('table tbody tr').first();
      await row.locator('td').first().waitFor({ timeout: 10000 }).catch(() => {});
      if (await hidden.inputValue()) return;
      if (await overlay.count()) {
        await row.dblclick({ timeout: 5000 }).catch(() => {});
        await overlay.waitFor({ state: 'hidden', timeout: 10000 }).catch(() => {});
      }
    }
    await page.waitForTimeout(300);
  }
  if (!(await hidden.inputValue())) throw new Error(`el buscador de ${name} no dejó valor`);
}

async function save(id) {
  const resp = page.waitForResponse((r) => r.url().includes('/formProcess'), { timeout: 15000 });
  const drawerOk = page.locator('#ragnosDetailDrawer.show #ragnosDetailDrawer_ok');
  if (await drawerOk.isVisible().catch(() => false)) {
    await drawerOk.click();
  } else {
    await page.click(`#${id}btn_ok`);
  }
  const r = await resp;
  const body = await r.json().catch(() => null);
  if (!body || body.result !== 'ok') {
    throw new Error(`guardar falló (HTTP ${r.status()}): ${JSON.stringify(body && body.errors)}`);
  }
  await page.waitForLoadState('networkidle');
  return body;
}

async function deleteFirstRow(id) {
  const resp = page.waitForResponse((r) => r.url().includes('/ajaxdelete'), { timeout: 15000 });
  const trash   = page.locator(`#${id}_table tbody tr`).first().locator(`.${id}deleteme .ybtndelete`);
  const confirm = page.locator('.swal2-confirm');
  await trash.click();
  // Si la grilla se redibuja justo en ese momento, el clic cae en la fila vieja y no pregunta nada.
  await confirm.waitFor({ timeout: 4000 }).catch(() => trash.click());
  await confirm.click();
  const reload = page.waitForResponse((x) => x.url().includes('getAjaxGridData'), { timeout: 15000 }).catch(() => null);
  const r = await resp;
  const body = await r.json().catch(() => null);
  if (!body || body.result !== 'ok') throw new Error(`borrar falló: ${JSON.stringify(body)}`);
  await reload; // la grilla se recarga después de borrar
  await page.waitForTimeout(300);
}

// Alta, búsqueda, edición y borrado de un catálogo desde la interfaz.
async function crud(url, { create, key, edit, check, deleteBlocked, cleanup }) {
  const id = await openCatalog(url);
  await openNew(id);
  await fillForm(id, create);
  await save(id);
  ok('alta');

  await search(id, key);
  if ((await rowCount(id)) < 1) throw new Error(`no se encontró "${key}" después del alta`);
  ok('búsqueda');

  if (edit) {
    await openFirstRow(id);
    await fillForm(id, edit);
    await save(id);
    await search(id, key);
    if (check) {
      await openFirstRow(id);
      for (const [name, expected] of Object.entries(check)) {
        const v = await field(id, name).inputValue();
        if (String(v) !== String(expected)) fail(`${name} = "${v}", esperaba "${expected}"`);
      }
      await page.click(`#${id}btn_cancel`);
      await page.waitForLoadState('networkidle');
      await search(id, key);
    }
    ok('edición');
  }

  if (deleteBlocked) {
    // La demo prohíbe este borrado con un hook (_beforeDelete): debe avisar y no borrar.
    try {
      await deleteFirstRow(id);
      fail('se pudo borrar algo que la demo prohíbe borrar');
    } catch (e) {
      if (!String(e.message).includes(deleteBlocked)) throw e;
      await page.locator('.swal2-confirm').click().catch(() => {});
      ok('borrado bloqueado con su mensaje');
    }
    if (cleanup) await cleanup();
  } else {
    await deleteFirstRow(id);
    await search(id, key);
    if ((await rowCount(id)) !== 0) throw new Error('el registro sigue después de borrar');
    ok('borrado');
  }
  await checkText();
}

// ---------- Recorrido ----------

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext();
  page = await context.newPage();

  page.on('response', (r) => { if (r.status() >= 500) fail(`HTTP ${r.status()} ${r.url()}`); });
  page.on('pageerror', (e) => fail(`JS: ${e.message}`));
  page.on('dialog', (d) => d.dismiss());

  await step('login', async () => {
    if (await login(page, 'admin', 'mala')) fail('entró con contraseña incorrecta');
    else ok('rechaza contraseña incorrecta');
    if (!(await login(page, 'admin', 'admin'))) throw new Error('no entra admin/admin');
    ok('admin/admin');
  });

  await step('tablero', async () => {
    await page.goto(BASE + 'admin/index', { waitUntil: 'networkidle' });
    const charts = await page.locator('canvas, .apexcharts-canvas, svg.highcharts-root').count();
    if (charts === 0) fail('el tablero no dibujó gráficas');
    await checkText();
    ok(`${charts} gráficas`);
    // Indicadores con separador de miles y meses en el idioma de la interfaz (es).
    const ventas = (await page.locator('.custom-info-card h3').first().textContent()).trim();
    if (!/^\$\d{1,3}(,\d{3})+\.\d{2}$/.test(ventas)) fail(`indicador de ventas sin separador de miles: ${ventas}`);
    const meses = await page.evaluate(() => echarts.getInstanceByDom(document.getElementById('chartventasporlinea')).getOption().xAxis[0].data);
    if (!meses.length || !meses.every((m) => /^(Enero|Febrero|Marzo|Abril|Mayo|Junio|Julio|Agosto|Septiembre|Octubre|Noviembre|Diciembre)\/\d{4}$/.test(m))) {
      fail(`meses del tablero: ${meses.slice(0, 3).join(', ')}`);
    } else ok(`indicadores ${ventas} y meses en español (${meses[0]})`);
  });

  await step('perfil', async () => {
    const r = await page.goto(BASE + 'admin/perfil', { waitUntil: 'networkidle' });
    if (r.status() >= 400) throw new Error(`HTTP ${r.status()}`);
    await checkText();
    ok('carga');
  });

  await step('líneas (texto como llave)', () => crud('tienda/lineas', {
    create: { productLine: `ZZ Linea ${RUN}`, textDescription: 'Creada por la prueba' },
    key: `ZZ Linea ${RUN}`,
    edit: { textDescription: 'Editada por la prueba' },
    check: { textDescription: 'Editada por la prueba' },
    deleteBlocked: 'No se pueden eliminar líneas de productos',
  }));

  await step('productos (buscador y dinero)', () => crud('tienda/productos', {
    create: {
      productName: 'ZZ Producto Prueba', productCode: 'ZZ_0001', productLine: 'Motorcycles',
      productScale: '1:10', productVendor: 'Prueba', productDescription: 'Producto de prueba',
      quantityInStock: '5', buyPrice: '10.50', MSRP: '20.75',
    },
    key: 'ZZ Producto',
    edit: { quantityInStock: '7' },
    check: { quantityInStock: '7' },
  }));

  await step('clientes (llave numérica sin autoincremento)', () => crud('tienda/clientes', {
    create: {
      customerName: 'ZZ Cliente Prueba', contactLastName: 'Prueba', contactFirstName: 'Ana',
      phone: '555-0000', addressLine1: 'Calle 1', city: 'Morelia', postalCode: '58000',
      country: 'Mexico', salesRepEmployeeNumber: 'Jennings', creditLimit: '1000',
    },
    key: 'ZZ Cliente',
    edit: { city: 'Uruapan' },
    check: { city: 'Uruapan' },
  }));

  // Dos personas con el mismo cliente abierto: la segunda no toca el crédito,
  // así que guardar su teléfono no debe deshacer el crédito de la primera.
  await step('dos sesiones, campos distintos', async () => {
    const first = page;
    const second = await (await first.context().browser().newContext()).newPage();
    const open = async (p) => {
      page = p;
      const id = await openCatalog('tienda/clientes');
      await search(id, 'Atelier');
      await openFirstRow(id);
      await page.waitForTimeout(500);
      return id;
    };
    try {
      if (!(await login(second, 'admin', 'admin'))) throw new Error('la segunda sesión no entró');
      let id1 = await open(first);
      const id2 = await open(second);
      const before = { creditLimit: await field(id2, 'creditLimit').inputValue(), phone: await field(id2, 'phone').inputValue() };

      page = first;
      await fillForm(id1, { creditLimit: '12345.5' });
      await save(id1);
      page = second;
      await fillForm(id2, { phone: '555-ZZ' });
      await save(id2);

      id1 = await open(first);
      const credit = await field(id1, 'creditLimit').inputValue();
      const phone = await field(id1, 'phone').inputValue();
      if (/12,?345\.50/.test(credit) && phone === '555-ZZ') ok('se conservan los dos cambios');
      else fail(`se perdió un cambio: crédito ${credit}, teléfono ${phone}`);
      await fillForm(id1, before);
      await save(id1);
    } finally {
      page = first;
      await second.context().close();
    }
  });

  // El mismo campo en las dos: la segunda ve el aviso y decide.
  await step('dos sesiones, mismo campo', async () => {
    const first = page;
    const second = await (await first.context().browser().newContext()).newPage();
    const open = async (p) => {
      page = p;
      const id = await openCatalog('tienda/clientes');
      await search(id, 'Atelier');
      await openFirstRow(id);
      await page.waitForTimeout(500);
      return id;
    };
    const phoneNow = async () => field(await open(first), 'phone').inputValue();
    const table = second.locator('[data-role="ragnos-conflicts"]');
    const trySave = async (id) => {
      await second.click(`#${id}btn_ok`);
      await table.waitFor({ timeout: 10000 });
    };
    const answer = async (selector) => {
      const resp = second.waitForResponse((r) => r.url().includes('/formProcess'), { timeout: 15000 });
      await second.click(selector);
      const body = await (await resp).json();
      if (body.result !== 'ok') throw new Error(JSON.stringify(body));
      await second.waitForLoadState('networkidle');
    };
    try {
      if (!(await login(second, 'admin', 'admin'))) throw new Error('la segunda sesión no entró');
      let id1 = await open(first);
      let id2 = await open(second);
      const original = await field(id2, 'phone').inputValue();
      const city = await field(id2, 'city').inputValue();

      page = first;
      await fillForm(id1, { phone: '555-ANA' });
      await save(id1);
      page = second;
      await fillForm(id2, { phone: '555-LUIS' });
      await trySave(id2);
      const text = await table.innerText();
      if (!text.includes('555-ANA') || !text.includes('555-LUIS')) fail(`el aviso no muestra los dos valores: ${text}`);
      else ok('avisa y muestra los dos valores');
      await second.click('.swal2-cancel');
      if ((await phoneNow()) !== '555-ANA') fail('seguir editando guardó algo');
      page = second;
      await trySave(id2);
      await answer('.swal2-confirm');
      if ((await phoneNow()) === '555-LUIS') ok('guardar mi valor');
      else fail('no se guardó el valor elegido');

      id2 = await open(second);
      id1 = await open(first);
      await fillForm(id1, { phone: original });
      await save(id1);
      page = second;
      await fillForm(id2, { phone: '555-OTRO', city: 'ZZ Ciudad' });
      await trySave(id2);
      await answer('.swal2-deny');
      id1 = await open(first);
      const after = [await field(id1, 'phone').inputValue(), await field(id1, 'city').inputValue()];
      if (after[0] === original && after[1] === 'ZZ Ciudad') ok('dejar el guardado conserva los demás cambios');
      else fail(`dejar el guardado: ${after}`);
      await fillForm(id1, { city });
      await save(id1);
    } finally {
      page = first;
      await second.context().close();
    }
  });

  await step('oficinas (pillbox)', () => crud('tienda/oficinas', {
    create: {
      city: 'ZZ Ciudad', officeCode: '99', phone: '555', addressLine1: 'Calle 2',
      country: 'Mexico', postalCode: '58000', territory: 'NA',
    },
    key: 'ZZ Ciudad',
    edit: { phone: '556' },
    check: { phone: '556' },
  }));

  await step('pagos (autoincremento y fecha)', () => crud('tienda/pagos', {
    create: { customerNumber: 'Atelier', checkNumber: 'ZZ-CHK-1', paymentDate: '2026-12-04', amount: '123.45' },
    key: 'ZZ-CHK',
    edit: { paymentDate: '2026-12-05' },
    check: { paymentDate: '2026-12-05' },
  }));

  await step('grupos de usuarios', () => crud('gruposdeusuarios', {
    create: { gru_nombre: 'ZZ Grupo' },
    key: 'ZZ Grupo',
  }));

  await step('usuarios (contraseña y switch)', async () => {
    const id = await openCatalog('usuarios');
    await openNew(id);
    await fillForm(id, { usu_nombre: 'ZZ Usuario', usu_login: 'ZZUSER', usu_pword: 'clave123', usu_activo: true, usu_grupo: 'ADMINISTRADOR' });
    await save(id);
    ok('alta');

    const other = await browser.newContext();
    const p2 = await other.newPage();
    if (!(await login(p2, 'zzuser', 'clave123'))) fail('el usuario nuevo no puede entrar');
    else ok('el usuario nuevo entra');

    // Cambio de contraseña del propio usuario (mínimo 8 caracteres).
    const change = async (actual, nueva) => p2.request.post(BASE + 'admin/cambiar_password', {
      headers: { 'X-Requested-With': 'XMLHttpRequest', ...(await csrfHeaders(p2)) }, form: { actual, password: nueva },
    }).then((r) => r.json());
    if ((await change('clave123', 'corta')).result === 'ok') fail('aceptó una contraseña de menos de 8 caracteres');
    if ((await change('equivocada', 'otraclave456')).result === 'ok') fail('aceptó una contraseña actual equivocada');
    if ((await change('clave123', 'otraclave456')).result !== 'ok') fail('no cambió la contraseña');
    else if (!(await login(p2, 'zzuser', 'otraclave456'))) fail('no entra con la contraseña nueva');
    else ok('cambio de contraseña');

    // Verificación en dos pasos: activarla desde el perfil, entrar con código,
    // la API pide el código y el administrador puede quitarla.
    await p2.goto(BASE + 'admin/perfil', { waitUntil: 'networkidle' });
    await p2.click('#tfa-activar');
    await p2.waitForSelector('#tfa-qr svg');
    const secret = (await p2.textContent('#tfa-secret')).replace(/\s+/g, '');
    await p2.fill('#tfa-codigo', totp(secret));
    await p2.click('#tfa-confirmar');
    await p2.waitForSelector('[data-role="tfa-recovery"] li');
    const recovery = await p2.$$eval('[data-role="tfa-recovery"] li', (items) => items.map((li) => li.textContent.trim()));
    if (recovery.length !== 10) fail(`códigos de respaldo: ${recovery.length}`);
    else ok('activar dos pasos con QR');
    await p2.click('.swal2-confirm');
    await p2.waitForLoadState('networkidle');

    await p2.goto(BASE + 'admin/logout');
    await login(p2, 'zzuser', 'otraclave456');
    if (!p2.url().includes('admin/verificar')) fail(`tras la contraseña no pidió el código: ${p2.url()}`);
    else {
      await p2.fill('#codigo', '000000');
      await p2.click('#formverificar button[type=submit]');
      await p2.waitForLoadState('networkidle');
      if (!(await p2.textContent('body')).includes('no es válido')) fail('un código equivocado no mostró error');
      await p2.fill('#codigo', recovery[0]);
      await p2.click('#formverificar button[type=submit]');
      await p2.waitForLoadState('networkidle');
      if (p2.url().includes('verificar') || p2.url().includes('login')) fail(`el código de respaldo no dejó entrar: ${p2.url()}`);
      else ok('entrar con código de respaldo');
    }

    const apiLogin = (form) => p2.request.post(BASE + 'admin/login', { headers: { Accept: 'application/json' }, form });
    if ((await apiLogin({ usuario: 'zzuser', pword: 'otraclave456' })).status() !== 400) fail('la API entró sin el código');
    const withCode = await apiLogin({ usuario: 'zzuser', pword: 'otraclave456', codigo: recovery[1] });
    if (!(await withCode.json().catch(() => ({}))).token) fail(`la API no entró con el código: ${withCode.status()}`);
    else ok('la API pide el código');

    await search(id, 'ZZ Usuario');
    await page.check(`#${id}_table tbody [data-role="bulk-row"]`);
    await page.click(`#${id}_bulk .dropdown-toggle`);
    await page.click('[data-bulk-action="quitarDosPasos"]');
    await page.click('.swal2-confirm');
    await page.waitForTimeout(1500);
    await p2.goto(BASE + 'admin/logout');
    await login(p2, 'zzuser', 'otraclave456');
    if (p2.url().includes('verificar')) fail('el administrador no pudo quitar la verificación');
    else ok('el administrador quita la verificación (acción masiva)');

    // Desactivarlo: ya no debe poder entrar.
    await search(id, 'ZZ Usuario');
    await openFirstRow(id);
    if (!(await field(id, 'usu_activo').isChecked())) fail('el switch "activo" se ve apagado');
    if ((await field(id, 'usu_pword').inputValue()) !== '') fail('la contraseña se muestra en el formulario');
    await fillForm(id, { usu_activo: false });
    await save(id);
    if (await login(p2, 'zzuser', 'otraclave456')) fail('un usuario inactivo puede entrar');
    else ok('inactivo no entra');
    await other.close();

    await search(id, 'ZZ Usuario');
    await deleteFirstRow(id);
    ok('borrado');
  });

  await step('maestro-detalle (orden y renglones)', async () => {
    const id = await openCatalog('tienda/ordenes');
    await openNew(id);
    await fillForm(id, { orderNumber: ORDER, orderDate: '2026-12-04', requiredDate: '2026-12-11', status: 'In Process', customerNumber: 'Atelier', comments: 'ZZ orden de prueba' });
    await save(id);
    ok('alta de la orden');

    // Con detalles, tras el alta se vuelve a abrir el formulario con el detalle.
    const detail = page.locator(`#${id}_Form .Ragnos-widget`).first();
    await detail.waitFor({ timeout: 15000 });
    const did = await detail.getAttribute('id');
    await openNew(did);
    await fillForm(did, { productCode: '1969 Harley', quantityOrdered: '2', priceEach: '50' });
    await save(did);
    await page.waitForTimeout(800);
    if ((await rowCount(did)) !== 1) fail(`el detalle tiene ${await rowCount(did)} renglones, esperaba 1`);
    else ok('alta del renglón');

    // El total de la orden (campo calculado) debe ser 100.
    await page.click(`#${id}btn_cancel`);
    await page.waitForLoadState('networkidle');
    await search(id, ORDER);
    const text = await page.locator(`#${id}_table tbody tr`).first().innerText();
    if (!/100/.test(text)) fail(`la grilla no muestra el total 100: "${text.replace(/\s+/g, ' ')}"`);
    else ok('total calculado');

    // Borrar el renglón y luego la orden.
    await openFirstRow(id);
    const detail2 = page.locator(`#${id}_Form .Ragnos-widget`).first();
    await detail2.locator('table tbody tr td').first().waitFor({ timeout: 15000 });
    const did2 = await detail2.getAttribute('id');
    await deleteFirstRow(did2);
    if ((await rowCount(did2)) !== 0) fail('el renglón sigue después de borrar');
    else ok('borrado del renglón');
    await page.click(`#${id}btn_cancel`);
    await page.waitForLoadState('networkidle');
    await search(id, ORDER);
    await deleteFirstRow(id);
    ok('borrado de la orden');
  });

  await step('empleados (dropdown "Reporta a")', async () => {
    const id = await openCatalog('tienda/empleados');
    await search(id, 'nadie');
    if ((await rowCount(id)) < 1) fail('buscar "nadie" no encuentra al director');
    await search(id, '');
    await openFirstRow(id);
    await save(id);
    ok('guardar sin cambios');
  });

  for (const url of ['tienda/reportes/ventaspormes', 'tienda/reportes/estadosdecuenta', 'tienda/reportes/ventasporlinea',
    'tienda/reportes/mejoresempleados', 'tienda/reportes/menorrotacion', 'tienda/reportes/margenporlinea',
    'tienda/reportes/ventasporpais']) {
    await step(url, async () => {
      const r = await page.goto(BASE + url, { waitUntil: 'networkidle' });
      if (r.status() >= 400) throw new Error(`HTTP ${r.status()}`);
      await checkText();
      const cells = await page.locator('table td, canvas').count();
      if (cells === 0) fail('el reporte no muestra datos');
      else ok('con datos');
    });
  }

  await step('reporte avanzado', async () => {
    const r = await page.goto(BASE + 'tienda/reportes/reporte_avanzado', { waitUntil: 'networkidle' });
    if (r.status() >= 400) throw new Error(`HTTP ${r.status()}`);
    await checkText();
    // Desde un catálogo: configurar y generar agrupando.
    await page.goto(BASE + 'tienda/productos/genericAdvancedReport', { waitUntil: 'networkidle' });
    await checkText();
    await page.locator('select[name=grouping_0]').selectOption({ index: 1 }).catch(() => {});
    const submit = page.locator('#btnSubmitReport');
    if (await submit.count()) {
      // force: el botón tiene una animación infinita y nunca queda "estable".
      await Promise.all([page.waitForLoadState('networkidle'), submit.click({ force: true })]);
      await checkText();
      if ((await page.locator('table td').count()) === 0) fail('el reporte generado no tiene filas');
      else ok('generado');
    } else {
      fail('no encontré el botón para generar el reporte');
    }
  });

  await step('exportar a Excel', async () => {
    const form = { html: '<table><tr><th>A</th></tr><tr><td>1</td></tr></table>', filename: 'prueba' };
    // Sin token CSRF, el POST se rechaza; con el token de la página, pasa.
    const sinToken = await page.request.post(BASE + 'ragnos/export-xlsx', { form });
    if (sinToken.status() !== 403) fail(`POST sin token CSRF respondió ${sinToken.status()} (se esperaba 403)`);
    else ok('POST sin token CSRF rechazado');
    const r = await page.request.post(BASE + 'ragnos/export-xlsx', { form, headers: await csrfHeaders(page) });
    const type = r.headers()['content-type'] || '';
    if (r.status() !== 200 || !type.includes('spreadsheet')) fail(`HTTP ${r.status()} ${type}`);
    else ok('xlsx');
  });

  await step('importar productos (CSV)', async () => {
    const fs = require('fs');
    const os = require('os');
    const path = require('path');
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ragnos-import-'));
    const bad = path.join(dir, 'malo.csv');
    const good = path.join(dir, 'productos.csv');
    const header = 'Nombre;Código;Línea;Escala;Proveedor;Descripción;Cantidad en stock;Precio de compra;Precio de Venta Sugerido\n';
    fs.writeFileSync(bad, header + `;ZZ-IMP-${RUN}-X;Aviones de papel;1:18;X;Y;abc;1;2\n`);
    fs.writeFileSync(good, header + `ZZ Importado ${RUN};ZZ-IMP-${RUN};Classic Cars;1:18;Ragnos;Desde CSV;3;$1,234.50;1.999,00\n`);

    await page.goto(BASE + 'tienda/productos', { waitUntil: 'networkidle' });
    await page.click('[id$="_Import"]');
    await page.waitForSelector('.modal.show input[type=file]');

    await page.setInputFiles('.modal.show input[type=file]', bad);
    await page.waitForSelector('.modal.show select[data-field]');
    await page.click('.modal.show [data-role=validate]');
    await page.waitForSelector('.modal.show [data-role=result] .alert');
    const report = await page.textContent('.modal.show [data-role=result]');
    if (!report.includes('Aviones de papel') || !report.includes('obligatorio')) fail(`errores por fila no mostrados: ${report.slice(0, 200)}`);
    else ok('errores por fila');

    await page.setInputFiles('.modal.show input[type=file]', good);
    await page.waitForFunction(() => document.querySelector('.modal.show select[data-field="productLine"]')?.value === '2');
    await page.click('.modal.show [data-role=import]');
    await page.waitForSelector('.modal.show', { state: 'detached', timeout: 10000 });
    ok('importación terminada');

    // Modo "Agregar o actualizar": el mismo código actualiza el precio y otro código se agrega.
    const upsert = path.join(dir, 'actualizar.csv');
    fs.writeFileSync(upsert, header
      + `ZZ Importado ${RUN};ZZ-IMP-${RUN};Classic Cars;1:18;Ragnos;Desde CSV;7;$2,000.00;2.999,00\n`
      + `ZZ Nuevo ${RUN};ZZ-IMP-${RUN}-N;Classic Cars;1:18;Ragnos;Desde CSV;1;10;20\n`);
    await page.click('[id$="_Import"]');
    await page.waitForSelector('.modal.show input[type=file]');
    await page.setInputFiles('.modal.show input[type=file]', upsert);
    await page.waitForSelector('.modal.show input[name=ragnos_import_type][value=append_update]');
    await page.check('.modal.show input[name=ragnos_import_type][value=append_update]');
    if (!(await page.isChecked('.modal.show input[data-key="productCode"]'))) fail('la llave no quedó marcada como clave');
    await page.click('.modal.show [data-role=validate]');
    await page.waitForSelector('.modal.show [data-role=result] .alert');
    const plan = await page.textContent('.modal.show [data-role=result]');
    if (!plan.includes('se agregarán: 1; que se actualizarán: 1')) fail(`resumen del modo agregar o actualizar: ${plan.slice(0, 200)}`);
    else ok('resumen agregar o actualizar');
    await page.click('.modal.show [data-role=import]');
    await page.waitForSelector('.modal.show', { state: 'detached', timeout: 10000 });
    ok('agregar o actualizar terminado');

    // Modo "Borrar": quita el producto nuevo por su código.
    const borrar = path.join(dir, 'borrar.csv');
    fs.writeFileSync(borrar, `Código\nZZ-IMP-${RUN}-N\n`);
    await page.click('[id$="_Import"]');
    await page.waitForSelector('.modal.show input[type=file]');
    await page.setInputFiles('.modal.show input[type=file]', borrar);
    await page.waitForSelector('.modal.show input[name=ragnos_import_type][value=delete]');
    await page.check('.modal.show input[name=ragnos_import_type][value=delete]');
    await page.click('.modal.show [data-role=import]');
    await page.click('.swal2-confirm');
    await page.waitForSelector('.modal.show', { state: 'detached', timeout: 10000 });
    ok('borrar por archivo terminado');
    fs.rmSync(dir, { recursive: true, force: true });
  });

  await step('acciones masivas (seleccionar y exportar)', async () => {
    await page.goto(BASE + 'tienda/productos', { waitUntil: 'networkidle' });
    await page.fill('.dt-search input', `ZZ-IMP-${RUN}`);
    await page.press('.dt-search input', 'Enter');
    await page.waitForFunction((code) => document.querySelector(`tbody [data-role="bulk-row"][value="${code}"]`), `ZZ-IMP-${RUN}`, { timeout: 10000 });
    await page.check(`tbody [data-role="bulk-row"][value="ZZ-IMP-${RUN}"]`);
    const count = await page.textContent('[data-role="bulk-count"]');
    if (count.trim() !== '1') fail(`contador de seleccionados: ${count}`);
    else ok('selección con casilla');
    await page.click('[id$="_bulk"] .dropdown-toggle');
    const [download] = await Promise.all([
      page.waitForEvent('download', { timeout: 10000 }),
      page.click('[data-bulk-action="export"]'),
    ]);
    if (!download.suggestedFilename().endsWith('.xlsx')) fail(`exportación: ${download.suggestedFilename()}`);
    else ok('exportar seleccionados a Excel');
  });

  await step('filtros de la grilla (condiciones y filtro guardado)', async () => {
    const id = await openCatalog('tienda/ordenes');
    const w = page.locator(`#${id}`);
    const info = () => w.locator('.dt-info').textContent();
    const before = await info();
    await w.locator('[data-role=ragnos-filters] .dropdown-toggle').click();
    await w.locator('[data-act=conditions]').click();
    const modal = page.locator('.modal.show');
    await modal.locator('[data-role=field]').first().selectOption({ label: 'Estado' });
    await modal.locator('[data-role=value]').first().selectOption({ label: 'En espera' });
    await modal.locator('[data-act=ok]').click();
    await page.waitForLoadState('networkidle'); await page.waitForTimeout(800);
    const filtered = await info();
    if (filtered === before) fail(`la condición no filtró (${filtered})`);
    else ok('condición Estado = En espera');
    const name = `ZZ filtro ${RUN}`;
    await w.locator('[data-role=ragnos-filters] .dropdown-toggle').click();
    await w.locator('[data-act=save]').click();
    await page.fill('.swal2-input', name); await page.click('.swal2-confirm');
    await page.waitForLoadState('networkidle'); await page.waitForTimeout(800);
    await w.locator('[data-role=ragnos-filters] .dropdown-toggle').click();
    await w.locator('[data-act=clear]').click();
    await page.waitForLoadState('networkidle'); await page.waitForTimeout(800);
    if ((await info()) !== before) fail('quitar el filtro no regresó a la grilla completa');
    await w.locator('[data-role=ragnos-filters] .dropdown-toggle').click();
    await page.waitForLoadState('networkidle'); await page.waitForTimeout(500);
    const saved = w.locator(`[data-act=apply]`, { hasText: name });
    if (!(await saved.count())) { fail('el filtro guardado no aparece en el menú'); return; }
    await saved.click();
    await page.waitForLoadState('networkidle'); await page.waitForTimeout(800);
    if ((await info()) !== filtered) fail('el filtro guardado no se aplicó igual');
    else ok('filtro guardado y vuelto a aplicar');
    await w.locator('[data-role=ragnos-filters] .dropdown-toggle').click();
    await page.waitForLoadState('networkidle'); await page.waitForTimeout(500);
    await w.locator('li', { hasText: name }).locator('[data-act=delete]').click();
    await page.click('.swal2-confirm');
    await page.waitForLoadState('networkidle'); await page.waitForTimeout(500);
    if (await w.locator(`[data-act=apply]`, { hasText: name }).count()) fail('el filtro no se borró');
    else ok('filtro borrado');
    await page.keyboard.press('Escape');
  });

  await step('auditoría (ícono en la ficha y explorador)', async () => {
    const id = await openCatalog('tienda/productos');
    await openFirstRow(id);
    const link = page.locator(`#${id}_FormContent [data-role=ragnos-audit-link]`);
    if (!(await link.count())) { fail('el administrador no ve el ícono de historial'); return; }
    const href = await link.getAttribute('href');
    await page.goto(href, { waitUntil: 'networkidle' });
    if (!(await page.locator('[data-role=audit-table]').count())) fail('el explorador no abrió');
    else ok('explorador filtrado al registro');
    await page.goto(BASE + 'auditoria?tabla=products', { waitUntil: 'networkidle' });
    const rows = await page.locator('[data-role=audit-row]').count();
    if (!rows) fail('el explorador no muestra movimientos de productos (la prueba hizo altas y cambios)');
    else {
      await page.locator('[data-role=audit-toggle]').first().click();
      await page.waitForTimeout(400);
      if (!(await page.locator('[data-role=audit-detail].show').count())) fail('el detalle antes/después no se despliega');
      else ok('detalle antes/después');
    }
  });

  await step('API con token', async () => {
    const api = page.request;
    const loginR = await api.post(BASE + 'admin/login', {
      headers: { Accept: 'application/json' }, form: { usuario: 'admin', pword: 'admin' },
    });
    const token = (await loginR.json()).token;
    if (!token) throw new Error('el login por API no devolvió token');
    const h = { Accept: 'application/json', Authorization: `Bearer ${token}` };

    const list = await (await api.get(BASE + 'tienda/lineas', { headers: h })).json();
    if (!(list.total > 0)) fail(`listado sin datos: ${JSON.stringify(list).slice(0, 120)}`);
    else ok(`listado (${list.total})`);

    // Las condiciones del botón Filtros también sirven en la API (sConditions).
    const cond = encodeURIComponent(JSON.stringify([{ field: 'status', op: '=', value: 'On Hold' }]));
    const onHold = await (await api.get(BASE + `tienda/ordenes?sConditions=${cond}`, { headers: h })).json();
    const badCond = await api.get(BASE + `tienda/ordenes?sConditions=${encodeURIComponent('[{"field":"x","op":"=","value":1}]')}`, { headers: h });
    const holdTotal = onHold.meta?.total ?? onHold.total;
    if (!(holdTotal > 0 && holdTotal < 100)) fail(`sConditions en la API: ${JSON.stringify(onHold).slice(0, 120)}`);
    else if (badCond.status() !== 400) fail(`condición inválida en la API: HTTP ${badCond.status()}`);
    else ok(`condiciones en la API (${holdTotal})`);

    const created = await api.post(BASE + 'tienda/lineas/save', {
      headers: h, data: { productLine: `ZZ API ${RUN}`, textDescription: 'Desde la API' },
    });
    if (created.status() !== 201) fail(`alta HTTP ${created.status()}: ${(await created.text()).slice(0, 160)}`);
    else ok('alta');

    const updated = await api.post(BASE + 'tienda/lineas/save', {
      headers: h, data: { productLine: `ZZ API ${RUN}`, textDescription: 'Editada desde la API' },
    });
    if (updated.status() !== 200) fail(`edición HTTP ${updated.status()}: ${(await updated.text()).slice(0, 160)}`);
    else ok('edición');

    // Lineas prohíbe borrar (hook): la API debe responder 4xx con el mensaje del hook.
    const blocked = await api.post(BASE + 'tienda/lineas/delete', { headers: h, data: { id: `ZZ API ${RUN}` } });
    const blockedText = await blocked.text();
    if (blocked.status() >= 500 || !blockedText.includes('No se pueden eliminar')) fail(`borrado bloqueado: HTTP ${blocked.status()} ${blockedText.slice(0, 160)}`);
    else ok('borrado bloqueado con su mensaje');

    // Alta, edición parcial, lectura y borrado de un pago (autoincremento).
    const pay = await api.post(BASE + 'tienda/pagos/save', {
      headers: h, data: { customerNumber: 103, checkNumber: 'ZZ-API-1', paymentDate: '2026-12-04', amount: 10 },
    });
    const payBody = await pay.json().catch(() => ({}));
    const payId = payBody.data && payBody.data.id;
    if (pay.status() !== 201 || !payId) fail(`alta de pago HTTP ${pay.status()}: ${JSON.stringify(payBody).slice(0, 160)}`);
    else {
      ok(`alta de pago (id ${payId})`);
      const upd = await api.post(BASE + 'tienda/pagos/save', { headers: h, data: { idPayment: payId, amount: 20 } });
      if (upd.status() !== 200) fail(`edición parcial HTTP ${upd.status()}: ${(await upd.text()).slice(0, 160)}`);
      const hist = await api.get(BASE + `tienda/pagos/history/${payId}`, { headers: h });
      const histText = await hist.text();
      if (hist.status() !== 200 || !histText.includes('ZZ-API-1')) fail(`historial HTTP ${hist.status()}: ${histText.slice(0, 160)}`);
      else ok('historial de auditoría');
      const del = await api.post(BASE + `tienda/pagos/delete/${payId}`, { headers: h });
      if (del.status() !== 200) fail(`borrado de pago HTTP ${del.status()}: ${(await del.text()).slice(0, 160)}`);
      else ok('borrado de pago');
    }

    // Comprueba y limpia el producto del paso de importación.
    const imported = await api.get(BASE + `tienda/productos?search[value]=ZZ-IMP-${RUN}`, { headers: h });
    const importedText = await imported.text();
    if (!importedText.includes(`ZZ Importado ${RUN}`)) fail(`el producto importado no aparece: ${importedText.slice(0, 200)}`);
    else ok('producto importado visible por la API');
    const delImported = await api.post(BASE + 'tienda/productos/delete', { headers: h, data: { id: `ZZ-IMP-${RUN}` } });
    if (delImported.status() !== 200) fail(`borrado del producto importado HTTP ${delImported.status()}: ${(await delImported.text()).slice(0, 160)}`);
    else ok('borrado del producto importado');

    const noToken = await api.get(BASE + 'tienda/lineas', { headers: { Accept: 'application/json', Authorization: 'Bearer malo' } });
    if (noToken.status() < 400) fail(`token inválido aceptado (HTTP ${noToken.status()})`);
    else ok('token inválido rechazado');

    const spec = await api.get(BASE + 'api/openapi.json');
    if (spec.status() !== 200) fail(`openapi.json HTTP ${spec.status()}`);
    else ok('openapi.json');

    // La sesión web se rehace: el login por API regeneró la sesión del navegador.
    await login(page, 'admin', 'admin');
  });

  await step('cerrar sesión', async () => {
    await page.goto(BASE + 'admin/logout', { waitUntil: 'networkidle' });
    await page.goto(BASE + 'tienda/clientes', { waitUntil: 'networkidle' });
    if (!page.url().includes('login')) fail('después de salir, un catálogo sigue abierto');
    else ok('redirige al login');
  });

  await browser.close();

  console.log(passed.map((p) => 'ok  ' + p).join('\n'));
  if (problems.length) {
    console.error('\nProblemas encontrados (' + problems.length + '):\n' + problems.join('\n'));
    process.exit(1);
  }
  console.log('\nDemo completa OK');
})().catch((e) => { console.error(e); process.exit(1); });
