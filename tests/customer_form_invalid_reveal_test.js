'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
  const html=execFileSync('php',['tests/support/customer_form_sections_page.php'],{cwd:root,encoding:'utf8'});
  const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||'chrome'});
  try {
    const page=await browser.newPage();
    const errors=[];
    page.on('pageerror',error=>errors.push(error.message));
    page.on('console',msg=>{if(msg.type()==='error' && msg.text().includes('not focusable')) errors.push(msg.text());});
    await page.route('**/*',route=>{
      const url=new URL(route.request().url());
      if(url.pathname==='/edit')return route.fulfill({contentType:'text/html',body:html});
      const file=path.join(root,'public',url.pathname);
      return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
    });
    await page.goto('http://customer-form.test/edit');
    await page.getByRole('tab',{name:'Finanzen',exact:true}).waitFor();
    await page.evaluate(()=>{
      document.querySelector('[name=uid_absence_reason]').value='association';
      document.querySelector('[name=uid_absence_reason]').dispatchEvent(new Event('change',{bubbles:true}));
      document.querySelector('[name=uid_number]').value='';
      document.querySelector('[name=uid_number]').dispatchEvent(new Event('input',{bubbles:true}));
      const payment=document.querySelector('[name=payment_terms_days]'); payment.value='3651';
      const logistics=document.querySelector('[name=shippingnet_customer_number]'); logistics.required=true;logistics.value='';
    });
    // A single native validation pass must keep its first error visible even
    // when more invalid controls exist in other hidden tabs.
    for(let attempt=0;attempt<2;attempt++){
      await page.getByRole('button',{name:'Speichern',exact:true}).click();
      assert.equal(await page.locator('[data-customer-edit-section=register]').isVisible(),true);
      assert.equal(await page.locator('[name=payment_terms_days]').evaluate(el=>el===document.activeElement),true);
    }
    await page.locator('[name=payment_terms_days]').fill('30');
    await page.getByRole('button',{name:'Änderungen speichern',exact:true}).click();
    assert.equal(await page.locator('[data-customer-edit-section=logistics]').isVisible(),true);
    assert.equal(await page.locator('[name=shippingnet_customer_number]').evaluate(el=>el===document.activeElement),true);
    await page.locator('[name=shippingnet_customer_number]').fill('00081');
    await page.locator('[name=legal_name]').evaluate(el=>{el.value='';});
    await page.getByRole('button',{name:'Speichern',exact:true}).click();
    assert.equal(await page.locator('[data-customer-edit-section=master]').isVisible(),true);
    assert.equal(await page.locator('[name=legal_name]').evaluate(el=>el===document.activeElement),true);
    await page.locator('[name=legal_name]').fill('Testunternehmen GmbH');
    await page.locator('[name=customer_type_code]').selectOption('');
    await page.getByRole('tab',{name:'Finanzen',exact:true}).click();
    await page.getByRole('button',{name:'Speichern',exact:true}).click();
    assert.equal(await page.locator('[data-customer-edit-section=master]').isVisible(),true);
    assert.equal(await page.locator('[name=customer_type_code]').evaluate(el=>el===document.activeElement),true,'Missing type focuses required field');
    // Validation of a separate access form activates its own panel.
    await page.getByRole('tab',{name:'Stammdaten',exact:true}).click();
    await page.locator('[name=pickup_address_id]').evaluate(el=>{el.setCustomValidity('Testfehler');el.reportValidity();});
    assert.equal(await page.locator('#customer-edit-access').isVisible(),true);
    assert.deepEqual(errors,[]);
    console.log('Customer tab validation: first invalid control across tabs, repeated save and separate access form passed.');
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
