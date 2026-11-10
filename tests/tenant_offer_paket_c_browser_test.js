'use strict';
// Paket C-I end to end on the local synthetic web instance only: a further tenant creates an offer, inserts the template,
// saves all blocks and a freight matrix from a granted tariff set and opens the tenant PDF (decisions C1–C12).
// Preconditions: TENANT_OFFER_READS=1, a further tenant with base setup, offers released, own company, template and grants.
// Selects the further tenant by TENANT_CODE (default "globalmind"); no production data, no mail, no external calls.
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
const closed = 'Im aktuellen Mandanten noch nicht freigegeben';

(async () => {
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  assert.match(env, /^TENANT_OFFER_READS=1$/m, 'Offer mode must be enabled for this run');
  const code = process.env.TENANT_CODE || 'globalmind';
  const tenant = Number(sql(`SELECT id FROM app_tenants WHERE code='${code.replace(/[^a-z0-9_-]/g, '')}'`));
  assert.ok(tenant > 1, 'Further tenant missing');
  assert.equal(sql(`SELECT is_released FROM tenant_area_releases WHERE tenant_id=${tenant} AND area='offers'`), '1', 'Offers must be released for the tenant');
  const company = Number(sql(`SELECT MIN(resource_id) FROM tenant_offer_resources WHERE resource_kind='company' AND owner_tenant_id=${tenant}`));
  const customer = Number(sql(`SELECT MIN(customer_id) FROM customer_tenant_relations WHERE tenant_id=${tenant}`));
  const ownSet = Number(sql(`SELECT MIN(g.resource_id) FROM tenant_offer_resource_grants g WHERE g.resource_kind='tariff' AND g.tenant_id=${tenant}`) || sql(`SELECT MIN(resource_id) FROM tenant_offer_resources WHERE resource_kind='tariff' AND owner_tenant_id=${tenant}`));
  const foreignSet = Number(sql(`SELECT MIN(r.resource_id) FROM tenant_offer_resources r WHERE r.resource_kind='tariff' AND r.owner_tenant_id<>${tenant} AND NOT EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind='tariff' AND g.resource_id=r.resource_id AND g.tenant_id=${tenant})`));
  const foreignOffer = Number(sql(`SELECT MIN(id) FROM offers WHERE tenant_id IS NULL OR tenant_id<>${tenant}`));
  const foreignBlock = Number(sql(`SELECT COALESCE(MIN(id),1) FROM offer_block_instances WHERE offer_id=${foreignOffer}`));
  for (const [name, value] of Object.entries({company, customer, ownSet, foreignSet, foreignOffer})) assert.ok(value > 0, 'Fixture missing: ' + name);

  const password = fs.readFileSync(runtime + '/ACCESS.txt', 'utf8').match(/^Passwort: (.+)$/m)[1];
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 900}});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('dialog', dialog => dialog.accept());
    const shot = async name => { if (evidence) await page.screenshot({path: path.join(evidence, name + '.png'), fullPage: true, timeout: 90000}); };
    const submit = async locator => Promise.all([page.waitForNavigation({waitUntil: 'load', timeout: 60000}), locator.evaluate(form => form.requestSubmit())]).then(([response]) => response);
    const login = await page.request.get(base + '/system/login/');
    const csrf = (await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    await page.request.post(base + '/system/login/', {form: {_csrf: csrf, login: 'local-admin', password}});
    await page.goto(base + '/system/tenant-home');
    const tenantName = sql(`SELECT name FROM app_tenants WHERE id=${tenant}`);
    const switcher = page.locator('form[data-tenant-switch-form]').filter({has: page.locator('button', {hasText: tenantName})}).first();
    assert.ok(await switcher.count(), 'Workspace switch for the tenant missing');
    if (!(await switcher.locator('button').isDisabled())) await submit(switcher);
    assert.ok(await page.locator('form[data-tenant-switch-form] button', {hasText: tenantName}).first().isDisabled(), 'Tenant workspace must be active');

    // 1. Create: only the tenant's company is offered; the offer belongs to the tenant.
    await page.goto(`${base}/system/offers/create?customer_id=${customer}`, {timeout: 120000});
    // Fixed tenant assignment (09.11.2026): a single permitted company is sent as a hidden field instead of a select.
    const companies = await page.locator('[name="offer_company_id"]').evaluateAll(fields => fields.flatMap(f => f.tagName === 'SELECT' ? [...f.options].map(o => o.value) : [f.value]).filter(Boolean));
    assert.deepEqual(companies.map(Number), [company], 'Only the tenant company may be offered');
    const title = 'C-I Ablauftest ' + Date.now();
    await page.evaluate(([companyId, offerTitle]) => {
      const form = document.querySelector('[name="offer_company_id"]').form;
      const set = (name, value) => { const field = form.querySelector(`[name="${name}"]`); if (!field) return; field.value = value; field.dispatchEvent(new Event('change', {bubbles: true})); };
      set('offer_company_id', String(companyId)); set('title', offerTitle);
      const template = form.querySelector('[name="template_id"]'); const choice = template && [...template.options].find(o => o.value); if (choice) set('template_id', choice.value);
      const processor = form.querySelector('[name="wenzel_contacts[processor][]"]'); if (processor) processor.checked = true;
    }, [company, title]);
    // Customer contact through the shared live search (only contacts of the tenant's customer are offered).
    const contactName = sql(`SELECT last_name FROM customer_contacts WHERE customer_id=${customer} AND COALESCE(last_name,'')<>'' ORDER BY id LIMIT 1`);
    assert.ok(contactName, 'Customer contact fixture missing');
    await page.fill('#offer-contact-search', contactName);
    const hit = page.locator('#offer-contact-results [role="option"]').first();
    await hit.waitFor({timeout: 15000});
    await hit.click();
    assert.notEqual(await page.locator('#offer-contact-select').inputValue(), '', 'Customer contact must be selected');
    const created = await submit(page.locator('form:has([name="offer_company_id"])'));
    assert.equal(created.status(), 200);
    const offer = Number(new URL(page.url()).searchParams.get('id') || sql(`SELECT id FROM offers WHERE title='${title}'`));
    assert.equal(sql(`SELECT tenant_id FROM offers WHERE id=${offer}`), String(tenant), 'Offer must belong to the tenant');

    // 2. Detail: full view, template insertion, not released functions shown disabled with lock.
    await page.goto(`${base}/system/offers/show?id=${offer}&tenant=${tenant}`, {timeout: 120000});
    const template = page.locator('form:has([name="template_id"])');
    if (!(await page.locator('a[href*="/system/offers/block-edit"]').count()) && await template.count()) await submit(template.first());
    await page.goto(`${base}/system/offers/show?id=${offer}&tenant=${tenant}`, {timeout: 120000});
    assert.ok(await page.locator('a[href*="/system/offers/block-edit"]').count() > 0, 'Template blocks must be inserted');
    assert.ok(await page.locator(`[title="${closed}"]`).count() > 0, 'Not released functions must be shown disabled');
    await shot('01-detail');

    // 3. Blocks: every form block saves through the existing editor; freight blocks use the freight page.
    const blocks = sql(`SELECT id,block_code FROM offer_block_instances WHERE offer_id=${offer} AND is_enabled=1 ORDER BY id`).split('\n').map(line => line.split('\t'));
    let saved = 0;
    for (const [id] of blocks) {
      const response = await page.goto(`${base}/system/offers/block-edit/?offer_id=${offer}&id=${id}`, {timeout: 120000});
      assert.equal(response.status(), 200, 'Block editor ' + id);
      const form = page.locator('#offerBlockEditForm');
      if (!(await form.count())) continue;
      const result = await submit(form);
      assert.equal(result.status(), 200, 'Block save ' + id);
      assert.match(page.url(), /saved=1/, 'Block saved ' + id);
      saved++;
    }
    assert.ok(saved > 0, 'No block form saved');

    // 4. Freight: granted set usable, foreign set refused, AI recognition open (Paket C-II-b1, decision W2).
    const freightBlock = Number(sql(`SELECT MIN(id) FROM offer_block_instances WHERE offer_id=${offer} AND is_enabled=1 AND block_code LIKE 'freight.%'`));
    if (freightBlock > 0) {
      const denied = await page.request.get(`${base}/system/offers/freight?offer_id=${offer}&block_instance_id=${freightBlock}&tariff_set_id=${foreignSet}`);
      assert.equal(denied.status(), 403, 'Foreign tariff set must be refused');
      await page.goto(`${base}/system/offers/freight?offer_id=${offer}&block_instance_id=${freightBlock}&tariff_set_id=${ownSet}`, {timeout: 120000});
      assert.ok(!(await page.locator('[name="freight_ai_action"][value="recognize"]').isDisabled()), 'AI recognition must be open');
      const insert = page.locator('form:has([name=action][value=insert_matrix])');
      if (await insert.count()) assert.equal((await submit(insert.first())).status(), 200, 'Insert matrix');
      const store = page.locator('form:has([name=action][value=save_offer_matrix])');
      if (await store.count()) assert.equal((await submit(store.first())).status(), 200, 'Save offer matrix');
      await shot('02-fracht');
    }

    // 5. PDF: tenant path, catalog-referenced transit time resolved like the existing PDF (decision C11).
    const pdf = await page.request.get(`${base}/system/offers/pdf?id=${offer}&tenant=${tenant}`, {timeout: 180000});
    const body = await pdf.body();
    assert.equal(pdf.status(), 200, 'Tenant PDF: ' + body.toString().slice(0, 200));
    const pdfFile = path.join(os.tmpdir(), `tenant-offer-paket-c-${process.pid}.pdf`);
    fs.writeFileSync(pdfFile, body);
    const text = execFileSync('pdftotext', [pdfFile, '-'], {encoding: 'utf8'});
    if (evidence) fs.copyFileSync(pdfFile, path.join(evidence, '03-angebot.pdf'));
    fs.unlinkSync(pdfFile);
    const transit = sql(`SELECT JSON_VALUE(data_json,'$.selected_service_id') FROM offer_block_instances WHERE offer_id=${offer} AND is_enabled=1 AND block_code LIKE '%transit_time%' LIMIT 1`);
    if (transit && transit !== 'NULL' && Number(transit) > 0) {
      const transitTitle = sql(`SELECT title FROM offer_service_options WHERE id=${Number(transit)}`);
      assert.ok(text.includes(transitTitle), 'Selected transit service missing in the tenant PDF: ' + transitTitle);
    }

    // 5b. Approval (decision C3): request with one approver, then decide on the existing tenant approval page.
    await page.goto(`${base}/system/offers/approval?id=${offer}&tenant=${tenant}`, {timeout: 120000});
    const request = page.locator('form[action*="/system/offers/approval/request"]').first();
    assert.ok(await request.count(), 'Approval request form missing');
    await request.locator('input[name="approver_contact_ids[]"]').first().check();
    await request.locator('select[name="approval_mode"]').selectOption({index: 0});
    assert.equal((await submit(request)).status(), 200, 'Approval request');
    assert.ok(Number(sql(`SELECT COUNT(*) FROM offer_approvals WHERE offer_id=${offer} AND status='pending'`)) > 0, 'Approval must be pending');
    await page.goto(`${base}/system/offers/approval?id=${offer}&tenant=${tenant}`, {timeout: 120000});
    const approve = page.locator('form[action*="/system/offers/approval/approve"]').first();
    assert.ok(await approve.count(), 'Approval decision form missing');
    assert.equal((await submit(approve)).status(), 200, 'Approval decision');
    // The local admin is an active global sysadmin: direct approval without faking the assigned approver's consent.
    assert.equal(sql(`SELECT status FROM offers WHERE id=${offer}`), 'approved', 'Offer must be approved');
    assert.equal(sql(`SELECT COUNT(*) FROM offer_approvals WHERE offer_id=${offer} AND status='approved'`), '0', 'No approver consent may be faked');
    await shot('03b-freigabe');

    // 6. Isolation: foreign offers and the freight page without offer are refused.
    assert.equal((await page.request.get(`${base}/system/offers/block-edit?offer_id=${foreignOffer}&id=${foreignBlock}`)).status(), 403, 'Foreign offer editor');
    assert.equal((await page.request.get(`${base}/system/offers/freight`)).status(), 403, 'Freight page without offer');

    // 7. Mobile: detail view without horizontal scrolling, back action in the shared header.
    await page.setViewportSize({width: 390, height: 844});
    await page.goto(`${base}/system/offers/show?id=${offer}&tenant=${tenant}`, {timeout: 120000});
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 0, 'Horizontal scrolling on mobile');
    await shot('04-detail-mobil');
    assert.deepEqual(errors, [], 'JavaScript errors: ' + errors.join(' | '));
    console.log(`tenant_offer_paket_c_browser_test OK (Angebot ${offer}, ${saved} Bausteine gespeichert)`);
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
