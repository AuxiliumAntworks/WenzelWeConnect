'use strict';
// Nutzerentscheidungen 12.11.2026: Spalte „Hinweis“ der Angebotsmatrix nachträglich ergänzen.
// Echte Ansicht app/Views/offers/freight.php mit synthetischen Daten (tests/support/offer_freight_row_hint_page.php).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
(async () => {
    const executablePath = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined;
    const browser = await chromium.launch(executablePath ? {headless: true, executablePath} : {headless: true, channel: 'chrome'});
    const out = process.env.ROW_HINT_VISUAL_DIR;
    if (out) fs.mkdirSync(out, {recursive: true});
    let posts = 0;
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/matrix') {
                if (route.request().method() === 'POST') { posts++; return route.fulfill({contentType: 'text/html', body: '<p>gespeichert</p>'}); }
                const html = execFileSync('php', ['-r', '$_GET=json_decode($argv[2],true);require $argv[1];', path.join(__dirname, 'support/offer_freight_row_hint_page.php'), JSON.stringify(Object.fromEntries(url.searchParams))], {encoding: 'utf8'});
                assert.ok(!/Fatal error|Warning:|Notice:|Deprecated:/.test(html), html.slice(0, 400));
                return route.fulfill({contentType: 'text/html; charset=utf-8', body: html});
            }
            const file = path.join(root, 'public', url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
        });
        const shot = async name => out && page.screenshot({path: path.join(out, name + '.png'), fullPage: true});
        const visibleCols = () => page.locator('[data-matrix-hint-col]:visible').count();
        const fits = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
        for (const width of [1440, 800, 390]) {
            await page.setViewportSize({width, height: 1000});
            // Without hints: column hidden, button visible; header back action unchanged.
            await page.goto('http://hint.test/matrix?hint=none');
            assert.equal(await page.locator('header .wc-page-header__back').count(), 1);
            assert.match(await page.locator('script[src*="offer-freight-row-hint.js"]').getAttribute('src'), /\?v=[a-f0-9]{64}$/);
            assert.equal(await visibleCols(), 0);
            const add = page.getByRole('button', {name: 'Hinweisspalte hinzufügen'});
            assert.equal(await add.isVisible(), true);
            assert.ok((await add.boundingBox()).height >= 40);
            assert.ok(await fits(), 'page overflows at ' + width);
            await shot(`none-${width}`);
            await add.click();
            assert.equal(await add.isVisible(), false);
            assert.equal(await visibleCols(), 3, 'header + 2 rows');
            const first = page.locator('#matrix-row-hint-701');
            assert.equal(await first.evaluate(e => document.activeElement === e), true);
            assert.equal(await page.locator('th.w-matrix-col-hint').textContent(), 'Hinweis');
            // Column is right of the last zone.
            const header = await page.locator('#customerMatrixForm thead th').allTextContents();
            assert.equal(header.at(-1), 'Hinweis');
            assert.ok(await fits(), 'page overflows after adding at ' + width);
            await first.fill('1/4 LKW');
            await shot(`added-${width}`);
            // Client validation: markup blocks the save, marks + focuses the field, then clears.
            await page.locator('#matrix-row-hint-702').fill('<b>x</b>');
            const before = posts;
            await page.locator('button[value="save_offer_matrix"]').click();
            await page.waitForTimeout(150);
            assert.equal(posts, before, 'invalid hint was submitted');
            const bad = page.locator('#matrix-row-hint-702');
            assert.equal(await bad.getAttribute('aria-invalid'), 'true');
            assert.equal(await bad.getAttribute('aria-describedby'), 'matrix-row-hint-702-error');
            assert.equal(await bad.evaluate(e => document.activeElement === e), true);
            assert.match(await page.locator('#matrix-row-hint-702-error').textContent(), /unzulässige Zeichen/);
            const border = await bad.evaluate(e => getComputedStyle(e).borderTopColor);
            await shot(`invalid-${width}`);
            await bad.fill('Komplett LKW');
            assert.equal(await bad.getAttribute('aria-invalid'), null);
            assert.equal(await page.locator('#matrix-row-hint-702-error').isVisible(), false);
            assert.notEqual(await bad.evaluate(e => getComputedStyle(e).borderTopColor), border, 'red border not removed');
            // Row moves are not blocked by the hint check.
            await page.locator('#matrix-row-hint-702').fill('<b>x</b>');
            await page.locator('button[name="move_row_down"]').first().click();
            await page.waitForTimeout(150);
            assert.equal(posts, before + 1, 'row move blocked');

            // Saved hints: column shown, no button, long text wraps inside the scroll container.
            await page.goto('http://hint.test/matrix?hint=hints');
            assert.equal(await visibleCols(), 3);
            assert.equal(await page.getByRole('button', {name: 'Hinweisspalte hinzufügen'}).isVisible(), false);
            assert.match(await page.locator('#matrix-row-hint-701').inputValue(), /^1\/4 LKW/);
            assert.ok(await fits());
            await shot(`hints-${width}`);

            // Server error with restored draft: column shown, invalid field marked.
            await page.goto('http://hint.test/matrix?hint=error');
            assert.equal(await visibleCols(), 3);
            assert.equal(await page.locator('#matrix-row-hint-701').inputValue(), '<b>x</b>');
            assert.equal(await page.locator('#matrix-row-hint-701').getAttribute('aria-invalid'), 'true');
            assert.equal(await page.locator('#matrix-row-hint-702').inputValue(), 'ok');
            await shot(`error-${width}`);

            // Feature off (no migration 502): page identical to the unchanged view.
            await page.goto('http://hint.test/matrix?hint=off');
            assert.equal(await page.locator('[data-matrix-hint-col], [data-matrix-hint-add], script[src*="offer-freight-row-hint.js"]').count(), 0);
        }
        assert.deepEqual(errors, []);
        console.log('offer_freight_row_hint_browser_test: OK (1440/800/390, add, focus, validation, restore, off)');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
