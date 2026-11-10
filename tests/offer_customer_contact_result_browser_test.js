'use strict';
// Ergebnisseite „Ansprechpartner anlegen“ (Angebotsmaske, eigener Tab): Erfolg/Fehler erkennbar, „Fenster schließen“.
const assert=require('node:assert/strict');const path=require('node:path');const fs=require('node:fs');const {execFileSync}=require('node:child_process');const {chromium}=require('playwright');
const shots=process.env.WECONNECT_SHOT_DIR||'';
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const context=await browser.newContext({viewport:{width:1440,height:900}});const errors=[];context.on('page',p=>p.on('pageerror',e=>errors.push(e.message)));
 await context.route('**/*',route=>{const u=new URL(route.request().url());
  if(u.pathname==='/opener')return route.fulfill({contentType:'text/html',body:'<a id="open" href="/system/offers/customer-contact/create?customer_id=1" target="_blank" rel="noopener">neu</a>'});
  if(u.pathname==='/system/offers/customer-contact/create'){const mode=u.searchParams.get('mode')||(u.searchParams.get('created_contact_id')?'created':'create');
   return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/offer_customer_contact_page.php'),mode])});}
  const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 const check=async(page,status,title,shot)=>{
  const alert=page.locator('.wc-alert');await alert.waitFor();
  assert.ok(await alert.evaluate((e,s)=>e.classList.contains('wc-alert--'+s),status),'alert status '+status);
  assert.equal(await alert.getAttribute('role'),status==='danger'?'alert':'status');
  assert.equal((await alert.locator('.wc-alert__title').innerText()).trim(),title);
  const button=page.locator('button[data-window-close]');assert.equal(await button.count(),1);assert.match(await button.innerText(),/Fenster schließen/);
  assert.equal(await page.locator('form').count(),0,'no form on result page');
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'no horizontal overflow '+width);
   const box=await button.boundingBox();assert.ok(box&&box.height>=36&&box.x>=0&&box.x+box.width<=width,'button visible '+width);
   if(shots)await page.screenshot({path:path.join(shots,shot+'-'+width+'.png')});}
  await page.setViewportSize({width:1440,height:900});
 };
 // Erfolg: Tab über Link mit target=_blank/noopener öffnen, speichern (Redirect), dann schließen.
 const opener=await context.newPage();await opener.goto('http://offers.test/opener');
 const next=context.waitForEvent('page');await opener.locator('#open').click();const popup=await next;await popup.waitForLoadState();
 await popup.goto('http://offers.test/system/offers/customer-contact/create?customer_id=1&created_contact_id=469');
 await check(popup,'success','Ansprechpartner gespeichert','contact-result-success');
 assert.match(await popup.locator('.wc-alert').innerText(),/Firma Ä/);
 const closed=popup.waitForEvent('close',{timeout:1500}).then(()=>true,()=>false);
 await popup.locator('button[data-window-close]').click();
 if(!(await closed)){assert.equal(await popup.locator('[data-window-close-hint]').isVisible(),true,'hint shown when browser blocks closing');console.log('Hinweis: Browser blockiert Schließen, Hinweis sichtbar');}
 else console.log('Fenster wurde geschlossen');
 // Fehler: keine Berechtigung bzw. kein Unternehmen.
 for(const [mode,shot] of [['failed','contact-result-denied'],['missing','contact-result-missing']]){
  const page=await context.newPage();await page.goto('http://offers.test/system/offers/customer-contact/create?mode='+mode);
  await check(page,'danger','Ansprechpartner nicht angelegt',shot);
  if(mode==='failed')assert.match(await page.locator('.wc-alert').innerText(),/Keine Berechtigung/);
  // Direkt aufgerufener Tab ohne Opener: Schließen blockiert -> Hinweis sichtbar oder Tab zu.
  const gone=page.waitForEvent('close',{timeout:1500}).then(()=>true,()=>false);await page.locator('button[data-window-close]').click();
  if(!(await gone))assert.equal(await page.locator('[data-window-close-hint]').isVisible(),true);
 }
 assert.deepEqual(errors,[]);console.log('offer customer contact result browser tests passed');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
