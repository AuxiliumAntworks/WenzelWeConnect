'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid(),base='http://127.0.0.1:8088',key=require('node:crypto').randomBytes(16).toString('hex');
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const fixture=action=>execFileSync('php',['tests/support/tenant_offer_write_fixture.php',action,key],{stdio:'pipe'}).toString();
 let browser,setup=false;
 try{
  execFileSync('php',['tools/local-test/prepare-tenant-design.php'],{stdio:'pipe'});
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
  assert.match(page.url(),/notification=blocked/);assert.equal(await page.locator('[data-offer-approval-notifications]').count(),1);assert.match(await page.locator('[data-offer-approval-notifications]').innerText(),/Lokal gesperrt/);
  const frozen=await page.request.get(url('approval/pdf'));assert.equal(frozen.status(),200);const frozenBytes=await frozen.body();
  const approveForm=page.locator('form[action*="approval/approve"]');const stale=await approveForm.evaluate(f=>Object.fromEntries(new FormData(f)));const approvalUrl=await approveForm.getAttribute('action');
  await approveForm.getByRole('button',{name:'Freigeben',exact:true}).click();await page.waitForURL(/result=approved/);assert.match(page.url(),/notification=blocked/);assert.equal(await page.locator('[data-offer-approval-notifications] article').count(),2);
  const approvedDownload=await page.request.get(url('pdf-download'));assert.equal(approvedDownload.status(),200);assert.ok((await approvedDownload.body()).equals(frozenBytes),'Approved download regenerated PDF');
  assert.equal((await page.request.post(base+approvalUrl,{form:stale})).status(),409);
  await page.goto(url('pdf-archives'));assert.equal(await page.locator('a[href*="pdf-archive-download"]').count(),2);
  const archiveHref=await page.locator('a[href*="pdf-archive-download"]').first().getAttribute('href');const archive=await page.request.get(base+archiveHref);assert.equal(archive.status(),200);assert.ok((await archive.body()).equals(frozenBytes),'Approved archive differs from reviewed PDF');assert.ok((await archive.body()).subarray(0,5).equals(Buffer.from('%PDF-')));
  await page.goto(url('send-link-mail'));assert.equal(await page.locator('[data-offer-public-link-create]').count(),1,(await page.locator('body').innerText()).slice(-1400));
  await page.locator('[data-offer-public-link-create] input[type="search"]').fill('Synthetic Offer Contact');await page.locator('[data-offer-public-link-create] [role="option"]').first().click();
	  await page.getByRole('button',{name:'Kundenlink anlegen',exact:true}).click();await page.waitForURL(/result=created/);
	  const publicUrl=await page.locator('#offer-public-url').inputValue();assert.match(publicUrl,/\/angebot\?link=\d+#token=[a-f0-9]{64}$/);assert.ok(!publicUrl.includes('token=')||publicUrl.indexOf('#token=')>publicUrl.indexOf('?link='));
	  assert.equal(await page.locator('[data-offer-public-link-delivery]').count(),1);assert.equal(await page.getByRole('button',{name:'Kundenlink per E-Mail senden',exact:true}).isDisabled(),true);assert.match(await page.locator('[data-offer-public-link-delivery]').innerText(),/lokalen Testinstallation gesperrt/);
	  for(const width of [1440,390]){await page.setViewportSize({width,height:900});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:runtime+'/offer-customer-link-created-'+width+'.png',fullPage:true});}
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.goto(url('send-link-mail'));assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:runtime+'/offer-customer-links-'+width+'.png',fullPage:true});}
  await page.goto(publicUrl);await page.locator('[data-public-offer-document][data-public-offer-ready="1"]').waitFor();assert.match(await page.locator('[data-public-offer-title]').innerText(),/LOCAL-OFFER-/);assert.equal(new URL(page.url()).hash,'','Public token remained in address bar');
  const publicDownloadHref=await page.locator('[data-public-offer-download]').getAttribute('href');const publicDownload=await page.request.get(base+publicDownloadHref);assert.equal(publicDownload.status(),200);assert.ok((await publicDownload.body()).equals(frozenBytes),'Customer link PDF differs from approved archive');
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.goto(publicUrl);await page.locator('[data-public-offer-document][data-public-offer-ready="1"]').waitFor();assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:runtime+'/offer-customer-document-'+width+'.png',fullPage:true});}
	  fixture('operation_seed_link_uncertain');await page.goto(url('send-link-mail'));assert.match(await page.locator('body').innerText(),/Ausgang ungeklärt/);
	  let linkReconcile=page.locator('form[data-offer-link-delivery-reconcile]').filter({hasText:'Als nicht versendet bestätigen'});await linkReconcile.locator('[name="reconciliation_reason"]').fill('Extern geprüft: Kundenlink-Nachricht wurde nicht angenommen.');await linkReconcile.getByRole('button',{name:'Als nicht versendet bestätigen',exact:true}).click();await page.waitForURL(/result=delivery_failed/);assert.match(await page.locator('body').innerText(),/neuer Kundenlink angelegt werden/);
	  const revoke=page.locator('[data-offer-public-link-revoke]').first();await revoke.locator('[name="revoke_reason"]').fill('Synthetischer Browsertest abgeschlossen.');await revoke.getByRole('button',{name:'Link widerrufen',exact:true}).click();await page.waitForURL(/result=revoked/);
	  await page.goto(publicUrl);await page.locator('[data-public-offer-document][data-public-offer-error="1"]').waitFor();assert.match(await page.locator('[data-public-offer-status]').innerText(),/ungültig, abgelaufen oder wurde widerrufen/);
	  await page.goto(url('send-internal-mail'));assert.equal(await page.locator('[data-offer-internal-delivery]').count(),1,(await page.locator('body').innerText()).slice(-1600));await page.locator('[data-offer-internal-delivery] input[type="search"]').fill('Lokaler Testadministrator');await page.locator('[data-offer-internal-delivery] [role="option"]').first().click();assert.equal(await page.getByRole('button',{name:'Intern senden',exact:true}).isDisabled(),true);assert.match(await page.locator('[data-offer-internal-delivery]').innerText(),/lokalen Testinstallation gesperrt/);
	  for(const width of [1440,390]){await page.setViewportSize({width,height:900});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:runtime+'/offer-internal-delivery-'+width+'.png',fullPage:true});}
	  fixture('operation_seed_internal_uncertain');await page.goto(url('send-internal-mail'));assert.match(await page.locator('body').innerText(),/Ausgang ungeklärt/);const internalReconcile=page.locator('form[data-offer-internal-delivery-reconcile]').filter({hasText:'Als nicht versendet bestätigen'});await internalReconcile.locator('[name="reconciliation_reason"]').fill('Extern geprüft: interne Nachricht wurde nicht angenommen.');await internalReconcile.getByRole('button',{name:'Als nicht versendet bestätigen',exact:true}).click();await page.waitForURL(/result=failed/);assert.match(await page.locator('body').innerText(),/neuer Versuch ist möglich/);
	  await page.goto(url('send-mail'));await page.locator('[name="to"]').fill('customer@example.invalid');
  await page.getByRole('button',{name:'PDF versenden',exact:true}).click();await page.waitForLoadState();assert.match(await page.locator('body').innerText(),/lokalen Testinstallation gesperrt/);
  fixture('operation_seed_uncertain');await page.goto(url('send-mail'));assert.match(await page.locator('body').innerText(),/Ausgang ungeklärt/);
  let reconcile=page.locator('form[data-offer-delivery-reconcile]').filter({hasText:'Als nicht versendet bestätigen'});await reconcile.locator('[name="reconciliation_reason"]').fill('Extern geprüft: Nachricht wurde nicht angenommen.');await reconcile.getByRole('button',{name:'Als nicht versendet bestätigen',exact:true}).click();await page.waitForURL(/result=failed/);assert.match(await page.locator('body').innerText(),/neuer Versuch ist wieder möglich/);assert.equal(await page.getByRole('button',{name:'PDF erneut versenden',exact:true}).count(),1);
  fixture('operation_seed_uncertain');await page.goto(url('send-mail'));reconcile=page.locator('form[data-offer-delivery-reconcile]').filter({hasText:'Als versendet bestätigen'});await reconcile.locator('[name="reconciliation_reason"]').fill('Transportannahme anhand des externen Protokolls bestätigt.');await reconcile.getByRole('button',{name:'Als versendet bestätigen',exact:true}).click();await page.waitForURL(/result=sent/);assert.match(await page.locator('body').innerText(),/als versendet bestätigt/);
  assert.equal(await page.locator('[data-offer-sent-followups]').count(),1);assert.match(await page.locator('[data-offer-sent-followups]').innerText(),/Lead-Ereignis angelegt/);
  await page.goto(url('pdf-archives'));assert.equal(await page.locator('a[href*="pdf-archive-download"]').count(),3,'Reconciled delivery archive missing');
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.goto(url('approval'));assert.equal(await page.locator('[data-offer-approval-notifications] article').count(),2);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:runtime+'/offer-operation-approval-'+width+'.png',fullPage:true});}
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});await page.goto(url('send-mail'));assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:runtime+'/offer-delivery-reconciliation-'+width+'.png',fullPage:true});}
  console.log('Offer operations HTTP/browser: captured PDF, approval/archive, durable locally blocked approval notifications, secure one-time customer link, public PDF, revocation, tenant boundary, internal recipient selection, local external-mail block, evidenced customer/internal delivery reconciliation and tenant lead follow-up passed.');
 }finally{if(browser)await browser.close();if(setup)fixture('cleanup');}
})().catch(error=>{console.error(error);process.exitCode=1;});
