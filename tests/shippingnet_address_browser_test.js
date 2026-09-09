'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.join(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try{
  const context=await browser.newContext({viewport:{width:1440,height:1000}});const posts=[];let polled=false;let comparisonMode='normal';
  await context.route('**/*',async route=>{
   const req=route.request();const url=new URL(req.url());
   if(url.pathname.startsWith('/assets/')||url.pathname.startsWith('/vendor/')){
    const file=path.join(root,'public',url.pathname);return route.fulfill({contentType:file.endsWith('.css')?'text/css':'text/javascript',body:fs.readFileSync(file)});
   }
   if(url.pathname.endsWith('/status')){polled=true;return route.fulfill({contentType:'application/json',body:JSON.stringify({status:'completed',message:'Abgeschlossen'})});}
   if(url.searchParams.has('queue')&&polled)url.searchParams.set('job_status','completed');
   if(url.pathname.endsWith('/comparison')){
    if(comparisonMode==='error')return route.fulfill({status:500,body:'unavailable'});
    if(url.searchParams.get('customer_id')==='43')await new Promise(resolve=>setTimeout(resolve,300));
    return route.fulfill({contentType:'application/json',body:JSON.stringify({customer:{customer_id:42,customer_name:'Müller Logistik GmbH',number:'K0042',address_id:0,label:'Hauptadresse',fields:{name:'Müller Logistik GmbH',street:'WeConnect Straße 1',zip:'8010',city:'Graz',country_code:'AT',uid_number:'ATU12345678'}},addresses:[{customer_id:42,customer_name:'Müller Logistik GmbH',number:'K0042',address_id:5,label:'Niederlassung Graz',fields:{name:'Müller Lager',street:'Lagerstraße 5',zip:'8020',city:'Graz',country_code:'AT',uid_number:'ATU12345678'}}]})});
   }
   if(url.pathname.endsWith('/search'))return route.fulfill({contentType:'application/json',body:JSON.stringify({results:url.searchParams.has('customer_id')?[{id:5,label:'Niederlassung Graz'}]:[{id:42,name:'Müller Logistik GmbH',main_customer_number:'K0042',zip:'8010',city:'Graz'}]})});
   if(req.method()==='POST')posts.push(new URLSearchParams(req.postData()));
   const html=execFileSync('php',[path.join(__dirname,'support/shippingnet_address_page.php'),url.search.slice(1),req.postData()||''],{encoding:'utf8'});
   return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
  });
  const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto('https://fixture.invalid/admin/settings/shippingnet-companies');
  assert.ok(await page.getByRole('heading',{name:'Simulation – keine Daten wurden gespeichert',exact:true}).isVisible());
  assert.equal(await page.locator('article').count(),50,'Results paginated');
  assert.equal(await page.evaluate(()=>window.sourceExecuted),undefined,'Raw CSV cannot execute scripts');
  assert.equal(await page.locator('article').first().locator('[data-field=street] .sn-local-value').innerText(),'WeConnect Straße 1');
  assert.equal(await page.locator('article').first().locator('[data-field=street]').getAttribute('class'),'is-different');
  await page.locator('article').first().screenshot({path:'/tmp/weconnect-shippingnet-comparison-desktop.png'});
  const box=page.locator('.sn-address-choice[data-form]').first();
  await box.locator('.sn-customer-search').fill('Müller');await page.waitForFunction(()=>document.querySelector('.sn-choice-feedback').textContent.includes('1 Unternehmen'));
  await box.locator('.sn-customer-choice').selectOption('42');await box.locator('.sn-address-choice-select option[value="5"]').waitFor({state:'attached'});
  await box.locator('.sn-address-choice-select').selectOption('5');await page.locator('#snAction2').selectOption('assign');
  assert.equal(await page.locator('article').first().locator('[data-field=street] .sn-local-value').innerText(),'Lagerstraße 5');
  await page.getByRole('button',{name:'Auswahl im Testlauf prüfen',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('action'),'preview');assert.equal(posts.at(-1).get('decision[2][customer_id]'),'42');assert.equal(posts.at(-1).get('decision[2][customer_address_id]'),'5');assert.equal(posts.at(-1).get('_csrf'),'fixture-csrf');
  assert.equal(await page.locator('#snAction2').inputValue(),'assign');
  await page.locator('#snPreviewPage').fill('2');await page.getByRole('button',{name:'Seite anzeigen',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('action'),'page');
  assert.equal(await page.locator('article').count(),5);
  const retained=JSON.parse(await page.locator('[name="previous_decisions"]').inputValue());assert.equal(retained['2'].customer_id,42,'Selections survive result page changes');
  await page.getByRole('button',{name:'Echten Lauf einreihen',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('action'),'run');assert.equal(JSON.parse(posts.at(-1).get('previous_decisions'))['2'].customer_address_id,5);assert.equal(posts.at(-1).get('sha256'),'a'.repeat(64));
  await page.getByRole('button',{name:'Niederlassungsvorschlag: 54',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('category'),'branch');assert.equal(await page.locator('article').count(),50);
  assert.equal(await page.locator('article[data-status="error"]').count(),0,'Category excludes all other rows');
  await page.locator('#snPreviewPage').fill('2');await page.getByRole('button',{name:'Seite anzeigen',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('current_category'),'branch');assert.equal(await page.locator('article').count(),4,'Pagination applies within category');
  await page.getByRole('button',{name:'Zeile fehlerhaft: 1',exact:true}).click();await page.waitForLoadState();
  assert.equal(await page.locator('article').count(),1);assert.equal(await page.locator('article').getAttribute('data-line'),'5');
  const acrossCategories=JSON.parse(await page.locator('[name="previous_decisions"]').inputValue());assert.equal(acrossCategories['2'].customer_address_id,5,'Decisions retained across categories');
  await page.getByRole('button',{name:'Zugeordnet: 0',exact:true}).click();await page.waitForLoadState();
  assert.equal(await page.locator('article').count(),0);assert.ok(await page.getByText('Keine Einträge in dieser Kategorie.').isVisible());
  await page.getByRole('button',{name:'Alle: 55',exact:true}).click();await page.waitForLoadState();
  await page.setViewportSize({width:390,height:844});
  const heights=await page.locator('.sn-address-choice[data-form]').first().locator('.uk-input,.uk-select').evaluateAll(nodes=>nodes.map(n=>Math.round(n.getBoundingClientRect().height)));
  assert.equal(new Set(heights).size,1,'Form controls retain same height');
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,'Mobile layout has no horizontal overflow');
  await page.locator('article').first().screenshot({path:'/tmp/weconnect-shippingnet-comparison-mobile.png'});
  const currentBox=page.locator('.sn-address-choice[data-form]').first();
  await currentBox.locator('.sn-customer-choice').evaluate(select=>select.add(new Option('Slow candidate','43')));
  const pending=page.waitForRequest(request=>request.url().includes('/comparison?customer_id=43'));
  await currentBox.locator('.sn-customer-choice').selectOption('43');await pending;
  await currentBox.locator('.sn-customer-choice').selectOption('42');
  await page.waitForFunction(()=>document.querySelector('article [data-field=street] .sn-local-value').textContent==='WeConnect Straße 1');
  await page.waitForTimeout(400);assert.equal(await currentBox.locator('.sn-customer-choice').inputValue(),'42','Stale response cannot replace chosen company');
  comparisonMode='error';await currentBox.locator('.sn-customer-choice').selectOption('42');
  await page.waitForFunction(()=>document.querySelector('.sn-comparison-hint').textContent.includes('nicht geladen'));
  assert.equal(await page.locator('article').first().locator('[data-field=street] .sn-local-value').innerText(),'—','Lookup failure clears stale comparison values');
  comparisonMode='normal';
  await page.goto('https://fixture.invalid/admin/settings/shippingnet-companies?queue=1');
  await page.waitForSelector('#snQueueStatus[data-status="completed"]');
  assert.equal(polled,true,'Queue status automatically polled');assert.equal(await page.locator('article').count(),50,'Completed worker reloads result page');
  assert.deepEqual(errors,[]);console.log('shippingnet address browser tests passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
