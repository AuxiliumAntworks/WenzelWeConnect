'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const context = await browser.newContext();
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/fixture') return route.fulfill({contentType: 'text/html', body: execFileSync('php', [path.join(__dirname, 'support/submenu_navigation_page.php')])});
            const file = path.join(__dirname, '../public', url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
        });
        const page = await context.newPage();
        for (const width of [1440, 390]) {
            await page.setViewportSize({width, height: 1000});
            await page.goto('http://settings.test/fixture');
            await page.waitForFunction(() => document.querySelector('.w-navbar-dropdown').classList.contains('uk-drop'));
            if (width < 1000) {
                await page.locator('.w-mobile-btn').click();
                await page.locator('#w-offcanvas').waitFor({state: 'visible'});
            }
            await page.locator('.wc-nav-settings > button').click();
            const container = page.locator(width > 1000 ? '#wc-settings-menu' : '#wc-mobile-nav-settings');
            const link = container.locator('a.w-submenu-link[href="/system/networks"]');
            await link.waitFor({state: 'visible'});
            await link.scrollIntoViewIfNeeded();
            const icon = link.locator('[uk-icon] > svg');
            assert.equal(await icon.count(), 1, 'Security icon must be rendered by the bundled UIkit, not an empty placeholder');
            const box = await icon.boundingBox();
            assert.ok(box && box.width > 0 && box.height > 0, 'Security icon has visible dimensions');
            assert.equal(await link.locator('[uk-icon]').getAttribute('uk-icon'), 'lock');
            await page.screenshot({animations: 'disabled', path: `/tmp/weconnect-settings-security-${width}.png`});
        }
        console.log('Settings security icon rendered on desktop and mobile.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
