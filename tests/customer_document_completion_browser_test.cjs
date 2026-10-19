const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..'),input=path.join(root,'evidence/http'),out=path.join(root,'evidence/browser');fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'}),checks=[],errors=[];let posted='';
 try {
  const page=await browser.newPage();page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async r=>{const u=new URL(r.request().url());if(r.request().method()==='POST'){posted=r.request().postData();return r.fulfill({contentType:'text/html',body:'<p>Synthetic submitted</p>'});}if(u.pathname==='/fixture'){return r.fulfill({contentType:'text/html',body:fs.readFileSync(path.join(input,u.searchParams.get('case')+'.html'),'utf8')});}if(u.pathname==='/mail/assign/search')return r.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,items:u.searchParams.get('kind')==='lead'?[{id:1,name:'Synthetischer Lead'}]:[]})});if(u.pathname.includes('-search'))return r.fulfill({contentType:'application/json',body:'{"ok":true,"items":[]}'});const f=path.join(root,'public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?r.fulfill({path:f}):r.abort();});
  async function load(name){await page.goto('http://documents.test/fixture?case='+name);await page.waitForLoadState('networkidle');if(name.includes('customer-panel'))await page.locator('#customer-tab-panel-documents').evaluate(el=>el.hidden=false);await page.evaluate(async()=>{await Promise.all([...document.querySelectorAll('textarea')].map(t=>t._wenzelEditorJS?.isReady));});}
  async function geometry(){return page.evaluate(()=>[...document.querySelectorAll('form input:not([type=hidden]),form select,form textarea,form button')].filter(e=>e.getBoundingClientRect().height>0).map(e=>({name:e.name,tag:e.tagName,text:e.tagName==='BUTTON'?e.innerText:'',x:e.getBoundingClientRect().x,y:e.getBoundingClientRect().y,w:e.getBoundingClientRect().width,h:e.getBoundingClientRect().height})));}
  for(const width of [1440,390]) {
   await page.setViewportSize({width,height:950});
   for(const name of ['edit','create','index','customer-panel','offer-panel']) {
    if(fs.existsSync(path.join(input,'before-'+name+'.html'))) {await load('before-'+name);const before=await geometry();await load(name);assert.deepEqual(await geometry(),before,`existing fields geometry ${width}/${name}`);checks.push(`existing full field layout ${width}/${name}`);}else await load(name);
    assert.equal(await page.locator('h1').count(),1);if(name!=='index')assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    await page.screenshot({path:path.join(out,`${name}-${width}.png`),fullPage:true});checks.push(`full form screenshot and header ${width}/${name}`);
   }
   for(const name of ['mail-customer','mail-lead']) {
    await load('before-'+name);const before=await geometry();await page.screenshot({path:path.join(out,`before-${name}-${width}.png`),fullPage:true});await load(name);const after=await geometry();
    // Moving the back action out of the content may change the block's vertical origin only.
    const relative=rows=>rows.map(r=>({...r,y:r.y-rows[0].y}));assert.deepEqual(relative(after),relative(before));
    assert.equal(await page.getByRole('link',{name:'Zurück zu WeMail'}).count(),1);assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.equal(await page.getByRole('link',{name:'Zurück zu WeMail'}).getAttribute('href'),'/mail?message_id=synthetic-message');
    assert.equal(await page.locator('input[name=signature]').count(),name==='mail-customer'?1:0);
    await page.screenshot({path:path.join(out,`${name}-${width}.png`),fullPage:true});checks.push(`WeMail preserved fields and single header back ${width}/${name}`);
   }
   for(const name of ['recovery-edit','recovery-internal','recovery-external']) {
    await load(name);assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.ok(await page.getByText(/Es wurde nichts gespeichert/).isVisible());
    await page.screenshot({path:path.join(out,`${name}-${width}.png`),fullPage:true});
    if(name!=='recovery-edit')await page.locator(name==='recovery-external'?'#document-send':'form:has(input[value=send_internal])').screenshot({path:path.join(out,`${name}-action-${width}.png`)});
    if(name==='recovery-edit') {
     assert.equal(await page.locator('[name=title]').inputValue(),'Erhaltene alte Eingabe');assert.equal(await page.locator('[name=document_date]').inputValue(),'');assert.equal(await page.locator('[name=offer_id]').inputValue(),'');assert.equal(await page.locator('[name="attachment_ids[]"]:checked').count(),0);
     await page.locator('[name=document_date]').fill('2026-10-16');posted='';await page.getByRole('button',{name:'Speichern',exact:true}).click();await page.waitForURL(u=>u.pathname==='/system/documents/edit');const p=new URLSearchParams(posted);assert.ok(p.get('signature'));assert.match(p.get('body_html'),/Eigener Text/);
    } else {
     const form=name==='recovery-external'?page.locator('#document-send'):page.locator('form').filter({has:page.locator('input[value=send_internal]')});
     if(name==='recovery-internal'){assert.deepEqual(await form.locator('select').evaluate(e=>[...e.selectedOptions].map(o=>o.value)),['2']);assert.match(await form.locator('.codex-editor').innerText(),/\{"blocks":\[\]\}/);}
     posted='';await form.getByRole('button',{name:name==='recovery-external'?'Dokument senden':'Intern senden',exact:true}).click();await page.waitForURL(u=>u.pathname==='/system/documents/action');const p=new URLSearchParams(posted);assert.ok(p.get('signature'));assert.equal(p.get('document_action'),name==='recovery-external'?'release_and_send':'send_internal');
     if(name==='recovery-internal'){assert.equal(p.get('document_text_format'),'editorjs-literal-text-v1');assert.match(p.get('mail_message'),/customer.name/);}
    }
    checks.push(`retained legacy inputs and actual editor submission ${width}/${name}`);
   }
   await load('reconciliation');const section=page.locator('#document-delivery-reconciliation');assert.equal(await section.count(),1);
   const select=section.locator('select[name=resolution]'),proof=section.locator('input[name=proof]');const a=await select.boundingBox(),b=await proof.boundingBox();
   if(width>800){assert.ok(Math.abs(a.y-b.y)<1);assert.ok(Math.abs(a.height-b.height)<1);assert.ok(b.x>a.x);}else {assert.ok(b.y>a.y);assert.ok(Math.abs(a.x-b.x)<1);}
   await proof.fill('Langer synthetischer Versandbeleg: '+('Nachricht-ID-'.repeat(20)));await select.selectOption('confirmed_not_sent');
   await page.evaluate(async()=>{const t=document.querySelector('#document-delivery-reconciliation textarea');await t._wenzelEditorJS.render({blocks:[{type:'paragraph',data:{text:'Beleg geprüft. Kein Versand bestätigt.<br>Mehrzeilige Begründung mit {document.title}.'}}]});});
   await section.screenshot({path:path.join(out,`reconciliation-${width}.png`)});checks.push(`reconciliation field alignment, long proof and editor ${width}`);
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   posted='';await section.getByRole('button',{name:'Versandklärung speichern'}).click();await page.waitForURL(u=>u.pathname==='/system/documents/action');
   const p=new URLSearchParams(posted);assert.equal(p.get('document_action'),'reconcile');assert.ok(p.get('signature'));assert.equal(p.get('document_text_format'),'editorjs-text-v1');assert.match(p.get('comment'),/Beleg geprüft/);checks.push(`actual reconciliation editor submission ${width}`);
  }
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'results.json'),JSON.stringify({count:checks.length,passed:checks,errors,production_tested:false},null,2));console.log(JSON.stringify({count:checks.length,passed:checks}));
 } finally {await browser.close();}
})().catch(e=>{console.error(e.stack);process.exit(1);});
