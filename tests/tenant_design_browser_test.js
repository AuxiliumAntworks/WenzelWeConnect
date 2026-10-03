'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const page = await browser.newPage();
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.hostname !== 'design.test') return route.abort();
            if (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/vendor/')) {
                const file=path.join(__dirname,'../public',url.pathname);
                return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
            }
            return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',['-r','parse_str($argv[1], $_GET); require $argv[2];',url.search.slice(1),path.join(__dirname,'support/tenant_design_form_page.php')])});
        });
        for (const width of [1440,1024,390]) {
            await page.setViewportSize({width,height:1000});
            await page.goto('http://design.test/');
            assert.equal(await page.locator('.wc-tenant-switcher a').first().innerText(),'Grundwert');
            assert.ok(await page.locator('#design-color_main_action_light').isDisabled());
            const measurements=await page.locator('[data-design-field]').evaluateAll(fields=>fields.map(f=>{const e=f.querySelector('.wc-dropdown__trigger')||f.querySelector('[name^="values["],input[type="file"]');const r=e.getBoundingClientRect();return {right:r.right,top:r.top,height:r.height,fieldTop:f.getBoundingClientRect().top};}));
            for(const box of measurements) assert.ok(box.right<=width+1,`Clipped field at ${width}px`);
            if(width>=800) for(let i=0;i<measurements.length-1;i++) {
                const a=measurements[i],b=measurements[i+1];
                if(a.fieldTop===b.fieldTop) {assert.equal(a.top,b.top);assert.equal(a.height,b.height);}
            }
        }
        const source=page.locator('#own-color_primary'),value=page.locator('#design-color_primary');
        await value.fill('#112233');await source.uncheck();
        assert.equal(await value.inputValue(),'#82BC21');assert.ok(await value.isDisabled());
        await source.check();assert.equal(await value.inputValue(),'#112233');
        const font=page.locator('#own-font_family');
        const fontTrigger=page.locator('[data-design-field]').filter({has:font}).locator('.wc-dropdown__trigger');
        assert.ok(await fontTrigger.isDisabled());await font.check();await fontTrigger.click();
        await page.getByRole('option',{name:'Arial',exact:true}).click();await font.uncheck();
        assert.equal(await fontTrigger.innerText(),'Montserrat');assert.ok(await fontTrigger.isDisabled());
        await font.check();assert.equal(await fontTrigger.innerText(),'Arial');
        await page.locator('[data-design-inherit]').click();
        assert.equal(await page.locator('[name="own[]"]:checked').count(),0);
        assert.equal(await page.locator('[data-design-field] input:not([name="own[]"]):enabled,[data-design-field] select:enabled').count(),0);
        let warned=false;page.once('dialog',async dialog=>{warned=true;await dialog.dismiss();});
        await page.locator('.wc-tenant-switcher a').first().click({noWaitAfter:true});
        assert.ok(warned,'Unsaved changes warning missing');
        page.once('dialog',async dialog=>dialog.accept());await page.goto('http://design.test/?readonly=1');
        assert.equal(await page.locator('[data-design-field] input:enabled,[data-design-field] select:enabled,.wc-dropdown__trigger:enabled').count(),0);
        await page.goto('http://design.test/?base=1');
        assert.equal(await page.locator('[name="own[]"]').count(),0);
        assert.ok(await page.locator('#design-pdf_header_text').isEnabled());
        console.log('Tenant design: inheritance, own draft restoration, disabled dropdowns, read-only/base forms, widths and aligned fields passed.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
