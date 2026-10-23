'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..');assert(root.startsWith('/private/tmp/'),'Use isolated copy');
 const out=path.join(root,'tmp/customer-access-tabs-qa');fs.mkdirSync(out,{recursive:true});
 const pages={};
 for(const enabled of [0,1])for(const scenario of ['empty','populated']){
  pages[`/${enabled}/${scenario}`]=execFileSync('php',['-r','$_ENV["TRANSPORT_DOCUMENT_ORDERS_ENABLED"]=$argv[1]; $_GET["scenario"]=$argv[2]; $paymentFixture=static fn($c)=>["customerDocumentOrderAccess"=>$argv[2]==="empty"?null:["code"=>"TEST-DOCUMENT-CODE","version"=>str_repeat("a",64),"is_active"=>1]];require "tests/support/customer_form_sections_page.php";',String(enabled),scenario],{cwd:root,encoding:'utf8'});
 }
 const browser=await chromium.launch({headless:true});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',r=>{const u=new URL(r.request().url());if(pages[u.pathname])return r.fulfill({contentType:'text/html',body:pages[u.pathname]});const f=path.resolve(root,'public','.'+u.pathname);return f.startsWith(root+'/public/')&&fs.existsSync(f)&&fs.statSync(f).isFile()?r.fulfill({path:f}):r.abort();});
  const selected=async(id)=>{assert.equal(await page.locator('#'+id+'-tab').getAttribute('aria-selected'),'true');assert(await page.locator('#'+id).isVisible());assert.equal(await page.locator('[data-customer-access-panel]:visible').count(),1);};
  for(const width of [1440,390,320])for(const enabled of [0,1])for(const scenario of ['empty','populated']){
   await page.setViewportSize({width,height:1000});await page.goto(`http://access-tabs.test/${enabled}/${scenario}#customer-edit-access`);
   const nav=page.getByRole('tablist',{name:'Zugangsarten',exact:true});
   assert.equal(await nav.getByRole('tab').count(),enabled?4:3);
   await selected('customer-request-access');
   const before=await page.locator('#customer-edit-access form').evaluateAll(forms=>forms.map(f=>({action:f.getAttribute('action'),fields:[...new FormData(f).entries()]})));
   for(const [id,title] of [['customer-request-access','Anfrageformular'],['customer-order-access','Bestellformular'],...(enabled?[['customer-document-order-access','Dokumentbestellung']]:[]),['customer-price-lists','Preislisten']]){
    await nav.getByRole('tab',{name:title,exact:true}).click();await selected(id);
    assert((await page.url()).endsWith('#'+id));assert(await page.locator('.wc-page-header__back').count()===1);
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Horizontal page overflow');
    if(width!==320 && enabled)await page.screenshot({path:path.join(out,`${width}-${scenario}-${id}.png`),fullPage:true});
   }
   assert.deepEqual(await page.locator('#customer-edit-access form').evaluateAll(forms=>forms.map(f=>({action:f.getAttribute('action'),fields:[...new FormData(f).entries()]}))),before,'Tab switch changes form payloads');
   await nav.getByRole('tab',{name:'Preislisten',exact:true}).press('Home');await selected('customer-request-access');
   await nav.getByRole('tab',{name:'Anfrageformular',exact:true}).press('ArrowRight');await selected('customer-order-access');
   await page.goBack();await selected('customer-request-access');await page.goForward();await selected('customer-order-access');
   await page.reload();await selected('customer-order-access');
   await page.getByRole('tab',{name:'Stammdaten',exact:true}).click();
   await page.locator('#customer-order-access select[name=pickup_address_id]').first().evaluate(el=>{el.setCustomValidity('Synthetischer Pflichtfeldfehler');el.reportValidity();});
   await selected('customer-order-access');assert.equal(await page.locator('#customer-order-access select[name=pickup_address_id]').first().evaluate(el=>el===document.activeElement),true,'Hidden invalid control was not focused');
   await page.locator('#customer-order-access select[name=pickup_address_id]').first().evaluate(el=>el.setCustomValidity(''));
   if(enabled){await page.goto(`http://access-tabs.test/${enabled}/${scenario}?document_access_result=1#customer-edit-access`);await selected('customer-document-order-access');await page.waitForFunction(()=>{const el=document.querySelector('#customer-document-order-access-tab'),a=el.getBoundingClientRect(),b=el.parentElement.getBoundingClientRect();return a.left>=b.left-1&&a.right<=b.right+1;},{},{timeout:3000});assert(await page.locator('#customer-document-order-access-tab').evaluate(el=>{const a=el.getBoundingClientRect(),b=el.parentElement.getBoundingClientRect();return a.left>=b.left-1&&a.right<=b.right+1;}),'Selected deep-link tab outside strip '+JSON.stringify(await page.locator('#customer-document-order-access-tab').evaluate(el=>{const a=el.getBoundingClientRect(),b=el.parentElement.getBoundingClientRect();return {a:a.toJSON(),b:b.toJSON(),scroll:el.parentElement.scrollLeft};})));}
   await page.goto(`http://access-tabs.test/${enabled}/${scenario}?price_list_generated=1#customer-edit-access`);await selected('customer-price-lists');
  }
  // Without scripting every original access form remains reachable.
  const nojs=await browser.newPage({javaScriptEnabled:false});await nojs.route('**/*',r=>r.fulfill({contentType:'text/html',body:pages['/1/populated']}));await nojs.goto('http://access-tabs.test/1/populated');
  for(const id of ['customer-request-access','customer-order-access','customer-document-order-access','customer-price-lists'])assert(await nojs.locator('#'+id).isVisible());
  assert.deepEqual(errors,[]);console.log('Access tabs: desktop/mobile/320px, empty/populated, flag on/off, keyboard, deep links/reload/history, preserved form payloads, hidden-error reveal, result tabs and no-JS passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
