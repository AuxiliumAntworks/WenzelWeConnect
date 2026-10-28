const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'@playwright/test');
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const templates=require('../app/Resources/freight-converter/templates.json').filter(t=>!t.test);
const base=process.env.CONVERTER_TEST_URL||'http://127.0.0.1:8099/system/tools/freight-converter';
const output=process.env.CONVERTER_TEST_OUTPUT||process.cwd();
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try {
 const context=await browser.newContext({viewport:{width:1440,height:1000}}),page=await context.newPage(),errors=[];
 page.on('pageerror',e=>errors.push(e.message));
 const detail=base+'/templates?id=umicore-bleidispo';
 await page.goto(detail+'&actor=7');if(await page.locator('#template-customerId').inputValue()!==''){await page.getByRole('button',{name:'Unternehmen entfernen',exact:true}).click();await page.getByRole('button',{name:'Vorlage speichern',exact:true}).click();await page.waitForURL('**&saved=1');}
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});
  for(const t of templates){
   await page.goto(base+'/templates?id='+t.id);
   assert.equal(await page.locator('#template-customer-search').count(),1,t.id);assert.equal(await page.locator('.wc-company-picker__badge').innerText(),'Livesuche');
   assert.equal(await page.locator('[data-output-field]').count(),22);
   for(const pair of [['ladestelle','ladeort'],['entladestelle','entladeort']]){const y=await page.locator(pair.map(k=>'[data-output-field='+k+'] input').join(',')).evaluateAll(es=>es.map(e=>e.getBoundingClientRect().y));if(width===1440)assert.equal(y[0],y[1],t.id+' location pair');}
   assert.equal(await page.locator('.wc-page-header__back').count(),1);assert.equal(await page.evaluate(()=>Math.max(document.documentElement.scrollWidth,document.body.scrollWidth)),width,t.id+' overflow');
   const bounds=await page.locator('form .freight-template-grid .wc-field:not(.freight-template-wide) input:not([type="hidden"])').evaluateAll(es=>es.map(e=>({y:e.getBoundingClientRect().y,h:e.getBoundingClientRect().height})));
   for(let i=1;i<bounds.length;i++)if(width===390)assert(bounds[i].y>bounds[i-1].y,t.id);else if(i%2)assert.deepEqual(bounds[i],bounds[i-1],t.id+' alignment');
  }
 }
 await page.setViewportSize({width:1440,height:1000});await page.goto(detail);
 const search=page.locator('#template-customer-search'),id=page.locator('#template-customerId'),save=page.getByRole('button',{name:'Vorlage speichern',exact:true});
 await page.screenshot({path:path.join(output,'customer-empty-desktop.png'),fullPage:true});
 for(const key of ['ladenummer','entladenummer','preis','anzahlpaletten']){const field=page.locator('[data-output-field='+key+']');assert.match(await field.innerText(),/Nicht verwendet/);assert.equal(await field.locator('input').isDisabled(),true);assert.equal(await field.locator('input').inputValue(),'');assert.equal(await field.locator('input').getAttribute('name'),null);}
 for(const key of ['ladedatum','entladedatum','abrechnungsreferenz'])assert.match(await page.locator('[data-output-field='+key+']').innerText(),/Aus Import/);
 await search.fill('Umicore');await page.getByRole('option',{name:/Umicore Testkunde/}).waitFor();
 await page.screenshot({path:path.join(output,'customer-results-desktop.png'),fullPage:true});
 await save.click();assert.equal(await search.getAttribute('aria-invalid'),'true');assert.equal(await search.evaluate(e=>e===document.activeElement),true);
 await page.screenshot({path:path.join(output,'customer-error-desktop.png'),fullPage:true});
 await search.fill('001234');await page.getByRole('option',{name:/Sehr langer Testkunde/}).waitFor();await search.press('ArrowDown');await search.press('Enter');assert.equal(await id.inputValue(),'102');assert.equal(await search.getAttribute('aria-invalid'),'false');assert.equal(await page.locator('#template-auftraggeberGp').inputValue(),'400056');
 await save.click();await page.waitForURL('**&saved=1');await page.reload();assert.equal(await id.inputValue(),'102');assert.match(await page.locator('.wc-company-picker__selected').innerText(),/Sehr langer Testkunde/);assert.equal(await page.locator('#template-auftraggeberGp').inputValue(),'400056');
 await page.screenshot({path:path.join(output,'customer-selected-desktop.png'),fullPage:true});
 await page.goto(base+'/templates');
 const linked=page.locator('article').filter({has:page.locator('a[href$="id=umicore-bleidispo"]')}).locator('[data-customer-link]');
 assert.equal(await linked.getAttribute('data-customer-link'),'linked');assert.equal(await linked.getAttribute('aria-label'),'Mit WeConnect-Unternehmen verknüpft');assert.equal(await linked.locator('[uk-icon=link] svg').count(),1);
 assert.equal(await page.locator('[data-customer-link=unlinked]').count(),22);
 for(const width of [1440,390]){await page.setViewportSize({width,height:1000});await page.goto(base+'/templates');assert.equal(await page.locator('.wc-page-header__back').count(),1);assert.equal(await page.evaluate(()=>Math.max(document.documentElement.scrollWidth,document.body.scrollWidth)),width);await linked.scrollIntoViewIfNeeded();await linked.focus();await page.getByText('Mit WeConnect-Unternehmen verknüpft',{exact:true}).waitFor();await page.screenshot({path:path.join(output,'customer-link-overview-'+width+'.png'),fullPage:true});}
 await page.setViewportSize({width:1440,height:1000});

 await page.goto(base+'/templates?id=zellstoff-poels');await search.fill('001234');await page.getByRole('option',{name:/Sehr langer Testkunde/}).click();
 const pair=await page.locator('#template-auftraggeberGp,#template-customer-search').evaluateAll(es=>es.map(e=>({y:e.getBoundingClientRect().y,h:e.getBoundingClientRect().height})));assert.deepEqual(pair[0],pair[1]);const labels=await page.locator('label[for=template-auftraggeberGp] .wc-field__label,.wc-company-picker__label label').evaluateAll(es=>es.map(e=>e.getBoundingClientRect().y));assert.equal(labels[0],labels[1]);await page.screenshot({path:path.join(output,'customer-paired-selected-desktop.png'),fullPage:true});await page.goto(detail);
 await page.setViewportSize({width:390,height:844});await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:path.join(output,'customer-selected-mobile.png'),fullPage:true});assert.equal(await page.evaluate(()=>Math.max(document.documentElement.scrollWidth,document.body.scrollWidth)),390);
 await page.getByRole('button',{name:'Unternehmen entfernen',exact:true}).click();assert.equal(await id.inputValue(),'');await save.click();await page.waitForURL('**&saved=1');await page.reload();assert.equal(await id.inputValue(),'');
 await page.goto(base+'/templates');assert.equal(await linked.getAttribute('data-customer-link'),'unlinked');assert.equal(await linked.locator('[uk-icon=ban] svg').count(),1);await page.goto(detail);
 // Server-side checks cannot be bypassed by editing the hidden ID or submitting only free text.
 const values=await page.locator('form[data-freight-template-form]').evaluate(f=>Object.fromEntries(new FormData(f)));
 for(const bad of ['103','104','999999','-1']){const res=await context.request.post(detail,{form:{...values,'values[customerId]':bad}});assert.equal(res.status(),422,bad);assert.match(await res.text(),/id="template-customer-search"[^>]*aria-invalid="true"/);}
 const typed=await context.request.post(detail,{form:{...values,'values[customerId]':'',customer_search:'Nicht ausgewählt'}});assert.equal(typed.status(),422);
 await search.fill('Gesperrter');await page.getByText('Keine passenden Unternehmen gefunden.',{exact:true}).waitFor();await page.screenshot({path:path.join(output,'customer-no-results-mobile.png'),fullPage:true});
 await save.click();assert.equal(await search.getAttribute('aria-invalid'),'true');await page.screenshot({path:path.join(output,'customer-error-mobile.png'),fullPage:true});
 await search.fill('Umicore');await page.getByRole('option',{name:/Umicore Testkunde/}).click();await save.click();await page.waitForURL('**&saved=1');assert.equal(await id.inputValue(),'101');
 for(const actor of [8,9,10,11]){
  const ctx=await browser.newContext(),p=await ctx.newPage();const res=await p.goto(detail+'&actor='+actor);
  if(actor===8){assert.equal(await p.locator('#template-customer-search').getAttribute('readonly'),'');assert.equal(await p.getByRole('button',{name:'Vorlage speichern',exact:true}).count(),0);assert.equal(await p.locator('.wc-company-picker__clear').isVisible(),false);}
  const response=await ctx.request.get(base+'/templates/customers?q=Umicore');assert.equal(response.status(),actor===10||actor===11?403:200);
  if(actor===9)assert.equal(await p.getByRole('button',{name:'Vorlage speichern',exact:true}).count(),1);
  await ctx.close();
 }
 let res=await context.request.get(base+'/templates/customers?q=Mengentest');assert.equal((await res.json()).items.length,20);
 res=await context.request.get(base+'/templates/customers?q=Gesperrter&tenant=4');assert.deepEqual((await res.json()).items,[]);
 res=await context.request.get(base+'/templates/customers?q%5B%5D=x');assert.equal(res.status(),422);
 // Success message removal is isolated from important errors and retry actions.
 await page.goto(base);await page.waitForFunction(()=>document.querySelector('[data-freight-converter]').dataset.databaseReady==='true');assert.equal(await page.locator('#persistence-status').isVisible(),false);assert.equal(await page.getByText('Einstellungen aus der Datenbank geladen.',{exact:true}).count(),0);await page.screenshot({path:path.join(output,'converter-no-loaded-hint-mobile.png'),fullPage:true});
 await page.route('**/freight-converter/state?*',route=>route.fulfill({status:503,contentType:'application/json',body:JSON.stringify({error:'Synthetischer Speicherfehler'})}));
 await page.reload();await page.getByText('Synthetischer Speicherfehler',{exact:true}).waitFor();assert.equal(await page.locator('#persistence-status').getAttribute('role'),'alert');assert.equal(await page.locator('#persistence-retry').isVisible(),true);
 assert.deepEqual(errors,[]);console.log('Customer browser: OK — all 23 fields desktop/mobile, shared picker, alignment, search/select/keyboard/remove/save/reload, unchanged GP, inline/server errors, permissions/status, bounded lookup, success hint hidden and failure/retry retained');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
