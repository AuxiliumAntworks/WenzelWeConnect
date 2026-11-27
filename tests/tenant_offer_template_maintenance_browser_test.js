'use strict';
// Paket C-II-c1 (decisions T1, T4, T5, T7; 06.11.2026) on the local synthetic web instance only: in a further tenant's
// workspace the offer settings overview lists only the tenant-maintained pages; the tenant maintains its own text
// templates (new rows belong to it, foreign rows stay untouched, shared bulk action refused) and its letterhead page
// opens; other settings stay closed. In the legacy owner's workspace the catalogue is complete and new text templates
// belong to the legacy owner. Fixtures are removed afterwards.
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
  const tenant = Number(sql("SELECT id FROM app_tenants WHERE code='globalmind'"));
  const legacy = Number(sql("SELECT COALESCE((SELECT tenant_id FROM tenant_operation_primary WHERE id=1),(SELECT id FROM app_tenants WHERE code='wenzel'))"));
  const before = Number(sql('SELECT COALESCE(MAX(id),0) FROM offer_text_templates'));
  const foreign = Number(sql('SELECT MIN(id) FROM offer_text_templates WHERE is_active=1'));
  const foreignTitle = sql(`SELECT title FROM offer_text_templates WHERE id=${foreign}`);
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
    const workspace = async id => {
      await page.goto(base + '/system/tenant-home');
      const name = sql(`SELECT name FROM app_tenants WHERE id=${id}`);
      const switcher = page.locator('form[data-tenant-switch-form]').filter({has: page.locator('button', {hasText: name})}).first();
      if (!(await switcher.locator('button').isDisabled())) await submit(switcher);
    };
    const settingsLinks = async () => page.locator('main a[href^="/system/settings/"], main a[href^="/system/users"], main a[href^="/system/roles"]').evaluateAll(links => [...new Set(links.map(a => new URL(a.href).pathname))]);

    // 1. Tenant workspace: overview lists only the tenant-maintained offer settings (T5).
    await workspace(tenant);
    const overview = await page.goto(base + '/system/settings/offers', {timeout: 120000});
    assert.equal(overview.status(), 200, 'Overview closed for the tenant');
    const links = await settingsLinks();
    assert.ok(links.includes('/system/settings/text-templates') && links.includes('/system/settings/pdf-templates'), 'Tenant settings missing: ' + links.join(','));
    // Grundmandant GM-1 (25.11.2026, G2/GM1-E1): shared catalogues (e.g. services) open with released offers; mail stays closed.
    assert.ok(links.includes('/system/settings/blocks') && !links.includes('/system/settings/mail') && links.includes('/system/settings/services'), 'Tenant settings list: ' + links.join(','));
    await shot('01-uebersicht-mandant');
    assert.equal((await page.request.get(base + '/system/settings/services')).status(), 200, 'Shared catalogue closed for the tenant (GM-1)');

    // 2. Text templates of the tenant: empty before, new row belongs to the tenant, foreign row untouched (T1/T4).
    await page.goto(base + '/system/settings/text-templates', {timeout: 120000});
    assert.equal(await page.locator('[name="action"][value="apply_justify_existing_texts"]').count(), 0, 'Shared bulk action shown to the tenant');
    assert.ok(!(await page.locator('body').innerText()).includes(foreignTitle) || foreignTitle === '', 'Foreign text template listed');
    const form = page.locator('form:has([name="title"]):has([name="content"])').first();
    await form.locator('[name="title"]').fill('GM Mustertext ' + stamp);
    await form.locator('[name="content"]').evaluate((el, value) => { el.value = value; el.dispatchEvent(new Event('input', {bubbles: true})); }, 'Text von Global Mind');
    await submit(form);
    const own = Number(sql(`SELECT COALESCE(MAX(id),0) FROM offer_text_templates WHERE title='GM Mustertext ${stamp}'`));
    assert.ok(own > before, 'Text template not created');
    assert.equal(Number(sql(`SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='text_template' AND resource_id=${own}`)), tenant, 'New text template must belong to the tenant');
    assert.ok((await page.locator('body').innerText()).includes('GM Mustertext ' + stamp), 'Own text template not listed');
    await shot('02-mustertexte-mandant');
    const token = await page.locator('form [name="_csrf"]').first().inputValue();
    await page.request.post(base + '/system/settings/text-templates', {form: {_csrf: token, id: String(foreign), title: 'Überschrieben', content: 'x'}});
    assert.equal(sql(`SELECT title FROM offer_text_templates WHERE id=${foreign}`), foreignTitle, 'Foreign text template changed');
    assert.equal((await page.request.post(base + '/system/settings/text-templates', {form: {_csrf: token, action: 'apply_justify_existing_texts'}})).status(), 403, 'Shared bulk action accepted');
    const letterhead = await page.goto(base + '/system/settings/pdf-templates', {timeout: 120000});
    assert.equal(letterhead.status(), 200, 'Letterhead page closed for the tenant');
    await shot('03-briefpapier-mandant');
    await page.setViewportSize({width: 390, height: 844});
    await page.goto(base + '/system/settings/text-templates', {timeout: 120000});
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Horizontal scrolling on mobile');
    await shot('04-mustertexte-mobil');
    await page.setViewportSize({width: 1440, height: 900});

    // 3. Legacy owner's workspace: complete catalogue, tenant text template invisible, new rows belong to the owner.
    await workspace(legacy);
    await page.goto(base + '/system/settings/offers', {timeout: 120000});
    const legacyLinks = await settingsLinks();
    assert.ok(legacyLinks.includes('/system/settings/services') && legacyLinks.length > links.length, 'Legacy catalogue reduced');
    await page.goto(base + '/system/settings/text-templates', {timeout: 120000});
    assert.ok(!(await page.locator('body').innerText()).includes('GM Mustertext ' + stamp), 'Tenant text template listed for the legacy owner');
    const legacyForm = page.locator('form:has([name="title"]):has([name="content"])').first();
    await legacyForm.locator('[name="title"]').fill('Wenzel Mustertext ' + stamp);
    await submit(legacyForm);
    const legacyRow = Number(sql(`SELECT COALESCE(MAX(id),0) FROM offer_text_templates WHERE title='Wenzel Mustertext ${stamp}'`));
    assert.equal(Number(sql(`SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='text_template' AND resource_id=${legacyRow}`)), legacy, 'New legacy text template must belong to the legacy owner');
    assert.deepEqual(errors, [], 'JavaScript errors: ' + errors.join(' | '));
    console.log('tenant_offer_template_maintenance_browser_test OK');
  } finally {
    await browser.close();
    const ids = sql(`SELECT GROUP_CONCAT(id) FROM offer_text_templates WHERE id>${before} AND title LIKE '% Mustertext ${stamp}'`);
    if (ids && ids !== 'NULL') {
      sql(`DELETE FROM tenant_offer_resources WHERE resource_kind='text_template' AND resource_id IN (${ids})`);
      sql(`DELETE FROM offer_text_templates WHERE id IN (${ids})`);
    }
  }
})().catch(error => { console.error(error); process.exit(1); });
