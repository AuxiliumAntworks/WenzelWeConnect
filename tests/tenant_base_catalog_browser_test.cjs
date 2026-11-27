// Konzept Grundmandant, Paket GM-1 (25.11.2026): shared catalogue pages show the notice (GM1-E2) for the legacy owner and
// in a further tenant workspace with released areas (GM1-E1/E4), desktop and mobile; tenant pages show no notice.
// Aufruf: WECONNECT_BASE=http://wc-gm1.local.invalid WECONNECT_PORT=8097 WECONNECT_ACCESS=<ACCESS.txt> [WECONNECT_SHOTS=<dir>] node tests/tenant_base_catalog_browser_test.cjs
// Nur gegen eine isolierte synthetische Webinstanz ausführen (Sysadmin local-admin, Mandant WeCombi mit Freigaben).
const assert = require('assert');
const fs = require('fs');
const {chromium} = require('playwright');

const base = process.env.WECONNECT_BASE || 'http://wc-gm1.local.invalid';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const shots = process.env.WECONNECT_SHOTS || '';
const notice = 'Gemeinsamer Katalog – Änderungen gelten für alle Mandanten.';
const catalogPages = ['/system/settings/tariff-countries', '/system/settings/blocks', '/system/settings/offer-statuses',
    '/system/settings/services', '/system/settings/tender-statuses', '/system/settings/customer-types', '/system/offers/svs-insurance'];

async function login(browser, viewport) {
    const context = await browser.newContext({viewport, deviceScaleFactor: 1});
    const page = await context.newPage();
    // Login through the form: a mapped test domain (--host-resolver-rules) only applies to browser navigation.
    await page.goto(base + '/system/login/');
    await page.fill('input[name="login"]', 'local-admin');
    await page.fill('input[name="password"]', password);
    await Promise.all([page.waitForNavigation(), page.locator('form:has(input[name="password"]) button').first().click()]);
    assert.ok(!page.url().includes('/system/login'), 'Login failed');
    page.on('pageerror', error => { throw error; });
    return {context, page};
}
async function switchTenant(page, name) {
    await page.goto(base + '/system/settings/offers');
    const switched = await page.evaluate(label => {
        const button = [...document.querySelectorAll('form[data-tenant-switch-form] button')].find(b => b.textContent.includes(label));
        if (!button || button.disabled) return false;
        button.closest('form').submit();
        return true;
    }, name);
    if (switched) await page.waitForLoadState('load');
}
async function check(page, path, expectNotice, label) {
    const response = await page.goto(base + path);
    assert.strictEqual(response.status(), 200, label + ' ' + path + ': HTTP ' + response.status());
    const text = await page.locator('main').innerText();
    assert.strictEqual(text.includes(notice), expectNotice, label + ' ' + path + ': notice ' + (expectNotice ? 'missing' : 'unexpected'));
    if (expectNotice) {
        const box = await page.locator('.w-base-catalog-notice').boundingBox();
        const header = await page.locator('main .wc-page-header').boundingBox();
        assert.ok(box && header && box.y >= header.y + header.height - 1, label + ' ' + path + ': notice below the page header');
    }
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    assert.ok(overflow <= 1, label + ' ' + path + ': horizontal overflow ' + overflow + 'px');
}
// One back action in the page header (no duplicate); price maintenance and contacts linked when open, else locked (D12).
// Contacts are linked for the legacy owner and locked in further tenants (D12). The global price maintenance button was
// removed with the page (Nutzerentscheidung 26.11.2026).
async function blocksHeader(page, label, expected) {
    await page.goto(base + '/system/settings/blocks');
    assert.strictEqual(await page.locator('main .wc-page-header a:has-text("Zurück zu den Einstellungen")').count(), 1, label + ': exactly one back action on the block page');
    assert.strictEqual(await page.locator('main :text("Preiswartung")').count(), 0, label + ': no price maintenance button');
    for (const [text, href] of [['Ansprechpartner', '/system/settings/contacts']]) {
        const open = expected[text];
        const links = await page.locator('main a[href="' + href + '"]').count();
        const locked = await page.locator('main button[disabled][title="Im aktuellen Mandanten noch nicht freigegeben"]:has-text("' + text + '")').count();
        assert.ok(open ? links > 0 && locked === 0 : links === 0 && locked === 1, label + ': ' + text + (open ? ' linked' : ' locked'));
    }
}
async function shot(page, name) { if (shots) await page.screenshot({path: shots + '/' + name + '.png', fullPage: false}); }

(async () => {
    const host = new URL(base).hostname;
    const port = process.env.WECONNECT_PORT || '';
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined,
        args: port ? ['--host-resolver-rules=MAP ' + host + ' 127.0.0.1:' + port] : []});
    try {
        for (const [device, viewport] of [['desktop', {width: 1440, height: 900}], ['mobile', {width: 390, height: 844}]]) {
            const {context, page} = await login(browser, viewport);
            await switchTenant(page, 'Wenzel');
            for (const path of catalogPages) await check(page, path, true, device + ' Wenzel');
            await check(page, '/system/settings/text-templates', false, device + ' Wenzel');
            await page.goto(base + '/system/settings/tariff-countries'); await shot(page, device + '-wenzel-tariff-countries');
            await blocksHeader(page, device + ' Wenzel', {Ansprechpartner: true});


            await switchTenant(page, 'WeCombi');
            const label = await page.locator('.wc-tenant-switch').getAttribute('data-tenant-workspace');
            assert.strictEqual(label, '3', device + ': workspace switched to WeCombi');
            for (const path of catalogPages) await check(page, path, true, device + ' WeCombi');
            await blocksHeader(page, device + ' WeCombi', {Ansprechpartner: false}); await shot(page, device + '-wecombi-blocks');
            for (const path of ['/system/settings/departments', '/system/settings/contact-roles']) {
                const closed = await page.goto(base + path);
                assert.strictEqual(closed.status(), 403, device + ' WeCombi: internal contact administration stays closed: ' + path);
            }
            await page.goto(base + '/system/settings/tariff-countries'); await shot(page, device + '-wecombi-tariff-countries');
            const leads = await page.goto(base + '/system/settings/lead-statuses');
            assert.strictEqual(leads.status(), 403, device + ' WeCombi: lead statuses stay closed without a leads release');
            await page.goto(base + '/system/settings/offers');
            for (const path of ['/system/settings/tariff-countries', '/system/settings/offer-statuses', '/system/settings/customer-types'])
                assert.ok(await page.locator('main a[href="' + path + '"]').count() > 0, device + ' WeCombi: settings overview lists ' + path);
            assert.strictEqual(await page.locator('main a[href="/system/settings/lead-statuses"]').count(), 0, device + ' WeCombi: no lead statuses in overview');
            await shot(page, device + '-wecombi-settings-overview');
            await switchTenant(page, 'Wenzel');
            await context.close();
        }
        console.log('tenant_base_catalog_browser_test: OK');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
