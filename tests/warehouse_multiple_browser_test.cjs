const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
(async()=>{
 const base='http://127.0.0.1:8097',out=process.env.WAREHOUSE_MULTI_SCREENSHOTS;
 if(!out||!out.startsWith('/private/tmp/weconnect-warehouse-multiple-'))throw Error('Synthetic output required');
 fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});await page.request.get(base+'/reset');
   await page.goto(base+'/offer');
   const internal=page.locator('[data-warehouse-location-picker="internal"]'),external=page.locator('[data-warehouse-location-picker="external"]');
   assert.equal(await internal.locator('[data-location-check]').count(),2);assert.equal(await external.locator('[data-location-check]').count(),2);
   assert.equal(await internal.locator('[data-location-check]:checked').count(),1);
   await page.screenshot({path:out+'/offer-initial-'+width+'.png',fullPage:true});
   await internal.locator('[data-location-check]').nth(1).check();
   await external.locator('[data-location-check]').nth(0).check();await external.locator('[data-location-check]').nth(1).check();
   await internal.locator('input[name="warehouse_email_contact[]"]').nth(0).uncheck();
   await internal.locator('input[name="warehouse_email_pdf[]"]').nth(1).uncheck();
   await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL('**/offer?saved=1');
   let state=await (await page.request.get(base+'/state')).json();
   assert.equal(state.offer.warehouse_locations.length,2);assert.equal(state.offer.warehouse_external_locations.length,2);
   assert.equal(state.offer.warehouse_locations[0].show_booking_email,false);assert.equal(state.offer.warehouse_locations[1].show_order_email,false);
   assert.equal(await internal.locator('[data-location-check]:checked').count(),2);
   await internal.locator('[data-location-search]').fill('St. Michael');
   assert.equal(await internal.locator('[data-location-choice]:visible').count(),1);
   await internal.locator('[data-location-search]').fill('zzzz');assert.equal(await internal.locator('[data-location-no-results]:visible').count(),1);
   await internal.locator('[data-location-search]').fill('');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Offer overflow '+width);
   const boxes=await page.locator('[data-location-search]').evaluateAll(es=>es.map(e=>({x:e.getBoundingClientRect().x,y:e.getBoundingClientRect().y,h:e.getBoundingClientRect().height})));
   if(width>800){assert.ok(Math.abs(boxes[0].y-boxes[1].y)<1,'Search field tops');assert.ok(Math.abs(boxes[0].h-boxes[1].h)<1,'Search field heights');}else assert.ok(boxes[1].y>boxes[0].y);
   assert.equal(await page.locator('.wc-page-header__back').count(),1);
   await page.screenshot({path:out+'/offer-selected-'+width+'.png',fullPage:true});
   await external.locator('[data-location-check]').nth(0).uncheck();await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL('**/offer?saved=1');
   state=await (await page.request.get(base+'/state')).json();assert.equal(state.offer.warehouse_external_locations.length,1);
   await page.goto(base+'/settings');
   const section=page.locator('[data-location-section="external"]');
   await section.locator('[data-add-location]').click();const card=section.locator('[data-location-card]').last();
   await card.locator('[data-location-field="name"]').fill('Externer Testlagerort');
   await card.locator('[data-location-field="address"]').fill('Testweg 22, 8010 Graz, Österreich');
   await card.locator('[data-delivery-day="mon"] [data-day-status]').selectOption('open');
   await card.locator('[data-time-from]').fill('08:00');await card.locator('[data-time-to]').fill('12:00');
   await card.locator('[data-delivery-day="mon"] [data-add-window]').click();
   await card.locator('[data-time-from]').last().fill('11:00');await card.locator('[data-time-to]').last().fill('14:00');
   await page.locator('[data-save-settings]').click();assert.equal(await section.locator('[data-location-error]:visible').count(),1);
   await card.locator('[data-time-from]').last().fill('13:00');
   await page.locator('[data-save-settings]').click();await page.waitForURL('**/settings?saved=1');
   state=await (await page.request.get(base+'/state')).json();let rows=JSON.parse(state.catalog.external_locations_json);assert.equal(rows.length,3);assert.equal(rows[2].delivery_hours.mon[1].from,'13:00');assert.equal(rows[2].address,'Testweg 22, 8010 Graz, Österreich');
   assert.equal(JSON.parse(state.catalog.locations_json).length,2);
   await section.locator('[data-location-card]').last().evaluate(e=>e.open=true);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Settings overflow '+width);
   assert.equal(await page.locator('.wc-page-header__back').count(),1);
   await page.screenshot({path:out+'/settings-'+width+'.png',fullPage:true});
  }
  assert.deepEqual(errors,[]);console.log('PASS desktop/mobile: choices, independent flags, search, removal, save/reload, external address/windows, error recovery, field alignment and no overflow.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
