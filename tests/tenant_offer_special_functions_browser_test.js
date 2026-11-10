'use strict';
// Paket C-II-b1 (decisions W2–W4, 05.11.2026) on the local synthetic web instance only: a further tenant creates a
// customer contact from the offer, takes over logistics between its own offers, uses the AI endpoints only for its own
// offers and owns a tariff set imported in its offer. Foreign offers/customers are refused. Fixtures are created and
// removed by this test; no production data, no mail. AI is not called successfully (no key locally).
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
  const source = Number(sql(`SELECT MIN(o.id) FROM offers o WHERE o.tenant_id=${tenant} AND o.status='draft' AND o.hidden_at IS NULL AND EXISTS(SELECT 1 FROM offer_block_instances b WHERE b.offer_id=o.id AND b.is_enabled=1)`));
  const sourceCustomer = Number(sql(`SELECT customer_id FROM offers WHERE id=${source}`));
  const otherCustomer = Number(sql(`SELECT MIN(c.id) FROM customers c WHERE c.id<>${sourceCustomer} AND NOT EXISTS(SELECT 1 FROM customer_tenant_relations r WHERE r.customer_id=c.id AND r.tenant_id=${tenant} AND r.status IN ('archived','blocked'))`));
  const foreignOffer = Number(sql(`SELECT MIN(id) FROM offers WHERE tenant_id<>${tenant} AND hidden_at IS NULL`));
  const foreignBlock = Number(sql(`SELECT MIN(id) FROM offer_block_instances WHERE offer_id=${foreignOffer}`));
  const ownBlock = Number(sql(`SELECT MIN(id) FROM offer_block_instances WHERE offer_id=${source} AND is_enabled=1`));
  const freightBlock = Number(sql(`SELECT COALESCE(MIN(id),0) FROM offer_block_instances WHERE offer_id=${source} AND is_enabled=1 AND block_code LIKE 'freight.%'`));
  for (const [name, value] of Object.entries({tenant, source, otherCustomer, foreignOffer, foreignBlock, ownBlock})) assert.ok(value > 0, 'Fixture missing: ' + name);

  // Target fixture: editable draft of the same tenant for another customer; a foreign draft for that customer as well.
  const copy = (tenantId, title) => {
    sql(`INSERT INTO offers(tenant_id,customer_id,offer_company_id,offer_number,title,status,approval_status,offer_date,created_at,updated_at) SELECT ${tenantId},${otherCustomer},offer_company_id,CONCAT('T-',${tenantId},'-',UNIX_TIMESTAMP(NOW(6))*1000000),'${title}','draft','not_requested',CURDATE(),NOW(),NOW() FROM offers WHERE id=${source}`);
    return Number(sql(`SELECT MAX(id) FROM offers WHERE title='${title}'`));
  };
  const stamp = Date.now();
  const target = copy(tenant, 'C-II-b1 Ziel ' + stamp);
  const foreignTarget = copy(Number(sql(`SELECT tenant_id FROM offers WHERE id=${foreignOffer}`)), 'C-II-b1 Fremdziel ' + stamp);
  const contactsBefore = Number(sql('SELECT COALESCE(MAX(id),0) FROM customer_contacts'));
  const setsBefore = Number(sql('SELECT COALESCE(MAX(id),0) FROM freight_tariff_sets'));
  const relationStatus = sql(`SELECT COALESCE(MAX(status),'') FROM customer_tenant_relations WHERE customer_id=${sourceCustomer} AND tenant_id=${tenant}`);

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
    const tenantName = sql(`SELECT name FROM app_tenants WHERE id=${tenant}`);
    const switcher = page.locator('form[data-tenant-switch-form]').filter({has: page.locator('button', {hasText: tenantName})}).first();
    if (!(await switcher.locator('button').isDisabled())) await submit(switcher);
    const csrf = async () => page.evaluate(() => document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('[name="_csrf"]')?.value || '');

    // 1. Offer detail: released special functions are active (no lock); "Neuen Ansprechpartner anlegen" in the form.
    await page.goto(`${base}/system/offers/show?id=${source}&tenant=${tenant}`, {timeout: 120000});
    assert.ok(await page.locator('a[href^="/system/offers/reuse-logistics?source_id="]').count() > 0, 'Logistik übernehmen must be active');
    await shot('01-detail');
    await page.goto(`${base}/system/offers/edit?id=${source}&tenant=${tenant}`, {timeout: 120000});
    assert.ok(await page.locator('#offer-new-contact-button').count() === 1, 'Neuen Ansprechpartner anlegen must be active');

    // 2. Contact from the offer (W3): created in the shared customer master, tenant recorded in the audit.
    await page.goto(`${base}/system/offers/customer-contact/create?customer_id=${sourceCustomer}`, {timeout: 120000});
    const contactForm = page.locator('form[method="post"]').filter({has: page.locator('[name="last_name"]')}).first();
    await contactForm.locator('[name="salutation"]').selectOption('herr');
    await contactForm.locator('[name="last_name"]').fill('C2b-Test ' + stamp);
    await submit(contactForm);
    const contact = Number(sql(`SELECT COALESCE(MAX(id),0) FROM customer_contacts WHERE last_name='C2b-Test ${stamp}' AND customer_id=${sourceCustomer}`));
    assert.ok(contact > contactsBefore, 'Contact not created');
    const auditTenant = sql(`SELECT COALESCE(MAX(tenant_id),0) FROM customer_master_audit WHERE entity_id=${contact}`);
    assert.equal(Number(auditTenant), tenant, 'Contact creation must be recorded with the tenant');
    await shot('02-kontakt');
    // A customer blocked for the tenant is refused (page and save).
    if (relationStatus !== '') {
      sql(`UPDATE customer_tenant_relations SET status='blocked' WHERE customer_id=${sourceCustomer} AND tenant_id=${tenant}`);
      try {
        assert.equal((await page.request.get(`${base}/system/offers/customer-contact/create?customer_id=${sourceCustomer}`)).status(), 403, 'Blocked customer accepted');
      } finally {
        sql(`UPDATE customer_tenant_relations SET status='${relationStatus}' WHERE customer_id=${sourceCustomer} AND tenant_id=${tenant}`);
      }
    }
    assert.equal((await page.request.get(`${base}/system/offers/customer-contact/create?customer_id=999999999`)).status(), 403, 'Unknown customer accepted');

    // 3. Logistics reuse: own offers only; targets list only the tenant's editable offers.
    const targets = await (await page.request.get(`${base}/system/offers/reuse-logistics-targets?source_id=${source}&customer_id=${otherCustomer}`)).json();
    const ids = targets.items.map(item => item.id);
    assert.ok(ids.includes(target), 'Own target missing');
    assert.ok(!ids.includes(foreignTarget), 'Foreign target listed');
    assert.equal((await page.request.get(`${base}/system/offers/reuse-logistics?source_id=${foreignOffer}`)).status(), 403, 'Foreign source accepted');
    await page.goto(`${base}/system/offers/reuse-logistics?source_id=${source}`, {timeout: 120000});
    await shot('03-logistik');
    const token = await page.locator('form[method="post"] [name="_csrf"]').first().inputValue();
    const foreignImport = await page.request.post(`${base}/system/offers/reuse-logistics`, {form: {_csrf: token, source_id: String(source), customer_id: String(otherCustomer), target_offer_id: String(foreignTarget)}, maxRedirects: 0});
    assert.notEqual(foreignImport.status(), 302, 'Import into a foreign offer accepted');
    assert.equal(sql(`SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=${foreignTarget}`), '0', 'Foreign offer changed');
    const ownImport = await page.request.post(`${base}/system/offers/reuse-logistics`, {form: {_csrf: token, source_id: String(source), customer_id: String(otherCustomer), target_offer_id: String(target)}, maxRedirects: 0});
    assert.equal(ownImport.status(), 302, 'Own import failed: ' + (await ownImport.text()).slice(0, 300));
    assert.ok(Number(sql(`SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=${target}`)) > 0, 'Logistics not copied');

    // 4. AI endpoints (W2): foreign offer/block refused with 403; own offer passes the tenant check.
    for (const endpoint of ['address-ai/extract', 'loading-import/extract']) {
      const foreign = await page.request.post(`${base}/system/offers/${endpoint}`, {form: {_csrf: token, offer_id: String(foreignOffer), block_id: String(foreignBlock), text: 'Musterstraße 1, 1010 Wien'}});
      assert.equal(foreign.status(), 403, endpoint + ' foreign offer: ' + (await foreign.text()).slice(0, 200));
      const own = await page.request.post(`${base}/system/offers/${endpoint}`, {form: {_csrf: token, offer_id: String(source), block_id: String(ownBlock), text: 'Musterstraße 1, 1010 Wien'}});
      assert.notEqual(own.status(), 403, endpoint + ' own offer refused: ' + (await own.text()).slice(0, 200));
    }
    const signature = await page.request.post(`${base}/system/offers/customer-contact/signature-extract`, {form: {_csrf: token, text: 'Max Muster'}});
    assert.notEqual(signature.status(), 403, 'Signature recognition refused');

    // 5. Freight import (W4): the imported set belongs to the tenant.
    if (freightBlock > 0) {
      await page.goto(`${base}/system/offers/freight?offer_id=${source}&block_instance_id=${freightBlock}`, {timeout: 120000});
      assert.ok(!(await page.locator('[name="freight_ai_action"][value="recognize"]').isDisabled()), 'AI recognition must be open');
      // Direct import through the existing form fields (the client validation is covered by its own UI tests).
      const form = page.locator('form:has([name=excel_matrix_data])').first();
      const fields = await form.evaluate(f => Object.fromEntries(new FormData(f)));
      // Load unit code 'PAL' fits the enum tariff_basis (finding: other codes are truncated; local MariaDB runs strict).
      sql("INSERT IGNORE INTO freight_pallet_types(code,name,is_active,sort_order,created_at,updated_at) VALUES('PAL','C2b-Testpalette',1,999,NOW(),NOW())");
      const loadUnit = 'PAL';
      Object.assign(fields, {action: 'import_offer_excel_matrix', freight_type: 'piece_goods', matrix_import_price_basis: 'FP',
        freight_sender_country: 'AT', freight_sender_zip: '1010', freight_sender_city: 'Wien', freight_load_unit_code: loadUnit,
        freight_destination_country: 'AT', excel_matrix_data: 'AT\tZone 1\nPLZ\t7xxxx\n1 Palette\t99,24'});
      delete fields.freight_ai_action;
      const imported = await page.request.post(`${base}/system/offers/freight`, {form: fields, maxRedirects: 0});
      const location = imported.headers()['location'] || '';
      assert.equal(imported.status(), 302, 'Import failed: ' + (await imported.text()).slice(0, 300));
      await page.goto(base + location, {timeout: 120000});
      const set = Number(new URL(page.url()).searchParams.get('tariff_set_id') || 0);
      assert.ok(set > setsBefore, 'Import did not create a tariff set: ' + page.url() + ' ' + (await page.locator('body').innerText()).split('Excel-Import fehlgeschlagen')[1]?.slice(0, 400));
      assert.equal(Number(sql(`SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='tariff' AND resource_id=${set}`)), tenant, 'Imported set must belong to the tenant');
      await shot('04-fracht-import');
    }
    assert.deepEqual(errors, [], 'JavaScript errors: ' + errors.join(' | '));
    console.log('tenant_offer_special_functions_browser_test OK');
  } finally {
    await browser.close();
    // Cleanup of all fixtures of this run.
    sql(`DELETE FROM customer_contacts WHERE id>${contactsBefore} AND last_name='C2b-Test ${stamp}'`);
    sql("DELETE FROM freight_pallet_types WHERE code='PAL' AND name='C2b-Testpalette'");
    for (const offer of [target, foreignTarget]) {
      for (const table of ['offer_freight_matrix_cells', 'offer_freight_matrix_rows']) sql(`DELETE c FROM ${table} c JOIN offer_freight_matrices m ON m.id=c.offer_matrix_id WHERE m.offer_id=${offer}`);
      for (const table of ['offer_freight_price_adjustments', 'offer_freight_matrices', 'offer_freight_tariff_lines', 'offer_block_instances', 'offers']) sql(`DELETE FROM ${table} WHERE ${table === 'offers' ? 'id' : 'offer_id'}=${offer}`);
    }
    const newSets = sql(`SELECT GROUP_CONCAT(id) FROM freight_tariff_sets WHERE id>${setsBefore} AND matrix_key LIKE 'offer_import_%'`);
    if (newSets && newSets !== 'NULL') {
      for (const table of ['freight_tariff_prices', 'freight_tariff_price_rows', 'freight_tariff_zones']) sql(`DELETE FROM ${table} WHERE tariff_set_id IN (${newSets})`);
      sql(`DELETE FROM tenant_offer_resources WHERE resource_kind='tariff' AND resource_id IN (${newSets})`);
      sql(`DELETE FROM freight_tariff_sets WHERE id IN (${newSets})`);
    }
  }
})().catch(error => { console.error(error); process.exit(1); });
