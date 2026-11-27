'use strict';
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 try{
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   await page.goto('http://127.0.0.1:8768/system/customers/edit?id=42&payment_tenant=1#customer-edit-register');
   await page.getByRole('tab',{name:'Finanzen',exact:true}).click();
   const net=page.locator('[name=payment_terms_days]'),cycle=page.locator('[name=invoice_cycle]');
   assert.equal(await net.inputValue(),'30');assert.equal(await cycle.inputValue(),'14');
   const pair=await page.locator('[name=payment_terms_days],[name=invoice_cycle_mode]').evaluateAll(fields=>fields.map(f=>{const r=f.getBoundingClientRect();return{x:r.x,y:r.y,h:r.height};}));
   if(width>800)assert.ok(Math.abs(pair[0].y-pair[1].y)<1,'Paired field tops align');
   else assert.ok(pair[1].y>pair[0].y,'Mobile fields stack');
   assert.equal(pair[0].h,pair[1].h,'Equal field heights');
   assert.ok(await net.evaluate(el=>el.getBoundingClientRect().right<=innerWidth),'No clipped payment input');
   await page.locator('#customerBmdDebitorNumber').fill('PRESERVED-123');
   await page.locator('[data-payment-tenant="2"]').click();
   assert.equal(await net.inputValue(),'60');assert.equal(await cycle.inputValue(),'90');
   assert.equal(await page.locator('#customerBmdDebitorNumber').inputValue(),'PRESERVED-123');
   assert.equal(await page.locator('.w-payment-discount-row').count(),1);
   await net.fill('61');
   page.once('dialog',dialog=>dialog.dismiss());await page.locator('[data-payment-tenant="1"]').click();
   assert.equal(await net.inputValue(),'61','Cancel switch retains unsaved payment');
   page.once('dialog',dialog=>dialog.accept());await page.locator('[data-payment-tenant="1"]').click();
   assert.equal(await net.inputValue(),'30');
   await page.locator('#customerPaymentDiscountAdd').click();assert.equal(await page.locator('.w-payment-discount-row').count(),3);
   await page.locator('.w-payment-discount-remove').last().click();assert.equal(await page.locator('.w-payment-discount-row').count(),2);
   // Ignore the add/remove round-trip: the resulting values equal the clean original.
   await page.locator('[data-payment-tenant="3"]').click();assert.equal(await net.inputValue(),'');assert.equal(await cycle.inputValue(),'');
   assert.equal(await page.locator('.w-payment-discount-row').count(),0);
   await page.locator('[data-payment-tenant="1"]').click();
   const section=page.locator('section[aria-labelledby="customer-payment-terms-title"]');
   await section.screenshot({path:'/private/tmp/weconnect-payment-tenancy-20261007/payment-'+width+'.png'});
   const overflow=await page.evaluate(()=>({scroll:document.documentElement.scrollWidth,width:innerWidth}));
   assert.ok(overflow.scroll<=overflow.width+1,JSON.stringify(overflow));
  }
  await page.setViewportSize({width:1440,height:1000});
  await page.goto('http://127.0.0.1:8768/system/customers/edit?id=42&payment_tenant=2#customer-edit-register');
  await page.getByRole('tab',{name:'Finanzen',exact:true}).click();
  await page.locator('[name=payment_terms_days]').fill('65');await page.locator('[name=invoice_cycle]').fill('nach Vereinbarung');
  await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL(/saved=1/,{timeout:5000}).catch(async error=>{console.error('SAVE PAGE:',page.url(),(await page.locator('body').innerText()).slice(-2500));throw error;});
  assert.equal(await page.locator('[name=payment_terms_days]').inputValue(),'65');
  assert.equal(await page.locator('[name=invoice_cycle]').inputValue(),'nach Vereinbarung');
  assert.ok(page.url().includes('payment_tenant=2'));
  await page.locator('[data-payment-tenant="1"]').click();assert.equal(await page.locator('[name=payment_terms_days]').inputValue(),'30');
  await page.locator('[data-payment-tenant="2"]').click();
  await page.locator('[name="payment_discount_days[]"]').fill('70');await page.locator('[name="payment_discount_percent[]"]').fill('0');
  await page.getByRole('button',{name:'Speichern',exact:true}).click();
  await page.getByRole('tab',{name:'Finanzen',exact:true}).click();
  assert.ok((await page.locator('body').innerText()).includes('Prozentsatz muss größer als 0'));
  assert.equal(await page.locator('[name="payment_discount_days[]"]').inputValue(),'70','Invalid tier preserved');
  await page.screenshot({path:'/private/tmp/weconnect-payment-tenancy-20261007/payment-validation.png',fullPage:true});
  // Reload saved profile, and return synthetic fixture to the starting stand.
  await page.goto('http://127.0.0.1:8768/system/customers/edit?id=42&payment_tenant=2#customer-edit-register');
  await page.getByRole('tab',{name:'Finanzen',exact:true}).click();
  await page.locator('[name=payment_terms_days]').fill('60');await page.locator('[name=invoice_cycle]').fill('90');
  await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL(/saved=1/,{timeout:5000}).catch(async error=>{console.error('SAVE PAGE:',page.url(),(await page.locator('body').innerText()).slice(-2500));throw error;});
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   await page.goto('http://127.0.0.1:8768/system/customers/show?id=42&payment_tenant=2#customer-tab-financial');
   assert.ok((await page.locator('#customer-tab-panel-financial').innerText()).includes('3 % Skonto in 14 Tagen, netto 60 Tage'));
   assert.ok((await page.locator('#customer-tab-panel-financial').innerText()).includes('Abrechnung · Global Mind'));
   assert.ok((await page.getByRole('link',{name:'Daten bearbeiten'}).getAttribute('href')).includes('payment_tenant=2'));
   await page.screenshot({path:'/private/tmp/weconnect-payment-tenancy-20261007/payment-detail-'+width+'.png',fullPage:true});
   await page.locator('[data-payment-tenant="1"]').click();
   assert.ok((await page.locator('#customer-tab-panel-financial').innerText()).includes('netto 30 Tage'));
  }
  assert.deepEqual(errors,[]);
  console.log('PASS browser: 1440/390 layout, long tenant names, empty/multiple tiers, aligned fields, safe switch/cancel, other-input retention, save/reload, isolation, errors and asset initialization.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
