'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid(),base='http://127.0.0.1:8088',key=require('node:crypto').randomBytes(16).toString('hex');
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const fixture=action=>execFileSync('php',['tests/support/tenant_offer_write_fixture.php',action,key],{stdio:'pipe'}).toString();
 let browser,setup=false;
 try{
  const ids=JSON.parse(fixture('setup'));setup=true;fixture('operation_setup');
  browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});const page=await browser.newPage();
  const login=await page.request.get(base+'/system/login/');const csrf=(await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
  await page.request.post(base+'/system/login/',{form:{_csrf:csrf,login:'local-admin',password:fs.readFileSync(runtime+'/ACCESS.txt','utf8').match(/^Passwort: (.+)$/m)[1]}});
  const createPage=await page.goto(base+'/system/offers/create?tenant=1');
  assert.equal(createPage.status(),200,(await page.locator('body').innerText()).slice(-1800));
  assert.equal(await page.locator('#offer-form').count(),1,(await page.locator('body').innerText()).slice(-1800));
  const input=new URLSearchParams(await page.locator('#offer-form').evaluate(f=>Array.from(new FormData(f).entries()).filter(([,v])=>typeof v==='string')));
  input.set('offer_company_id',ids.company);input.set('customer_id',ids.customer);input.set('customer_contact_id',ids.contact);input.set('customer_contact_ids[]',ids.contact);input.set('title','LOCAL-OFFER-'+key);input.set('template_id','0');input.set('wenzel_contacts[processor][]',ids.processor);
  const create=await page.request.post(page.url(),{data:input.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'}});
  assert.match(create.url(),/\/system\/offers\/show\?id=/,(await create.text()).slice(-1500));const id=new URL(create.url()).searchParams.get('id');
  const url=path=>base+'/system/offers/'+path+'?id='+id+'&tenant=1';
  const pdf=await page.request.get(url('pdf'));assert.equal(pdf.status(),200,(await pdf.text()).slice(-1000));assert.match(pdf.headers()['content-type'],/application\/pdf/);assert.ok((await pdf.body()).subarray(0,5).equals(Buffer.from('%PDF-')));fs.writeFileSync(runtime+'/offer-operation.pdf',await pdf.body());
  const download=await page.request.get(url('pdf-download'));assert.equal(download.status(),200);assert.match(download.headers()['content-disposition'],/attachment/);
  assert.equal((await page.request.get(url('pdf').replace('tenant=1','tenant=2'))).status(),403);
  await page.goto(url('approval'));
  await page.locator('[data-approval-people] input:not([type="hidden"])').fill('LOCAL-PROCESSOR-'+key);
  await page.locator('[data-approval-people] [role="option"]').first().click();
  await page.getByRole('button',{name:'Freigabe anfordern',exact:true}).click();
  await page.waitForURL(/result=requested/);
  const frozen=await page.request.get(url('approval/pdf'));assert.equal(frozen.status(),200);const frozenBytes=await frozen.body();
  const approveForm=page.locator('form[action*="approval/approve"]');const stale=await approveForm.evaluate(f=>Object.fromEntries(new FormData(f)));const approvalUrl=await approveForm.getAttribute('action');
  await approveForm.getByRole('button',{name:'Freigeben',exact:true}).click();await page.waitForURL(/result=approved/);
  const approvedDownload=await page.request.get(url('pdf-download'));assert.equal(approvedDownload.status(),200);assert.ok((await approvedDownload.body()).equals(frozenBytes),'Approved download regenerated PDF');
  assert.equal((await page.request.post(base+approvalUrl,{form:stale})).status(),409);
  await page.goto(url('pdf-archives'));assert.equal(await page.locator('a[href*="pdf-archive-download"]').count(),2);
  const archiveHref=await page.locator('a[href*="pdf-archive-download"]').first().getAttribute('href');const archive=await page.request.get(base+archiveHref);assert.equal(archive.status(),200);assert.ok((await archive.body()).equals(frozenBytes),'Approved archive differs from reviewed PDF');assert.ok((await archive.body()).subarray(0,5).equals(Buffer.from('%PDF-')));
  await page.goto(url('send-mail'));await page.locator('[name="to"]').fill('customer@example.invalid');
  await page.getByRole('button',{name:'PDF versenden',exact:true}).click();await page.waitForLoadState();assert.match(await page.locator('body').innerText(),/lokalen Testinstallation gesperrt/);
  await page.goto(url('approval'));await page.screenshot({path:runtime+'/offer-operation-approval.png',fullPage:true});
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.goto(url('send-mail'));assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));}
  console.log('Offer operations HTTP/browser: real captured PDF, download, approval request/decision, archived bytes, replay rejection, tenant boundary and local external-mail block passed.');
 }finally{if(browser)await browser.close();if(setup)fixture('cleanup');}
})().catch(error=>{console.error(error);process.exitCode=1;});
