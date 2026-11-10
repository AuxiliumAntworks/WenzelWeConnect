'use strict';
// Paket C-II-b2 (decisions W1, W5–W7, 05.11.2026) on the local synthetic web instance only: a further tenant creates a
// quick price request for its own dispatcher (tenant role "disponent"); the request belongs to the tenant, is listed and
// shown there and stays invisible/refused in the legacy owner's workspace. Fixtures are created and removed by this
// test; mail stays blocked locally (TenantMailDelivery). Requires TENANT_OFFER_READS=1 and migration 487 locally.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const base = 'http://127.0.0.1:8088';
const runtime = '/private/tmp/weconnect-web-' + process.getuid();
const evidence = process.env.EVIDENCE_DIR || '';
const env = fs.readFileSync(runtime + '/site/.env', 'utf8');
const database = env.match(/^DB_DATABASE=(.+)$/m)[1].replace(/"/g, '');
const sql = query => execFileSync('/opt/homebrew/opt/mariadb@10.11/bin/mariadb', ['--no-defaults', '--protocol=socket',
  '--socket=/private/tmp/weconnect-mariadb-' + process.getuid() + '/mysql.sock', '--user=' + os.userInfo().username,
  '--batch', '--skip-column-names', database, '-e', query], {encoding: 'utf8'}).trim();

(async () => {
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  assert.match(env, /^TENANT_OFFER_READS=1$/m, 'Offer mode must be enabled for this run');
  assert.equal(sql("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='spot_price_requests' AND COLUMN_NAME='tenant_id'"), '1', 'Migration 487 missing locally');
  const tenant = Number(sql("SELECT id FROM app_tenants WHERE code='globalmind'"));
  const legacy = Number(sql("SELECT COALESCE((SELECT tenant_id FROM tenant_operation_primary WHERE id=1),(SELECT id FROM app_tenants WHERE code='wenzel'))"));
  const stamp = Date.now();
  sql(`INSERT INTO users(username,email,name,password_hash,status,created_at,updated_at) VALUES('pr-disp-${stamp}','pr-disp-${stamp}@example.invalid','Disponent Test','x','active',NOW(),NOW())`);
  const dispatcher = Number(sql(`SELECT id FROM users WHERE username='pr-disp-${stamp}'`));
  sql(`INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(${dispatcher},${tenant},'active')`);
  sql(`INSERT INTO tenant_user_roles(user_id,tenant_id,role_id) SELECT ${dispatcher},tenant_id,id FROM tenant_roles WHERE tenant_id=${tenant} AND code='disponent'`);
  const requestsBefore = Number(sql('SELECT COALESCE(MAX(id),0) FROM spot_price_requests'));

  const password = fs.readFileSync(runtime + '/ACCESS.txt', 'utf8').match(/^Passwort: (.+)$/m)[1];
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 900}});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const shot = async name => { if (evidence) await page.screenshot({path: path.join(evidence, name + '.png'), fullPage: true, timeout: 90000}); };
    const submit = async locator => Promise.all([page.waitForNavigation({waitUntil: 'load', timeout: 60000}), locator.evaluate(form => form.requestSubmit())]).then(([response]) => response);
    const login = await page.request.get(base + '/system/login/');
    const csrfLogin = (await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    await page.request.post(base + '/system/login/', {form: {_csrf: csrfLogin, login: 'local-admin', password}});
    const workspace = async id => {
      await page.goto(base + '/system/tenant-home');
      const name = sql(`SELECT name FROM app_tenants WHERE id=${id}`);
      const switcher = page.locator('form[data-tenant-switch-form]').filter({has: page.locator('button', {hasText: name})}).first();
      if (!(await switcher.locator('button').isDisabled())) await submit(switcher);
    };
    await workspace(tenant);

    // 1. Create page: only the tenant's dispatcher is offered (W1).
    await page.goto(base + '/system/offers/price-requests/create', {timeout: 120000});
    const offered = await page.locator('[name="spot_dispatcher_user_ids[]"]').evaluateAll(inputs => inputs.map(i => Number(i.value)));
    assert.deepEqual(offered, [dispatcher], 'Dispatchers offered: ' + JSON.stringify(offered));
    const form = page.locator('form[action$="/price-requests/create-save"]');
    const prefix = 'spot_request_ltl_relations[0]';
    await page.evaluate(([p]) => {
      const set = (name, value) => { const f = document.querySelector(`[name="${name}"]`); if (!f) return; f.value = value; f.dispatchEvent(new Event('change', {bubbles: true})); };
      set('spot_request_type', 'ltl');
      set(p + '[sender_stops][0][country]', 'AT'); set(p + '[sender_stops][0][zip]', '1010'); set(p + '[sender_stops][0][city]', 'Wien');
      set(p + '[recipient_stops][0][country]', 'DE'); set(p + '[recipient_stops][0][zip]', '80331'); set(p + '[recipient_stops][0][city]', 'München');
      set(p + '[positions][0][quantity]', '1'); set(p + '[positions][0][weight_kg]', '100');
      const unit = document.querySelector(`[name="${p}[positions][0][loading_unit_code]"]`); const option = unit && [...unit.options].find(o => o.value); if (option) set(p + '[positions][0][loading_unit_code]', option.value);
      const mode = document.querySelector('[name="spot_request_price_mode"]'); const m = mode && [...mode.options].find(o => o.value); if (m) set('spot_request_price_mode', m.value);
    }, [prefix]);
    await page.locator(`[name="spot_dispatcher_user_ids[]"][value="${dispatcher}"]`).evaluate(input => { input.checked = true; input.dispatchEvent(new Event('change', {bubbles: true})); });
    await shot('01-anlage');
    const created = await submit(form);
    assert.equal(created.status(), 200, 'Create failed: ' + (await page.locator('body').innerText()).slice(0, 300));
    const id = Number(new URL(page.url()).searchParams.get('id') || 0);
    assert.ok(id > requestsBefore, 'Request not created: ' + page.url());
    assert.equal(Number(sql(`SELECT tenant_id FROM spot_price_requests WHERE id=${id}`)), tenant, 'Request must belong to the tenant');
    assert.equal(sql(`SELECT GROUP_CONCAT(user_id) FROM spot_price_request_dispatchers WHERE request_id=${id}`), String(dispatcher), 'Dispatcher assignment');
    await shot('02-detail');

    // 2. Tenant list shows it; the legacy owner's workspace neither lists nor opens it.
    await page.goto(base + '/system/offers/price-requests', {timeout: 120000});
    assert.ok(await page.locator(`a[href*="/price-requests/show?id=${id}"]`).count() > 0, 'Request missing in the tenant list');
    await shot('03-liste');
    await page.setViewportSize({width: 390, height: 844});
    await page.goto(`${base}/system/offers/price-requests/show?id=${id}`, {timeout: 120000});
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Horizontal scrolling on mobile');
    await shot('04-detail-mobil');
    await page.setViewportSize({width: 1440, height: 900});
    await workspace(legacy);
    await page.goto(base + '/system/offers/price-requests', {timeout: 120000});
    assert.equal(await page.locator(`a[href*="/price-requests/show?id=${id}"]`).count(), 0, 'Tenant request listed for the legacy owner');
    assert.equal((await page.request.get(`${base}/system/offers/price-requests/show?id=${id}`)).status(), 403, 'Tenant request opened by the legacy owner');
    // 3. Rights administration (W6): own section for the viewer role; a change is stored with audit.
    const viewerRole = Number(sql(`SELECT id FROM tenant_roles WHERE tenant_id=${tenant} AND code='viewer'`));
    await page.goto(`${base}/system/tenant-actions?tenant=${tenant}&type=role&subject=${viewerRole}`, {timeout: 120000});
    const section = page.locator('#price-request-rights');
    assert.equal(await section.locator('select[name^="decisions["]').count(), 3, 'Price request rights section');
    assert.equal(await section.locator('select[name="decisions[price_requests.view]"]').inputValue(), 'allow', 'Viewer standard from migration 487');
    await section.locator('select[name="decisions[price_requests.respond]"]').selectOption('deny');
    await shot('05-rechte');
    await submit(page.locator('#price-request-rights-form'));
    assert.equal(sql(`SELECT is_allowed FROM tenant_role_action_permissions WHERE tenant_id=${tenant} AND role_id=${viewerRole} AND action_code='action.offers.price_requests.respond'`), '0', 'Right not saved');
    assert.equal(sql(`SELECT COUNT(*) FROM tenant_price_request_action_permission_audit WHERE tenant_id=${tenant} AND subject_id=${viewerRole}`), '1', 'Audit missing');
    sql(`DELETE FROM tenant_role_action_permissions WHERE tenant_id=${tenant} AND role_id=${viewerRole} AND action_code='action.offers.price_requests.respond'`);
    sql(`DELETE FROM tenant_price_request_action_permission_audit WHERE tenant_id=${tenant} AND subject_id=${viewerRole}`);
    assert.deepEqual(errors, [], 'JavaScript errors: ' + errors.join(' | '));
    console.log(`tenant_price_request_browser_test OK (Anfrage ${id})`);
  } finally {
    await browser.close();
    const ids = sql(`SELECT GROUP_CONCAT(id) FROM spot_price_requests WHERE id>${requestsBefore}`);
    if (ids && ids !== 'NULL') {
      for (const table of ['spot_price_request_messages', 'spot_price_request_dispatchers', 'spot_price_request_conversation_completion']) sql(`DELETE FROM ${table} WHERE request_id IN (${ids})`);
      sql(`DELETE FROM spot_price_requests WHERE id IN (${ids})`);
    }
    sql(`DELETE FROM tenant_user_roles WHERE user_id=${dispatcher}`);
    sql(`DELETE FROM user_tenant_memberships WHERE user_id=${dispatcher}`);
    sql(`DELETE FROM users WHERE id=${dispatcher}`);
  }
})().catch(error => { console.error(error); process.exit(1); });
