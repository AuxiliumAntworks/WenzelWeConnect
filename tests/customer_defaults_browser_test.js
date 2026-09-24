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
   if(url.pathname==='/preview')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/customer_defaults_page.php'),url.searchParams.has('base')?'base':'tenant'])});
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,768,390]){
   await page.setViewportSize({width,height:950});await page.goto('http://defaults.test/preview');
   assert.equal(await page.locator('button[type="submit"]').count(),1);
   assert.equal(await page.getByRole('link',{name:'Zurück zu den Einstellungen'}).count(),1);
   assert.equal(await page.locator('a[aria-current="page"]').textContent(),'Wenzel Logistics GmbH');
   const active=page.locator('.wc-tenant-switcher [aria-current="page"]');
   await active.hover();
   assert.equal(await active.evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(231, 242, 255)','Active tenant must remain light blue on hover');
   await page.getByLabel('Zahlungsziel (netto)').fill('14');
   assert.equal(await page.getByLabel('Fakturenlauf').inputValue(),'30');
   await page.getByLabel('Grundwert verwenden',{exact:true}).check();
   assert(await page.getByLabel('Zahlungsziel (netto)').isDisabled());
   assert.equal(await page.getByLabel('Zahlungsziel (netto)').inputValue(),'30');
   await page.getByLabel('Eigene Werte',{exact:true}).check();
   assert.equal(await page.getByLabel('Zahlungsziel (netto)').inputValue(),'14');
   const metrics=await page.evaluate(()=>{
    const nav=document.querySelector('nav');const form=document.querySelector('form');const header=document.querySelector('header');
    const a=nav.children[0].getBoundingClientRect(),b=nav.children[1].getBoundingClientRect();
    return {nav:nav.getBoundingClientRect().left,form:form.getBoundingClientRect().left,header:header.getBoundingClientRect().left,gap:b.left-a.right,overflow:document.documentElement.scrollWidth>innerWidth+1,height:header.getBoundingClientRect().height};
   });
   assert(Math.abs(metrics.nav-metrics.form)<2 && Math.abs(metrics.header-metrics.form)<2,'Surfaces not aligned');
   assert(metrics.gap>=4,'Tabs touch');assert(!metrics.overflow,'Horizontal page overflow');
   if(width===1440)assert(metrics.height<160,'Desktop header is not compact');
   await page.screenshot({path:`/private/tmp/customer-defaults-${width}.png`,fullPage:true});
  }
  await page.goto('http://defaults.test/preview?base=1');
  assert.equal(await page.locator('a[aria-current="page"]').textContent(),'Grundwert');
  assert.equal(await page.locator('input[name="value_source"]').count(),0);
  assert(await page.getByLabel('Zahlungsziel (netto)').isEnabled());
  assert.equal(await page.locator('form').getAttribute('action'),'/system/settings/customer-defaults?tenant=0');
  console.log('Customer defaults browser: single actions, aligned spaced tabs, compact header and mobile layout passed.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
