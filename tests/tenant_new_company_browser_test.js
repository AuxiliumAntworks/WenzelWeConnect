'use strict';
// Nutzerauftrag 16.11.2026: neues anbietendes Unternehmen auf der Firmendaten-Seite (Darstellung, Feldfehler, Absenden).
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const shots=process.env.SHOT_DIR||'/private/tmp';
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try{
  const page=await browser.newPage();
  let posted=null;
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/preview')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tenant_new_company_page.php'),url.searchParams.get('state')||'empty'])});
   if(route.request().method()==='POST'){posted=route.request().postData();return route.fulfill({contentType:'text/html',body:'saved'});}
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
  });
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:900});
   await page.goto('http://contacts.test/preview?state=empty');
   const box=page.locator('#tenant-new-company');
   assert.equal(await box.count(),1);
   assert.equal(await page.getByText('Diesem Mandanten ist noch kein anbietendes Unternehmen zugeordnet.').count(),1);
   assert.equal(await page.locator('script[src^="/assets/admin/tenant-new-company.js?v="]').count(),1);
   const tops=await page.evaluate(()=>['name','prefix'].map(k=>document.getElementById('tenant-new-company-'+k).getBoundingClientRect().top));
   const labels=await page.evaluate(()=>['name','prefix','scope'].map(k=>document.querySelector('label[for="tenant-new-company-'+k+'"]').getBoundingClientRect()));
   if(width>=800){assert(Math.abs(tops[0]-tops[1])<1,'Name/Präfix fluchten nicht: '+tops);assert(Math.abs(labels[0].top-labels[1].top)<1,'Labels fluchten nicht');}
   else assert(tops[1]>tops[0],'Mobil nicht einspaltig');
   const heights=await page.evaluate(()=>['name','prefix','scope'].map(k=>document.getElementById('tenant-new-company-'+k).getBoundingClientRect().height));
   assert(heights.every(h=>h>=40),'Bedienelemente zu niedrig: '+heights);
   assert(!(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)),'Horizontal overflow');
   await box.screenshot({path:`${shots}/neues-unternehmen-leer-${width}.png`});
   // Nur Name: Präfix fehlt -> Fehler am Feld, kein Absenden, Fokus auf Präfix.
   posted=null;
   await page.fill('#tenant-new-company-name','GlobalMind GmbH');
   await page.click('button[data-tenant-save]');
   assert.equal(posted,null,'Formular trotz fehlendem Präfix abgeschickt');
   assert.equal(await page.getAttribute('#tenant-new-company-prefix','aria-invalid'),'true');
   assert.equal(await page.textContent('#tenant-new-company-prefix-error'),'Bitte ein Präfix angeben.');
   assert.equal(await page.evaluate(()=>document.activeElement.id),'tenant-new-company-prefix');
   assert.match(await page.getAttribute('#tenant-new-company-prefix','aria-describedby'),/tenant-new-company-prefix-error/);
   const color=await page.evaluate(()=>getComputedStyle(document.getElementById('tenant-new-company-prefix')).borderTopColor);
   assert.notEqual(color,'rgb(0, 0, 0)');
   await box.screenshot({path:`${shots}/neues-unternehmen-fehler-${width}.png`});
   // Vergebenes Präfix (Kleinschreibung) -> Fehler; gültiges Präfix -> Markierung entfernt.
   await page.fill('#tenant-new-company-prefix','wel');
   assert.equal(await page.textContent('#tenant-new-company-prefix-error'),'Das Präfix „WEL“ ist bereits vergeben.');
   await page.fill('#tenant-new-company-prefix','gm');
   assert.equal(await page.getAttribute('#tenant-new-company-prefix','aria-invalid'),null);
   assert(await page.locator('#tenant-new-company-prefix-error').isHidden());
   await page.selectOption('#tenant-new-company-scope','intermodal');
   await page.click('button[data-tenant-save]');
   await page.waitForLoadState();
   const sent=new URLSearchParams(posted||'');
   assert.equal(sent.get('new_company[name]'),'GlobalMind GmbH');assert.equal(sent.get('new_company[prefix]'),'GM');assert.equal(sent.get('new_company[scope]'),'intermodal');
   // Präfix ohne Name -> Fehler am Namen.
   posted=null;await page.goto('http://contacts.test/preview?state=empty');
   await page.fill('#tenant-new-company-prefix','GM');await page.click('button[data-tenant-save]');
   assert.equal(posted,null);assert.equal(await page.getAttribute('#tenant-new-company-name','aria-invalid'),'true');
   // Leeres Unternehmen: normales Speichern bleibt möglich.
   posted=null;await page.goto('http://contacts.test/preview?state=empty');await page.click('button[data-tenant-save]');await page.waitForLoadState();
   assert(posted!==null,'Normales Speichern blockiert');
   // Serverseitiger Fehler: Werte erhalten, Feld markiert und fokussiert.
   await page.goto('http://contacts.test/preview?state=error');
   assert.equal(await page.inputValue('#tenant-new-company-name'),'GlobalMind GmbH');
   assert.equal(await page.inputValue('#tenant-new-company-scope'),'intermodal');
   assert.equal(await page.getAttribute('#tenant-new-company-prefix','aria-invalid'),'true');
   assert(await page.locator('#tenant-new-company-prefix-error').isVisible());
   await page.waitForFunction(()=>document.activeElement&&document.activeElement.id==='tenant-new-company-prefix');
   await page.locator('#tenant-new-company').screenshot({path:`${shots}/neues-unternehmen-serverfehler-${width}.png`});
   // Mandant mit Unternehmen: Signaturkarte bleibt, kein Leerhinweis, langer Name ohne Überlauf.
   await page.goto('http://contacts.test/preview?state=owned');
   assert.equal(await page.getByText('Diesem Mandanten ist noch kein anbietendes Unternehmen zugeordnet.').count(),0);
   assert.equal(await page.locator('input[name="company_signature[4][uid]"]').count(),1);
   assert(!(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)),'Horizontal overflow (owned)');
   await page.screenshot({path:`${shots}/firmendaten-mit-unternehmen-${width}.png`,fullPage:true});
  }
  assert.deepEqual(errors,[]);
  console.log('Tenant new company browser: empty hint, alignment, field errors, duplicate prefix, submit, server error state, owned state at 1440/390 passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
