'use strict';
const assert=require('node:assert/strict'),path=require('node:path'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true});try{
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.setContent('<form><label for="land">Land</label><select id="land" name="pickup_country" required><option value="">Bitte auswählen</option><option value="AT">Österreich</option><option value="DE">Deutschland</option><option value="XX" disabled>Gesperrt</option></select><select name="language"><option>Deutsch</option></select><button type="reset">Reset</button></form>');
 await page.addStyleTag({path:path.join(__dirname,'../public/assets/admin/admin-pro.css')});await page.addScriptTag({path:path.join(__dirname,'../public/assets/admin/country-select.js')});await page.evaluate(()=>document.dispatchEvent(new Event('DOMContentLoaded')));
 const search=page.getByRole('combobox',{name:'Land',exact:true});assert.equal(await page.locator('.w-country-combobox').count(),1);
 assert.equal(await page.locator('form').evaluate(f=>f.checkValidity()),false);
 await search.fill('oster');await search.press('ArrowDown');await search.press('Enter');assert.equal(await page.locator('#land').inputValue(),'AT');assert.equal(await search.getAttribute('aria-expanded'),'false');
 assert.equal(await page.locator('form').evaluate(f=>f.checkValidity()),true);
 await search.fill('Gesperrt');assert.equal(await page.locator('.w-country-combobox-option').count(),0);await search.press('Escape');assert.equal(await search.inputValue(),'Österreich');
 await page.evaluate(()=>{const s=document.querySelector('#land');s.disabled=true;});await page.waitForFunction(()=>document.querySelector('#land-search').disabled);
 await page.evaluate(()=>{const s=document.querySelector('#land');s.disabled=false;s.add(new Option('Schweiz','CH'));});await search.fill('Schweiz');await search.press('Enter');assert.equal(await page.locator('#land').inputValue(),'CH');
 await page.getByRole('button',{name:'Reset'}).click();await page.waitForFunction(()=>document.querySelector('#land-search').value==='');
 await page.evaluate(()=>{const s=document.createElement('select');s.name='stops[0][country_code]';s.innerHTML='<option value="FR">Frankreich</option>';document.querySelector('form').append(s);});await page.waitForFunction(()=>document.querySelectorAll('.w-country-combobox').length===2);
 assert.equal(await page.locator('.w-country-combobox-input').last().inputValue(),'Frankreich');assert.deepEqual(errors,[]);console.log('country picker browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
