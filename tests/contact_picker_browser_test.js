'use strict';
const assert=require('node:assert/strict'),path=require('node:path'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true});try{
 const page=await browser.newPage({viewport:{width:1200,height:850}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.setContent(`<html lang="de"><head><meta charset="utf-8"></head><body class="wc-design-system"><main style="max-width:600px;margin:16px"><form id="request">
 <label class="wc-field"><span>Interner Empfänger *</span><select id="internal" name="recipient_id" required><option value="">Bitte wählen</option><option value="5">Eva Muster · eva@example.test</option><option value="6" disabled>Gesperrt</option><optgroup label="Inaktiv" disabled><option value="7">Inaktive Person</option></optgroup></select></label>
 <label for="customer">Kundenkontakt</label><select id="customer" name="customer_contact_id" disabled><option value="0">Zuerst Kunde auswählen</option></select>
 <label for="filter">Kundenbetreuerfilter</label><select id="filter" name="sales_contact_id"><option value="">Alle</option><option value="0">Ohne Zuordnung</option><option value="5">Eva Muster</option></select>
 <select name="salutation"><option>Frau</option></select><button type="reset">Zurücksetzen</button><button>Speichern</button></form>
 <label for="external">Verantwortlich</label><select id="external" name="responsible_user_id" form="request"><option value="0">Nicht zugeordnet</option><option value="5" selected>Eva Muster</option></select>
 </main></body></html>`);
 for(const file of ['design-system/wc-design-system.css','admin/company-picker.css'])await page.addStyleTag({path:path.join(__dirname,'../public/assets',file)});
 await page.addScriptTag({path:path.join(__dirname,'../public/assets/admin/company-picker.js')});
 const internal=page.getByRole('combobox',{name:'Interner Empfänger *',exact:true}),contact=page.getByRole('combobox',{name:'Kundenkontakt',exact:true});
 assert.equal(await contact.isDisabled(),true);assert.equal(await page.locator('select[name=salutation]').isVisible(),true);
 assert.equal(await internal.evaluate(el=>el.checkValidity()),false,'Required recipient remains required');
 await internal.fill('Gesperrt');await page.getByText('Keine passenden Ansprechpartner gefunden.').waitFor();
 await internal.fill('Inaktive');await page.getByText('Keine passenden Ansprechpartner gefunden.').waitFor();
 await internal.fill('eva@example.test');await page.locator('.wc-company-picker__result').waitFor();await internal.press('ArrowDown');await internal.press('Enter');
 assert.equal(await page.locator('#internal').inputValue(),'5');assert.equal(await internal.inputValue(),'Eva Muster');
 await page.evaluate(()=>{const select=document.getElementById('customer');select.replaceChildren(new Option('Manuell','0'),new Option('Alex <Test> · alex@example.test','11'));select.disabled=false;});
 await contact.fill('alex@example.test');await page.locator('.wc-company-picker__result').click();assert.equal(await page.locator('#customer').inputValue(),'11');
 const selected=page.locator('[data-picker-kind=contact]').filter({has:contact});assert.match(await selected.locator('.wc-company-picker__selected').innerText(),/Alex <Test>/);
 await selected.getByRole('button',{name:'Ansprechpartner entfernen'}).click();assert.equal(await page.locator('#customer').inputValue(),'0','Original empty ID retained');
 await contact.fill('Alex');await page.evaluate(()=>{const select=document.getElementById('customer');select.replaceChildren(new Option('Manuell','0'),new Option('Andere Person','22'));select.value='22';select.dispatchEvent(new Event('change'));});
 await page.waitForFunction(()=>document.getElementById('customer-search').value==='Andere Person');assert.equal(await selected.locator('.wc-company-picker__results').isVisible(),false,'Replacing customer contact list cancels stale search');
 const filter=page.getByRole('combobox',{name:'Kundenbetreuerfilter',exact:true});await filter.fill('Ohne');await page.locator('.wc-company-picker__result').click();assert.equal(await page.locator('#filter').inputValue(),'0','Filter sentinel remains selectable');
 const payload=await page.evaluate(()=>Object.fromEntries(new FormData(document.getElementById('request'))));assert.equal(payload.recipient_id,'5');assert.equal(payload.customer_contact_id,'22');assert.equal(payload.responsible_user_id,'5');
 for(const width of [1200,390]){await page.setViewportSize({width,height:850});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);await page.screenshot({path:'/private/tmp/contact-picker-'+width+'.png'});}
 await page.getByRole('button',{name:'Zurücksetzen'}).click();await page.waitForFunction(()=>document.getElementById('internal-search').value==='');await page.waitForFunction(()=>document.getElementById('external-search').value==='Eva Muster');
 assert.deepEqual(errors,[]);console.log('contact picker browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
