'use strict';
// Decision T8 (06.11.2026) on the local synthetic web instance only: the text template and letterhead pages show the
// shared tenant tabs (wc-tenant-switcher). From the legacy owner's workspace a sysadmin maintains another tenant's text
// templates in its tab (new rows belong to that tenant, the legacy tab stays unchanged) and opens its letterhead.
// Uses the instance's current offer mode setting; text templates created here are removed afterwards.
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
  const tenant = Number(sql("SELECT id FROM app_tenants WHERE code='globalmind'"));
  const legacy = Number(sql("SELECT COALESCE((SELECT tenant_id FROM tenant_operation_primary WHERE id=1),(SELECT id FROM app_tenants WHERE code='wenzel'))"));
  const tenantName = sql(`SELECT name FROM app_tenants WHERE id=${tenant}`);
  const legacyName = sql(`SELECT name FROM app_tenants WHERE id=${legacy}`);
  const before = Number(sql('SELECT COALESCE(MAX(id),0) FROM offer_text_templates'));
  const stamp = Date.now();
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
    await page.goto(base + '/system/tenant-home');
    const switcher = page.locator('form[data-tenant-switch-form]').filter({has: page.locator('button', {hasText: legacyName})}).first();
    if (await switcher.count() && !(await switcher.locator('button').isDisabled())) await submit(switcher);

    // 1. Text templates: tabs, legacy tab selected by default, the tenant tab lists and creates its own rows.
    await page.goto(base + '/system/settings/text-templates', {timeout: 120000});
    const tabs = page.locator('nav.wc-tenant-switcher a');
    assert.ok((await tabs.allInnerTexts()).includes(legacyName) && (await tabs.allInnerTexts()).includes(tenantName), 'Tenant tabs missing');
    assert.equal(await page.locator('nav.wc-tenant-switcher a[aria-current="page"]').innerText(), legacyName, 'Legacy tab must be selected by default');
    await shot('01-mustertexte-reiter');
    await page.locator('nav.wc-tenant-switcher a', {hasText: tenantName}).click();
    await page.waitForLoadState('load');
    assert.match(page.url(), new RegExp('tenant=' + tenant), 'Tenant tab not selected');
    assert.equal(await page.locator('[name="action"][value="apply_justify_existing_texts"]').count(), 0, 'Shared bulk action in a tenant tab');
    const form = page.locator('form:has([name="title"]):has([name="content"])').first();
    await form.locator('[name="title"]').fill('Reiter-Mustertext ' + stamp);
    await submit(form);
    const row = Number(sql(`SELECT COALESCE(MAX(id),0) FROM offer_text_templates WHERE title='Reiter-Mustertext ${stamp}'`));
    assert.ok(row > before, 'Text template not created');
    assert.equal(Number(sql(`SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='text_template' AND resource_id=${row}`)), tenant, 'Row must belong to the selected tenant');
    assert.match(page.url(), new RegExp('tenant=' + tenant), 'Redirect must keep the tenant tab');
    assert.ok(await page.locator(`a[href^="?edit=${row}"][href*="tenant=${tenant}"]`).count() > 0, 'Edit link must keep the tenant tab');
    await shot('02-mustertexte-mandant');
    await page.goto(`${base}/system/settings/text-templates?tenant=${legacy}`, {timeout: 120000});
    assert.ok(!(await page.locator('body').innerText()).includes('Reiter-Mustertext ' + stamp), 'Tenant row listed in the legacy tab');

    // 1b. A tenant still in setup (access disabled) is offered to the sysadmin as well (same as the design settings).
    const setup = Number(sql("SELECT COALESCE(MIN(a.id),0) FROM app_tenants a WHERE a.access_enabled=0 AND EXISTS(SELECT 1 FROM offer_templates t WHERE t.pdf_layout_key='annual' AND (EXISTS(SELECT 1 FROM tenant_offer_resources r WHERE r.resource_kind='template' AND r.resource_id=t.id AND r.owner_tenant_id=a.id) OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind='template' AND g.resource_id=t.id AND g.tenant_id=a.id)))"));
    if (setup > 0) {
      const setupName = sql(`SELECT name FROM app_tenants WHERE id=${setup}`);
      await page.goto(`${base}/system/settings/pdf-templates?tenant=${setup}`, {timeout: 120000});
      assert.equal(await page.locator('nav.wc-tenant-switcher a[aria-current="page"]').innerText(), setupName, 'Tenant in setup missing for the sysadmin');
    }

    // 2. Letterhead: tabs and the tenant's own context.
    await page.goto(`${base}/system/settings/pdf-templates?tenant=${tenant}`, {timeout: 120000});
    assert.equal(await page.locator('nav.wc-tenant-switcher a[aria-current="page"]').innerText(), tenantName, 'Letterhead tenant tab');
    assert.match(await page.locator('body').innerText(), new RegExp(tenantName), 'Letterhead tenant name missing');
    await shot('03-briefpapier-mandant');
    await page.setViewportSize({width: 390, height: 844});
    await page.goto(`${base}/system/settings/text-templates?tenant=${tenant}`, {timeout: 120000});
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Horizontal scrolling on mobile');
    await shot('04-mustertexte-mobil');
    assert.equal((await page.request.get(base + '/system/settings/text-templates?tenant=999999')).status(), 403, 'Unknown tenant tab accepted');
    assert.deepEqual(errors, [], 'JavaScript errors: ' + errors.join(' | '));
    console.log('tenant_template_tabs_browser_test OK');
  } finally {
    await browser.close();
    const ids = sql(`SELECT GROUP_CONCAT(id) FROM offer_text_templates WHERE id>${before} AND title='Reiter-Mustertext ${stamp}'`);
    if (ids && ids !== 'NULL') {
      sql(`DELETE FROM tenant_offer_resources WHERE resource_kind='text_template' AND resource_id IN (${ids})`);
      sql(`DELETE FROM offer_text_templates WHERE id IN (${ids})`);
    }
  }
})().catch(error => { console.error(error); process.exit(1); });
