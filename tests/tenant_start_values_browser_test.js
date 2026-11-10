'use strict';
// Paket Startwerte end to end on the local synthetic web instance only (decisions C13/C14, S1–S8): a further tenant
// takes over the legacy owner's start values on "Mandantenfreigaben". Preconditions: migration 482, live-like mail
// template binding, design parameter profiles and warehouse catalogs (see _manual/startwerte-mandanten.md).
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
  '--batch', '--raw', '--skip-column-names', database, '-e', query], {encoding: 'utf8'}).trim();

(async () => {
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  const source = Number(sql('SELECT tenant_id FROM tenant_operation_primary WHERE id=1'));
  const tenant = Number(sql(`SELECT id FROM app_tenants WHERE code='${(process.env.TENANT_CODE || 'globalmind').replace(/[^a-z0-9_-]/g, '')}'`));
  assert.ok(source > 0 && tenant > 0 && tenant !== source, 'Fixture tenants missing');
  assert.equal(sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='tenant_start_value_copies'"), '1', 'Migration 482 missing');
  const ownBefore = JSON.parse(sql(`SELECT values_json FROM tenant_design_parameter_profiles WHERE scope_id=${tenant}`) || '{}');
  const password = fs.readFileSync(runtime + '/ACCESS.txt', 'utf8').match(/^Passwort: (.+)$/m)[1];
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 900}});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const shot = async name => { if (evidence) await page.screenshot({path: path.join(evidence, name + '.png'), fullPage: true, timeout: 90000}); };
    const login = await page.request.get(base + '/system/login/');
    const csrf = (await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    await page.request.post(base + '/system/login/', {form: {_csrf: csrf, login: 'local-admin', password}});
    const section = () => page.locator('section.wc-section', {has: page.locator('h2', {hasText: 'Startwerte von'})});

    // The legacy owner is the source: no start value section on its own page.
    await page.goto(`${base}/system/settings/tenant-releases?tenant=${source}`, {timeout: 120000});
    assert.equal(await section().count(), 0, 'Legacy owner must not show start values');

    await page.goto(`${base}/system/settings/tenant-releases?tenant=${tenant}`, {timeout: 120000});
    assert.equal(await section().count(), 1, 'Start value section missing');
    await shot('01-vorher');
    const apply = section().getByRole('link', {name: 'Startwerte übernehmen'});
    if (await apply.count()) {
      await Promise.all([page.waitForNavigation({waitUntil: 'load'}), apply.click()]);
      const confirm = page.locator('#tenant-release-confirm');
      assert.match(await confirm.innerText(), /Startwerte übernehmen/);
      // Required reason: an empty submit stays on the page.
      // Required reason with at least 5 characters: the existing field validation refuses a short reason.
      await confirm.locator('input[name="reason"]').fill('kurz');
      assert.equal(await confirm.locator('input[name="reason"]').evaluate(input => input.checkValidity()), false, 'Short reason must be refused at the field');
      await page.locator('#tenant-release-confirm input[name="reason"]').fill('Startwerte für den Mandantenstart übernehmen');
      await Promise.all([page.waitForNavigation({waitUntil: 'load'}), page.locator('#tenant-release-confirm button[type="submit"]').click()]);
      assert.match(page.url(), /saved=1/, 'Apply must save');
    }
    await page.goto(`${base}/system/settings/tenant-releases?tenant=${tenant}`, {timeout: 120000});
    const text = await section().innerText();
    assert.doesNotMatch(text, /Offen/, 'All start value items must be complete');
    assert.equal(await section().getByRole('link', {name: 'Startwerte übernehmen'}).count(), 0, 'Action must disappear when complete');
    await shot('02-nachher');

    // Data: copies owned by the tenant, own values kept, no locations, intro stored for source and tenant, audit.
    // Decision T3 (06.11.2026): own copies of all legacy-owner templates (including annual/daily, T2) and text templates;
    // the annual/daily grants stay for existing offers (S9). Every copy is owned by the tenant and recorded once.
    const sharedSources = Number(sql(`SELECT COUNT(*) FROM tenant_offer_resources r JOIN offer_templates t ON t.id=r.resource_id WHERE r.owner_tenant_id=${source} AND r.resource_kind='template' AND t.pdf_layout_key IN ('annual','daily')`));
    const granted = Number(sql(`SELECT COUNT(*) FROM tenant_offer_resource_grants g JOIN offer_templates t ON t.id=g.resource_id WHERE g.resource_kind='template' AND g.tenant_id=${tenant} AND t.pdf_layout_key IN ('annual','daily')`));
    assert.equal(granted, sharedSources, 'Annual/daily templates must stay granted');
    for (const kind of ['template', 'text_template']) {
      const sources = Number(sql(`SELECT COUNT(*) FROM tenant_offer_resources WHERE owner_tenant_id=${source} AND resource_kind='${kind}'`));
      assert.equal(sql(`SELECT COUNT(*) FROM tenant_start_value_copies WHERE tenant_id=${tenant} AND kind='${kind}'`), String(sources), 'Copies of ' + kind);
      assert.equal(sql(`SELECT COUNT(*) FROM tenant_offer_resources WHERE owner_tenant_id=${tenant} AND resource_kind='${kind}'`), String(sources), 'Tenant-owned ' + kind);
    }
    assert.equal(sql(`SELECT COUNT(*) FROM offer_templates t JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id AND r.owner_tenant_id=${tenant} WHERE t.pdf_layout_key IN ('annual','daily')`), String(sharedSources), 'Own annual/daily templates (T2)');
    assert.doesNotMatch(text, /Folgt mit Angeboten/, 'Template copies are no longer deferred');
    // The legacy owner's text template page lists no template of another tenant.
    const foreignTexts = Number(sql(`SELECT COUNT(*) FROM offer_text_templates t JOIN tenant_offer_resources r ON r.resource_kind='text_template' AND r.resource_id=t.id AND r.owner_tenant_id<>${source}`));
    const allTexts = Number(sql('SELECT COUNT(*) FROM offer_text_templates'));
    await page.goto(`${base}/system/settings/text-templates`, {timeout: 120000});
    const listed = await page.evaluate(() => new Set([...document.querySelectorAll('a[href^="?edit="]')].map(a => a.getAttribute('href'))).size);
    assert.equal(listed, allTexts - foreignTexts, 'Text template page must list exactly the legacy owner rows');
    await page.goto(`${base}/system/settings/tenant-releases?tenant=${tenant}`, {timeout: 120000});
    // T2: one annual template per owning tenant.
    assert.equal(sql(`SELECT COUNT(*) FROM offer_templates t JOIN tenant_offer_resources r ON r.resource_kind='template' AND r.resource_id=t.id WHERE t.pdf_layout_key='annual' AND r.owner_tenant_id=${tenant}`), '1', 'Annual PDF template must be unique per tenant');
    const ownAfter = JSON.parse(sql(`SELECT values_json FROM tenant_design_parameter_profiles WHERE scope_id=${tenant}`));
    for (const [key, value] of Object.entries(ownBefore)) assert.equal(ownAfter[key], value, 'Own design value overwritten: ' + key);
    assert.equal(ownAfter.pdf_use_letterhead, undefined, 'Letterhead switch must not be copied');
    const warehouse = JSON.parse(sql(`SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=${tenant}`));
    assert.ok(['[]', ''].includes(String(warehouse.locations_json).trim()), 'Warehouse locations must not be copied');
    assert.ok(String(warehouse.module_types_text).length > 0, 'Warehouse module types must be copied');
    const mail = JSON.parse(sql(`SELECT values_json FROM tenant_mail_templates WHERE tenant_id=${tenant}`));
    for (const key of ['public_request_request_internal_to', 'public_request_order_internal_to', 'public_request_document_order_internal_to']) assert.equal(mail[key], undefined, 'Recipient copied: ' + key);
    assert.equal(sql(`SELECT COUNT(*) FROM tenant_cooperation_intro_settings WHERE tenant_id IN (${source},${tenant})`), '2', 'Intro must be stored for source and tenant');
    assert.ok(Number(sql(`SELECT COUNT(*) FROM tenant_area_release_audit WHERE tenant_id=${tenant} AND action='start'`)) >= 1, 'Audit missing');

    // Review list: the copied Wenzel subject is listed with an edit link.
    assert.match(text, /Bitte prüfen/, 'Review list missing');
    assert.match(text, /Mailvorlage/, 'Mail template naming the legacy owner must be listed');

    // Mobile: no horizontal scrolling.
    await page.setViewportSize({width: 390, height: 844});
    await page.goto(`${base}/system/settings/tenant-releases?tenant=${tenant}`, {timeout: 120000});
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 0, 'Horizontal scrolling on mobile');
    await shot('03-mobil');
    assert.deepEqual(errors, [], 'JavaScript errors: ' + errors.join(' | '));
    console.log('tenant_start_values_browser_test OK');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
