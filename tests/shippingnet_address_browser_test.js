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
  const context=await browser.newContext({viewport:{width:1440,height:1000}});const posts=[];let polled=false;let comparisonMode='normal';let queueMode='matching';let adoptMode='ok';const adoptions=[];const adoptedFields={shippingnet_number:'',name:'MÜLLER LOGISTIK GMBH',street:'WeConnect Straße 1',zip:'8010',city:'Graz',country_code:'AT',uid_number:'ATU12345678'};
  const vatCheck={status:'valid',checked_at:'2026-09-09 10:00:00',uid:'ATU12345678',name_score:98,address_score:72,vies_name:'Müller Logistik GmbH',vies_address:'Amtliche Straße 1',system_name:'Müller Logistik GmbH',system_address:'WeConnect Straße 1',message:'UID gültig'};
  await context.route('**/*',async route=>{
   const req=route.request();const url=new URL(req.url());
   if(url.pathname.startsWith('/assets/')||url.pathname.startsWith('/vendor/')){
    const file=path.join(root,'public',url.pathname);return route.fulfill({contentType:file.endsWith('.css')?'text/css':'text/javascript',body:fs.readFileSync(file)});
   }
   if(url.pathname.endsWith('/status')){
    if(queueMode==='error')return route.fulfill({status:503,body:'unavailable'});
    if(queueMode==='completed'){polled=true;return route.fulfill({contentType:'application/json',body:JSON.stringify({status:'completed',message:'Abgeschlossen'})});}
    const payload=queueMode==='old'?{status:'running',message:'Adressdatei wird geprüft.'}:{status:'running',message:'Zuordnung wird geprüft: 1100 von 4413 Zeilen.',elapsed_seconds:65,heartbeat_age_seconds:queueMode==='stale'?45:1,progress:{phase:'matching',processed:1100,total:4413,counts:{matched:900,branch:100,manual:70,excluded:20,error:10}}};
    return route.fulfill({contentType:'application/json',body:JSON.stringify(payload)});
   }
   if(url.searchParams.has('queue')&&polled)url.searchParams.set('job_status','completed');
   if(url.pathname.endsWith('/vies'))return route.fulfill({json:{ok:true,valid:true,uid:'ATU12345678',name:'Müller Logistik GmbH',address:'Musterstraße 5 AT-8010 Graz',address_display:'Musterstraße 5\n8010 Graz,\nÖsterreich',address_country:'AT',address_fields:{street:'Musterstraße 5',zip:'8010',city:'Graz',country_code:'AT'}}});
   if(url.pathname.endsWith('/adopt-field')){
    const body=new URLSearchParams(req.postData());adoptions.push(body);
    if(adoptMode==='error')return route.fulfill({status:409,contentType:'application/json',body:JSON.stringify({ok:false,message:'Der WeConnect-Wert wurde inzwischen geändert.'})});
    assert.equal(body.get('expected'),adoptedFields[body.get('field')]);
    adoptedFields[body.get('field')]={shippingnet_number:'SN2',street:'Musterstraße 5'}[body.get('field')];
    return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,comparison:{customer:{customer_id:42,address_id:0,customer_name:'Müller Logistik GmbH',label:'Hauptadresse',fields:adoptedFields,vat_check:vatCheck},addresses:[]}})});
   }
   if(url.pathname.endsWith('/comparison')){
    if(comparisonMode==='error')return route.fulfill({status:500,body:'unavailable'});
    if(url.searchParams.get('customer_id')==='43')await new Promise(resolve=>setTimeout(resolve,300));
    return route.fulfill({contentType:'application/json',body:JSON.stringify({customer:{vat_check:vatCheck,customer_id:42,customer_name:'Müller Logistik GmbH',number:'K0042',address_id:0,label:'Hauptadresse',fields:{shippingnet_number:'SN2',name:'MÜLLER LOGISTIK GMBH',street:'WeConnect Straße 1',zip:'8010',city:'Graz',country_code:'AT',uid_number:'ATU12345678'}},addresses:[{vat_check:vatCheck,customer_id:42,customer_name:'Müller Logistik GmbH',number:'K0042',address_id:5,label:'Niederlassung Graz',fields:{shippingnet_number:'BRANCH-5',name:'Müller Lager',street:'Lagerstraße 5',zip:'8020',city:'Graz',country_code:'AT',uid_number:'ATU12345678'}}]})});
   }
   if(url.pathname.endsWith('/search'))return route.fulfill({contentType:'application/json',body:JSON.stringify({results:url.searchParams.has('customer_id')?[{id:5,label:'Niederlassung Graz'}]:[{id:42,name:'Müller Logistik GmbH',main_customer_number:'K0042',zip:'8010',city:'Graz'}]})});
   if(req.method()==='POST')posts.push(new URLSearchParams(req.postData()));
   const html=execFileSync('php',[path.join(__dirname,'support/shippingnet_address_page.php'),url.search.slice(1),req.postData()||''],{encoding:'utf8'});
   return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
  });
  const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto('https://fixture.invalid/system/settings/shippingnet-companies');
  assert.ok(await page.getByRole('heading',{name:'Ergebnis des Testlaufs',exact:true}).isVisible());
  assert.equal(await page.locator('article').count(),50,'Results paginated');
  assert.deepEqual(await page.locator('article').first().locator('.sn-comparison-table thead th').allTextContents(),['Feld','Shipping.net','WeConnect','VIES']);
  assert.equal(await page.locator('article').first().locator('[data-field=street] .sn-source-value').innerText(),'Musterstraße 5');
  assert.equal(await page.locator('article table').count(),50,'Only one comparison table per address');
  for(const field of ['shippingnet_number','name_addition']) {
   const cell=page.locator('article').first().locator('[data-field='+field+'] td[data-label="VIES"]');
   assert.equal(await cell.innerText(),'Nicht zutreffend');assert.equal(await cell.getAttribute('data-vies-result'),null);
  }
  assert.equal(await page.locator('article .sn-comparison-table').count(),50,'Every result has all comparison columns');
  assert.equal(await page.evaluate(()=>window.sourceExecuted),undefined,'Raw CSV cannot execute scripts');
  assert.equal(await page.locator('article').first().locator('[data-field=street] .sn-local-value').innerText(),'WeConnect Straße 1');
  assert.equal(await page.locator('article').first().locator('[data-field=street]').getAttribute('class'),'is-different');
  assert.equal(await page.locator('article').first().locator('[data-field=shippingnet_number] .sn-local-value').innerText(),'SN2');
  assert.equal(await page.locator('article').first().locator('[data-field=name]').getAttribute('class'),'','Initial comparison ignores case');
  assert.equal(await page.locator('.sn-comparison-context').count(),0);
  assert.equal(await page.locator('article').first().locator('[data-vat-field=name_score]').textContent(),'98 %');
  assert.equal(await page.locator('article').first().locator('[data-vat-field=address_score]').textContent(),'72 %');
  assert.equal(await page.locator('article').first().locator('.sn-vat-status').textContent(),'UID gültig');
  assert.equal(await page.getByText(/Interner Name:/).count(),0);
  assert.equal(await page.getByText('Vergleich mit aktuellen WeConnect-Stammdaten. Abweichungen sind markiert.',{exact:true}).count(),0);
  await page.locator('article').first().screenshot({path:'/tmp/weconnect-shippingnet-comparison-desktop.png'});
  const box=page.locator('.sn-address-choice[data-form]').first();
  await box.locator('.sn-customer-search').fill('Müller');await box.locator('.wc-company-picker__result').waitFor();
  await box.locator('.wc-company-picker__result').click();await box.locator('.sn-address-choice-select option[value="5"]').waitFor({state:'attached'});
  assert.equal(await page.locator('article').first().locator('[data-field=name]').getAttribute('class'),'','Dynamic comparison ignores case');
  await box.locator('.sn-address-choice-select').selectOption('5');await page.locator('#snAction2').selectOption('assign');
  assert.equal(await page.locator('article').first().locator('[data-field=street] .sn-local-value').innerText(),'Lagerstraße 5');
  assert.equal(await page.locator('article').first().locator('[data-field=shippingnet_number] .sn-local-value').innerText(),'BRANCH-5');
  assert.equal(await page.locator('article').first().locator('[data-vat-field=address_score]').textContent(),'72 %','Branch retains company check with scope explanation');
  assert.equal(await page.locator('.sn-decision-action').first().inputValue(),'assign');
  await page.locator('#snPreviewPage').fill('2');await page.getByRole('button',{name:'Seite anzeigen',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('action'),'page');
  assert.equal(await page.locator('article').count(),5);
  const retained=JSON.parse(await page.locator('[name="previous_decisions"]').inputValue());assert.deepEqual(retained,{},'Immediate decisions are not silently queued');
  await page.getByRole('button',{name:'Echten Lauf einreihen',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('action'),'run');assert.deepEqual(JSON.parse(posts.at(-1).get('previous_decisions')),{});assert.equal(posts.at(-1).get('sha256'),'a'.repeat(64));
  await page.getByRole('button',{name:'Niederlassungsvorschlag: 54',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('category'),'branch');assert.equal(await page.locator('article').count(),50);
  assert.equal(await page.locator('article[data-status="error"]').count(),0,'Category excludes all other rows');
  await page.locator('#snPreviewPage').fill('2');await page.getByRole('button',{name:'Seite anzeigen',exact:true}).click();await page.waitForLoadState();
  assert.equal(posts.at(-1).get('current_category'),'branch');assert.equal(await page.locator('article').count(),4,'Pagination applies within category');
  await page.getByRole('button',{name:'Zeile fehlerhaft: 1',exact:true}).click();await page.waitForLoadState();
  assert.equal(await page.locator('article').count(),1);assert.equal(await page.locator('article').getAttribute('data-line'),'5');
  const acrossCategories=JSON.parse(await page.locator('[name="previous_decisions"]').inputValue());assert.deepEqual(acrossCategories,{},'No stale queued decisions');
  await page.getByRole('button',{name:'Zugeordnet: 0',exact:true}).click();await page.waitForLoadState();
  assert.equal(await page.locator('article').count(),0);assert.ok(await page.getByText('Keine Einträge in dieser Kategorie.').isVisible());
  await page.getByRole('button',{name:'Alle: 55',exact:true}).click();await page.waitForLoadState();
  await page.setViewportSize({width:390,height:844});
  const heights=await page.locator('.sn-address-choice[data-form]').first().locator('.uk-input:visible,.uk-select:visible').evaluateAll(nodes=>nodes.map(n=>Math.round(n.getBoundingClientRect().height)));
  assert.equal(new Set(heights).size,1,'Form controls retain same height');
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,'Mobile layout has no horizontal overflow');
  await page.locator('article').first().screenshot({path:'/tmp/weconnect-shippingnet-comparison-mobile.png'});
  const currentBox=page.locator('.sn-address-choice[data-form]').first();
  await currentBox.locator('.sn-customer-choice').evaluate(select=>select.add(new Option('Slow candidate','43')));
  const pending=page.waitForRequest(request=>request.url().includes('/comparison?customer_id=43'));
  await currentBox.locator('.sn-customer-choice').selectOption('43',{force:true});await pending;
  await currentBox.locator('.sn-customer-choice').selectOption('42',{force:true});
  await page.waitForFunction(()=>document.querySelector('article [data-field=street] .sn-local-value').textContent==='WeConnect Straße 1');
  await page.waitForTimeout(400);assert.equal(await currentBox.locator('.sn-customer-choice').inputValue(),'42','Stale response cannot replace chosen company');
  comparisonMode='error';await currentBox.locator('.sn-customer-choice').selectOption('42',{force:true});
  await page.waitForFunction(()=>document.querySelector('.sn-comparison-hint').textContent.includes('nicht geladen'));
  assert.equal(await page.locator('article').first().locator('[data-field=street] .sn-local-value').innerText(),'—','Lookup failure clears stale comparison values');
  assert.equal(await page.locator('article').first().locator('.sn-vat-result').isVisible(),false,'Lookup failure hides stale UID status');
  assert.equal(await page.locator('article').first().locator('.sn-vat-status').textContent(),'','Stale status cleared');
  comparisonMode='normal';
  await page.addInitScript(()=>{const original=window.setTimeout;window.setTimeout=(fn,ms,...args)=>original(fn,[3000,10000].includes(ms)?100:ms,...args);});
  await page.goto('https://fixture.invalid/system/settings/shippingnet-companies?queue=1');
  await page.waitForFunction(()=>document.querySelector('.sn-queue-message').textContent.includes('1100 von 4413'));
  assert.equal(await page.locator('.sn-queue-progress').getAttribute('value'),'24');
  assert.equal(await page.locator('[data-progress-count=matched]').innerText(),'900');
  assert.ok((await page.locator('.sn-queue-timing').innerText()).includes('1 Min. 5 Sek.'));
  assert.equal(await page.locator('.sn-queue-waiting').isVisible(),false);
  await page.locator('#snQueueStatus').screenshot({path:'/tmp/weconnect-shippingnet-live-status.png'});
  queueMode='error';await page.locator('.sn-queue-live-error').waitFor({state:'visible'});
  assert.equal(await page.locator('.sn-queue-progress').getAttribute('value'),'24','Polling failure preserves last known progress');
  queueMode='stale';await page.waitForFunction(()=>document.querySelector('.sn-queue-heartbeat').textContent.includes('45 Sekunden'));
  assert.ok((await page.locator('.sn-queue-heartbeat').innerText()).includes('kein neuer Fortschritt'));
  queueMode='old';await page.waitForFunction(()=>document.querySelector('.sn-queue-message').textContent==='Adressdatei wird geprüft.');
  assert.equal(await page.locator('.sn-queue-progress').getAttribute('value'),null,'Old jobs without progress use indeterminate bar');
  queueMode='completed';

  await page.waitForSelector('#snQueueStatus[data-status="completed"]');
  assert.equal(polled,true,'Queue status automatically polled');assert.equal(await page.locator('article').count(),50,'Completed worker reloads result page');
  await page.goto('https://fixture.invalid/system/settings/shippingnet-companies?identity=1');
  const identityRow=page.locator('article').first();
  assert.equal(await identityRow.getAttribute('data-status'),'matched');
  assert.equal(await identityRow.locator('.sn-customer-search').inputValue(),'MÜLLER LOGISTIK GMBH','Preselected company uses its real name');
  assert.equal(await identityRow.locator('.wc-company-picker__selected strong').innerText(),'MÜLLER LOGISTIK GMBH');
  assert.equal((await identityRow.innerText()).includes('Ausgewähltes Unternehmen #'),false);
  assert.ok((await identityRow.innerText()).includes('identische UID, Firmenname und vollständige Adresse'));
  assert.equal(await identityRow.locator('.sn-address-choice[data-form]').count(),1,'Explicit correction decisions also available for mapped identities');
  assert.equal(await identityRow.locator('[data-field=shippingnet_number] .sn-local-value').innerText(),'—','Preview honestly shows not-yet-stored local number');
  await page.goto('https://fixture.invalid/system/settings/shippingnet-companies?field=1');
  const fieldRow=page.locator('article').first();
  const numberButton=fieldRow.getByRole('button',{name:'Shipping.net-Nummer übernehmen',exact:true});
  await numberButton.waitFor({state:'visible'});
  assert.equal(await fieldRow.locator('.sn-adopt-field[data-adopt-field=name]').isVisible(),false,'No case-only adoption button');
  page.once('dialog',dialog=>dialog.dismiss());await numberButton.click();assert.equal(adoptions.length,0,'Cancel does not save');
  page.once('dialog',dialog=>dialog.accept());await numberButton.click();
  await page.waitForFunction(()=>document.querySelector('article .sn-adopt-feedback').textContent.includes('Wert gespeichert'));
  assert.equal(adoptions.length,1);assert.equal(adoptions[0].get('field'),'shippingnet_number');assert.equal(adoptions[0].get('expected'),'');assert.equal(adoptions[0].get('customer_id'),'42');assert.equal(adoptions[0].get('_csrf'),'fixture-csrf');assert.equal(adoptions[0].has('value'),false,'Client never supplies imported value');
  assert.equal(await fieldRow.locator('[data-field=shippingnet_number] .sn-local-value').innerText(),'SN2');
  assert.equal(await fieldRow.locator('[data-field=street] .sn-local-value').innerText(),'WeConnect Straße 1','Number adoption preserves local street');
  assert.equal(await numberButton.isVisible(),false,'Adopted field no longer differs');
  assert.equal(await fieldRow.locator('.sn-customer-search').inputValue(),'Müller Logistik GmbH','Adoption refreshes existing option label');
  assert.equal(await fieldRow.locator('.wc-company-picker__selected strong').innerText(),'Müller Logistik GmbH','Selection card also refreshes the real company name');
  adoptMode='error';page.once('dialog',dialog=>dialog.accept());await fieldRow.locator('.sn-adopt-field[data-adopt-field=street]').click();
  await page.waitForFunction(()=>document.querySelector('article .sn-adopt-feedback').textContent.includes('inzwischen geändert'));
  assert.equal(await fieldRow.locator('[data-field=street] .sn-local-value').innerText(),'WeConnect Straße 1','Rejected edit leaves displayed value intact');
  await fieldRow.screenshot({path:'/tmp/weconnect-shippingnet-field-adoption.png'});
  assert.deepEqual(errors,[]);console.log('shippingnet address browser tests passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
