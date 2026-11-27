// Nutzerentscheidung 26.11.2026: WeMail is a basic function in every tenant. In the WeCombi workspace the main menu lists
// WeMail and /mail opens (without a connected mailbox the existing connect state is shown); the global price maintenance
// is gone from the settings overview and the block library. Desktop and mobile, no horizontal overflow.
// Aufruf: WECONNECT_BASE=http://wc-gm1.local.invalid WECONNECT_PORT=8097 WECONNECT_ACCESS=<ACCESS.txt> [WECONNECT_SHOTS=<dir>] node tests/tenant_wemail_browser_test.cjs
// Nur gegen eine isolierte synthetische Webinstanz ausführen (Sysadmin local-admin, Mandant WeCombi).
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
            for (const tenant of ['WeCombi', 'Wenzel']) {
                await switchTenant(page, tenant);
                await page.goto(base + '/system/settings/offers');
                assert.ok(await page.locator('a[href="/mail"]').count() > 0, device + ' ' + tenant + ': WeMail in the navigation');
                assert.strictEqual(await page.locator('a[href="/system/settings/price-adjustments"]').count(), 0, device + ' ' + tenant + ': no price maintenance entry');
                const mail = await page.goto(base + '/mail');
                assert.strictEqual(mail.status(), 200, device + ' ' + tenant + ' WeMail: HTTP ' + mail.status());
                await noOverflow(page, device + ' ' + tenant + ' WeMail'); await shot(page, device + '-' + tenant.toLowerCase() + '-wemail');
                const removed = await page.goto(base + '/system/settings/price-adjustments');
                assert.strictEqual(removed.status(), 404, device + ' ' + tenant + ': price maintenance page removed (HTTP ' + removed.status() + ')');
                await page.goto(base + '/system/settings/blocks');
                assert.strictEqual(await page.locator('main :text("Preiswartung")').count(), 0, device + ' ' + tenant + ': no price maintenance button');
            }
            await context.close();
        }
        console.log('tenant_wemail_browser_test: OK');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
