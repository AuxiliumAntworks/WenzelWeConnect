'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
    const browser = await chromium.launch({headless:true, ...(process.env.PLAYWRIGHT_CHANNEL ? {channel:process.env.PLAYWRIGHT_CHANNEL} : {})});
    try {
        const page = await browser.newPage();
        let mode = '';
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/system/settings/mail-templates') {
                return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/mail_templates_page.php'),mode],{encoding:'utf8'})});
            }
            return route.fulfill({path:path.join(__dirname,'../public',url.pathname)});
        });
        for (const width of [1440,390]) {
            await page.setViewportSize({width,height:900});
            await page.goto('http://mail-templates.test/system/settings/mail-templates');
            assert.match(await page.getByRole('status').innerText(), /ausschließlich über das Newslettersystem/);
            assert.equal(await page.locator('[name^="lead_introduction_"]').count(),0);
            assert.equal(await page.locator('[name="lead_mail_external_body"]').count(),1);
            assert.equal(await page.getByRole('button',{name:'Vorlagen speichern'}).count(),2);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            await page.screenshot({path:'/private/tmp/mail-templates-'+width+'.png'});
            await page.getByRole('tab',{name:'Benutzer & Leads',exact:true}).click();
            await page.getByRole('heading',{name:'Benutzer & Leads',exact:true}).scrollIntoViewIfNeeded();
            await page.screenshot({path:'/private/tmp/mail-templates-fields-'+width+'.png'});
        }
        mode='error';
        await page.reload();
        assert.match(await page.getByRole('alert').innerText(), /<Test>/);
        assert.equal(await page.locator('[name^="lead_introduction_"]').count(),0);
        console.log('mail templates retirement browser test passed');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
