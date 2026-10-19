const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..'),input=process.env.DOCUMENT_HTTP_OUT,out=process.env.DOCUMENT_HTTP_BROWSER_OUT;assert.ok(input&&out);fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'}),checks=[],errors=[];let posted='';
 try{
 const page=await browser.newPage();page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',async r=>{const u=new URL(r.request().url());if(r.request().method()==='POST'){posted=r.request().postData();return r.fulfill({contentType:'text/html',body:'<p>Captured synthetic submission</p>'});}if(u.pathname==='/system/documents/show'){return r.fulfill({contentType:'text/html',body:fs.readFileSync(path.join(input,u.searchParams.get('case')+'.html'),'utf8')});}const f=path.join(root,'public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?r.fulfill({path:f}):r.abort();});
 async function load(name){await page.goto('http://documents.test/system/documents/show?case='+name);await page.waitForLoadState('networkidle');await page.evaluate(async()=>{await Promise.all([...document.querySelectorAll('textarea')].map(t=>t._wenzelEditorJS?.isReady));});}
 async function surface(){return page.evaluate(()=>{const b=document.body.cloneNode(true);b.querySelectorAll('script,input[type=hidden]').forEach(e=>e.remove());return {text:b.textContent.replace(/\s+/g,' ').trim(),links:[...b.querySelectorAll('a')].map(e=>[e.getAttribute('href'),e.textContent]),forms:[...document.querySelectorAll('form')].map(f=>({action:f.action,fields:[...f.querySelectorAll('input:not([type=hidden]),select,textarea,button')].map(e=>({tag:e.tagName,name:e.name,type:e.type,value:e.value,box:{x:e.getBoundingClientRect().x,y:e.getBoundingClientRect().y,width:e.getBoundingClientRect().width,height:e.getBoundingClientRect().height}}))})),width:document.documentElement.scrollWidth};});}
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:950});
  for(const status of ['draft','internal_review','approved','released','rejected','revoked']){
   await load('before-'+status);const before=await surface(),head=await page.locator('header').screenshot();
   if(status==='internal_review')await page.screenshot({path:path.join(out,`before-${width}.png`),fullPage:true});
   await load(status);assert.deepEqual(await surface(),before,`existing full forms and geometry ${width}/${status}`);assert.ok((await page.locator('header').screenshot()).equals(head));assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/documents');
   if(status==='internal_review'){assert.equal(await page.locator('input[name="decision_forms[approve][context]"]').count(),1);assert.equal(await page.locator('input[name="decision_forms[reject][context]"]').count(),1);await page.screenshot({path:path.join(out,`after-${width}.png`),fullPage:true});}
   if(status==='approved')assert.equal(await page.locator('form:has(input[value="release"]) input[name="signature"]').count(),1);
   if(status==='released')assert.equal(await page.locator('form:has(input[value="revoke"]) input[name="signature"]').count(),1);
   checks.push(`unchanged complete fields layout and header ${width}/${status}`);
  }
  await load('sysadmin');assert.equal(await page.getByRole('button',{name:'Freigeben',exact:true}).count(),1);assert.equal(await page.getByRole('button',{name:'Ablehnen',exact:true}).count(),1);assert.match(await page.locator('.w-offer-action-groups-compact').innerText(),/Freigabe entscheiden/);await page.screenshot({path:path.join(out,`sysadmin-${width}.png`),fullPage:true});checks.push(`global Sysadmin decision without own reviewer ${width}`);
  for(const action of ['approve','reject']){
   await load('internal_review');await page.evaluate(async()=>{const editor=document.querySelector('textarea[name="comment"]')._wenzelEditorJS;await editor.render({blocks:[{type:'paragraph',data:{text:'HTTP-Test &amp; Kommentar<br>zweite Zeile'}}]});});
   posted='';await page.getByRole('button',{name:action==='approve'?'Freigeben':'Ablehnen',exact:true}).click();await page.waitForURL(u=>u.pathname==='/system/documents/action');const p=new URLSearchParams(posted);assert.equal(p.get('document_action'),action);assert.ok(p.get(`decision_forms[${action}][signature]`));assert.equal(p.get('document_text_format'),'editorjs-text-v1');assert.match(p.get('comment'),/HTTP-Test/);checks.push(`actual editor and decision button submission ${width}/${action}`);
  }
 }
 assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'results.json'),JSON.stringify({count:checks.length,passed:checks,ui_errors:errors,production_tested:false},null,2));console.log(JSON.stringify({count:checks.length,passed:checks}));
 }finally{await browser.close();}
})().catch(e=>{console.error(e.message);process.exit(1);});
