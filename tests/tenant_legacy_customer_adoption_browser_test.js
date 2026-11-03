'use strict';
// Paket B-II-a end to end on the local synthetic web instance only: legacy owner (Wenzel) mirror and adoption.
// Precondition like production: payment rollout active (migration 396 enabled), migration 481 applied.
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
const mirrored = "CONCAT_WS('|',status,customer_type,COALESCE(responsible_user_id,'-'),COALESCE(default_processor_contact_id,'-'),COALESCE(default_sales_contact_id,'-'),COALESCE(internal_note,'-'),COALESCE(general_info,'-'))";
(async () => {
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  assert.equal(sql('SELECT enabled FROM tenant_customer_payment_rollout WHERE id=1'), '1', 'Payment rollout must be active like production');
  const password = fs.readFileSync(runtime + '/ACCESS.txt', 'utf8').match(/^Passwort: (.+)$/m)[1];
  const customer = Number(sql('SELECT MIN(id) FROM customers'));
  // Direct database edits are not mirrored by design: make the legacy owner incomplete like production.
  sql(`UPDATE customers SET general_info='Bestand vor Übernahme ${Date.now()}' WHERE id<>${customer}`);
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 900}});
    const shot = async name => { if (evidence) await page.screenshot({path: path.join(evidence, name + '.png'), fullPage: true}); };
    const login = await page.request.get(base + '/system/login/');
    const csrf = (await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    await page.request.post(base + '/system/login/', {form: {_csrf: csrf, login: 'local-admin', password}});
    await page.goto(base + '/system/tenant-home');
    const wenzel = page.locator('form[data-tenant-switch-form]:has(button:has-text("Wenzel"))').first();
    if (!(await wenzel.locator('button').isDisabled())) await Promise.all([page.waitForNavigation({waitUntil: 'load'}), wenzel.evaluate(f => f.requestSubmit())]);
    assert.ok(await page.locator('form[data-tenant-switch-form] button:has-text("Wenzel")').first().isDisabled(), 'Workspace Wenzel must be active');

    const detailText = async () => { await page.goto(`${base}/system/customers/show?id=${customer}`); return (await page.locator('main').innerText()).replace(/\d{2}:\d{2}:\d{2}/g, 'hh:mm:ss'); }; // footer clock only

    // Legacy form save (payment context of the rollout): customers written, relation mirrored, payment revision kept.
    const revisionBefore = sql(`SELECT revision FROM customer_tenant_relations WHERE tenant_id=1 AND customer_id=${customer}`);
    await page.goto(`${base}/system/customers/edit?id=${customer}`);
    const form = page.locator('#customerEditForm');
    const status = await form.locator('select[name="status"]').evaluate(el => { const o = [...el.options].find(x => x.value && x.value !== el.value); el.value = o.value; return o.value; });
    await form.locator('[name="legal_name"]').evaluate(el => { if (!el.value) el.value = 'Testkunde Alpha GmbH'; });
    await form.locator('select[name^="customer_type"]').first().evaluate(el => { if (!el.value) { const o = [...el.options].find(x => x.value); if (o) el.value = o.value; } });
    assert.deepEqual(await form.evaluate(f => [...f.querySelectorAll(':invalid')].map(e => e.name)), [], 'Form must be valid before saving');
    const response = await Promise.all([page.waitForNavigation({waitUntil: 'load'}), form.evaluate(f => f.requestSubmit())]).then(([r]) => r);
    assert.ok(!/error=/.test(page.url()) && response.status() < 400, 'Legacy save must succeed without conflict: ' + page.url());
    assert.equal(sql(`SELECT status FROM customers WHERE id=${customer}`), status, 'Legacy column written');
    assert.equal(sql(`SELECT ${mirrored} FROM customer_tenant_relations WHERE tenant_id=1 AND customer_id=${customer}`), sql(`SELECT ${mirrored} FROM customers WHERE id=${customer}`), 'Relation mirrored in the same save');
    assert.equal(sql(`SELECT revision FROM customer_tenant_relations WHERE tenant_id=1 AND customer_id=${customer}`), revisionBefore, 'Mirror must not change the payment revision');

    // Wenzel detail right before the adoption: the reference for "display unchanged".
    const before = await detailText();
    await shot('01-wenzel-kundendetail-vor-uebernahme');

    // Release page: legacy owner stays blocked for customers (B-II-b), adoption offered while values are pending.
    await page.goto(base + '/system/settings/tenant-releases?tenant=1');
    const customersRow = page.locator('tr:has(td[data-label="Bereich"]:has-text("Kundendaten"))');
    assert.match(await customersRow.innerText(), /Fehlt\s+Mandantenweg für alle Funktionen umgesetzt/, 'Legacy owner customer pages must stay on the previous views');
    assert.match(await customersRow.innerText(), /vollständig übernommen \([1-9]\d* fehlend oder abweichend\)/, 'Pending legacy values must be shown');
    await shot('02-freigaben-wenzel-vor-uebernahme');
    await Promise.all([page.waitForNavigation({waitUntil: 'load'}), customersRow.locator('a:has-text("Bestandswerte übernehmen")').click()]);
    assert.match(await page.locator('#tenant-release-confirm').innerText(), /Bestandswerte übernehmen – Wenzel[\s\S]*Zahlungsdaten bleiben unverändert/, 'Confirmation with impact');
    await shot('03-bestandswerte-bestaetigung');
    await page.fill('#wc-reason', 'Lokaler Test Übernahme Bestandswerte');
    await Promise.all([page.waitForURL(/saved=1/), page.locator('#tenant-release-confirm button[type="submit"]').click()]);
    assert.match(await customersRow.innerText(), /Erfüllt\s+Mandantenwerte der Bestandskunden vollständig übernommen \(0 fehlend oder abweichend\)/, 'Adoption complete');
    assert.equal(await customersRow.locator('a:has-text("Bestandswerte übernehmen")').count(), 0, 'Button hidden when nothing is pending');
    assert.match(await page.locator('main').innerText(), /Kundendaten Bestandswerte übernommen · Lokaler Test Übernahme Bestandswerte/, 'Adoption in history');
    assert.equal(sql("SELECT COUNT(*) FROM customers c LEFT JOIN customer_tenant_relations r ON r.tenant_id=1 AND r.customer_id=c.id WHERE r.customer_id IS NULL OR NOT (BINARY CONCAT(r.general_info) <=> BINARY CONCAT(c.general_info))"), '0', 'All legacy values adopted');
    assert.equal(sql("SELECT is_released FROM tenant_area_releases WHERE tenant_id=1 AND area='customers'") || '0', '0', 'Adoption must not release customers for Wenzel');
    await shot('04-freigaben-wenzel-nach-uebernahme');
    await page.setViewportSize({width: 390, height: 844});
    await page.goto(base + '/system/settings/tenant-releases?tenant=1');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'No horizontal overflow on mobile');
    await shot('05-freigaben-wenzel-mobil');
    await page.setViewportSize({width: 1440, height: 900});

    // Wenzel display unchanged by the adoption.
    const after = await detailText();
    assert.ok(before.length > 200, 'Reference detail must contain content');
    const changed = after.split('\n').filter((line, i) => line !== before.split('\n')[i]);
    assert.equal(after, before, 'Wenzel customer detail must be identical after the adoption; first differing lines: ' + JSON.stringify(changed.slice(0, 5)));
    await shot('06-wenzel-kundendetail-nach-uebernahme');
    console.log('PASS: legacy save mirrors in the same transaction without payment conflict; legacy owner customers stay blocked (B-II-b); adoption via release page with confirmation, audit and complete check; mobile without overflow; Wenzel customer detail identical before/after adoption.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
