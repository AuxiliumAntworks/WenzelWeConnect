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
   if(url.pathname==='/preview')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tenant_setup_templates_page.php'),url.searchParams.get('id')||'0'])});
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,768,390]){
   await page.setViewportSize({width,height:950});await page.goto('http://templates.test/preview');
   assert(await page.getByRole('radio',{name:/Wenzel/}).isChecked());
   assert.equal(await page.locator('input[name="template"]:checked').inputValue(),'1');
   await page.getByRole('radio',{name:'Basiswerte verwenden'}).check();
   assert.equal(await page.locator('input[name="template"]:checked').inputValue(),'0');
   assert.equal(await page.locator('button[type="submit"]').count(),1);
   assert(!(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1)),'Horizontal overflow');
   await page.screenshot({path:`/private/tmp/tenant-setup-templates-${width}.png`,fullPage:true});
  }
  await page.goto('http://templates.test/preview?id=9');
  assert.equal(await page.locator('input[name="template"]').count(),0);
  console.log('Tenant templates browser: default selection, opt-out, single submit, existing tenant and responsive layout passed.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
