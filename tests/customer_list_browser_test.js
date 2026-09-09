'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.join(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try{
  const context=await browser.newContext({viewport:{width:1440,height:1000}});
  await context.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname.startsWith('/assets/')||url.pathname.startsWith('/vendor/')){
    const file=path.join(root,'public',url.pathname);
    return route.fulfill({contentType:file.endsWith('.css')?'text/css':'text/javascript',body:fs.readFileSync(file)});
   }
   if(url.pathname==='/admin/customers/export')return route.fulfill({contentType:'text/html',body:'Export intercepted'});
   const html=execFileSync('php',[path.join(__dirname,'support/customer_list_page.php'),url.search.slice(1)],{encoding:'utf8'});
   return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
  });
  const page=await context.newPage();const errors=[];page.on('pageerror',error=>errors.push(error.message));
  await page.goto('https://fixture.invalid/admin/customers');
  assert.equal(await page.locator('label[for="customerMobileFilterToggle"]').isVisible(),false,'Mobile filter toggle stays hidden on desktop');
  assert.equal(await page.locator('#customerLiveSearchResults tr').count(),6,'No revenue-based exclusion');
  async function checkFieldAlignment() {
   const boxes=await page.locator('#customerLiveSearchInput, #customerLiveSearchStatus, #customerSalesFilter, #customerCreatedSince').evaluateAll(fields=>fields.map(field=>{const rect=field.getBoundingClientRect();return {top:rect.top,height:rect.height};}));
   assert.ok(Math.max(...boxes.map(box=>box.top))-Math.min(...boxes.map(box=>box.top))<=1,'Filter controls share the same top edge');
   assert.ok(Math.max(...boxes.map(box=>box.height))-Math.min(...boxes.map(box=>box.height))<=1,'Filter controls share the same height');
  }
  await checkFieldAlignment();
  const sales=page.locator('#customerSalesFilter'),date=page.locator('#customerCreatedSince');
  await sales.selectOption('11');await date.fill('2026-09-09');
  await page.waitForFunction(()=>document.querySelector('#customerLiveSearchFeedback').textContent.includes('von 2'));
  assert.equal(await page.locator('#customerLiveSearchResults tr').count(),2,'Live search combines sales and inclusive creation date');
  const sortUrl=new URL(await page.locator('thead a').first().getAttribute('href'),'https://fixture.invalid');
  assert.equal(sortUrl.searchParams.get('sales_contact_id'),'11','Updated sort links retain new filters');
  assert.equal(sortUrl.searchParams.get('created_since'),'2026-09-09');
  assert.equal(await page.locator('[data-customer-pagination] input[name="sales_contact_id"]').first().inputValue(),'11','Page size forms updated with new filters');
  // Export before the debounce finishes must still use the text currently entered.
  await page.locator('#customerLiveSearchInput').fill('Äpfel');
  const requested=context.waitForEvent('request',request=>new URL(request.url()).pathname==='/admin/customers/export');
  await page.locator('[data-customer-export]').click();
  const url=new URL((await requested).url());
  assert.equal(url.searchParams.get('q'),'Äpfel');assert.equal(url.searchParams.get('created_since'),'2026-09-09');assert.equal(url.searchParams.get('sales_contact_id'),'11');
  await page.waitForFunction(()=>document.querySelector('#customerLiveSearchResults').textContent.includes('Äpfel')&&document.querySelectorAll('#customerLiveSearchResults tr').length===1);
  await page.screenshot({path:require('node:os').tmpdir()+'/weconnect-customer-list-desktop.png',fullPage:true});
  await page.setViewportSize({width:390,height:900});
  const toggle=page.locator('#customerMobileFilterToggle');if(!await toggle.isChecked())await page.locator('label[for="customerMobileFilterToggle"]').click();
  assert.equal(await sales.isVisible(),true);assert.equal(await date.isVisible(),true);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'Mobile layout fits viewport');
  await page.screenshot({path:require('node:os').tmpdir()+'/weconnect-customer-list-mobile.png',fullPage:true});
  assert.deepEqual(errors,[],'No JavaScript errors');
  console.log('customer list browser tests passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
