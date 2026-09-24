'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
    const browser = await chromium.launch({headless: true});
    try {
        const page = await browser.newPage();
        await page.setContent(`<form data-lead-mail-compose>
            <div><input id="leadMailCustomerSearch"><input id="leadMailCustomerId" value="1"><div id="leadMailCustomerResults"></div></div>
            <div><input id="leadMailContactSearch"><input id="leadMailContactId" value="1"><div id="leadMailContactResults"></div></div>
            <div><input id="leadMailOfferSearch"><input id="leadMailOfferId"><div id="leadMailOfferResults"></div></div>
            <button type="button" id="leadMailOfferClear" hidden>Entfernen</button></form>`);
        await page.evaluate(() => {
            window.WenzelCompanyPicker = {mount: options => { window.picker = options; }};
            window.fetch = async url => ({ok: true, json: async () => url.includes('customer-context') ? {
                offers: [{id: 11, label: 'AN-11 · Wien'}, {id: 12, label: 'AN-12 · Graz'}]
            } : {items: []}});
        });
        await page.addScriptTag({path: path.join(__dirname, '../public/assets/admin/lead-mail-compose.js')});
        await page.locator('#leadMailOfferSearch').fill('Wien');
        await page.getByRole('option').filter({hasText:'AN-11'}).click();
        assert.equal(await page.locator('#leadMailOfferId').inputValue(), '11');
        assert.equal(await page.locator('#leadMailOfferSearch').evaluate(e => e.checkValidity()), true);
        await page.locator('#leadMailOfferClear').click();
        assert.equal(await page.locator('#leadMailOfferId').inputValue(), '');
        await page.locator('#leadMailOfferSearch').fill('unknown');
        assert.equal(await page.locator('#leadMailOfferSearch').evaluate(e => e.checkValidity()), false);
        await page.evaluate(() => {
            document.getElementById('leadMailCustomerId').value = '2';
            window.picker.onSelect();
        });
        assert.equal(await page.locator('#leadMailOfferSearch').inputValue(), '');
        assert.equal(await page.locator('#leadMailOfferSearch').evaluate(e => e.checkValidity()), true);
        // An in-flight result for the previous customer must not reappear after clearing.
        await page.evaluate(() => { window.fetch = () => new Promise(resolve => { window.resolveOffer = resolve; }); });
        await page.locator('#leadMailOfferSearch').focus();
        await page.evaluate(() => {
            document.getElementById('leadMailCustomerId').value = '';
            window.picker.onClear();
            window.resolveOffer({ok: true, json: async () => ({offers: [{id: 99, label: 'Stale'}]})});
        });
        assert.equal(await page.locator('#leadMailOfferSearch').isDisabled(), true);
        assert.equal(await page.locator('#leadMailOfferResults').textContent(), '');
        console.log('lead_mail_offer_reference_browser_test: ok');
    } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
