'use strict';
// Paket B-I end to end on the local synthetic web instance only: a further tenant (Global Mind) maintains customers.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const base = 'http://127.0.0.1:8088';
const runtime = '/private/tmp/weconnect-web-' + process.getuid();
const evidence = process.env.EVIDENCE_DIR || '';
const env = fs.readFileSync(runtime + '/site/.env', 'utf8');
const database = env.match(/^DB_DATABASE=(.+)$/m)[1].replace(/"/g, '');
const sql = query => execFileSync('/opt/homebrew/opt/mariadb@10.11/bin/mariadb', ['--no-defaults', '--protocol=socket',
  '--socket=/private/tmp/weconnect-mariadb-' + process.getuid() + '/mysql.sock', '--user=' + require('node:os').userInfo().username,
  '--batch', '--skip-column-names', database, '-e', query], {encoding: 'utf8'}).trim();
(async () => {
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  assert.match(env, /^TENANT_CUSTOMER_READS=1$/m, 'Local emergency switch for customers must be on');
  const password = fs.readFileSync(runtime + '/ACCESS.txt', 'utf8').match(/^Passwort: (.+)$/m)[1];
  const customer = Number(sql('SELECT MIN(id) FROM customers'));
  const wenzelBefore = sql(`SELECT CONCAT_WS('|',status,COALESCE(internal_note,'')) FROM customers WHERE id=${customer}`);
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 900}});
    const shot = async name => { if (evidence) await page.screenshot({path: path.join(evidence, name + '.png'), fullPage: true}); };
    const login = await page.request.get(base + '/system/login/');
    const csrf = (await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    await page.request.post(base + '/system/login/', {form: {_csrf: csrf, login: 'local-admin', password}});
    const confirm = async (target, action, reason) => {
      await page.goto(`${base}/system/settings/tenant-releases?tenant=2&confirm=${target}&action=${action}`);
      await page.fill('#wc-reason', reason);
      await Promise.all([page.waitForURL(/saved=1/), page.locator('#tenant-release-confirm button[type="submit"]').click()]);
    };
    // Release path for any further tenant: workspace, base setup, customers.
    await confirm('workspace', 'release', 'Lokaler Test Global Mind Arbeitsbereich');
    // Idempotent: the page offers the setup only while something is missing.
    if (await (await page.goto(base + '/system/settings/tenant-releases?tenant=2')).text().then(t => t.includes('Grundausstattung einrichten'))) await confirm('setup', 'apply', 'Lokaler Test Grundausstattung');
    await page.goto(base + '/system/settings/tenant-releases?tenant=2');
    await shot('01-globalmind-vor-kundenfreigabe');
    await confirm('customers', 'release', 'Lokaler Test Kundendaten Global Mind');
    assert.equal(sql("SELECT is_released FROM tenant_area_releases WHERE tenant_id=2 AND area='customers'"), '1');
    assert.equal(sql("SELECT CONCAT(s.is_enabled,p.is_enabled) FROM tenant_permission_scopes s JOIN tenant_action_policies p ON p.tenant_id=s.tenant_id AND p.scope_code=s.scope_code WHERE s.tenant_id=2 AND s.scope_code='customers'"), '11', 'Release opens scope and policy');

    // Work in Global Mind.
    await page.goto(base + '/system/tenant-home');
    await Promise.all([page.waitForNavigation({waitUntil: 'load'}), page.locator('form[data-tenant-switch-form]:has(button:has-text("GlobalMind"))').first().evaluate(f => f.requestSubmit())]);
    assert.ok(await page.locator('form[data-tenant-switch-form] button:has-text("GlobalMind")').first().isDisabled(), 'Workspace GlobalMind must be active before continuing');
    let response = await page.goto(base + '/system/customers');
    assert.equal(response.status(), 200, 'Customer list for Global Mind');
    assert.equal(await page.locator('h1').count(), 1);
    await shot('02-globalmind-kundenliste');
    response = await page.goto(`${base}/system/customers/show?id=${customer}`);
    assert.equal(response.status(), 200, 'Customer detail for Global Mind');
    await shot('03-globalmind-kundendetail');

    // Edit: tenant value + shared master field.
    response = await page.goto(`${base}/system/customers/edit?id=${customer}`);
    assert.equal(response.status(), 200, 'Customer form for Global Mind');
    const form = page.locator('#customerEditForm');
    // Fields may sit in collapsed sections; set them like a user after opening the section.
    // Tenant value: status (simple select; the note fields are editor-backed).
    const gmStatus = await form.locator('select[name="status"]').evaluate(el => { const o = [...el.options].find(x => x.value && x.value !== 'active'); el.value = o.value; return o.value; });
    await form.locator('[name="name"]').evaluate(el => { el.value = el.value + ' (GM geprüft)'; el.dispatchEvent(new Event('input', {bubbles: true})); });
    // Synthetic customers have no legal name yet; the existing form requires it (browser validation).
    await form.locator('[name="legal_name"]').evaluate(el => { if (!el.value) el.value = 'Testkunde Alpha GmbH'; });
    await form.locator('select[name^="customer_type"]').first().evaluate(el => { if (!el.value) { const o = [...el.options].find(x => x.value); if (o) el.value = o.value; } });
    assert.deepEqual(await form.evaluate(f => [...f.querySelectorAll(':invalid')].map(e => e.name)), [], 'Form must be valid before saving');
    await Promise.all([page.waitForNavigation({waitUntil: 'load'}), form.evaluate(f => f.requestSubmit())]);
    assert.equal(sql(`SELECT status FROM customer_tenant_relations WHERE tenant_id=2 AND customer_id=${customer}`), gmStatus, 'Tenant value stored for Global Mind');
    assert.equal(sql(`SELECT CONCAT_WS('|',status,COALESCE(internal_note,'')) FROM customers WHERE id=${customer}`), wenzelBefore, 'Legacy (Wenzel) tenant values unchanged');
    const audit = sql(`SELECT CONCAT_WS('|',tenant_id,action,after_json) FROM customer_master_audit WHERE entity='customer' AND customer_id=${customer} ORDER BY id DESC LIMIT 1`);
    assert.ok(audit.startsWith('2|update|') && audit.includes('(GM geprüft)'), 'Shared change audited with tenant: ' + audit);

    // Contact created in Global Mind keeps its provenance.
    const contactAuditsBefore = Number(sql("SELECT COUNT(*) FROM customer_master_audit WHERE entity='contact' AND action='create' AND tenant_id=2"));
    await page.goto(`${base}/system/customer-contact/edit?customer_id=${customer}`);
    const contactForm = page.locator('form:has([name="last_name"])').first();
    for (const [field, value] of [['first_name', 'Gerda'], ['last_name', 'Mandantentest'], ['email', 'gerda@example.test']]) {
      await contactForm.locator(`[name="${field}"]`).evaluate((el, v) => { el.value = v; }, value);
    }
    // Remaining required fields of the existing form (e.g. salutation) filled like a user would.
    await contactForm.evaluate(f => { for (const el of f.querySelectorAll(':invalid')) { if (el.tagName === 'SELECT') { const o = [...el.options].find(x => x.value); if (o) el.value = o.value; } else if (el.type === 'checkbox') el.checked = true; else el.value = 'Test'; } });
    assert.deepEqual(await contactForm.evaluate(f => [...f.querySelectorAll(':invalid')].map(e => e.name)), [], 'Contact form must be valid before saving');
    await Promise.all([page.waitForNavigation({waitUntil: 'load'}), contactForm.evaluate(f => f.requestSubmit())]);
    assert.equal(sql("SELECT created_tenant_id FROM customer_contacts WHERE last_name='Mandantentest'"), '2', 'Contact provenance tenant');
    assert.equal(Number(sql("SELECT COUNT(*) FROM customer_master_audit WHERE entity='contact' AND action='create' AND tenant_id=2")), contactAuditsBefore + 1, 'Exactly one contact creation audited');

    // Still closed in Global Mind: deferred customer areas and other modules.
    for (const blocked of [`/system/customers/transport-prices?id=${customer}`, '/system/leads', '/system/offers']) {
      assert.equal((await page.goto(base + blocked)).status(), 403, 'Must stay closed: ' + blocked);
    }
    await page.setViewportSize({width: 390, height: 844});
    await page.goto(base + '/system/customers');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'No horizontal overflow on mobile');
    await shot('04-globalmind-kundenliste-mobil');
    await page.setViewportSize({width: 1440, height: 900});

    // Back to Wenzel: legacy path unchanged.
    await page.goto(base + '/system/tenant-home');
    await Promise.all([page.waitForNavigation({waitUntil: 'load'}), page.locator('form[data-tenant-switch-form]:has(button:has-text("Wenzel"))').first().evaluate(f => f.requestSubmit())]);
    assert.ok(await page.locator('form[data-tenant-switch-form] button:has-text("Wenzel")').first().isDisabled(), 'Workspace Wenzel must be active before continuing');
    assert.equal((await page.goto(`${base}/system/customers/show?id=${customer}`)).status(), 200, 'Wenzel keeps customers');
    console.log('PASS: further tenant released (workspace, base setup, customers); customer list/detail/edit; tenant value stored per tenant, Wenzel values unchanged; shared change audited with tenant; contact provenance; deferred areas closed; mobile without overflow; Wenzel unchanged.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
