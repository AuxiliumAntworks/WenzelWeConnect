// Paket C-II-d d2 (decision D7, 25.11.2026): in the tenant offer list the buttons "Auswertung" and "Angebote nach Typ" appear like
// in the Wenzel list; the status analysis opens in the tenant workspace. Desktop and mobile, no horizontal overflow.
// Aufruf: WECONNECT_BASE=http://wc-gm1.local.invalid WECONNECT_PORT=8097 WECONNECT_ACCESS=<ACCESS.txt> [WECONNECT_SHOTS=<dir>] node tests/tenant_offer_c2d_rest_browser_test.cjs
// Nur gegen eine isolierte synthetische Webinstanz ausführen (Sysadmin local-admin, Mandant WeCombi mit Angebotsfreigabe).
const assert = require('assert');
const fs = require('fs');
const {chromium} = require('playwright');

const base = process.env.WECONNECT_BASE || 'http://wc-gm1.local.invalid';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const shots = process.env.WECONNECT_SHOTS || '';

async function login(browser, viewport) {
    const context = await browser.newContext({viewport, deviceScaleFactor: 1});
    const page = await context.newPage();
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
    const form = page.locator('form[data-tenant-switch-form]').filter({has: page.locator('button', {hasText: name})}).first();
    if (await form.count() && !(await form.locator('button').isDisabled())) {
        await Promise.all([page.waitForNavigation({waitUntil: 'load'}), form.evaluate(f => f.submit())]);
    }
    await page.goto(base + '/system/settings/offers');
}
async function noOverflow(page, label) {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    assert.ok(overflow <= 1, label + ': horizontal overflow ' + overflow + 'px');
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
            await switchTenant(page, 'WeCombi');
            assert.strictEqual(await page.locator('.wc-tenant-switch').first().getAttribute('data-tenant-workspace'), '3', device + ': WeCombi workspace');
            const list = await page.goto(base + '/system/offers');
            assert.strictEqual(list.status(), 200, device + ' WeCombi offer list: HTTP ' + list.status());
            for (const [href, text] of [['/system/offers/analysis', 'Auswertung'], ['/system/offers/statistik', 'Angebote nach Typ']]) {
                const link = page.locator('main a[href="' + href + '"]');
                assert.strictEqual(await link.count(), 1, device + ' WeCombi list: button ' + text);
                assert.ok((await link.textContent()).includes(text), device + ' WeCombi list: label ' + text);
            }
            await noOverflow(page, device + ' WeCombi list'); await shot(page, device + '-wecombi-offer-list');
            const analysis = await page.goto(base + '/system/offers/analysis');
            assert.strictEqual(analysis.status(), 200, device + ' WeCombi analysis: HTTP ' + analysis.status());
            assert.ok(await page.locator('form select[name="sales_contact_id"], form [name="sales_contact_id"]').count() > 0, device + ' WeCombi analysis: sales filter shown');
            await noOverflow(page, device + ' WeCombi analysis'); await shot(page, device + '-wecombi-analysis');
            const statistics = await page.goto(base + '/system/offers/statistik');
            assert.strictEqual(statistics.status(), 200, device + ' WeCombi statistics: HTTP ' + statistics.status());
            await context.close();
        }
        console.log('tenant_offer_c2d_rest_browser_test: OK');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
