// Nutzerauftrag 10.11.2026: „Vorlage einfügen“ – Dialog vorhandene/neue Leistungsgruppe, Desktop und Mobil.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const out=process.env.TEMPLATE_CHOICE_VISUAL_DIR;assert.ok(out,'TEMPLATE_CHOICE_VISUAL_DIR required');fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE?{executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE}:{})}),errors=[];
 try{
  const page=await browser.newPage();page.on('pageerror',e=>errors.push(e.message));
  let posted=null,query={},dialogs=[];
  page.on('dialog',d=>{dialogs.push(d.message());d.accept();});
  await page.route('**/*',async route=>{
   const req=route.request(),u=new URL(req.url());
   if(u.pathname==='/system/offers/show'){
    const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_group_overview_preview.php'),JSON.stringify(query)],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error:/.test(html));return route.fulfill({contentType:'text/html',body:html});
   }
   if(u.pathname==='/system/offers/service-groups'&&req.method()==='POST'){posted=Object.fromEntries(new URLSearchParams(req.postData()||''));return route.fulfill({contentType:'text/plain',body:'ok'});}
   const file=path.join(__dirname,'../public',u.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const open=async(q)=>{query=q;posted=null;dialogs=[];await page.goto('http://tpl.test/system/offers/show');await page.waitForLoadState('networkidle');};
  const submitButton='#offerTemplateLoadForm button[type="submit"]';
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:900});
   // Existing group: required target with field error, then submitted with choice and group.
   await open({});
   await page.click(submitButton);
   await page.locator('#offer-template-group-choice').waitFor({state:'visible'});
   assert.equal(await page.locator('#template-group-choice-form input[value="existing"]').isChecked(),true);
   assert.equal(await page.locator('#template-existing-group').isVisible(),true);
   assert.deepEqual(await page.locator('#template-existing-group option').evaluateAll(o=>o.map(x=>x.textContent.trim())),['Bitte auswählen','LL1 · Lager Nord','LL2 · Lager Süd']);
   await page.locator('#offer-template-group-choice .uk-modal-dialog').screenshot({path:path.join(out,'dialog-existing-'+width+'.png')});
   await page.locator('#template-group-choice-form button[type="submit"]').click();
   assert.equal(posted,null,'Submitted without target group');
   assert.equal(await page.locator('#template-existing-group').getAttribute('aria-invalid'),'true','Field error not marked');
   assert.equal(await page.locator('#template-existing-group-error').textContent(),'Bitte eine Leistungsgruppe auswählen.');
   assert.equal(await page.locator('#template-existing-group-error').isVisible(),true);
   assert.equal(await page.evaluate(()=>document.activeElement.id),'template-existing-group','First invalid field not focused');
   // Shared danger token of wc-design-system (border transition: wait for the final value).
   await page.waitForFunction(()=>getComputedStyle(document.getElementById('template-existing-group')).borderTopColor==='rgb(180, 35, 24)',null,{timeout:3000});
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true,'Horizontal overflow');
   await page.locator('#offer-template-group-choice .uk-modal-dialog').screenshot({path:path.join(out,'dialog-existing-error-'+width+'.png')});
   await page.selectOption('#template-existing-group','21');
   assert.equal(await page.locator('#template-existing-group').getAttribute('aria-invalid'),null,'Error not cleared after correction');
   assert.equal(await page.locator('#template-existing-group-error').isVisible(),false);
   await page.locator('#template-group-choice-form button[type="submit"]').click();
   await page.waitForURL('**/system/offers/service-groups');
   assert.equal(posted.action,'template');assert.equal(posted.template_id,'201');assert.equal(posted.template_group_choice,'existing');assert.equal(posted.group_id,'21');
   assert.deepEqual(dialogs,[],'Browser confirmation still shown in addition to the dialog');
   // New group: target hidden and not submitted; tenant form keeps its signed context.
   await open({tenant:'1'});
   await page.click(submitButton);
   await page.locator('#offer-template-group-choice').waitFor({state:'visible'});
   await page.check('#template-group-choice-form input[value="new"]');
   assert.equal(await page.locator('#template-existing-group').isVisible(),false);
   await page.locator('#offer-template-group-choice .uk-modal-dialog').screenshot({path:path.join(out,'dialog-new-'+width+'.png')});
   await page.locator('#template-group-choice-form button[type="submit"]').click();
   await page.waitForURL('**/system/offers/service-groups');
   assert.equal(posted.template_group_choice,'new');assert.equal(posted.group_id,undefined);assert.ok(posted.tenant_context&&posted.tenant_signature,'Signed tenant context missing');
   // Cancel keeps the page without submission.
   await open({});
   await page.click(submitButton);await page.locator('#offer-template-group-choice').waitFor({state:'visible'});
   await page.locator('#template-group-choice-form button.uk-modal-close').click();
   await page.locator('#offer-template-group-choice').waitFor({state:'hidden'});assert.equal(posted,null,'Cancel submitted');
   // No groups yet: unchanged behaviour with browser confirmation, no choice fields.
   await open({empty:'1'});
   assert.equal(await page.locator('#offer-template-group-choice').count(),0);
   await page.click(submitButton);await page.waitForURL('**/system/offers/service-groups');
   assert.deepEqual(dialogs,['Ausgewählte Vorlage in dieses Angebot laden?']);assert.equal(posted.template_group_choice,undefined);
   await open({});await page.locator('#offerTemplateLoadForm').screenshot({path:path.join(out,'box-'+width+'.png')});
   console.log('PASS: '+width+' px Dialog vorhanden/neu, Pflicht-Zielgruppe mit Feldfehler, Abbrechen, signierter Mandantenkontext, ohne Gruppen unverändert, kein Überlauf.');
  }
  assert.deepEqual(errors,[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
