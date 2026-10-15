'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),{chromium}=require('playwright');
const base=process.env.WAREHOUSE_ADDRESS_URL||'http://127.0.0.1:8994';
assert.ok(/^http:\/\/127\.0\.0\.1:\d+$/.test(base),'Synthetic localhost only');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const width of [1440,800,390,320]){
   await page.setViewportSize({width,height:1000});await page.goto(base+'/warehouse');
   const section=page.locator('[data-location-section="internal"]'),card=section.locator('[data-location-card]').first();
   const field=key=>card.locator('[data-location-field="'+key+'"]');
   for(const key of ['street','postal_code','city'])assert.equal(await field(key).inputValue(),'');
   const country=card.getByRole('combobox',{name:'Land',exact:true});
   assert.equal(await country.inputValue(),'');await country.fill('oster');await card.getByRole('option',{name:'Österreich (AT)',exact:true}).click();assert.equal(await field('country_code').inputValue(),'AT');
   await field('street').fill('Musterstraße 12/3 <Test> & Anlieferung');await field('postal_code').fill('00123');await field('city').fill('Groß Sankt Florian');
   for(const day of ['mon','tue','wed','thu','fri']){
    const row=card.locator('[data-delivery-day="'+day+'"]');await row.locator('[data-day-status]').selectOption('open');
    await row.locator('[data-time-from]').fill('08:00');await row.locator('[data-time-to]').fill('16:00');
   }
   if(width>=1200){
    const controls=await Promise.all([card.locator('[data-day-status]').first(),card.locator('[data-time-from]').first(),card.locator('[data-time-to]').first()].map(l=>l.boundingBox()));
    assert.ok(Math.abs(controls[0].y-controls[1].y)<2,'Status/time alignment');assert.ok(Math.abs(controls[1].y-controls[2].y)<2,'From/to alignment');
    const address=await Promise.all(['postal_code','city'].map(k=>field(k).boundingBox()));assert.ok(Math.abs(address[0].y-address[1].y)<2,'Address alignment');
   }
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Page overflow '+width);
   for(const input of await card.locator('input:visible:not([aria-hidden="true"]),select:visible:not([aria-hidden="true"]),button:visible').all()){
    const b=await input.boundingBox();assert.ok(b.x>=0 && b.x+b.width<=width+1,'Control overflow '+width);
   }
   for(const row of await card.locator('[data-time-window]').all()){
    const boxes=await Promise.all(['[data-time-from]','[data-time-to]','[data-remove-window]'].map(sel=>row.locator(sel).boundingBox()));
    for(let i=0;i<boxes.length;i++)for(let j=i+1;j<boxes.length;j++){const a=boxes[i],b=boxes[j];assert.ok(a.x+a.width+7<=b.x || b.x+b.width+7<=a.x || a.y+a.height<=b.y+1 || b.y+b.height<=a.y+1,'Overlapping time controls '+width+' '+JSON.stringify(boxes));}
   }
   assert.equal(await page.locator('header [data-settings-back]').count(),1);
   const height=(await card.locator('[data-delivery-days]').boundingBox()).height;
   if(width===1440)assert.ok(height<600,'Delivery hours must remain compact');
   if(process.env.WAREHOUSE_ADDRESS_EVIDENCE){fs.mkdirSync(process.env.WAREHOUSE_ADDRESS_EVIDENCE,{recursive:true});await page.screenshot({path:process.env.WAREHOUSE_ADDRESS_EVIDENCE+'/filled-'+width+'.png',fullPage:true});}
   const monday=card.locator('[data-delivery-day="mon"]');await monday.locator('[data-add-window]').click();
   await monday.locator('[data-time-from]').last().fill('13:00');await monday.locator('[data-time-to]').last().fill('17:00');
   await page.locator('[data-save-settings]').click();assert.match(await section.locator('[data-location-error]').innerText(),/überschneiden/);
   await monday.locator('[data-time-to]').first().fill('12:00');
   if(process.env.WAREHOUSE_ADDRESS_EVIDENCE)await card.screenshot({path:process.env.WAREHOUSE_ADDRESS_EVIDENCE+'/multiple-windows-'+width+'.png'});
await page.locator('[data-save-settings]').click();
   const payload=await section.locator('[data-locations-payload]').inputValue(),rows=JSON.parse(payload);
   assert.equal(rows[0].street,'Musterstraße 12/3 <Test> & Anlieferung');assert.equal(rows[0].postal_code,'00123');assert.equal(rows[0].city,'Groß Sankt Florian');assert.equal(rows[0].country_code,'AT');assert.equal(rows[0].delivery_hours.mon.length,2);
   const response=await page.request.post(base+'/warehouse',{form:{locations_payload:payload}});assert.equal(response.status(),200);assert.deepEqual(await response.json(),rows);
   await monday.locator('[data-day-status]').selectOption('closed');assert.equal(await monday.locator('[data-add-window]').isVisible(),false);await page.locator('[data-save-settings]').click();assert.deepEqual(JSON.parse(await section.locator('[data-locations-payload]').inputValue())[0].delivery_hours.mon,[]);
   await monday.locator('[data-day-status]').selectOption('open');assert.equal(await monday.locator('[data-time-window]').count(),2);
   await monday.locator('[data-remove-window]').last().click();assert.equal(await monday.locator('[data-time-window]').count(),1);
   await monday.locator('[data-day-status]').selectOption('unknown');await field('street').fill('');await field('postal_code').fill('');await field('city').fill('');await page.locator('[data-save-settings]').click();
   await country.fill('de');await country.press('ArrowDown');await country.press('Enter');assert.equal(await field('country_code').inputValue(),'DE');
   await country.fill('');await card.getByRole('option',{name:'Land wählen',exact:true}).click();await page.locator('[data-save-settings]').click();
   const cleared=JSON.parse(await section.locator('[data-locations-payload]').inputValue())[0];assert.equal(cleared.street,'');assert.equal(cleared.country_code,'');assert.equal(cleared.delivery_hours.mon,null);
   await section.locator('[data-add-location]').click();const added=section.locator('[data-location-card]').last();assert.equal(await added.locator('[data-location-field="street"]').count(),1);
   const addedCountry=added.getByRole('combobox',{name:'Land',exact:true});await addedCountry.fill('pol');await added.getByRole('option',{name:'Polen (PL)',exact:true}).click();assert.equal(await added.locator('[data-location-field="country_code"]').inputValue(),'PL');
   await added.locator('[data-location-field="name"]').fill('Ein sehr langer Lagerstandortname mit Umlauten ÄÖÜ und zusätzlichen Angaben '.repeat(4));
   await added.locator('[data-location-field="city"]').fill('Lange Ortsbezeichnung '.repeat(10));
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Long content overflow '+width);
   if(process.env.WAREHOUSE_ADDRESS_EVIDENCE)await page.screenshot({path:process.env.WAREHOUSE_ADDRESS_EVIDENCE+'/long-empty-'+width+'.png',fullPage:true});
   await added.locator('[data-remove-location]').click();
   const external=page.locator('[data-location-section="external"]');await external.locator('[data-add-location]').click();assert.equal(await external.locator('[data-location-field="address"]').count(),1);assert.equal(await external.locator('[data-location-field="street"]').count(),0);
   console.log('PASS '+width+'px: fields, alignment, compact hours ('+height+'px), states, windows, validation, payload, optional address, add/remove, external catalog');
  }
  assert.deepEqual(errors,[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
