'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid(),base='http://127.0.0.1:8088',key=require('node:crypto').randomBytes(16).toString('hex');
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const fixture=action=>execFileSync('php',['tests/support/tenant_offer_write_fixture.php',action,key],{stdio:'pipe'}).toString();
 let browser;
 try{
  const ids=JSON.parse(fixture('setup'));browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL || undefined});const page=await browser.newPage();
  const login=await page.request.get(base+'/system/login/');
  const csrf=(await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
  await page.request.post(base+'/system/login/',{form:{_csrf:csrf,login:'local-admin',password:fs.readFileSync(runtime+'/ACCESS.txt','utf8').match(/^Passwort: (.+)$/m)[1]}});
  const response=await page.goto(base+'/system/offers/create?tenant=1');assert.equal(response.status(),200,(await page.locator('body').textContent()).slice(-1500));
  assert.equal(await page.locator('[name="offer_sales_potential_present"]').count(),0,'Tenant form must hide unscoped potential');
  const getForm=async()=>new URLSearchParams(await page.locator('#offer-form').evaluate(f=>Array.from(new FormData(f).entries()).filter(([,v])=>typeof v==='string')));
  const customers=await page.request.get(base+'/system/offers/customer-search?tenant=1&q='+encodeURIComponent('LOCAL-OFFER-CUSTOMER-'+key));assert.ok((await customers.json()).items.some(x=>x.id===ids.customer));
  const contacts=await page.request.get(base+'/system/offers/contact-search?tenant=1&customer_id='+ids.customer);assert.ok((await contacts.json()).items.some(x=>Number(x.id)===ids.contact));
  const input=await getForm();input.set('offer_company_id',ids.company);input.set('customer_id',ids.customer);input.set('customer_contact_id',ids.contact);input.set('customer_contact_ids[]',ids.contact);input.set('title','LOCAL-OFFER-'+key);input.set('status','approved');
  const processor=await page.locator('[name="wenzel_contacts[processor][]"]').first().getAttribute('value');input.set('wenzel_contacts[processor][]',processor);
  const post=(url,form)=>page.request.post(url,{data:form.toString(),headers:{'Content-Type':'application/x-www-form-urlencoded'}});
  const forgedPotential=new URLSearchParams(input);forgedPotential.set('offer_sales_potential_present','1');forgedPotential.set('expected_revenue','999');
  const deniedPotential=await post(page.url(),forgedPotential);assert.equal(deniedPotential.status(),422);assert.match(await deniedPotential.text(),/sales_potential_forbidden/);
  fixture('fail_audit');const failed=await post(page.url(),input);assert.equal(failed.status(),500,(await failed.text()).slice(-1800));fixture('verify_rollback');
  const create=await post(page.url(),input);assert.match(create.url(),/\/system\/offers\/show\?id=/,'Create failed '+create.status()+': '+(await create.text()).slice(-1800));
  const id=new URL(create.url()).searchParams.get('id');
  await page.goto(base+'/system/offers/edit?id='+id+'&tenant=1');assert.equal(await page.locator('[name="status"]').inputValue(),'draft');
  const stale=await getForm();await page.reload();const edit=await getForm();edit.set('title','LOCAL-OFFER-'+key+' edited');
  assert.match((await post(page.url(),edit)).url(),/\/system\/offers\/show\?id=/);
  assert.equal((await post(page.url(),stale)).status(),409);
  assert.equal((await page.request.get(base+'/system/offers/edit?id='+id+'&tenant=2')).status(),403);
  stale.set('tenant_signature','bad');assert.equal((await post(page.url(),stale)).status(),403);
  for(const path of ['pdf','send-mail','duplicate','block-edit','approval'])assert.equal((await page.request.get(base+'/system/offers/'+path+'?id='+id+'&tenant=2')).status(),403,'Legacy bypass '+path);
  assert.equal((await page.request.get(base+'/system/offers/statistik/angebote.xlsx?tenant=2')).status(),403);
  fixture('seed_calculation');
  fixture('prepare_pdf');
  await page.goto(base+'/system/offers/duplicate?source_id='+id+'&tenant=1');
  const oldCalculation=await page.locator('[data-tenant-offer-clone]').evaluate(f=>Object.fromEntries(new FormData(f)));
  fixture('change_calculation');
  assert.equal((await page.request.post(page.url(),{form:oldCalculation})).status(),409,'Changed matrix cell must invalidate clone confirmation');
  fixture('restore_calculation');
  for(const operation of ['duplicate','create-version']){
   await page.goto(base+'/system/offers/'+operation+'?source_id='+id+'&tenant=1');
   const copy=await page.locator('[data-tenant-offer-clone]').evaluate(f=>Object.fromEntries(new FormData(f)));
   const result=await page.request.post(page.url(),{form:copy});assert.match(result.url(),/\/system\/offers\/edit\?id=/,operation+': '+(await result.text()).slice(-1200));
   assert.equal((await page.request.post(page.url(),{form:copy})).status(),409);
  }
  fixture('verify_copies');
  const exportResult=await page.request.get(base+'/system/offers/statistik/kunden.xlsx?tenant=1&from=2026-01-01&to=2026-12-31');assert.equal(exportResult.status(),200,(await exportResult.text()).slice(0,500));assert.equal((await exportResult.body()).subarray(0,2).toString(),'PK');
  console.log('Tenant offer HTTP: create/edit, scoped number/customer/contacts, immutable status, stale and tampered forms passed.');
 }finally{if(browser)await browser.close();fixture('cleanup');}
})().catch(e=>{console.error(e);process.exit(1)});
