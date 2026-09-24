'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});try{
 const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));let credentialRequests=0;
 await page.route('**/*',route=>{const url=new URL(route.request().url());
  if(url.pathname==='/system/tenders/portals')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tender_portal_page.php')])});
  if(url.pathname==='/system/customer-contact/create')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/customer_contact_create_page.php')])});
  if(url.pathname==='/contacts')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/customer_contact_list_page.php')])});
  if(url.pathname==='/system/tenders/portals/customers')return route.fulfill({contentType:'application/json',body:execFileSync('php',[path.join(__dirname,'support/tender_portal_search.php'),url.searchParams.get('q')||''])});
  if(url.pathname==='/system/tenders/portals/credentials'){credentialRequests++;assert.equal(route.request().method(),'POST');return route.fulfill({json:{password:'test <img src=x> ä'}});}
  const file=path.join(__dirname,'../public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 await page.goto('http://portal.test/system/tenders/portals');
 const entry=page.locator('[data-portal-list] details'),summary=entry.locator('summary');
 assert.equal(await entry.getAttribute('open'),null,'Portal details start collapsed');
 assert.ok((await summary.innerText()).includes('Portal Ä') && (await summary.innerText()).includes('Müller & Söhne'),'Summary shows portal and customer');
 assert.equal(await entry.locator('.wc-section__body').isVisible(),false,'Credentials, status and actions start hidden');
 assert.equal(credentialRequests,0);assert.equal(await page.locator('[data-password-output]').textContent(),'');
 await summary.focus();await page.keyboard.press('Enter');
 assert.equal(await entry.locator('.wc-section__body').isVisible(),true,'Keyboard opens details');
 assert.equal(credentialRequests,0,'Expanding does not reveal password');
 await page.keyboard.press('Space');assert.equal(await entry.getAttribute('open'),null,'Keyboard closes details');
 await summary.click();
 await page.locator('[data-portal-password-form] button').click();await page.waitForFunction(()=>document.querySelector('[data-password-output]').textContent.includes('test <img'));
 assert.equal(await page.locator('[data-password-output] img').count(),0,'Password treated as text');await page.locator('[data-portal-password-form] button').click();assert.equal(await page.locator('[data-password-output]').innerText(),'');
 const form=page.locator('#portal-editor');await page.evaluate(()=>{window.saved=[];document.querySelector('#portal-editor').addEventListener('submit',e=>{e.preventDefault();window.saved.push(Object.fromEntries(new FormData(e.target)));});});
 await form.locator('[name=name]').fill('Neues Portal');await form.locator('[name=url]').fill('https://example.test/login');
 await page.locator('#portal-customer-search').fill('Müll');await page.locator('[data-customer-results] button').waitFor();
 // Pointer coverage matters: accessibility/keyboard activation bypasses overlapping grid items.
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});
  const hit=page.locator('[data-customer-results] button').first();await hit.scrollIntoViewIfNeeded();
  assert.equal(await hit.evaluate(button=>{
   const r=button.getBoundingClientRect();
   return [.2,.5,.8].every(part=>button.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height*part)));
  }),true,'Customer result must receive mouse/touch clicks at width '+width);
  assert.ok((await hit.locator('.w-offer-live-result__meta').innerText()).includes('K00130 · 8200 Gleisdorf'),'Customer result includes company metadata');
  await page.screenshot({path:'/private/tmp/portal-live-results-'+width+'.png',fullPage:true});
 }
 await page.locator('[data-customer-results] button').first().click();
 assert.equal(await form.locator('[name=customer_id]').inputValue(),'1','Mouse selection stores customer');
 assert.equal(await page.locator('#portal-customer-search').inputValue(),'Müller & Söhne');
 assert.ok((await page.locator('[data-customer-selected]').innerText()).includes('K00130 · 8200 Gleisdorf'));
 await page.screenshot({path:'/private/tmp/portal-live-selected.png',fullPage:true});
 await page.locator('#portal-customer-search').fill('Müll');await page.locator('[data-customer-results] button').waitFor();
 assert.equal(await page.locator('#portal-customer-search').evaluate(input=>input.checkValidity()),false,'Typing customer without selection cannot submit');
 await page.locator('#portal-customer-search').press('ArrowDown');await page.keyboard.press('Enter');assert.equal(await form.locator('[name=customer_id]').inputValue(),'1');
 await form.locator('[data-reminder-enabled]').check();assert.equal(await form.locator('[name=next_login_due]').isEnabled(),true);
 await form.locator('[name=login_interval_days]').fill('0');await form.locator('button[type=submit]').click();assert.equal(await page.evaluate(()=>window.saved.length),0);
 await form.locator('[name=login_interval_days]').fill('30');await form.locator('button[type=submit]').click();assert.equal(await page.evaluate(()=>window.saved[0].reminder_enabled),'1');
 assert.equal(await page.evaluate(()=>window.saved[0].customer_id),'1','Chosen customer is submitted');
 await page.locator('[data-customer-selected] a').getAttribute('href').then(href=>assert.equal(href,'/system/customers/show?id=1'));
 await page.locator('[data-customer-clear]').click();assert.equal(await form.locator('[name=customer_id]').inputValue(),'');
 await page.locator('#portal-customer-search').fill('K00130');await page.locator('[data-customer-results] button').first().waitFor();
 await page.locator('#portal-customer-search').press('Escape');assert.equal(await page.locator('[data-customer-results]').isVisible(),false);
 await page.locator('#portal-customer-search').fill('Anderer');assert.equal(await form.locator('[name=customer_id]').inputValue(),'','Changing search clears stale customer');
 for(const width of [1440,390]){await page.setViewportSize({width,height:1000});assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);await page.screenshot({path:'/private/tmp/tender-portals-'+width+'.png',fullPage:true});await summary.click();assert.equal(await entry.locator('.wc-section__body').isVisible(),false);await page.screenshot({path:'/private/tmp/tender-portals-collapsed-'+width+'.png',fullPage:true});await summary.click();}
 await page.goto('http://portal.test/contacts');await page.locator('a[href="/system/customer-contact/create"]').click();assert.equal(new URL(page.url()).pathname,'/system/customer-contact/create');
 assert.ok((await page.locator('#customer-contact-create-form').boundingBox()).y<1000,'Create form reached from button');
 assert.deepEqual(errors,[]);console.log('tender portals and customer contact button browser tests passed');
}finally{await browser.close();}})().catch(error=>{console.error(error);process.exitCode=1;});
