'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const root=path.resolve(__dirname,'..'),before=process.env.LOAD_LABELS_BASELINE_ROOT,out=process.env.LOAD_LABELS_EVIDENCE||path.join(require('node:os').tmpdir(),'weconnect-load-labels-browser');
fs.mkdirSync(out,{recursive:true});
const cases=[['spot','intermodal_fixed_page.php','block-spot'],['intermodal','intermodal_fixed_page.php','new-offer'],['internal','internal_transport_request_page.php'],['search','spot_price_request_search_page.php'],['price-list','ftl_price_list_page.php'],['groups','tenant_offer_group_overview_preview.php','{"load_labels":"1"}'],['groups-locked','tenant_offer_group_overview_preview.php','{"load_labels":"1","locked":"1"}']];
(async()=>{const browser=await chromium.launch({headless:true,channel:'chrome'});const results=[];
try{for(const [name,fixture,...args] of cases.filter(c=>!process.env.LOAD_LABELS_ONLY || process.env.LOAD_LABELS_ONLY.split(',').includes(c[0])))for(const width of [1440,390]){
 let prior;
 for(const [phase,source] of [...(before?[['before',before]]:[]),['after',root]]){
 const page=await browser.newPage({viewport:{width,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const u=new URL(route.request().url());
  if(u.hostname!=='load-labels.test')return route.abort();
  if(u.pathname==='/fixture')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(source,'tests/support',fixture),...args],{cwd:source})});
  const f=path.join(source,'public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.abort();
 });
 await page.goto('http://load-labels.test/fixture');await page.locator('body').waitFor();
 if(name==='internal')await page.locator('[name=service_type]').selectOption('ftl');
 if(name==='price-list'){
  await page.locator('[name=ftl_loading_place]').fill('Synthetische Ladestelle mit langem Standortnamen');
  await page.waitForFunction(()=>document.querySelector('[name=ftl_price_source]')._wenzelEditorJS);
  await page.evaluate(async()=>{const e=document.querySelector('[name=ftl_price_source]')._wenzelEditorJS;await e.isReady;await e.render({blocks:[{type:'paragraph',data:{text:'DE | München | 1.250,00'}},{type:'paragraph',data:{text:'AT | Graz | 850,00'}}]});});
  await page.locator('[data-ftl-preview]').click();
  await page.locator('[data-ftl-preview-output] table').first().waitFor();
 }
 const data=await page.evaluate(()=>({width:document.documentElement.scrollWidth,controls:[...document.querySelectorAll('input,select,textarea')].filter(e=>!e.name.includes('csrf') && e.name!=='form_token' && e.name!=='ftl_price_source').map(e=>({name:e.name,type:e.type,value:e.value,options:e.options?[...e.options].map(o=>o.value):null})),back:[...document.querySelectorAll('a')].filter(e=>/Zurück/.test(e.textContent)).map(e=>({href:e.getAttribute('href'),header:!!e.closest('header')}))}));
 const text=await page.locator('body').innerText();
 if(phase==='after'){
  if(name.startsWith('groups')){
   assert.ok(text.includes('Teil- und Komplettladung 1'));
   const labels=await page.locator('.w-service-group-label').evaluateAll(es=>es.map(e=>({width:e.getBoundingClientRect().width,scroll:e.scrollWidth,client:e.clientWidth,text:e.textContent,parentWidth:e.parentElement.getBoundingClientRect().width,parentHeight:e.parentElement.getBoundingClientRect().height,height:e.getBoundingClientRect().height})));
   assert.equal(labels.length,6);for(const l of labels){assert.ok(l.width<=112,'Expanded marker too wide');assert.ok(l.scroll<=l.client+1,'Expanded marker clipped');assert.ok(l.width<=l.parentWidth+1 && l.height<=l.parentHeight+1,'Expanded marker escapes its button');}
  }
  if(name==='spot')assert.ok(text.includes('Stückgut / Teilladung')&&text.includes('Komplettladung'));
  if(name==='intermodal')assert.ok(text.includes('Komplettladung-Relation'));
  if(name==='internal')assert.equal(await page.locator('[name=service_type] option[value=ftl]').textContent(),'Komplettladung');
  if(name==='price-list')assert.ok((await page.locator('[data-ftl-preview-output] th').allTextContents()).includes('Preis je Komplettladung'));
  if(prior){assert.deepEqual(data.controls,prior.controls,name+' fields/values changed');assert.deepEqual(data.back,prior.back,name+' back actions changed');assert.ok(data.width<=prior.width+1,name+' gained horizontal overflow');}
 }
 await page.screenshot({path:path.join(out,`${phase}-${name}-${width}.png`),fullPage:true,animations:'disabled'});
 results.push({phase,name,width,documentWidth:data.width,back:data.back,errors});prior=data;await page.close();
 }
}
fs.writeFileSync(path.join(out,'results.json'),JSON.stringify(results,null,2));console.log('PASS: seven actual forms/views at desktop/mobile; before/after fields, values, options, back actions and overflow; populated live price preview.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});
