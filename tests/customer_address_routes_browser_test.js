'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid();
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const password=fs.readFileSync(runtime+'/ACCESS.txt','utf8').match(/^Passwort: (.+)$/m)[1];
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
 try{
  const page=await browser.newPage();
  const loginPage=await page.request.get('http://127.0.0.1:8088/system/login/');
  const csrf=(await loginPage.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
  const login=await page.request.post('http://127.0.0.1:8088/system/login/',{form:{_csrf:csrf,login:'local-admin',password}});
  assert.equal(login.url().includes('/system/login'),false,'Local login failed');
  await page.goto('http://127.0.0.1:8088/system/customers/show?id=1#customer-tab-addresses');
  assert.equal(await page.locator('[data-customer-tab="routes"]').count(),0);
  assert.equal(await page.locator('#customer-routes').isVisible(),true);
  assert.equal(await page.locator('#customer-tab-panel-addresses').isVisible(),true);
  const addressRows=page.locator('#customer-tab-panel-addresses tbody tr').filter({has:page.locator('a[href*="/edit?"]')});
  const addressCount=await addressRows.count();
  assert.ok(addressCount>=1,'Main address must be displayed');
  assert.equal(await page.locator('#customer-tab-button-addresses .w-tab-count').innerText(),String(addressCount),'Tab must count the main address and all additional addresses');
  assert.equal(await page.locator('.w-customer-overview-kpi[href="#customer-tab-addresses"] strong').textContent(),String(addressCount),'Overview and tab must show the same address total');
  assert.equal(await page.locator('#customer-routes').getAttribute('aria-labelledby'),'customer-tab-button-addresses');
  for(const hash of ['customer-tab-routes','customer-routes']){
   await page.locator('[data-customer-tab="overview"]').click();
   await page.evaluate(h=>location.hash=h,hash);
   await page.waitForFunction(()=>document.querySelector('#customer-tab-button-addresses').getAttribute('aria-selected')==='true');
   assert.equal(await page.locator('#customer-routes').isVisible(),true);
  }
  await page.locator('[data-customer-tab="overview"]').click();
  assert.equal(await page.locator('#customer-routes').isVisible(),false);
  await page.locator('[data-customer-tab="offers"]').click();
  const offers=page.locator('#customer-tab-panel-offers');
  assert.equal(await offers.locator('a[href*="/system/tenders"]').count(),0,'Legacy tender link exposed in scoped summary');
  assert.ok(await offers.locator('.w-customer-offer-row').count()>0,'Scoped fixture offers missing');
  for(const href of await offers.locator('.w-customer-offer-row a').evaluateAll(nodes=>nodes.map(n=>n.getAttribute('href'))))assert.match(href,/tenant=1/);
  assert.equal(await offers.locator('[action="/system/offers/hide"],a[href*="/system/offers/pdf"],a[href*="/system/offers/edit"]').count(),0);
  await page.locator('#customerOfferLiveSearch').fill('NO-MATCH-SYNTHETIC');
  assert.equal(await offers.locator('.w-customer-offer-row:visible').count(),0);
  assert.equal(await page.locator('#customerOfferNoMatches').isVisible(),true);
  await page.locator('#customerOfferLiveSearch').fill('');
  assert.ok(await offers.locator('.w-customer-offer-row:visible').count()>0);
  assert.equal((await page.request.get('http://127.0.0.1:8088/system/customers/show?id=1&tenant=2')).status(),403);
  assert.equal((await page.request.get('http://127.0.0.1:8088/system/leads/show?id=1&tenant=2')).status(),403);
  assert.equal((await page.request.get('http://127.0.0.1:8088/system/leads/show?id=999999999&tenant=1')).status(),404);
  assert.equal((await page.request.post('http://127.0.0.1:8088/system/leads/show?id=1&tenant=1',{form:{_csrf:await page.locator('input[name="_csrf"]').first().inputValue(),subject:'Must not save'}})).status(),405);
  await page.locator('[data-customer-tab="leads"]').click();
  assert.equal(await page.locator('#customer-leads-activities').isVisible(),true);
  assert.equal(await page.locator('#customer-leads-activities form').count(),0,'Legacy lead writes exposed');
  for(const href of await page.locator('#customer-leads-activities a').evaluateAll(nodes=>nodes.map(n=>n.getAttribute('href'))))assert.match(href,/^\/system\/leads\/(?:show\?id|create\?customer_id)=\d+&tenant=1$/);
  await page.locator('[data-customer-tab="documents"]').click();
  assert.equal(await page.locator('#customer-tab-panel-documents').isVisible(),true);
  assert.equal(await page.locator('#customer-tab-panel-documents a, #customer-tab-panel-documents form, #customer-tab-panel-documents img').count(),0,'Unsafe document path in preview');
  const revenueTab=page.locator('[data-customer-tab="revenue"]');
  if(await revenueTab.count()){
    await revenueTab.click();
    assert.equal(await page.locator('#customer-tab-panel-revenue a[href^="/system/revenue"]').count(),0);
    for(const href of await page.locator('#customer-tab-panel-revenue a').evaluateAll(nodes=>nodes.map(n=>n.getAttribute('href'))))assert.match(href,/tenant=1/);
  }else{
    assert.equal(await page.locator('#customer-tab-panel-revenue').count(),0,'Revenue content without a released tab');
  }
  for(const width of [1440,900,390]){
   await page.setViewportSize({width,height:900});
   assert.equal(await page.locator('#customerTabs .w-tabs-nav').evaluate(el=>el.scrollWidth<=el.clientWidth+1),true,'Register overflow at '+width);
  }
  await page.evaluate(()=>sessionStorage.setItem('wCustomerActiveTab','routes'));
  await page.goto('http://127.0.0.1:8088/system/customers/show?id=1');
  assert.equal(await page.locator('#customer-routes').isVisible(),true,'Stored legacy tab not migrated');
  const fixture=require('node:child_process').execFileSync('php',['tests/customer_tenant_leads_view_test.php'],{encoding:'utf8',env:{...process.env,RENDER_LEAD_FIXTURE:'1'}});
  await page.setContent(fixture.replace(/<script[\s\S]*?<\/script>/g,''));
  await page.locator('#customer-leads-activities').evaluate(el=>el.hidden=false);
  await page.addScriptTag({path:'public/assets/admin/customer-tenant-leads.js'});
  await page.locator('[data-tenant-lead-search]').fill('not-found');
  assert.equal(await page.locator('[data-tenant-lead-row]:visible').count(),0);
  assert.equal(await page.locator('[data-tenant-lead-empty]').isVisible(),true);
  await page.locator('[data-tenant-lead-search]').fill('Offen');
  assert.equal(await page.locator('[data-tenant-lead-row]:visible').count(),1);
  console.log('Customer registers: routes under addresses, old anchors/session selection, panel visibility and no horizontal overflow at 1440/900/390px passed.');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exit(1)});
