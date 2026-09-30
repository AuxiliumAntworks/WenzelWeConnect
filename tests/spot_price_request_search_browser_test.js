'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');

(async () => {
    const browser = await chromium.launch({headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/system/offers/price-requests/search-for-spot') {
                const html = execFileSync('php', ['tests/support/spot_price_request_search_page.php', url.search.slice(1)], {cwd: root, encoding: 'utf8'});
                return route.fulfill({contentType: 'text/html; charset=utf-8', body: html});
            }
            const file = path.join(root, 'public', url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
        });
        const url = 'http://spot-search.test/system/offers/price-requests/search-for-spot?offer_id=331&block_instance_id=4850&popup=1';
        const cards = page.locator('.w-spot-search-card:visible');
        for (const width of [1440, 390]) {
            await page.setViewportSize({width, height: 1000});
            await page.goto(url);
            assert.equal(await cards.count(), 3);
            assert.equal(await page.locator('#spotRequestSearchEmpty').isVisible(), false);
            assert.equal(await page.getByRole('button', {name: 'Nur dieses Unternehmen'}).getAttribute('aria-pressed'), 'true');
            await page.locator('#spotRequestLiveSearch').fill('Andere Anfrage');
            assert.equal(await cards.count(), 0);
            assert.equal(await page.locator('#spotRequestSearchEmpty').isVisible(), true);
            await Promise.all([page.waitForURL('**scope=all**'), page.getByRole('button', {name: 'In allen Preisanfragen suchen', exact: true}).click()]);
            assert.equal(await cards.count(), 1);
            assert.equal(await page.locator('#spotRequestLiveSearch').inputValue(), 'Andere Anfrage');
            assert.equal(new URL(page.url()).searchParams.get('block_instance_id'), '4850');
            assert.equal(new URL(page.url()).searchParams.get('popup'), '1');
            await page.locator('#spotRequestLiveSearch').fill('');
            assert.equal(await cards.count(), 6);
            await page.locator('#spotRequestLiveSearch').press('Enter');
            assert.equal(new URL(page.url()).searchParams.get('scope'), 'all');
            await Promise.all([page.waitForURL('**scope=company**'), page.getByRole('button', {name: 'Nur dieses Unternehmen'}).click()]);
            await page.locator('#spotRequestLiveSearch').fill('muller');
            assert.equal(await cards.count(), 3);
            assert.equal(await page.locator('#spotRequestSearchEmpty').isVisible(), false);
            const form = page.locator('form.w-spot-search-apply-form').first();
            assert.equal(await form.getAttribute('action'), '/system/offers/price-requests/apply-to-spot-block');
            const answer = form.locator('[name=response_user_id]');
            assert.equal(await answer.evaluate(el=>el.checkValidity()), false);
            await answer.selectOption('7');
            assert.match(await answer.locator('option:checked').textContent(), /850,00 EUR.*Gesamtpreis/);
            const submitted = await form.evaluate(el=>Object.fromEntries(new FormData(el)));
            assert.equal(submitted.response_user_id, '7');
            assert.equal(await form.locator('[name=offer_id]').inputValue(), '331');
            assert.equal(await form.locator('[name=block_instance_id]').inputValue(), '4850');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await page.screenshot({path: `/private/tmp/spot-price-request-search-${width}.png`, fullPage: true});
        }
        await page.goto(url.replace('331', '335'));
        assert.equal(await cards.count(), 0);
        assert.equal(await page.locator('#spotRequestSearchEmpty').isVisible(), true);
        await page.goto(url.replace('331', '334'));
        assert.equal(await page.getByRole('button', {name: 'Nur dieses Unternehmen'}).isDisabled(), true);
        assert.equal(await cards.count(), 6);
        assert.deepEqual(errors, []);
        console.log('Spot search browser tests passed: company/all, query persistence, empty/missing company, takeover target, desktop/mobile.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
