const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..'),out=process.env.DOCUMENT_EDITOR_OUT;assert.ok(out);fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'}),checks=[],errors=[],overflow=[];
 try{
 const page=await browser.newPage();page.on('pageerror',e=>errors.push(e.message));
 await page.addInitScript(()=>{window.saved=null;HTMLFormElement.prototype.submit=function(){window.saved=Object.fromEntries(new FormData(this));};});
 await page.route('**/*',async route=>{
  const url=new URL(route.request().url());
  if(url.pathname==='/system/documents/show'){
   const view=path.join(root,url.searchParams.has('baseline')?'server-before/app/Views/documents/show.php':'app/Views/documents/show.php');
   const html=execFileSync('php',[path.join(__dirname,'support/customer_document_editor_preview.php'),view,JSON.stringify(Object.fromEntries(url.searchParams))],{encoding:'utf8'});
   assert.ok(!/Warning:|Fatal error:/.test(html));return route.fulfill({contentType:'text/html',body:html});
  }
  const file=path.join(root,'public',url.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
 });
 async function ready(){await page.waitForLoadState('networkidle');await page.evaluate(async()=>{await Promise.all([...document.querySelectorAll('textarea')].map(t=>t._wenzelEditorJS?.isReady));});}
 async function normalized(){return page.evaluate(()=>{
  const root=document.querySelector('body').cloneNode(true);root.querySelectorAll('script,textarea,.w-editorjs-holder,input[name="document_text_format"]').forEach(e=>e.remove());
  root.querySelectorAll('a').forEach(e=>{if(e.textContent.trim()==='Zur Übersicht')e.remove();});
  return {text:root.textContent.replace(/\s+/g,' ').trim(),forms:[...root.querySelectorAll('form')].map(f=>({action:f.getAttribute('action'),method:f.method,fields:[...f.querySelectorAll('input,select,button')].map(e=>({name:e.name,type:e.type,value:e.name==='_csrf'?'csrf':e.value,required:e.required,options:e.options?[...e.options].map(o=>[o.value,o.text]):null}))}))};
 });}
 for(const width of [1440,390])for(const status of ['draft','internal_review','approved','released','rejected','revoked']){
  await page.setViewportSize({width,height:950});let before,header,beforeWidth;
  for(const baseline of [true,false]){
   await page.goto('http://documents.test/system/documents/show?'+new URLSearchParams({status,...(baseline?{baseline:'1'}:{}),...(status==='draft'?{long:'1'}:{})}));await ready();
   if(baseline){before=await normalized();beforeWidth=await page.evaluate(()=>document.documentElement.scrollWidth);header=await page.locator('header').screenshot();}else{
    assert.deepEqual(await normalized(),before,'all existing fields/actions/history unchanged');assert.deepEqual(await page.locator('header').screenshot(),header,'shared header unchanged');
    assert.equal(await page.getByRole('link',{name:'Zur Übersicht',exact:true}).count(),0);assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/documents');
    assert.equal(await page.locator('textarea').count(),await page.locator('.w-editorjs-holder').count());assert.equal(await page.locator('textarea').count(),await page.locator('[data-editor-variable-button]').count());
    const afterWidth=await page.evaluate(()=>document.documentElement.scrollWidth);assert.ok(afterWidth<=beforeWidth,'no additional horizontal overflow');overflow.push({width,status,before:beforeWidth,after:afterWidth});checks.push(`full view and shared header ${width}/${status}`);
   }
   if(['draft','internal_review','approved','released'].includes(status))await page.screenshot({path:path.join(out,`${baseline?'before':'after'}-${width}-${status}.png`),fullPage:true,animations:'disabled',caret:'hide'});
  }
 }
 const normalize=input=>JSON.parse(execFileSync('php',[path.join(__dirname,'support/customer_document_text_preview.php')],{input:JSON.stringify(input),encoding:'utf8'}));
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:950});await page.goto('http://documents.test/system/documents/show?status=internal_review');await ready();
  const form=page.locator('form:has(textarea[name="comment"])');
  await form.locator('.ce-paragraph').click();await page.keyboard.type('Prüfung für ');
  await form.locator('[data-editor-variable-button]').click();await page.locator('dialog input').fill('document.number');await page.locator('dialog .w-editor-variable-choice').click();
  await page.waitForFunction(()=>document.querySelector('textarea[name="comment"]')._wenzelEditorJS&&document.querySelector('form:has(textarea[name="comment"]) .ce-paragraph').textContent.includes('{document.number}'));
  for(const action of ['approve','reject']){
   await page.evaluate(()=>window.saved=null);await form.locator(`button[value="${action}"]`).click();await page.waitForFunction(()=>window.saved);
   const saved=await page.evaluate(()=>window.saved);assert.equal(saved.document_action,action);assert.equal(normalize(saved).input.comment,'Prüfung für DOC-SYN-21');checks.push(`variable and clicked ${action} ${width}`);
  }
  await page.goto('http://documents.test/system/documents/show?status=approved');await ready();
  const external=page.locator('#document-send');await external.locator('textarea').evaluate(async t=>t._wenzelEditorJS.render({blocks:[]}));await external.getByRole('button',{name:'Dokument senden',exact:true}).click();await page.waitForFunction(()=>window.saved);
  assert.equal(normalize(await page.evaluate(()=>window.saved)).error,'Bitte eine Nachricht eingeben.');checks.push(`empty required message ${width}`);
  await page.evaluate(()=>window.saved=null);await external.locator('textarea').evaluate(async t=>t._wenzelEditorJS.render({blocks:[{type:'paragraph',data:{text:'Hallo <b>Kunde</b><br>{document.number} &amp; Grüße'}}]}));
  await external.getByRole('button',{name:'Dokument senden',exact:true}).click();await page.waitForFunction(()=>window.saved);
  const saved=await page.evaluate(()=>window.saved);assert.equal(saved.document_action,'release_and_send');assert.equal(normalize(saved).input.mail_message,'Hallo Kunde\nDOC-SYN-21 & Grüße');checks.push(`external plaintext ${width}`);
  const internal=page.locator('form:has(select[name="internal_user_ids[]"])');await internal.locator('select').selectOption('1');await internal.locator('textarea').evaluate(async t=>t._wenzelEditorJS.render({blocks:[{type:'paragraph',data:{text:'Intern {customer.name}'}}]}));await page.evaluate(()=>window.saved=null);
  await internal.getByRole('button',{name:'Intern senden'}).click();await page.waitForFunction(()=>window.saved);assert.equal(normalize(await page.evaluate(()=>window.saved)).input.mail_message,'Intern Kunde Süd & Partner GmbH');checks.push(`internal plaintext ${width}`);
 }
 for(const width of [1440,390]){await page.setViewportSize({width,height:950});await page.goto('http://documents.test/system/documents/show?type=upload&status=released');await ready();assert.equal(await page.getByRole('link',{name:'Bearbeiten',exact:true}).count(),0);assert.equal(await page.locator('.w-editorjs-holder').count(),2);checks.push(`upload document ${width}`);}
 assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'results.json'),JSON.stringify({count:checks.length,passed:checks,ui_errors:errors,overflow,production_tested:false},null,2));console.log(JSON.stringify({count:checks.length,passed:checks}));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
