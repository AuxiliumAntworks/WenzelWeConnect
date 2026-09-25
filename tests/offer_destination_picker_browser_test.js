'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
    const form = execFileSync('php', ['-r', `require 'app/bootstrap.php'; require 'tests/support/country_catalog_bootstrap.php'; echo App\\Views\\OfferDestinationRenderer::editorHtml(['destinations'=>['delivery'=>['name'=>'Existing delivery']]],42,['AT'=>'Österreich','DE'=>'Deutschland']);`], {cwd:path.join(__dirname,'..'),encoding:'utf8'});
    const browser = await chromium.launch({headless:true});
    try {
        const page = await browser.newPage();
        const errors = [], queries = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/') return route.fulfill({contentType:'text/html',body:`<html><head><meta charset="utf-8"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body><form>${form}<button type="submit">Save</button></form><script src="/assets/admin/offer-destination.js"></script></body></html>`});
            if (url.pathname === '/system/customer-addresses/search') {
                queries.push(Object.fromEntries(url.searchParams));
                const q = url.searchParams.get('q');
                if (q === 'Hauptadresse') return route.fulfill({json:{ok:true,items:[{id:'main-42',name:'Muster & Partner',customer_name:'Muster & Partner',label:'Hauptadresse',type_label:'Hauptadresse',street:'Hauptstraße 1',zip:'01234',city:'Berlin',country:'DE',display:'Hauptadresse — Hauptstraße 1, 01234 Berlin',subline:'Muster & Partner · K042 · Hauptadresse'}]}});
                if (q === 'error') return route.fulfill({json:{ok:false,items:[]}});
                return route.fulfill({json:{ok:true,items:q === 'none' ? [] : [{id:7,name:'Muster & Partner',customer_name:'Muster Partner',label:'Werk <Nord>',type_label:'Abholung',street:'Teststraße 1',zip:'01234',city:'Berlin',country:'DE',display:'Werk <Nord> — Teststraße 1, 01234 Berlin',subline:'Muster & Partner · K007 · Abholung'}]}});
            }
            return route.fulfill({path:path.join(__dirname,'../public',url.pathname)});
        });
        await page.goto('http://destination.test/');
        const card = page.locator('[data-destination-prefix="pickup"]');
        const search = card.getByRole('combobox', {name:'Adresse aus Kundenadressen übernehmen'});
        assert.equal(await page.locator('.wc-company-picker__badge').count(),2);
        await search.focus(); await card.locator('.wc-company-picker').getByRole('option').waitFor();
        assert.equal(queries.at(-1).customer_id,'42');
        assert.equal(queries.at(-1).q,'');
        await search.fill('Werk'); await card.locator('.wc-company-picker').getByRole('option').waitFor();
        await page.evaluate(()=>{window.countryChanges=0;document.querySelector('[name="pickup_country"]').addEventListener('change',()=>countryChanges++);});
        await search.press('ArrowDown'); await search.press('Enter');
        assert.equal(await card.locator('[name="pickup_zip"]').inputValue(),'01234');
        assert.equal(await card.locator('[name="pickup_country"]').inputValue(),'DE');
        assert.equal(await page.evaluate(()=>countryChanges),1);
        assert.equal(await page.locator('[name="delivery_name"]').inputValue(),'Existing delivery');
        assert.match(await card.locator('.wc-company-picker__selected').innerText(),/Werk <Nord>[\s\S]*K007/);
        assert.equal(await card.locator('.wc-company-picker__mark').innerText(),'MP');
        await card.getByRole('button',{name:'Adresse entfernen'}).click();
        assert.equal(await card.locator('[name="pickup_name"]').inputValue(),'Muster & Partner');
        assert.equal(await card.locator('.wc-company-picker__selected').isVisible(),false);
        await search.fill('Werk'); await card.locator('.wc-company-picker').getByRole('option').click();
        await card.locator('[name="pickup_city"]').fill('Manuell');
        assert.equal(await card.locator('.wc-company-picker__selected').isVisible(),false);
        for (const width of [1200,390]) {
            await page.setViewportSize({width,height:850});
            await search.fill('Werk'); await card.locator('.wc-company-picker').getByRole('option').waitFor();
            const box = await card.locator('.wc-company-picker').getByRole('option').boundingBox();
            assert.ok(box.x >= 0 && box.x+box.width <= width,'Results fit viewport');
            await search.press('Escape');
            assert.equal(await search.getAttribute('aria-expanded'),'false');
        }
        await search.fill('none'); await card.getByText('Keine passende Adresse gefunden.').waitFor();
        assert.equal(await page.locator('form').evaluate(el=>el.checkValidity()),true,'Optional search cannot block saving manual addresses');
        await search.fill('error'); await card.getByText(/Adresssuche derzeit nicht verfügbar/).waitFor();
        // Main addresses have a synthetic ID, and both sides must remain independent.
        for (const side of ['pickup', 'delivery']) {
            const target = page.locator('[data-destination-prefix="'+side+'"]');
            await target.getByRole('combobox', {name:'Adresse aus Kundenadressen übernehmen'}).fill('Hauptadresse');
            await target.locator('.wc-company-picker').getByRole('option').click();
            assert.equal(queries.at(-1).customer_id,'42');
            assert.equal(await target.locator('.js-destination-address-value').inputValue(),'main-42');
            assert.equal(await target.locator('[name="'+side+'_street"]').inputValue(),'Hauptstraße 1');
            assert.equal(await target.locator('[name="'+side+'_country"]').inputValue(),'DE');
            assert.match(await target.locator('.wc-company-picker__selected').innerText(),/Hauptadresse/);
        }
        await page.locator('[name="delivery_city"]').fill('Manuelles Ziel');
        assert.equal(await card.locator('[name="pickup_city"]').inputValue(),'Berlin');
        const saved = await page.locator('form').evaluate(form=>Object.fromEntries(new FormData(form)));
        assert.equal(saved.pickup_zip,'01234');
        assert.equal(saved.delivery_city,'Manuelles Ziel');
        assert.equal(Object.values(saved).includes('main-42'),false,'Main address ID remains transient');
        assert.deepEqual(errors,[]);
        console.log('offer destination picker browser test passed');
    } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exit(1);});
