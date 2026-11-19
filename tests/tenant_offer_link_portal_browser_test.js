'use strict';
// Decision V4/V2 (05.11.2026): a customer link of a further tenant opens the existing customer portal with the
// tenant's design; the customer can download the bound PDF and accept. Local synthetic web instance only; the
// tenant domain is mapped to the local server. Requires TENANT_OFFER_READS=1 and TENANT_PUBLIC_OFFER_LINKS=1 there.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const runtime = '/private/tmp/weconnect-web-' + process.getuid();
const evidence = process.env.EVIDENCE_DIR || '';
// Synthetic exclusive test domain of Global Mind (fixture); the real domain is locked data-driven via TenantDomain::enforceWorkspaceLock.
const host = 'kunden.globalmind.test';
const base = 'http://' + host;
const env = fs.readFileSync(runtime + '/site/.env', 'utf8');
const database = env.match(/^DB_DATABASE=(.+)$/m)[1].replace(/"/g, '');
const sql = query => execFileSync('/opt/homebrew/opt/mariadb@10.11/bin/mariadb', ['--no-defaults', '--protocol=socket',
  '--socket=/private/tmp/weconnect-mariadb-' + process.getuid() + '/mysql.sock', '--user=' + os.userInfo().username,
  '--batch', '--raw', '--skip-column-names', database, '-e', query], {encoding: 'utf8'}).trim();
const fixture = (...args) => execFileSync('php', ['-d', 'pdo_mysql.default_socket=/private/tmp/weconnect-mariadb-' + process.getuid() + '/mysql.sock', path.join(__dirname, 'support/tenant_offer_link_portal_fixture.php'), ...args], {encoding: 'utf8'});

(async () => {
  assert.equal(fs.readFileSync(runtime + '/instance-marker', 'utf8').trim(), 'weconnect-local-web-synthetic-only-v1');
  assert.match(env, /^TENANT_PUBLIC_OFFER_LINKS=1$/m, 'Local customer links must be enabled');
  const offer = Number(sql("SELECT o.id FROM offers o JOIN app_tenants t ON t.id=o.tenant_id WHERE t.code='globalmind' AND o.status='approved' ORDER BY o.id LIMIT 1"));
  assert.ok(offer > 0, 'Approved offer of Global Mind missing');
  const link = JSON.parse(fixture('create', String(offer)));
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined,
    args: ['--host-resolver-rules=MAP ' + host + ' 127.0.0.1:8088']});
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 900}});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const shot = async name => { if (evidence) await page.screenshot({path: path.join(evidence, name + '.png'), fullPage: true, timeout: 90000}); };
    const publicUrl = base + '/angebot?link=' + link.link + '#token=' + link.token;

    // The same link on another tenant's host is refused.
    const foreign = await browser.newPage();
    await foreign.goto('http://127.0.0.1:8088/angebot?link=' + link.link + '#token=' + link.token);
    await foreign.locator('[data-public-offer-error="1"]').waitFor({timeout: 30000});
    await foreign.close();

    await page.goto(publicUrl, {timeout: 120000});
    await page.locator('.w-public-action-card').waitFor({timeout: 60000});
    assert.equal(new URL(page.url()).hash, '', 'Token remained in the address bar');
    const text = await page.locator('body').innerText();
    // Decision V5: own design label of the tenant, otherwise its name; never the legacy owner's label/links/logo.
    const label = sql("SELECT COALESCE(NULLIF(TRIM(JSON_UNQUOTE(JSON_EXTRACT(p.values_json,'$.customer_portal_footer_label'))),''),t.name) FROM app_tenants t LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.code='globalmind'");
    assert.ok(label && label !== 'NULL', 'Tenant label missing');
    assert.doesNotMatch(await page.content(), /wenzel-logistics\.com|alt="Wenzel/i, 'Legacy owner link or logo shown to a further tenant');
    assert.match(await page.locator('footer.w-public-footer').innerText(), new RegExp(label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')), 'Footer label missing');
    assert.match(text, new RegExp(label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ' Kundenbereich', 'i'), 'Tenant label missing in the portal header');
    assert.doesNotMatch(text, /Wenzel Logistics Kundenbereich/i, 'Wenzel header shown to a further tenant');
    assert.equal(await page.locator('textarea[name="reason"]').getAttribute('placeholder'), 'Ihre Nachricht an ' + label);
    assert.equal(await page.locator('form input[name="link"]').inputValue(), String(link.link));
    assert.equal(await page.locator('form input[name="token"]').count(), 0, 'Token field rendered for a customer link');
    // Download of the bound, approved document through the session grant.
    const href = await page.locator('a[href^="/angebot/download?link="]').first().getAttribute('href');
    // Fetched inside the page: the tenant test domain only resolves in the browser.
    const download = await page.evaluate(async url => { const r = await fetch(url, {credentials: 'same-origin'}); return {status: r.status, bytes: Array.from(new Uint8Array(await r.arrayBuffer()))}; }, href);
    assert.equal(download.status, 200);
    assert.equal(require('node:crypto').createHash('sha256').update(Buffer.from(download.bytes)).digest('hex'), link.sha256, 'Downloaded PDF differs from the bound document');
    await shot('01-portal-desktop');
    await page.setViewportSize({width: 390, height: 844});
    await page.reload();
    await page.locator('.w-public-action-card').waitFor();
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Horizontal scrolling on mobile');
    await shot('02-portal-mobil');
    await page.setViewportSize({width: 1440, height: 900});

    // Customer decision: accept.
    await Promise.all([page.waitForNavigation({waitUntil: 'load'}), page.locator('button[name="customer_action"][value="accepted"]').click()]);
    assert.match(page.url(), /[?&]link=\d+.*done=accepted|done=accepted.*link=\d+/, 'Decision redirect missing: ' + page.url());
    assert.match(await page.locator('body').innerText(), /Angebot angenommen/);
    assert.equal(sql(`SELECT CONCAT(status,'/',customer_response_status) FROM offers WHERE id=${offer}`), 'accepted/accepted', 'Offer not accepted');
    assert.equal(sql(`SELECT action_type FROM offer_customer_actions WHERE offer_id=${offer} ORDER BY id DESC LIMIT 1`), 'accepted');
    await shot('03-angenommen');
    assert.deepEqual(errors, [], 'JavaScript errors: ' + errors.join(' | '));
    console.log('tenant_offer_link_portal_browser_test OK (archive after acceptance: ' + sql(`SELECT COUNT(*) FROM offer_documents WHERE offer_id=${offer} AND archive_event='accepted'`) + ')');
  } finally {
    await browser.close();
    fixture('cleanup', String(link.link), String(offer), String(link.status));
  }
})().catch(error => { console.error(error); process.exit(1); });
