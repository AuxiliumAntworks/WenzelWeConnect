'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const {execFileSync}=require('node:child_process'),{chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
 try{
  const page=await browser.newPage();const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  page.on('console',msg=>{if(msg.type()==='error'&&msg.text().includes('not focusable'))errors.push(msg.text());});
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/edit')return route.fulfill({contentType:'text/html',body:execFileSync('php',['-r','$_GET["scenario"]=$argv[1]; $_GET["type"]=$argv[2]; require "tests/support/customer_form_sections_page.php";',url.searchParams.get('scenario')||'edit',url.searchParams.get('type')||''],{cwd:root})});
   const file=path.join(root,'public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,800,390,320]){
   await page.setViewportSize({width,height:1100});
   for(const scenario of ['edit','new','empty','restricted']){
    for(const type of ['company','association','private_person','virtual_holding','']){
     await page.goto(`http://register.test/edit?scenario=${scenario}&type=${type}#customer-edit-register`);
     const panel=page.locator('#customer-edit-register');await panel.waitFor({state:'visible'});
     assert.equal(await panel.locator('.wc-section .wc-section').count(),0,'Sections must not be nested');
     assert.deepEqual(await panel.locator('.wc-section:visible h2').allTextContents(),[...(type==='association'?['Vereinsregister']:['private_person','virtual_holding'].includes(type)?[]:['Register & Steuerdaten']),'Profil','Finanzdaten','Zahlungsbedingungen']);
     assert.equal(await page.locator('[name=company_register_number]').isVisible(),!['association','private_person','virtual_holding'].includes(type));
     assert.equal(await page.locator('[name=zvr_number]').isVisible(),type==='association');
     const data=await page.locator('#customerEditForm').evaluate(el=>Object.fromEntries(new FormData(el)));
     assert.equal('company_register_number' in data,!['association','private_person','virtual_holding'].includes(type));
     assert.equal('zvr_number' in data,type==='association');
     if(['association','private_person','virtual_holding'].includes(type))assert.equal('uid_number' in data,false);
     for(const field of ['industry','general_info','financial_data','financial_data_source','bmd_debitor_number','payment_terms_days','invoice_cycle'])assert.equal(await panel.locator(`[name=${field}]`).isVisible(),true,field);
     assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,`${scenario}/${type}/${width}`);
     if(scenario==='edit'&&[1440,390].includes(width)&&type){await page.locator('h1').scrollIntoViewIfNeeded();await page.screenshot({path:`/private/tmp/customer-register-${type}-${width}.png`,fullPage:true});}
    }
   }
  }
  // Changing type updates the current form, preserves entered values and skips hidden validation.
  await page.goto('http://register.test/edit?scenario=edit&type=company#customer-edit-register');
  await page.locator('[name=company_register_number]').fill('123456z');
  await page.locator('[name=uid_number]').fill('invalid UID');
  await page.locator('#customer-edit-tab-master').click();
  const type=page.getByRole('combobox',{name:'Kundenart',exact:true});
  await type.selectOption('association');
  await page.locator('#customer-edit-tab-register').click();
  await page.locator('[name=zvr_number]').fill('000000999');
  assert.equal(await page.locator('[name=uid_number]').evaluate(el=>el.willValidate),false);
  let dialogs=0;page.on('dialog',dialog=>{dialogs++;dialog.dismiss();});
  await page.locator('#customerEditForm').evaluate(form=>{form.addEventListener('submit',e=>e.preventDefault(),{once:true});form.dispatchEvent(new Event('submit',{cancelable:true}));});
  assert.equal(dialogs,0,'Hidden malformed UID must not trigger a confirmation');
  await page.locator('#customer-edit-tab-master').click();await type.selectOption('private_person');
  await page.locator('#customer-edit-tab-register').click();
  assert.equal(await page.locator('[name=zvr_number]').isVisible(),false);
  await page.locator('#customer-edit-tab-master').click();await type.selectOption('virtual_holding');
  await page.locator('#customer-edit-tab-register').click();
  assert.equal(await page.locator('[name=company_register_number]').isVisible(),false);
  assert.equal(await page.locator('[name=uid_number]').isVisible(),false);
  assert.equal(await page.locator('[name=uid_number]').evaluate(el=>el.willValidate),false);
  await page.locator('#customer-edit-tab-master').click();await type.selectOption('company');
  await page.locator('#customer-edit-tab-register').click();
  assert.equal(await page.locator('[name=company_register_number]').inputValue(),'123456z');
  assert.equal(await page.locator('[name=uid_number]').inputValue(),'invalid UID');
  await page.locator('#customer-edit-tab-master').click();await type.selectOption('association');
  await page.locator('#customer-edit-tab-register').click();assert.equal(await page.locator('[name=zvr_number]').inputValue(),'000000999');
  await page.locator('#customerPaymentDiscountAdd').click();
  const tiers=page.locator('.w-payment-discount-row');assert.equal(await tiers.count(),3);
  await tiers.last().getByRole('button',{name:'Skontostufe entfernen'}).click();assert.equal(await tiers.count(),2);
  assert.deepEqual(errors,[]);
  console.log('Customer registers (incl. virtual holding): 4 widths, 4 scenarios, all customer types, flat sections, switching, values and hidden validation passed.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
