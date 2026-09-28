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
   const loginResult=await page.request.post(base+'/system/login/',{form:{_csrf:csrf,login:actor.username,password:actor.password}});
   assert.equal(loginResult.status(),200);assert.ok(!new URL(loginResult.url()).pathname.startsWith('/system/login'),kind+' login failed');
  }
  const {creator,recipient,blocked}=pages;console.log('Separate sessions signed in.');
  const createResponse=await creator.goto(base+'/system/tenders/create?tenant=1');assert.equal(createResponse.status(),200,(await creator.locator('body').innerText()).slice(-500));
  const companiesResponse=await creator.request.get(base+'/system/tenders/customer-search?tenant=1&q=');const companiesText=await companiesResponse.text();
  assert.equal(companiesResponse.status(),200,companiesText.slice(-1000));const companies=JSON.parse(companiesText).items;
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
  // Approval rounds use two ordinary, independently authenticated users.
  const approvalUrl=base+'/system/tenders/approval-workflow?'+new URLSearchParams({tenant:'1',id:tenderId});
  await creator.goto(base+'/system/tenders/documents?'+new URLSearchParams({tenant:'1',id:tenderId}));
  await creator.locator('[name=group]').selectOption('final');await creator.locator('[name=document]').setInputFiles({name:'multiuser-final.txt',mimeType:'text/plain',buffer:Buffer.from('Multiuser final stand')});
  await creator.getByRole('button',{name:'Hochladen',exact:true}).click();await creator.waitForURL(/saved=1/);
  fixture('tenant_tender_actor_fixture.php','approval-reader');
  const startRound=async mode=>{
   await creator.goto(approvalUrl);await creator.locator('[name=approval_mode]').selectOption(mode);
   for(const actor of [actors.creator,actors.recipient]){
    await creator.locator('#approval-people').fill(actor.name);
    await creator.locator('.wc-company-picker__results [role=option]').filter({hasText:actor.name}).click();
   }
   assert.equal(await creator.locator('[name="approver_user_ids[]"]').count(),2);
   await creator.getByRole('button',{name:'Freigabe starten',exact:true}).click();await creator.waitForLoadState('networkidle');
   assert.match(await creator.locator('[data-approval-status]').innerText(),/Offen/);
  };
  const formData=async(page,label)=>page.locator('form').filter({has:page.getByRole('button',{name:label,exact:true})}).evaluate(f=>Object.fromEntries(new FormData(f)));
  const approvalHints=async page=>{const workspace=await page.locator('#wc-workspace').getAttribute('data-workspace');const response=await page.request.get(base+'/system/workspace/today?'+new URLSearchParams({tenant:'1',workspace}));assert.equal(response.status(),200);return (await response.json()).items.filter(item=>item.type==='tender_approval'&&item.title==='LOCAL-TENDER-'+key);};
  const inboxUrl=base+'/system/tenders/approvals?tenant=1&q='+key;
  await startRound('all');await recipient.goto(base+'/system/tenders?tenant=1');
  await recipient.getByRole('main').getByRole('link',{name:'Meine Freigaben',exact:true}).click();
  await recipient.locator('[name=q]').fill(key);await recipient.getByRole('button',{name:'Suchen',exact:true}).click();await recipient.waitForLoadState('networkidle');
  assert.match(await recipient.locator('[data-approval-inbox-count]').innerText(),/^1 /);
  for(const width of [1440,390]){await recipient.setViewportSize({width,height:1000});assert.ok(await recipient.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await recipient.getByRole('main').screenshot({path:runtime+'/tender-approval-inbox-'+width+'.png'});}
  await recipient.locator('[data-approval-inbox]').getByRole('link',{name:'LOCAL-TENDER-'+key,exact:true}).click();await recipient.waitForLoadState('networkidle');
  const hints=await approvalHints(recipient);assert.equal(hints.length,1);assert.equal(new URL(hints[0].url,base).searchParams.get('id'),tenderId);assert.equal(hints[0].reason,'Freigabe ausstehend');
  const staleReject=await formData(recipient,'Ablehnen');
  assert.equal((await blocked.request.get(approvalUrl)).status(),403);
  assert.equal((await recipient.request.get(approvalUrl.replace('tenant=1','tenant=2'))).status(),403);
  assert.equal((await creator.request.post(approvalUrl,{form:staleReject})).status(),419);
  const approvalCsrf=await creator.locator('input[name=_csrf]').first().inputValue();
  assert.equal((await creator.request.post(approvalUrl,{form:{...staleReject,_csrf:approvalCsrf,note:'Wrong actor'}})).status(),403);
  await creator.getByRole('button',{name:'Freigeben',exact:true}).click();await creator.waitForLoadState('networkidle');
  assert.match(await creator.locator('[data-approval-status]').innerText(),/Offen.*X von X/);
  assert.equal((await recipient.request.post(approvalUrl,{form:{...staleReject,note:'Stale decision'}})).status(),409);
  await recipient.goto(approvalUrl);const rejection=await formData(recipient,'Ablehnen');
  assert.equal((await recipient.request.post(approvalUrl,{form:{...rejection,note:''}})).status(),422);
  fixture('tenant_tender_actor_fixture.php','approval-revoke');
  assert.equal((await approvalHints(recipient)).length,0);
  assert.match(await (await recipient.request.get(inboxUrl)).text(),/0 offene Entscheidung/);
  assert.equal((await recipient.request.post(approvalUrl,{form:{...rejection,note:'Requires revision'}})).status(),403);
  fixture('tenant_tender_actor_fixture.php','approval-restore');
  await recipient.locator('#note-rejected').fill('Requires revision');await recipient.getByRole('button',{name:'Ablehnen',exact:true}).click();await recipient.waitForLoadState('networkidle');
  assert.match(await recipient.locator('[data-approval-status]').innerText(),/Abgelehnt.*X von X/);
  assert.equal(await recipient.getByRole('button',{name:'Freigabe starten',exact:true}).count(),0,'Read-only approver could start a round');
  await startRound('any');await recipient.goto(approvalUrl);
  assert.equal((await recipient.request.post(approvalUrl,{form:{...rejection,note:'Requires revision'}})).status(),200,'Exact replay should be harmless');
  await recipient.getByRole('button',{name:'Freigeben',exact:true}).click();await recipient.waitForLoadState('networkidle');
  assert.match(await recipient.locator('[data-approval-status]').innerText(),/Freigegeben.*1 von X/);
  await creator.goto(approvalUrl);assert.equal(await creator.getByRole('button',{name:'Freigeben',exact:true}).count(),0);
  assert.match(await (await recipient.request.get(inboxUrl)).text(),/0 offene Entscheidung/);
  assert.match(await (await creator.request.get(inboxUrl)).text(),/0 offene Entscheidung/);
  assert.equal((await approvalHints(recipient)).length,0);assert.equal((await approvalHints(creator)).length,0);
  const decisions=await creator.locator('.wc-table').first().innerText();assert.match(decisions,/Nicht mehr erforderlich/);assert.match(decisions,new RegExp(actors.recipient.name));
  assert.match(await creator.getByRole('main').innerText(),/noch nicht eingereicht/);
  const packageLink=creator.getByRole('link',{name:'Freigegebene Unterlagen herunterladen',exact:true});const packageUrl=base+await packageLink.getAttribute('href');
  const packageResponse=await recipient.request.get(packageUrl);assert.equal(packageResponse.status(),200);assert.equal(packageResponse.headers()['content-type'],'application/zip');assert.match(packageResponse.headers()['content-disposition'],/freigabe-\d+\.zip/);assert.equal((await packageResponse.body()).subarray(0,2).toString(),'PK');
  assert.equal((await blocked.request.get(packageUrl)).status(),403);assert.equal((await recipient.request.get(packageUrl.replace('tenant=1','tenant=2'))).status(),403);
  assert.equal((await recipient.request.get(packageUrl.replace(/round=\d+/,'round=0'))).status(),422);
  assert.equal(await recipient.locator('[data-tender-submission]').count(),0,'Read-only approver could document submission');
  const submissionForm=creator.locator('[data-tender-submission]');assert.equal(await submissionForm.count(),1);
  const submissionData=await submissionForm.evaluate(f=>Object.fromEntries(new FormData(f)));
  assert.equal((await recipient.request.post(approvalUrl,{form:{...submissionData,_csrf:await recipient.locator('input[name=_csrf]').first().inputValue()}})).status(),403,'Submission form crossed actor');
  await submissionForm.locator('[name=channel]').selectOption('portal');await submissionForm.locator('[name=destination]').fill('Synthetic procurement portal');
  await submissionForm.locator('[name=external_reference]').fill('Receipt '+key);await submissionForm.locator('[name=submission_note]').fill('Recorded after manual portal upload');
  await submissionForm.getByRole('button',{name:'Abgabe verbindlich dokumentieren',exact:true}).click();await creator.waitForLoadState('networkidle');
  const submissionRecord=creator.locator('[data-tender-submission-record]');assert.match(await submissionRecord.innerText(),/Ausschreibungsportal/);assert.match(await submissionRecord.innerText(),new RegExp('Receipt '+key));
  assert.match(await creator.getByRole('main').innerText(),/externe Abgabe wurde dokumentiert/);assert.equal(await creator.locator('[data-tender-submission]').count(),0);
  const replaySubmission=await creator.request.post(approvalUrl,{form:{...submissionData,channel:'portal',destination:'Synthetic procurement portal',external_reference:'Receipt '+key,submission_note:'Recorded after manual portal upload'}});assert.equal(replaySubmission.status(),200);
  const changedSubmission=await creator.request.post(approvalUrl,{form:{...submissionData,channel:'email',destination:'Synthetic procurement portal',external_reference:'Receipt '+key,submission_note:'Recorded after manual portal upload'}});assert.equal(changedSubmission.status(),409);
  const packageAfterSubmission=await creator.request.get(packageUrl);assert.equal(packageAfterSubmission.status(),200);assert.equal((await packageAfterSubmission.body()).subarray(0,2).toString(),'PK');
  assert.match(await (await creator.request.get(base+'/system/tenders/show?tenant=1&id='+tenderId)).text(),/Abgegeben|Eingereicht|submitted/i);
  for(const width of [1440,390]){await creator.setViewportSize({width,height:1000});assert.ok(await creator.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Submission proof overflows viewport');await submissionRecord.screenshot({path:runtime+'/tender-submission-record-'+width+'.png'});}
  await recipient.goto(approvalUrl);assert.equal(await recipient.locator('[data-tender-result]').count(),0,'Read-only approver could document result');
  await creator.goto(approvalUrl);const resultForm=creator.locator('[data-tender-result]');assert.equal(await resultForm.count(),1);
  const resultData=await resultForm.evaluate(f=>Object.fromEntries(new FormData(f)));
  assert.equal((await recipient.request.post(approvalUrl,{form:{...resultData,_csrf:await recipient.locator('input[name=_csrf]').first().inputValue(),result_outcome:'won',result_reference:'Award '+key,result_reason:'',result_note:'Customer award received'}})).status(),403,'Result form crossed actor');
  await resultForm.locator('[name=result_outcome]').selectOption('won');await resultForm.locator('[name=result_reference]').fill('Award '+key);await resultForm.locator('[name=result_note]').fill('Customer award received');
  await resultForm.getByRole('button',{name:'Ergebnis verbindlich dokumentieren',exact:true}).click();await creator.waitForLoadState('networkidle');
  const resultRecord=creator.locator('[data-tender-result-record]');assert.match(await resultRecord.innerText(),/Gewonnen/);assert.match(await resultRecord.innerText(),new RegExp('Award '+key));
  assert.match(await creator.getByRole('main').innerText(),/Ausschreibungsergebnis wurde dokumentiert/);assert.equal(await creator.locator('[data-tender-result]').count(),0);
  const replayResult=await creator.request.post(approvalUrl,{form:{...resultData,result_outcome:'won',result_reference:'Award '+key,result_reason:'',result_note:'Customer award received'}});assert.equal(replayResult.status(),200);
  const changedResult=await creator.request.post(approvalUrl,{form:{...resultData,result_outcome:'lost',result_reference:'Award '+key,result_reason:'Price',result_note:'Customer award received'}});assert.equal(changedResult.status(),409);
  const packageAfterResult=await creator.request.get(packageUrl);assert.equal(packageAfterResult.status(),200);assert.equal((await packageAfterResult.body()).subarray(0,2).toString(),'PK');
  assert.match(await (await creator.request.get(base+'/system/tenders/show?tenant=1&id='+tenderId)).text(),/Gewonnen/);
  for(const width of [1440,390]){await creator.setViewportSize({width,height:1000});assert.ok(await creator.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Result proof overflows viewport');await resultRecord.screenshot({path:runtime+'/tender-result-record-'+width+'.png'});}
  const approvalHistory=creator.locator('[data-approval-history]');
  assert.equal(await approvalHistory.locator('[data-approval-round]').count(),2);
  const priorRound=approvalHistory.locator('[data-approval-round]').nth(1);await priorRound.locator('summary').click();
  assert.match(await priorRound.innerText(),/Abgelehnt.*X von X/);assert.match(await priorRound.innerText(),/Requires revision/);
  assert.match(await priorRound.innerText(),new RegExp(actors.recipient.name));assert.match(await priorRound.innerText(),/\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}:\d{2}/);
  assert.equal((await recipient.request.get(approvalUrl+'&history_page=0')).status(),422);
  for(const width of [1440,390]){await creator.setViewportSize({width,height:1000});assert.ok(await creator.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Approval history overflows viewport');await approvalHistory.screenshot({path:runtime+'/tender-approval-history-'+width+'.png'});}
  console.log('Tender multiuser approvals: two ordinary users, all/any, rejection/restart, read-only approver, CSRF/actor binding, stale decisions, required reason, live approval revocation and harmless old-round replay passed.');
        console.log('Tender multiuser HTTP/browser: ordinary creator and recipient, blocked user, tenant boundary, actor-bound forms, live revocation, direct attachment, approvals, submission/result proofs, replay protection and retained package passed.');
 }catch(error){console.error('Workflow failure:',error.message);throw error;}finally{
  if(browser)await browser.close();
  if(actorsSetup)fixture('tenant_tender_actor_fixture.php','release');
  try{if(baseSetup)fixture('tenant_tender_write_fixture.php','cleanup');}finally{if(actorsSetup)fixture('tenant_tender_actor_fixture.php','cleanup');}
 }
})().catch(error=>{console.error(error);process.exitCode=1;});
