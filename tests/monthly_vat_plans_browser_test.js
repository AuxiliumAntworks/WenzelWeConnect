const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const page = await browser.newPage({viewport:{width:1280,height:1000}});
        const errors=[];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/settings') {
                const args = [path.join(__dirname,'support/monthly_vat_plans_page.php')];
                if (route.request().method() === 'POST') args.push(route.request().postData());
                return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',args)});
            }
            const file=path.join(__dirname,'../public',url.pathname);
            return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
        });
        await page.goto('http://vat.test/settings');
        const plans=page.locator('[data-vat-plan-list] [data-vat-plan]');
        const remainder=page.locator('[data-vat-rest-countries]');
        assert.equal(await plans.count(),3);
        assert((await remainder.textContent()).includes('Italien'));
        await page.getByRole('button',{name:'Prüfplan hinzufügen',exact:true}).click();
        let italy=plans.last();
        await italy.locator('input[name$="[name]"]').fill('Italien Vertrieb');
        await italy.locator('input[name$="[day]"]').fill('12');
        await italy.locator('summary').click();
        await italy.locator('input[data-vat-plan-country][value="IT"]').check();
        await italy.locator('select').selectOption('7');
        assert(!(await remainder.textContent()).includes('Italien'));
        await italy.locator('input[name$="[enabled]"]').uncheck();
        assert(!(await remainder.textContent()).includes('Italien'),'Paused plans must keep their countries out of Rest EU');
        await page.getByRole('button',{name:'Speichern',exact:true}).click();
        await page.waitForLoadState();
        assert.equal(await plans.count(),4);
        italy=plans.last();
        assert.equal(await italy.locator('input[name$="[name]"]').inputValue(),'Italien Vertrieb');
        assert.equal(await italy.locator('input[name$="[day]"]').inputValue(),'12');
        assert.equal(await italy.locator('select').inputValue(),'7');
        assert(!(await italy.locator('input[name$="[enabled]"]').isChecked()));
        assert((await italy.locator('input[name$="[key]"]').inputValue()).length>0,'New plan has a stable identity after save');
        assert(!(await remainder.textContent()).includes('Italien'));
        await page.screenshot({path:'/tmp/monthly-vat-plans-desktop.png',fullPage:true});
        await page.setViewportSize({width:390,height:844});
        assert(await page.evaluate(()=>document.documentElement.scrollWidth <= window.innerWidth),'Mobile layout must not overflow');
        await page.screenshot({path:'/tmp/monthly-vat-plans-mobile.png',fullPage:true});
        await italy.getByRole('button',{name:'Entfernen',exact:true}).click();
        assert.equal(await plans.count(),3);
        assert((await remainder.textContent()).includes('Italien'),'Removing a plan restores its countries to Rest EU');
        await page.getByRole('button',{name:'Prüfplan hinzufügen',exact:true}).click();
        assert.equal(await plans.count(),4);
        assert.deepEqual(errors,[]);
        console.log('monthly VAT plans browser tests passed');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
