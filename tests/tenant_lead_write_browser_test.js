'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid();
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const key=require('node:crypto').randomBytes(16).toString('hex');
 const fixture=action=>execFileSync('php',['tests/support/tenant_lead_write_fixture.php',action,key],{stdio:'pipe'});
 const password=fs.readFileSync(runtime+'/ACCESS.txt','utf8').match(/^Passwort: (.+)$/m)[1];
 const base='http://127.0.0.1:8088';
 let browser,setup=false;
 try {
  fixture('setup');setup=true;
  browser=await chromium.launch({headless:true});
  const page=await browser.newPage();
  const login=await page.request.get(base+'/system/login/');
  const csrf=(await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
  await page.request.post(base+'/system/login/',{form:{_csrf:csrf,login:'local-admin',password}});
  await page.goto(base+'/system/leads/create?tenant=1');
  assert.equal(await page.locator('.wc-company-picker__badge').textContent(),'Livesuche');
  const search=await page.request.get(base+'/system/tenant-leads/customer-search?tenant=1&q=');
  const items=(await search.json()).items;assert.ok(items.length>0);
  await page.locator('#tenant-lead-customer-search').fill(items[0].name);
  await page.locator('.wc-company-picker__results [role="option"]').first().click();
  await page.locator('[data-tenant-lead-form] [name="subject"]').fill('LOCAL-LEAD-'+key);
  await page.locator('[data-tenant-lead-form] [name="description"]').fill('<img src=x onerror=alert(1)> Synthetic enquiry');
  await page.locator('[data-tenant-lead-form]').getByRole('button',{name:'Speichern',exact:true}).click();
  await page.waitForURL(/\/system\/leads\/show\?/);
  const detailUrl=page.url();assert.match(detailUrl,/tenant=1/);
  assert.equal(await page.locator('img[src="x"]').count(),0);
  assert.ok((await page.locator('body').textContent()).includes('<img src=x onerror=alert(1)> Synthetic enquiry'));
  await page.getByRole('link',{name:'Bearbeiten',exact:true}).click();
  const stale=await page.locator('form[data-tenant-lead-form]').evaluate(form=>Object.fromEntries(new FormData(form)));
  const editUrl=page.url();
  await page.locator('[data-tenant-lead-form] [name="subject"]').fill('LOCAL-LEAD-'+key+' edited');
  await page.locator('[data-tenant-lead-form]').getByRole('button',{name:'Speichern',exact:true}).click();
  await page.waitForURL(/\/system\/leads\/show\?/);
  assert.ok((await page.locator('body').textContent()).includes('LOCAL-LEAD-'+key+' edited'));
  assert.equal((await page.request.post(editUrl,{form:stale})).status(),409);
  assert.equal((await page.request.get(base+'/system/leads/create?tenant=2')).status(),403);
  assert.equal((await page.request.get(base+'/system/tenant-leads/customer-search?tenant=2&q=')).status(),403);
  await page.goto(base+'/system/leads?tenant=1&q='+encodeURIComponent('LOCAL-LEAD-'+key));
  assert.equal(await page.locator('[data-tenant-lead-list] tbody tr').count(),1);
  assert.match(await page.locator('[data-tenant-lead-total]').textContent(),/1 sichtbare Treffer/);
  await page.locator('[data-tenant-lead-list] a').click();
  assert.match(page.url(),/tenant=1/);
  assert.equal((await page.request.get(base+'/system/leads?tenant=2')).status(),403);
  assert.equal((await page.request.get(base+'/system/leads?tenant=1&q[]=bad')).status(),422);
  await page.goto(base+'/system/leads?tenant=1&q='+key+'&status=completed');
  assert.match(await page.locator('[data-tenant-lead-total]').textContent(),/0 sichtbare Treffer/);
  await page.goto(base+'/system/leads/create?tenant=1');
  const tampered=await page.locator('form[data-tenant-lead-form]').evaluate(form=>Object.fromEntries(new FormData(form)));
  tampered.subject='LOCAL-LEAD-'+key+' rejected';tampered.customer_id='999999999';
  assert.equal((await page.request.post(page.url(),{form:tampered})).status(),403);
  tampered.customer_id=String(items[0].id);tampered.signature='invalid';
  assert.equal((await page.request.post(page.url(),{form:tampered})).status(),403);
  for(const width of [1440,390]) {
   await page.setViewportSize({width,height:900});
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true,'Form overflow');
  }
  await page.goto(base+'/system/tenant-permissions?tenant=1&scope=leads');
  for(const role of ['Innendienst','Disponent','Außendienst']) {
   const control=page.getByLabel('Berechtigung für '+role,{exact:true});
   assert.equal(await control.inputValue(),'3');
   assert.ok(await control.locator('option[value="2"]').count());
  }
  console.log('Tenant lead HTTP/browser: scoped live search, create, edit, text escaping, stale form, foreign tenant/customer, signature and responsive form passed.');
 } finally {
  if(browser)await browser.close();
  if(setup)fixture('cleanup');
 }
})().catch(error=>{console.error(error);process.exit(1);});
