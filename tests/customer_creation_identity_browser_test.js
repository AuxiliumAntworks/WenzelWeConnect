const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path');
const {execFileSync} = require('node:child_process'), {chromium} = require('playwright');
(async()=>{
    const browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
    try {
        const page = await browser.newPage(), errors=[];
        page.on('pageerror',e=>errors.push(e.message));
        await page.route('**/*',route=>{
            const url = new URL(route.request().url());
            if (url.pathname === '/create' || url.pathname.endsWith('/address-duplicates')) {
                const body = new URLSearchParams(route.request().postData() || '');
                if (url.pathname.endsWith('/address-duplicates')) { assert.equal(body.get('_csrf'),'fixture-csrf'); body.set('lookup','1'); }
                return route.fulfill({contentType:body.has('lookup')?'application/json':'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/customer_creation_identity_page.php'),body.toString()])});
            }
            const file = path.join(__dirname,'../public',url.pathname);
            return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
        });
        await page.goto('http://customer.test/create');
        const uid=page.locator('[name="uid_number"]'), reason=page.locator('[name="uid_absence_reason"]');
        assert.equal(await uid.evaluate(node=>node.required),true);
        assert.equal(await page.locator('form').evaluate(node=>node.checkValidity()),false);
        for (const value of ['small_business','public_organization','association','private_person']) {
            await reason.selectOption(value);
            assert(await uid.isDisabled());
            assert(await page.locator('#customerVatCheckBtn').isDisabled());
            assert.equal(await page.locator('form').evaluate(node=>node.checkValidity()),true);
            assert.equal(await page.locator('form').evaluate(node=>new FormData(node).get('uid_absence_reason')),value);
            assert.equal(await page.locator('form').evaluate(node=>new FormData(node).has('uid_number')),false);
        }
        await reason.selectOption('');
        assert.equal(await uid.evaluate(node=>node.required),true);
        await uid.fill('ATU12345678');
        const fields={name:'MUELLER UND SOEHNE GMBH',street:'Grazerstr. 8 / 1',zip:'8010',city:'GRAZ'};
        for (const [field,value] of Object.entries(fields)) await page.locator(`[name="${field}"]`).fill(value);
        await page.getByText('Eindeutige Adressdublette – Neuanlage gesperrt.',{exact:true}).waitFor();
        const link=page.getByRole('link',{name:'Vorhandenes Unternehmen öffnen ↗'});
        assert.equal(await link.getAttribute('href'),'/system/customers/show?id=1');
        assert.equal(await link.getAttribute('target'),'_blank');
        await page.locator('[name="name"]').fill('Anderes Unternehmen');
        await page.getByText('Diese Anschrift ist bereits vorhanden. Bitte die Zuordnung prüfen.',{exact:true}).waitFor();
        await page.locator('[name="street"]').fill('Grazerstraße 81');
        await page.getByText('Keine passende Adressdublette gefunden.',{exact:true}).waitFor();
        for (const width of [1440,390]) {
            await page.setViewportSize({width,height:950});
            assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'No horizontal overflow');
        }
        assert.deepEqual(errors,[]);
        console.log('customer creation identity browser tests passed');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
