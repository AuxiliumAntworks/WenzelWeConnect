'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
 try {
  const page=await browser.newPage(); const errors=[]; let submitted;
  page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const request=route.request(),url=new URL(request.url());
   if(request.method()==='POST'){submitted=new URLSearchParams(request.postData());return route.fulfill({body:'Gespeichert'});}
   if(url.pathname==='/create')return route.fulfill({contentType:'text/html',body:execFileSync('php',['tests/support/offer_block_price_request_page.php'],{encoding:'utf8'})});
   if(url.pathname==='/fixture')return route.fulfill({contentType:'text/html',body:execFileSync('php',['tests/support/intermodal_fixed_page.php',url.searchParams.get('mode') || 'block-spot'],{encoding:'utf8'})});
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});await page.goto('http://spot-action.test/fixture');
   const surface=page.locator('[data-block-action-surface]');
   const start=surface.getByRole('button',{name:'Preisanfrage anfragen',exact:true});
   const load=surface.getByRole('link',{name:'Preisanfrage laden',exact:true});
   assert.equal(await start.isVisible(),true);assert.equal(await load.isVisible(),true);
   assert.equal(await start.evaluate(el=>el.form.hasAttribute('data-block-edit-form')),true);
   assert.match(await load.getAttribute('href'),/search-for-spot\?offer_id=486&block_instance_id=7340&popup=1/);
   assert.equal(await page.locator('.js-spot-search-popup').count(),1);
   assert.equal(await page.locator('form form').count(),0);
   const bounds=await surface.boundingBox();assert.ok(bounds.x>=0&&bounds.x+bounds.width<=width+1,'Action surface fits viewport');
   await page.screenshot({path:`/private/tmp/spot-block-actions-${width}.png`,fullPage:true});
   await page.locator('[name="spot_service_description"]').fill('Aktuelle Transportdaten');
   await start.click(); await page.waitForURL('**/system/offers/block-edit/');
   assert.equal(submitted.get('spot_price_request_start'),'1');assert.equal(submitted.get('offer_id'),'486');assert.equal(submitted.get('id'),'7340');
   assert.equal(submitted.get('spot_service_description'),'Aktuelle Transportdaten');
  }
  await page.goto('http://spot-action.test/fixture?mode=block-text');
  assert.equal(await page.getByRole('button',{name:'Preisanfrage anfragen',exact:true}).count(),0);
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});await page.goto('http://spot-action.test/create');
   assert.equal(await page.locator('#spotQuickCustomer').inputValue(),'1');
   assert.equal(await page.locator('#spotQuickContact').inputValue(),'2');
   assert.equal(await page.locator('[name=spot_request_transit_time]').inputValue(),'24h');
   assert.equal(await page.locator('[name=source_offer_id]').inputValue(),'331');
   assert.equal(await page.locator('[name=source_block_instance_id]').inputValue(),'4850');
   assert.equal(await page.locator('[name=mail_offer_prefilled]').count(),0);
   assert.equal(await page.locator('[name="spot_request_ltl_relations[0][sender_stops][0][zip]"]').inputValue(),'8401');
   assert.equal(await page.locator('[name="spot_request_ltl_relations[0][positions][0][price]"]').count(),0,'Creation does not expose inherited offer prices');
   assert.equal(await page.getByRole('link',{name:'Zurück zum Baustein',exact:true}).getAttribute('href'),'/system/offers/block-edit/?offer_id=331&id=4850');
   await page.locator('[name=spot_request_price_mode]').selectOption('total');
   await page.getByRole('combobox',{name:'Disponenten hinzufügen',exact:true}).fill('Nord');
   await page.locator('.wc-company-picker__result').filter({hasText:'nord@example.invalid'}).click();
   await page.getByRole('button',{name:'Preisanfrage an Disposition senden',exact:true}).click();
   await page.waitForURL('**/system/offers/price-requests/create-save');
   assert.equal(submitted.get('source_offer_id'),'331');assert.equal(submitted.get('source_block_instance_id'),'4850');
   assert.equal(submitted.get('spot_dispatcher_user_ids[]'),'21');
  }
  assert.deepEqual(errors,[]);console.log('offer block price request browser tests passed');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
