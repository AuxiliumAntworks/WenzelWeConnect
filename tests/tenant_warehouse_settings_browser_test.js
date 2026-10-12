'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),{chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid(),base='http://127.0.0.1:8088';
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',error=>errors.push(error.message));
  const login=await page.request.get(base+'/system/login/'),csrf=(await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
  const result=await page.request.post(base+'/system/login/',{form:{_csrf:csrf,login:'local-admin',password:fs.readFileSync(runtime+'/ACCESS.txt','utf8').match(/^Passwort: (.+)$/m)[1]}});
  assert.ok(!new URL(result.url()).pathname.startsWith('/system/login'),'Local administrator login failed');
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:900});const response=await page.goto(base+'/system/settings/warehouse-logistics');
   assert.equal(response.status(),200,(await page.locator('body').innerText()).slice(-1200));
   assert.ok(await page.locator('h1.w-page-title:visible').filter({hasText:'Lagerlogistik'}).count()>=1);
   assert.match(await page.locator('body').innerText(),/von Wenzel Logistics GmbH verwalten/);
   assert.equal(await page.locator('input[name="tenant_id"][value="1"]').count(),1);
   assert.equal(await page.locator('input[name="revision"]').count(),1);
   assert.equal(await page.locator('[data-location-list]').count(),1);
   assert.equal(await page.locator('input[name="locations_payload"]').count(),1);
   assert.equal(await page.locator('[data-add-location]').count(),1);
   assert.equal(await page.locator('textarea[name="module_types_text"]').count(),1);
   assert.equal(await page.locator('textarea[name="unit_options_text"]').count(),1);
   assert.equal(await page.locator('textarea[name="storage_types_text"]').count(),1);
   assert.equal(await page.getByText('Lagerlogistik je Mandant noch nicht installiert',{exact:false}).count(),0);
   const initial=await page.locator('[data-location-card]').count();
   await page.locator('[data-add-location]').click();
   assert.equal(await page.locator('[data-location-card]').count(),initial+1);
   const card=page.locator('[data-location-card]').last();
   assert.ok(await card.evaluate(el=>el.open));
   await card.locator('[data-location-field="name"]').fill('Synthetischer Teststandort');
   await card.locator('[data-delivery-day="mon"] [data-day-status]').selectOption('open');
   await card.locator('[data-delivery-day="mon"] [data-time-from]').fill('07:00');
   await card.locator('[data-delivery-day="mon"] [data-time-to]').fill('12:00');
   await card.locator('[data-delivery-day="mon"] [data-add-window]').click();
   assert.equal(await card.locator('[data-time-window]').count(),2);
   await card.locator('[data-remove-location]').click();
   assert.equal(await page.locator('[data-location-card]').count(),initial);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Horizontal overflow at '+width);
   await page.screenshot({path:runtime+'/tenant-warehouse-settings-'+width+'.png',fullPage:true});
  }
  assert.deepEqual(errors,[]);
  console.log('Tenant warehouse settings browser: active tenant, complete catalog fields and responsive layout passed.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
