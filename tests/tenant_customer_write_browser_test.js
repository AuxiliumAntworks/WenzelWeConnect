'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid(),base='http://127.0.0.1:8088',key=require('node:crypto').randomBytes(16).toString('hex');
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const fixture=action=>execFileSync('php',['tests/support/tenant_customer_write_fixture.php',action,key],{stdio:'pipe'});
 let browser;
 try{
  browser=await chromium.launch({headless:true,...(process.env.PLAYWRIGHT_CHANNEL?{channel:process.env.PLAYWRIGHT_CHANNEL}:{})});const page=await browser.newPage();
  const login=await page.request.get(base+'/system/login/');
  const csrf=(await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
  await page.request.post(base+'/system/login/',{form:{_csrf:csrf,login:'local-admin',password:fs.readFileSync(runtime+'/ACCESS.txt','utf8').match(/^Passwort: (.+)$/m)[1]}});
  assert.equal((await page.goto(base+'/system/customers/create?tenant=1')).status(),200);
  const form=()=>page.locator('#customerEditForm').evaluate(f=>Object.fromEntries(new FormData(f)));
  const input=await form();Object.assign(input,{name:'LOCAL-CUSTOMER-'+key,uid_number:'',uid_absence_reason:'small_business',street:'Synthetic Test '+key,zip:'1010',city:'Wien',country_code:'AT',default_sales_contact_id:'0',payment_terms_days:'30',invoice_cycle:'30',internal_note:'PRIVATE-'+key});
  const create=await page.request.post(page.url(),{form:input});
  assert.match(create.url(),/\/system\/customers\/show\?id=\d+/,'Create redirect: '+create.url());
  const id=new URL(create.url()).searchParams.get('id');
  await page.goto(base+'/system/customers/edit?id='+id+'&tenant=1');
  assert.equal(await page.locator('[name="internal_note"]').inputValue(),'PRIVATE-'+key);
  const stale=await form(),edit={...stale,internal_note:'PRIVATE-UPDATED-'+key,payment_terms_days:'45',potential_amount:'999999',potential_currency:'EUR',potential_period:'year'};
  assert.match((await page.request.post(page.url(),{form:edit})).url(),/\/system\/customers\/show\?/);
  assert.equal((await page.request.post(page.url(),{form:stale})).status(),409);
  assert.equal((await page.request.post(page.url(),{form:{...stale,tenant_signature:'invalid'}})).status(),403);
  for(const path of ['/system/customers','/system/customers/export','/system/customers/edit?id='+id,'/system/leads/customer-search'])assert.equal((await page.request.get(base+path+(path.includes('?')?'&':'?')+'tenant=2')).status(),403,path);
  await page.goto(base+'/system/customers/edit?id='+id+'&tenant=1');
  assert.equal(await page.locator('[name="payment_terms_days"]').inputValue(),'45');
  for(const width of [1440,390]){await page.setViewportSize({width,height:900});assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Form overflow at '+width);}
  fixture('verify');console.log('Customer HTTP: create/edit, private persistence, stale/tampered forms, foreign tenant rejection and responsive form passed.');
 }finally{if(browser)await browser.close();fixture('cleanup');}
})().catch(e=>{console.error(e);process.exit(1)});
