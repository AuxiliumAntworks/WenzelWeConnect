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
            if (url.pathname === '/settings') {
                const args = [path.join(__dirname,'support/monthly_vat_country_page.php')];
                if (route.request().method() === 'POST') args.push(route.request().postData());
                return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',args)});
            }
            const file = path.join(__dirname,'../public',url.pathname);
            return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
        });
        await page.goto('http://vat.test/settings');
        await page.locator('summary').click();
        assert(await page.locator('input[value="GB"]').isChecked());
        await page.locator('input[value="AT"]').check();
        await page.getByRole('button',{name:'Nicht-EU-Länder auswählen',exact:true}).click();
        for (const code of ['GB','CH','US','XI','AT']) assert(await page.locator(`input[value="${code}"]`).isChecked());
        for (const code of ['DE','GR']) assert(!(await page.locator(`input[value="${code}"]`).isChecked()));
        await page.locator('input[value="GB"]').uncheck();
        await page.getByRole('button',{name:'Speichern',exact:true}).click();
        await page.waitForLoadState();
        assert(!(await page.locator('input[value="GB"]').isChecked()), 'Manual exception survives save');
        assert(await page.locator('input[value="CH"]').isChecked());
        for (const width of [1440,390]) {
            await page.setViewportSize({width,height:950});
            await page.locator('details').evaluate(node => node.open = true);
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1), 'No horizontal overflow at '+width);
            await page.screenshot({path:'/private/tmp/monthly-vat-countries-'+width+'.png',fullPage:true});
        }
        await page.getByRole('button',{name:'Auswahl aufheben',exact:true}).click();
        await page.getByRole('button',{name:'Speichern',exact:true}).click();
        await page.waitForLoadState();
        assert.equal(await page.locator('input[type="checkbox"]:checked').count(),0,'Clearing saves an empty blacklist');
        assert.match(await page.locator('[data-vat-country-count]').innerText(),/^0 Länder/);
        assert.deepEqual(errors,[]);
        console.log('monthly VAT country browser tests passed');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
