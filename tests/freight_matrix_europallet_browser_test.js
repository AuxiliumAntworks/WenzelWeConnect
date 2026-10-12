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
                return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php',[path.join(__dirname,'support/freight_matrix_europallet_preview.php'),url.searchParams.get('mode') || ''])});
            }
            const file = path.join(__dirname,'../public',url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
        });
        for (const width of [1440,390]) {
            await page.setViewportSize({width,height:1000});
            await page.goto('http://matrix.test/preview');
            const headings = await page.locator('thead th').allTextContents();
            assert.deepEqual(headings.slice(5), Array.from({length:6},(_,i)=>'Zone '+(i+1)));
            assert.equal(await page.locator('tbody tr').count(),6);
            assert.match(await page.locator('tbody tr').nth(1).innerText(), /33,87 €/);
            assert.match(await page.locator('tbody tr').nth(2).innerText(), /84,55 €/);
            const image = await page.screenshot({fullPage:true});
            const output = process.env.MATRIX_VISUAL_DIR;
            if (output) { fs.mkdirSync(output,{recursive:true}); fs.writeFileSync(path.join(output,'preview-'+width+'.png'),image); }
            await page.goto('http://matrix.test/preview?mode=merged');
            assert.equal(await page.locator('tbody tr').count(), 6);
            // Markdown separator adds one physical source line in this fixture.
            await page.locator('tbody tr td:first-child .w-small').evaluateAll(elements => elements.forEach((element,index) => { element.textContent='Zeile '+(index+10); }));
            assert.deepEqual(await page.screenshot({fullPage:true}), image, 'Merged-cell import changes the preview');
            await page.goto('http://matrix.test/preview?mode=reference');
            assert.deepEqual(await page.screenshot({fullPage:true}), image, 'Normalized matrix differs visually from existing FP prices at width '+width);
            await page.locator('.w-matrix-scroll').evaluate(element => { element.scrollLeft = element.scrollWidth; });
            const zone6 = page.locator('thead th').last();
            const tableBox = await page.locator('.w-matrix-scroll').boundingBox();
            const lastBox = await zone6.boundingBox();
            assert.ok(lastBox.x >= tableBox.x && lastBox.x + lastBox.width <= tableBox.x + tableBox.width + 2, 'Last zone is unreachable');
            if (output) { await page.screenshot({path:path.join(output,'preview-last-zone-'+width+'.png'),fullPage:true}); }
            await page.goto('http://matrix.test/preview?mode=1100');
            assert.equal(await page.locator('tbody tr').count(), 6);
            assert.match(await page.locator('tbody tr').nth(1).innerText(), /35,83 €/);
            assert.match(await page.locator('tbody tr').nth(5).innerText(), /73,09 €/);
            assert.match(await page.locator('body').innerText(), /1100 kg pro Palette/);
            const shiftedImage = await page.screenshot({fullPage:true});
            if (output) { fs.writeFileSync(path.join(output,'preview-1100-'+width+'.png'),shiftedImage); }
            await page.goto('http://matrix.test/preview?mode=1100-reference');
            assert.deepEqual(await page.screenshot({fullPage:true}), shiftedImage, '1100 kg prices differ from existing FP rendering');
            await page.locator('.w-matrix-scroll').evaluate(element => { element.scrollLeft = element.scrollWidth; });
            if (output) { await page.screenshot({path:path.join(output,'preview-1100-last-zone-'+width+'.png'),fullPage:true}); }

        }
        assert.deepEqual(errors,[]);
        console.log('Matrix preview: Desktop/mobile orientation and pixel-identical established FP rendering passed.');
    } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exit(1);});
