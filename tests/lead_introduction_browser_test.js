'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true, ...(process.env.PLAYWRIGHT_CHANNEL ? {channel:process.env.PLAYWRIGHT_CHANNEL} : {})});
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        let mode = '';
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/system/leads/introduction') return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/lead_introduction_page.php'),mode],{encoding:'utf8'})});
            if (url.pathname.endsWith('/customer-search')) return route.fulfill({json:{ok:true,items:[{id:1,name:'Muster & Partner',subline:'K001 · Wien'}]}});
            if (url.pathname.endsWith('/contact-search')) {
                assert.equal(url.searchParams.get('customer_id'),'1','Contacts scoped to chosen company');
                return route.fulfill({json:{ok:true,items:[{id:2,name:'Erika Muster',subline:'erika@example.test · +43 123'}]}});
            }
            return route.fulfill({path:path.join(__dirname,'../public',url.pathname)});
        });
        for (const width of [1280,390]) {
            await page.setViewportSize({width,height:900});
            await page.goto('http://introduction.test/system/leads/introduction');
            const customer = page.locator('#introductionCustomerSearch');
            const contact = page.locator('#introductionContactSearch');
            assert.equal(await contact.isDisabled(),true);
            await customer.fill('Muster');
            await page.getByRole('option',{name:/Muster & Partner/}).click();
            assert.equal(await contact.isDisabled(),false);
            await contact.fill('erika@example.test');
            await page.getByRole('option',{name:/Erika Muster/}).click();
            await page.locator('#introductionTemplate').selectOption('7');
            assert.deepEqual(await page.locator('form').evaluate(form => Object.fromEntries(new FormData(form))),{csrf_token:'fixture',customer_id:'1',customer_contact_id:'2',template_id:'7'});
            assert.equal(await page.locator('form').evaluate(form=>form.checkValidity()),true);
            await customer.fill('Andere');
            assert.equal(await page.locator('#introductionContactId').inputValue(),'');
            assert.equal(await contact.isDisabled(),true);
            assert.equal(await page.locator('form').evaluate(form=>form.checkValidity()),false);
            await page.getByRole('option',{name:/Muster & Partner/}).click();
            assert.equal(await page.locator('form').evaluate(form=>form.checkValidity()),true,'General company email allowed');
            await contact.fill('unselected');
            assert.equal(await page.locator('form').evaluate(form=>form.checkValidity()),false,'Typed contact must be selected');
            await page.getByRole('button',{name:'Ansprechpartner entfernen'}).click();
            await page.locator('h1').click();
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            await page.screenshot({path:'/private/tmp/lead-introduction-'+width+'.png',fullPage:true});
        }
        mode='empty'; await page.reload();
        assert.equal(await page.getByRole('button',{name:'Im Editor öffnen'}).isDisabled(),true);
        mode='error'; await page.reload();
        assert.match(await page.getByRole('alert').innerText(),/<script>/);
        assert.deepEqual(errors,[]);
        console.log('lead introduction browser tests passed');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
