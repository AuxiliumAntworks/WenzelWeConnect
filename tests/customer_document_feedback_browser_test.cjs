const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const root=path.resolve(__dirname,'..'),out=process.env.DOCUMENT_REVIEW_FEEDBACK_OUT;assert.ok(out);fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'}),checks=[],metrics=[],errors=[];
 try{
 const page=await browser.newPage();page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',async r=>{const u=new URL(r.request().url());if(u.pathname==='/system/documents/show'){
  const view=u.searchParams.has('baseline')?(process.env.DOCUMENT_REVIEW_FEEDBACK_BASELINE||path.join(root,'server-before/app/Views/documents/show.php')):path.join(root,'app/Views/documents/show.php');
  const html=execFileSync('php',[path.join(__dirname,'support/customer_document_feedback_preview.php'),view,JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});assert.ok(!/Warning:|Fatal error:/.test(html));return r.fulfill({contentType:'text/html',body:html});
 }const f=path.join(root,'public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?r.fulfill({path:f}):r.abort();});
 async function ready(){await page.waitForLoadState('networkidle');await page.evaluate(async()=>{await Promise.all([...document.querySelectorAll('textarea')].map(t=>t._wenzelEditorJS?.isReady));});}
 // Rounded transparent outer corners blend with the page background as its height changes.
 async function headerProof(){const h=page.locator('header'),box=await h.boundingBox();return {box,pixels:await page.screenshot({clip:{x:box.x+6,y:box.y,width:box.width-12,height:box.height}}),style:await h.evaluate(e=>{const s=getComputedStyle(e);return [s.border,s.borderRadius,s.background];})};}
 async function preserved(){return page.evaluate(()=>{const b=document.body.cloneNode(true);b.querySelectorAll('script,.wc-alert,#w-toast-stack').forEach(e=>e.remove());return {text:b.textContent.replace(/\s+/g,' ').trim(),forms:[...b.querySelectorAll('form')].map(f=>({action:f.getAttribute('action'),method:f.method,fields:[...f.querySelectorAll('input,select,textarea,button')].map(e=>({name:e.name,value:e.value,type:e.type,required:e.required,options:e.options?[...e.options].map(o=>[o.value,o.text]):null}))})),links:[...b.querySelectorAll('a')].map(a=>[a.getAttribute('href'),a.textContent])};});}
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:950});
  for(const status of ['draft','internal_review','approved','released','rejected','revoked']){
   let before,head,overflow;
   for(const baseline of [true,false]){await page.goto('http://documents.test/system/documents/show?'+new URLSearchParams({status,...(baseline?{baseline:'1'}:{})}));await ready();
    if(baseline){before=await preserved();head=await page.locator('header').screenshot();overflow=await page.evaluate(()=>document.documentElement.scrollWidth);}else{assert.deepEqual(await preserved(),before);assert.deepEqual(await page.locator('header').screenshot(),head);assert.equal(await page.locator('.wc-alert').count(),0);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),overflow);checks.push(`legacy view unchanged ${width}/${status}`);}}
  }
  await page.goto('http://documents.test/system/documents/show?baseline=1&status=internal_review&long=1');await ready();const before=await preserved(),head=await headerProof(),overflow=await page.evaluate(()=>document.documentElement.scrollWidth);
  await page.screenshot({path:path.join(out,`before-${width}.png`),fullPage:true});
  for(const feedback of ['pending','uncertain','partial','sending','failed','skipped','unavailable','sent']){
   await page.goto('http://documents.test/system/documents/show?'+new URLSearchParams({status:'internal_review',long:'1',feedback,action_done:'request_review'}));await ready();
   assert.deepEqual(await preserved(),before,'existing actions, forms, history, links unchanged');const actualHead=await headerProof();assert.deepEqual(actualHead.box,head.box,'header geometry unchanged');assert.deepEqual(actualHead.style,head.style,'header styling unchanged');assert.ok(actualHead.pixels.equals(head.pixels),`header interior pixel unchanged ${width}/${feedback}`);assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/documents');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth)<=overflow,'no added whole-page overflow');
   if(feedback==='sent'){assert.equal(await page.locator('.wc-alert').count(),0);assert.equal(await page.locator('.w-toast').count(),1);assert.match(await page.locator('.w-toast').innerText(),/3 von 3 Benachrichtigungen versendet/);}
   else {const alert=page.locator('.wc-alert');assert.equal(await alert.count(),1);assert.equal(await page.locator('.w-toast').count(),0);assert.equal(await alert.getAttribute('role'),'status');
    const m=await alert.evaluate(e=>{const r=e.getBoundingClientRect(),h=document.querySelector('header').getBoundingClientRect(),a=document.querySelector('.w-offer-action-surface').getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,headerBottom:h.bottom,actionsTop:a.top,scrollWidth:e.scrollWidth,clientWidth:e.clientWidth};});assert.ok(m.top>=m.headerBottom&&m.bottom<=m.actionsTop);assert.ok(m.left>=0&&m.right<=width&&m.scrollWidth<=m.clientWidth);metrics.push({width,feedback,...m});
    if(feedback==='partial'){assert.match(await alert.innerText(),/1 von 3 Benachrichtigungen versendet/);assert.match(await alert.innerText(),/1 ausstehend/);assert.match(await alert.innerText(),/1 in Bearbeitung oder ungeklärt/);}
    await page.reload();await ready();assert.equal(await page.locator('.wc-alert').count(),1,'warning persists after normal reload');
   }
   if(['partial','sent','unavailable'].includes(feedback))await page.screenshot({path:path.join(out,`after-${width}-${feedback}.png`),fullPage:true});
   checks.push(`durable feedback, unchanged page and header ${width}/${feedback}`);
  }
  await page.goto('http://documents.test/system/documents/show?feedback=sent&status=approved');await ready();assert.equal(await page.locator('.w-toast,.wc-alert').count(),0,'normal view does not repeatedly toast old success');checks.push(`no repeated success ${width}`);
 }
 assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'results.json'),JSON.stringify({count:checks.length,passed:checks,metrics,ui_errors:errors,production_tested:false},null,2));console.log(JSON.stringify({count:checks.length,passed:checks}));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
