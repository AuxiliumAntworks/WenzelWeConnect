'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true});
    try {
        const page = await browser.newPage();
        await page.route('**/*', route => route.fulfill({contentType:'text/html',body:`<form data-design-dirty>
          <div class="tenant-design-field"><div class="wc-field"><input name="values[color_primary]" value="#123456"></div><input type="checkbox" name="own[]" value="color_primary"></div>
          <div class="tenant-design-field"><input name="logo" type="file"><input type="checkbox" name="remove_logo"><input type="checkbox" name="own[]" value="logo"></div>
          <button type="button" data-design-inherit>Reset</button><button type="submit">Preview</button>
        </form><a href="/next">Other tenant</a><script>${fs.readFileSync('public/assets/admin/tenant-design.js','utf8')}</script>`}));
        await page.goto('http://design.test/');
        await page.locator('[name="values[color_primary]"]').fill('#112233');
        assert.equal(await page.locator('[name="own[]"][value="color_primary"]').isChecked(),true);
        let warning=false;
        page.once('dialog',async dialog=>{warning=true;await dialog.dismiss();});
        await page.locator('a').click({noWaitAfter:true});
        await page.waitForTimeout(150);
        assert.equal(warning,true,'Unsaved changes did not warn');
        await page.locator('[name="remove_logo"]').check();
        await page.locator('[data-design-inherit]').click();
        assert.equal(await page.locator('[name="own[]"][value="color_primary"]').isChecked(),false);
        assert.equal(await page.locator('[name="remove_logo"]').isChecked(),false);
        console.log('Tenant design browser: automatic own-value selection, unsaved navigation warning and inheritance reset passed.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
