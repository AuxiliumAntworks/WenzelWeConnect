'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const page = await browser.newPage({viewport:{width:1200,height:850}});
        const fixture = path.join(__dirname,'support/offer_sales_potential_page.php');
        let saved;
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/save') {
                saved = JSON.parse(execFileSync('php',[fixture,'normalize'],{input:route.request().postData()}));
                return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture,JSON.stringify(saved)])});
            }
            if (url.pathname === '/offer') return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[fixture])});
            const file = path.join(__dirname,'../public',url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
        });
        await page.goto('http://offer.test/offer');
        const amount = page.getByLabel('Erwarteter Umsatz (EUR)',{exact:true});
        const period = page.getByLabel('Zeitraum',{exact:true});
        const probability = page.getByLabel('Abschlusswahrscheinlichkeit',{exact:true});
        assert.equal(await period.inputValue(),'year');
        assert.equal(await probability.inputValue(),'');
        await amount.pressSequentially('25000,5'); await amount.blur();
        assert.equal(await amount.inputValue(),'25.000,50');
        await period.selectOption('month'); await probability.selectOption('75');
        for (const width of [1200,390]) {
            await page.setViewportSize({width,height:850});
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth),true,'No overflow at '+width);
            assert.equal(await amount.isVisible(),true);
        }
        await page.getByRole('button',{name:'Speichern',exact:true}).click(); await page.waitForURL('**/save');
        assert.deepEqual(saved,{closing_probability:75,expected_revenue:'25000.50',expected_revenue_period:'month'});
        assert.equal(await probability.inputValue(),'75');
        assert.equal(await amount.inputValue(),'25.000,50');
        assert.match(await page.locator('body').innerText(),/€ 25T pro Monat \| 75%/);
        await amount.fill(''); await probability.selectOption(''); await period.selectOption('once');
        await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Speichern',exact:true}).click()]);
        assert.deepEqual(saved,{closing_probability:null,expected_revenue:null,expected_revenue_period:'once'});
        console.log('Offer sales potential browser formatting, responsive form, submit/reload and clearing tests passed.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
