'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless:true});
    try {
        const page = await browser.newPage({viewport:{width:1200,height:850}}), errors = [];
        page.on('pageerror', error => errors.push(error.message));
        let releaseOld, releaseDetail;
        const html = `<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
            <link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css">
            <link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head>
            <body class="wc-design-system"><main style="max-width:650px;padding:16px"><form id="remote"><label for="search">Unternehmen *</label>
            <input id="search" required><input name="customer_id" id="value" type="hidden"><input id="outside" style="display:block;margin-top:120px"><button>Speichern</button></form>
            <div class="w-offer-search-control" id="special"><span class="w-offer-search-control__icon">⌕</span><input placeholder="Unternehmen"></div><div class="uk-inline" id="legacy"><span class="uk-form-icon" uk-icon="search">⌕</span><input placeholder="Unternehmen"></div><form id="local"><label for="native">Zulässige Kunden</label><select id="native" name="customer_id" required>
            <option value="">Bitte wählen</option><option value="7" selected>Müller · K007</option><option value="8">Andere Firma · Wien</option><option value="9" disabled>Gesperrt</option></select><button type="reset">Zurücksetzen</button></form></main>
            <script>window.changes=[];window.clears=0;WenzelCompanyPicker.mount({input:document.getElementById('search'),value:document.getElementById('value'),
            search:async(q,signal)=>{const response=await fetch('/search?q='+encodeURIComponent(q),{signal});if(!response.ok)throw Error();return response.json();},
            resolve:async item=>{const response=await fetch('/detail?id='+item.id);if(!response.ok)throw Error();return response.json();},
            onSelect:item=>changes.push(item.id),onClear:()=>clears++});</script></body></html>`;
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/') return route.fulfill({contentType:'text/html',body:html});
            if (url.pathname === '/search') {
                const q=url.searchParams.get('q');
                if (q==='Alt') await new Promise(resolve=>{releaseOld=resolve;});
                if (q==='Fehler') return route.fulfill({status:503,body:'offline'});
                return route.fulfill({json:q==='Leer'?[]:[{id:q==='Alt'?99:1,name:q+' <img src=x onerror=alert(1)>',subline:'K001 · 8200 Gleisdorf'}]});
            }
            if (url.pathname === '/detail') { await new Promise(resolve=>{releaseDetail=resolve;}); return route.fulfill({json:{id:1,name:'Muster & Partner'}}); }
            const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
        });
        await page.goto('http://company.test/');
        for (const id of ['special','legacy']) {
            const field=page.locator('#'+id+' input'),icon=page.locator('#'+id+' span');
            assert.equal(await icon.isVisible(),true);await field.fill('Firma');assert.equal(await icon.isVisible(),false,'Specialised search hides icon');
            await field.fill('');assert.equal(await icon.isVisible(),true,'Specialised search restores icon');
        }
        const search=page.locator('#search'),results=page.locator('#remote .wc-company-picker__results');
        assert.equal(await page.locator('#remote .wc-company-picker__search-icon').isVisible(),true,'Empty field shows search icon');
        await search.fill('Alt');assert.equal(await page.locator('#remote .wc-company-picker__search-icon').isVisible(),false,'Typing hides search icon');await page.waitForRequest('**/search?q=Alt');
        await search.fill('Neu');await results.getByRole('option').waitFor(); releaseOld();
        assert.match(await results.innerText(),/Neu <img/);assert.equal(await results.locator('img').count(),0,'Company names are text');
        await search.press('ArrowDown'); assert.equal(await results.getByRole('option').getAttribute('aria-selected'),'true');
        await Promise.all([page.waitForRequest('**/detail?id=1'),search.press('Enter')]);
        await search.fill('Andere');releaseDetail(); await results.getByRole('option').waitFor();
        assert.equal(await page.locator('#value').inputValue(),'','Late detail response cannot restore old company');
        await Promise.all([page.waitForRequest('**/detail?id=1'),results.getByRole('option').click()]);releaseDetail();
        await page.waitForFunction(()=>document.getElementById('value').value==='1');
        assert.match(await page.locator('#remote .wc-company-picker__selected').innerText(),/Muster & Partner[\s\S]*K001/);
        assert.deepEqual(await page.evaluate(()=>changes),[1]);
        assert.equal(await page.locator('#remote .wc-company-picker__search-icon').isVisible(),false,'Selection hides icon');
        await page.locator('#remote').getByRole('button',{name:'Unternehmen entfernen'}).click();assert.equal(await page.locator('#value').inputValue(),'');
        assert.equal(await page.locator('#remote .wc-company-picker__search-icon').isVisible(),true,'Clearing restores icon');
        await search.fill('Leer');await results.getByText('Keine passenden Unternehmen gefunden.').waitFor();
        await search.press('Escape');assert.equal(await search.getAttribute('aria-expanded'),'false');
        await search.fill('Fehler');await results.getByText(/nicht verfügbar/).waitFor();
        await search.fill('Alt');await page.waitForRequest('**/search?q=Alt');await page.locator('#outside').click();releaseOld();
        assert.equal(await results.isVisible(),false,'Outside click cancels pending search');
        const local=page.locator('#local'),native=page.locator('#native'),localSearch=local.getByRole('combobox');
        assert.equal(await local.locator('.wc-company-picker__search-icon').isVisible(),false,'Preselection hides icon');
        assert.equal(await native.isVisible(),false);assert.equal(await localSearch.inputValue(),'Müller · K007');
        await localSearch.fill('Andere');await local.getByRole('option').click();assert.equal(await native.inputValue(),'8');
        await local.getByRole('button',{name:'Zurücksetzen'}).click();await page.waitForFunction(()=>document.querySelector('#local input').value==='Müller · K007');
        await localSearch.fill('Gesperrt');await local.getByText('Keine passenden Unternehmen gefunden.').waitFor();assert.equal(await localSearch.evaluate(input=>input.checkValidity()),false);
        for (const width of [1200,390]) {
            await page.setViewportSize({width,height:850});await search.fill('Muster');await results.getByRole('option').waitFor();
            const hit=await results.getByRole('option').evaluate(el=>{const r=el.getBoundingClientRect();return el.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));});assert.equal(hit,true,'Dropdown remains clickable');
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            await page.screenshot({path:'/private/tmp/company-picker-'+width+'.png'});
        }
        assert.deepEqual(errors,[]);console.log('company picker browser tests passed');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
