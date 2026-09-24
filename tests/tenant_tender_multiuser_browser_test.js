'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid(),base='http://127.0.0.1:8088',key=require('node:crypto').randomBytes(16).toString('hex');
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const fixture=(file,action)=>execFileSync('php',['tests/support/'+file,action,key],{stdio:'pipe'});
 let browser,baseSetup=false,actorsSetup=false;
 try{
  fixture('tenant_tender_write_fixture.php','setup');baseSetup=true;
  const actors=JSON.parse(fixture('tenant_tender_actor_fixture.php','setup'));actorsSetup=true;
  browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL||undefined});
  const pages={};
  for(const [kind,actor] of Object.entries(actors)){
   const context=await browser.newContext();const page=await context.newPage();pages[kind]=page;
   const login=await page.request.get(base+'/system/login/');const csrf=(await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
   await page.request.post(base+'/system/login/',{form:{_csrf:csrf,login:actor.username,password:actor.password}});
  }
  const {creator,recipient,blocked}=pages;console.log('Separate sessions signed in.');
  const createResponse=await creator.goto(base+'/system/tenders/create?tenant=1');assert.equal(createResponse.status(),200,(await creator.locator('body').innerText()).slice(-500));
  const companies=(await (await creator.request.get(base+'/system/tenders/customer-search?tenant=1&q=')).json()).items;
  await creator.locator('#tenant-tender-customer-search').fill(companies[0].name);await creator.locator('.wc-company-picker__results [role=option]').first().click();
  const tenderForm=creator.locator('[data-tenant-tender-form]');await tenderForm.locator('[name=title]').fill('LOCAL-TENDER-'+key);await tenderForm.getByRole('button',{name:'Speichern',exact:true}).click();await creator.waitForURL(/tenders\/show/);console.log('Tender created.');
  const tenderId=new URL(creator.url()).searchParams.get('id');const requests=base+'/system/tenders/requests?'+new URLSearchParams({tenant:'1',id:tenderId});
  assert.equal((await blocked.request.get(requests)).status(),403);
  assert.equal((await recipient.request.get(requests.replace('tenant=1','tenant=2'))).status(),403);
  await creator.goto(requests);const draft=creator.locator('[data-tender-request-form]');await draft.locator('#tender-request-recipient').fill(actors.recipient.name);await draft.locator('[role=option]').filter({hasText:actors.recipient.name}).click();
  await draft.locator('[name=title]').fill('Multiuser request '+key);await draft.locator('[name=due]').fill('2026-12-04T10:00');await draft.getByRole('button',{name:'Entwurf speichern',exact:true}).click();await creator.waitForURL(/saved=1/);
  await creator.locator('[data-request-activate]').getByRole('button',{name:'Intern bereitstellen',exact:true}).click();await creator.waitForURL(/activated=1/);const conversation=creator.url();
  assert.equal(await creator.locator('[data-request-reply]').count(),0,'Creator must not answer as recipient');
  await recipient.goto(base+'/system/tenders/inbox?tenant=1&q='+key);await recipient.getByRole('main').getByRole('link',{name:'Multiuser request '+key,exact:true}).click();
  const reply=recipient.locator('[data-request-reply]');await reply.locator('[name=message]').fill('Reply from separate recipient');
  const replyBody=await reply.evaluate(f=>Object.fromEntries([...new FormData(f)].filter(([,v])=>typeof v==='string')));
  assert.equal((await creator.request.post(requests,{form:replyBody})).status(),419,'Recipient CSRF crossed session');
  const creatorCsrf=await creator.locator('input[name=_csrf]').first().inputValue();assert.equal((await creator.request.post(requests,{form:{...replyBody,_csrf:creatorCsrf}})).status(),403,'Recipient signed form crossed actor');
  fixture('tenant_tender_actor_fixture.php','revoke');assert.equal((await recipient.request.post(requests,{form:replyBody})).status(),403,'Existing session ignored revocation');fixture('tenant_tender_actor_fixture.php','restore');
  await reply.locator('[name="reply_files[]"]').setInputFiles({name:'separate-user.txt',mimeType:'text/plain',buffer:Buffer.from('Multiuser attachment')});
  await reply.getByRole('button',{name:'Antwort speichern',exact:true}).click();await recipient.waitForURL(/replied=1/);
  await creator.goto(base+'/system/tenders/inbox?tenant=1&state=review&q='+key);await creator.getByRole('main').getByRole('link',{name:'Multiuser request '+key,exact:true}).click();
  assert.match(await creator.locator('article').innerText(),new RegExp(actors.recipient.name));
  const download=base+await creator.locator('[data-reply-attachment]').getAttribute('href');assert.equal(await (await creator.request.get(download)).text(),'Multiuser attachment');assert.equal((await blocked.request.get(download)).status(),403);
  await creator.locator('[data-request-result]').getByRole('button',{name:'Als Ergebnis übernehmen',exact:true}).click();await creator.waitForURL(/accepted=1/);
  await recipient.goto(conversation);assert.match(await recipient.locator('article').innerText(),/Übernommenes Ergebnis/);assert.equal(await recipient.locator('[data-request-reply]').count(),0);assert.equal((await recipient.request.post(requests,{form:replyBody})).status(),403);
  await creator.locator('.wc-table tbody tr').filter({hasText:'Multiuser request '+key}).getByRole('link',{name:'Historie',exact:true}).click();
  const history=await creator.locator('[data-request-history]').innerText();assert.match(history,new RegExp(actors.creator.name));assert.match(history,new RegExp(actors.recipient.name));
  console.log('Tender multiuser HTTP/browser: ordinary creator and recipient, blocked user, tenant boundary, actor-bound forms, live revocation, direct attachment, creator review and result passed.');
 }catch(error){console.error('Workflow failure:',error.message);throw error;}finally{
  if(browser)await browser.close();
  if(actorsSetup)fixture('tenant_tender_actor_fixture.php','release');
  try{if(baseSetup)fixture('tenant_tender_write_fixture.php','cleanup');}finally{if(actorsSetup)fixture('tenant_tender_actor_fixture.php','cleanup');}
 }
})().catch(error=>{console.error(error);process.exitCode=1;});
