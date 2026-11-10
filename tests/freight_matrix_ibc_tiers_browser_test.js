// Nutzerentscheidung 09.11.2026: preview of the IBC tier matrix (FP = unit prices) on desktop and mobile.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/preview') {
                return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php',[path.join(__dirname,'support/freight_matrix_ibc_tiers_preview.php'),url.searchParams.get('basis') || 'FP'])});
            }
            const file = path.join(__dirname,'../public',url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
        });
        for (const width of [1440,390]) {
            await page.setViewportSize({width,height:900});
            await page.goto('http://matrix.test/preview?basis=FP');
            assert.match(await page.locator('.w-card-subtitle').first().innerText(), /Palettenpreise bleiben Palettenpreise/);
            const rows = await page.locator('tbody tr').allInnerTexts();
            assert.equal(rows.length, 4);
            ['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'].forEach((label,i) => assert.match(rows[i], new RegExp('^'+label)));
            assert.match(rows[1], /35,50 €/); assert.match(rows[3], /80,55 €/);
            const headings = await page.locator('thead').innerText();
            assert.match(headings, /Untersteiermark/i); assert.match(headings, /Rest Österreich/i);
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            assert.ok(overflow <= 0, 'Horizontal page overflow at '+width+': '+overflow);
            const output = process.env.MATRIX_VISUAL_DIR;
            if (output) { fs.mkdirSync(output,{recursive:true}); fs.writeFileSync(path.join(output,'vorschau-fp-'+width+'.png'), await page.screenshot({fullPage:true})); }
            await page.goto('http://matrix.test/preview?basis=VP');
            assert.match(await page.locator('.w-card-subtitle').first().innerText(), /Gesamtpreise je Sendung und Palettenstaffel/);
        }
        assert.deepEqual(errors, []);
        console.log('IBC tier preview: FP/VP subtitle, 4 tiers, prices, region headings and no page overflow at 1440/390 passed');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
