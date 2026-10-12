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
   if(url.pathname==='/system/customers/export')return route.fulfill({contentType:'text/html',body:'Export intercepted'});
   const html=execFileSync('php',[path.join(__dirname,'support/customer_list_page.php'),url.search.slice(1)],{encoding:'utf8'});
   return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
  });
  const page=await context.newPage();const errors=[];page.on('pageerror',error=>errors.push(error.message));
  await page.goto('https://fixture.invalid/system/customers');
  assert.equal(await page.locator('a[href="/system/customers/creation-log"]').count(),0,'Creation log shortcut is removed even for superadmins');
  assert.equal(await page.locator('#customerLiveSearchInput').isVisible(),true,'Livesearch stays visible when collapsed');
  assert.equal(await page.locator('[data-customer-export]').isVisible(),false,'Export is inside the collapsed filters');
  await page.locator('#customerSearchFilters > summary').press('Enter');
  assert.equal(await page.locator('#customerLiveSearchResults tr').count(),6,'No revenue-based exclusion');
  async function checkFieldAlignment() {
   const boxes=await page.locator('#customerLiveSearchStatus, #customerSalesFilter-search').evaluateAll(fields=>fields.map(field=>{const rect=field.getBoundingClientRect();return {top:rect.top,height:rect.height};}));
   assert.ok(Math.max(...boxes.map(box=>box.top))-Math.min(...boxes.map(box=>box.top))<=1,'Filter controls share the same top edge');
   assert.ok(Math.max(...boxes.map(box=>box.height))-Math.min(...boxes.map(box=>box.height))<=1,'Filter controls share the same height');
  }
  await checkFieldAlignment();
  const surfaces=await page.locator('body, .wc-page-header, .w-actionbar').evaluateAll(nodes=>nodes.map(node=>({background:getComputedStyle(node).backgroundImage,after:getComputedStyle(node,'::after').content})));
  assert.ok(surfaces.every(surface=>surface.background==='none' && surface.after==='none'),'Operational surfaces have no gradients or decorative circles');
  await page.setViewportSize({width:900,height:1000});
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Tablet fits viewport');
  await page.setViewportSize({width:1440,height:1000});
  const date=page.locator('#customerCreatedSince');
  await page.locator('#customerSalesFilter-search').fill(''); await page.locator('#customerSalesFilter-search').click(); await page.locator('.wc-company-picker__result').filter({hasText:'Müller'}).first().click();await date.fill('2026-09-09');
  await page.waitForFunction(()=>document.querySelector('#customerLiveSearchFeedback').textContent.includes('von 2'));
  assert.equal(await page.locator('#customerLiveSearchResults tr').count(),2,'Live search combines sales and inclusive creation date');
  const sortUrl=new URL(await page.locator('thead a').first().getAttribute('href'),'https://fixture.invalid');
  assert.equal(sortUrl.searchParams.get('sales_contact_id'),'11','Updated sort links retain new filters');
  assert.equal(sortUrl.searchParams.get('created_since'),'2026-09-09');
  assert.equal(await page.locator('[data-customer-pagination] input[name="sales_contact_id"]').first().inputValue(),'11','Page size forms updated with new filters');
  // Export before the debounce finishes must still use the text currently entered.
  await page.locator('#customerLiveSearchInput').fill('Äpfel');
  const requested=context.waitForEvent('request',request=>new URL(request.url()).pathname==='/system/customers/export');
  await page.locator('[data-customer-export]').click();
  const url=new URL((await requested).url());
  assert.equal(url.searchParams.get('q'),'Äpfel');assert.equal(url.searchParams.get('created_since'),'2026-09-09');assert.equal(url.searchParams.get('sales_contact_id'),'11');
  await page.waitForFunction(()=>document.querySelector('#customerLiveSearchResults').textContent.includes('Äpfel')&&document.querySelectorAll('#customerLiveSearchResults tr').length===1);
  await page.screenshot({path:require('node:os').tmpdir()+'/weconnect-customer-list-desktop.png',fullPage:true});
  await page.setViewportSize({width:390,height:900});
  const toggle=page.locator('#customerSearchFilters');if(await toggle.getAttribute('open')===null)await toggle.locator('summary').first().click();
  assert.equal(await page.locator('#customerSalesFilter-search').isVisible(),true);assert.equal(await date.isVisible(),true);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'Mobile layout fits viewport');
  await page.screenshot({path:require('node:os').tmpdir()+'/weconnect-customer-list-mobile.png',fullPage:true});
  assert.ok((await page.locator('#customerSearchFilters > summary').boundingBox()).height>=44,'Mobile filter toggle is touch accessible');
  await page.locator('#customerLiveSearchInput').fill('No matching company xyz');
  await page.waitForFunction(()=>document.querySelector('#customerLiveSearchResults').textContent.includes('Keine Kunden gefunden.'));
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Empty state fits viewport');
  assert.deepEqual(errors,[],'No JavaScript errors');
  console.log('customer list browser tests passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
