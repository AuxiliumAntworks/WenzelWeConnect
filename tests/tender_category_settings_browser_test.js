'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless: true});
    try {
        const page = await browser.newPage();
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/preview') return route.fulfill({contentType: 'text/html', body: execFileSync('php', [path.join(__dirname, 'support/tender_category_settings_page.php')])});
            const file = path.join(__dirname, '../public', url.pathname);
            return fs.existsSync(file) ? route.fulfill({path: file}) : route.abort();
        });
        for (const width of [1440, 1024, 768, 390, 320]) {
            await page.setViewportSize({width, height: 1000});
            await page.goto('http://categories.test/preview');
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `Overflow at ${width}`);
            const first = page.locator('tbody tr').first();
            await first.getByRole('textbox').fill('Europäische Jahresverträge & Sonderprojekte mit sehr langer Bezeichnung');
            await first.getByRole('spinbutton').fill('27');
            await first.getByRole('checkbox').uncheck();
            const values = await first.locator('form').evaluate(form => Object.fromEntries(new FormData(form)));
            assert.equal(values.sort_order, '27');
            assert.equal(values.is_active, undefined);
            assert(values.code && values._csrf);
            assert(values.name.startsWith('Europäische Jahresverträge'));
            const button = first.getByRole('button');
            assert(await button.evaluate(el => el.form === el.closest('tr').querySelector('form')), 'Save belongs to its row');
            for (const element of await first.locator('input:not([type=hidden]), button').all()) {
                const box = await element.boundingBox();
                assert(box && box.x >= 0 && box.x + box.width <= width + 1, `Control outside viewport at ${width}`);
            }
            await page.screenshot({path: `/tmp/weconnect-tender-categories-${width}.png`, fullPage: true});
        }
        console.log('Tender category browser: responsive layout and isolated row submissions passed at five widths.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
