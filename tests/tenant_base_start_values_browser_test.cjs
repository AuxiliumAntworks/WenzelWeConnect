// Konzept Grundmandant, Paket GM-2 (26.11.2026): "Mandantenfreigaben" shows the start values of the base tenant (heading,
// four components, confirmation text without mail/design), desktop and mobile, no horizontal overflow.
// Aufruf: WECONNECT_BASE=http://wc-gm1.local.invalid WECONNECT_PORT=8097 WECONNECT_ACCESS=<ACCESS.txt> [WECONNECT_SHOTS=<dir>] node tests/tenant_base_start_values_browser_test.cjs
// Nur gegen eine isolierte synthetische Webinstanz mit Migration 552 ausführen (Sysadmin local-admin, Mandant WeCombi = 3).
const assert = require('assert');
const fs = require('fs');
const {chromium} = require('playwright');

const base = process.env.WECONNECT_BASE || 'http://wc-gm1.local.invalid';
const password = fs.readFileSync(process.env.WECONNECT_ACCESS, 'utf8').match(/^Passwort: (.+)$/m)[1];
const shots = process.env.WECONNECT_SHOTS || '';

(async () => {
    const host = new URL(base).hostname;
    const port = process.env.WECONNECT_PORT || '';
    const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined,
        args: port ? ['--host-resolver-rules=MAP ' + host + ' 127.0.0.1:' + port] : []});
    try {
        for (const [device, viewport] of [['desktop', {width: 1440, height: 900}], ['mobile', {width: 390, height: 844}]]) {
            const context = await browser.newContext({viewport, deviceScaleFactor: 1});
            const page = await context.newPage();
            await page.goto(base + '/system/login/');
            await page.fill('input[name="login"]', 'local-admin');
            await page.fill('input[name="password"]', password);
            await Promise.all([page.waitForNavigation(), page.locator('form:has(input[name="password"]) button').first().click()]);
            page.on('pageerror', error => { throw error; });
            const response = await page.goto(base + '/system/settings/tenant-releases?tenant=3');
            assert.strictEqual(response.status(), 200, device + ': releases page HTTP ' + response.status());
            const section = page.locator('section.wc-section', {has: page.locator('h2', {hasText: 'Startwerte vom Grundmandanten'})});
            assert.strictEqual(await section.count(), 1, device + ': start value section of the base tenant');
            const labels = (await section.locator('tbody td[data-label="Bestandteil"]').allInnerTexts()).map(t => t.trim());
            assert.deepStrictEqual(labels, ['Angebotsvorlagen', 'Textvorlagen', 'Lagerlogistik', 'KV-Einleitung'], device + ': components ' + JSON.stringify(labels));
            assert.strictEqual(await page.locator('main', {hasText: 'Startwerte von Wenzel'}).count(), 0, device + ': no "Startwerte von Wenzel"');
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
            assert.ok(overflow <= 1, device + ': horizontal overflow ' + overflow + 'px');
            if (shots) await section.screenshot({path: shots + '/' + device + '-startwerte-grundmandant.png'});
            const apply = section.locator('a', {hasText: 'Startwerte übernehmen'});
            if (await apply.count()) {
                await apply.first().click();
                await page.waitForLoadState('load');
                const text = await page.locator('#tenant-release-confirm').innerText();
                assert.ok(text.includes('vom Grundmandanten') && text.includes('Mailvorlagen und PDF-Design werden vom Grundwert geerbt'), device + ': confirmation text');
                if (shots) await page.locator('#tenant-release-confirm').screenshot({path: shots + '/' + device + '-startwerte-bestaetigung.png'});
            }
            await context.close();
        }
        console.log('tenant_base_start_values_browser_test: OK');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
