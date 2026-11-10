'use strict';
// Nutzerauftrag 09.11.2026: Checkbox "Kein Ansprechpartner" nur bei aktiver Mandanteneinstellung.
const assert=require('node:assert/strict');const path=require('node:path');const fs=require('node:fs');const {execFileSync}=require('node:child_process');const {chromium}=require('playwright');
const shots=process.env.OFFER_CONTACT_OPTIONAL_SHOTS||'';
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const context=await browser.newContext({viewport:{width:1280,height:950}});const errors=[];context.on('page',p=>p.on('pageerror',e=>errors.push(e.message)));
 await context.route('**/*',route=>{const u=new URL(route.request().url());
  if(u.pathname==='/system/offers/create')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/offer_contact_optional_page.php'),u.searchParams.get('mode')||'on'])});
  if(u.pathname==='/system/offers/contact-search')return route.fulfill({json:{ok:true,items:[{id:31,customer_id:1,name:'Müller, Jörg',email:'joerg@example.test',role:'Einkauf'}]}});
  if(u.pathname.endsWith('-search'))return route.fulfill({json:{ok:true,items:[]}});
  const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 const open=async mode=>{const page=await context.newPage();await page.goto('http://offers.test/system/offers/create?mode='+mode);
  await page.evaluate(()=>{window.saved=[];document.querySelector('#offer-form').addEventListener('submit',e=>{e.preventDefault();window.saved.push(Object.fromEntries(new FormData(e.target)));});});return page;};
 const saved=page=>page.evaluate(()=>window.saved);

 // Einstellung aus: keine Checkbox, Pflicht unverändert.
 let page=await open('off');
 assert.equal(await page.locator('#offer-contact-none').count(),0,'Checkbox without tenant setting');
 assert.equal((await page.locator('label[for=offer-contact-search]').innerText()).trim(),'Ansprechpartner *');
 await page.locator('#save').click();assert.equal((await saved(page)).length,0,'Required contact bypassed');
 await page.close();

 // Einstellung an: Pflicht bleibt, bis "Kein Ansprechpartner" ausdrücklich angehakt ist.
 page=await open('on');
 const box=page.locator('#offer-contact-none'),input=page.locator('#offer-contact-search');
 assert.equal(await box.isChecked(),false,'Checkbox must start unchecked for new offers');
 await page.locator('#save').click();assert.equal((await saved(page)).length,0,'Forgotten contact accepted');
 assert.equal(await input.evaluate(e=>e.validity.valid),false);
 await page.waitForTimeout(400);if(shots)await page.locator('#offerContactPicker').screenshot({path:path.join(shots,'kontakt-pflicht-desktop.png')});
 // Gewählten Kontakt durch die Checkbox verwerfen.
 await input.fill('Müller');await page.locator('#offer-contact-results .w-offer-live-result').first().click();
 assert.equal(await page.locator('#offer-contact-select').inputValue(),'31');
 await box.check();
 assert.equal(await input.isDisabled(),true,'Search must be disabled');
 assert.equal(await input.getAttribute('aria-required'),'false');
 assert.equal(await input.inputValue(),'');
 assert.equal(await page.locator('#offer-contact-required-mark').isHidden(),true,'Required mark must be hidden');
 assert.equal(await page.locator('#offer-contact-select').inputValue(),'','Selected contact must be cleared');
 assert.equal(await page.locator('#offer-contact-ids-select').evaluate(s=>Array.from(s.selectedOptions).length),0,'Additional contacts must be cleared');
 await page.waitForTimeout(400);assert.equal(await input.evaluate(e=>getComputedStyle(e).backgroundColor),'rgb(242, 244, 247)','Disabled field must use design-system grey');
 if(shots)await page.locator('#offerContactPicker').screenshot({path:path.join(shots,'kein-ansprechpartner-desktop.png')});
 await page.locator('#save').click();let rows=await saved(page);assert.equal(rows.length,1,'Explicit no-contact submit blocked');
 assert.equal(rows[0].customer_contact_none,'1');assert.equal(rows[0].customer_contact_id||'','');
 // Wieder abwählen: Pflicht gilt erneut.
 await box.uncheck();
 assert.equal(await input.isDisabled(),false);assert.equal(await input.getAttribute('aria-required'),'true');
 assert.equal(await page.locator('#offer-contact-required-mark').isVisible(),true);
 await page.locator('#save').click();assert.equal((await saved(page)).length,1,'Required contact restored after uncheck');
 // Ausrichtung: Checkbox steht unterhalb des Feldes innerhalb der Spalte.
 const field=await input.boundingBox(),check=await page.locator('#offer-contact-none').boundingBox();
 assert.ok(check.y>field.y+field.height&&check.x>=field.x-24&&check.x<field.x+field.width,'Checkbox position');
 await page.setViewportSize({width:375,height:900});await box.check();
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Horizontal scroll on mobile');
 await page.waitForTimeout(400);if(shots)await page.locator('#offerContactPicker').screenshot({path:path.join(shots,'kein-ansprechpartner-mobil.png')});
 await page.close();

 // Bearbeiten eines Angebots ohne Ansprechpartner: Auswahl vorbelegt.
 page=await open('edit-none');
 assert.equal(await page.locator('#offer-contact-none').isChecked(),true,'Stored no-contact state not restored');
 assert.equal(await page.locator('#offer-contact-search').isDisabled(),true);
 await page.locator('#save').click();rows=await saved(page);assert.equal(rows.length,1);assert.equal(rows[0].customer_contact_none,'1');
 await page.close();
 assert.deepEqual(errors,[]);console.log('offer contact optional browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
