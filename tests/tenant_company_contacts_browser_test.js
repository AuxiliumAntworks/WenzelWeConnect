'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try {
  const page=await browser.newPage();
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/preview')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tenant_company_contacts_page.php')])});
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,768,390]){
   await page.setViewportSize({width,height:950});await page.goto('http://contacts.test/preview');
   assert.equal(await page.locator('a[aria-current="page"]').textContent(),'Wenzel');
   assert.equal(await page.locator('form').getAttribute('action'),'/system/settings/tenant-company-contact?tenant=1');
   assert.equal(await page.locator('button').filter({hasText:'Firmendaten speichern'}).count(),1);
   assert.equal(await page.locator('.w-country-combobox-input').count(),2);
   await page.locator('.w-country-combobox-input').first().fill('Deutschland');
   await page.getByRole('option',{name:'Deutschland',exact:true}).click();
   assert.equal(await page.locator('select[name="central[country]"]').inputValue(),'Deutschland');
   assert(!(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)),'Horizontal overflow');
   await page.screenshot({path:`/private/tmp/tenant-company-contacts-${width}.png`,fullPage:true});
  }
  console.log('Tenant company contacts browser: target tenant, country live search, single save and responsive layout passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
