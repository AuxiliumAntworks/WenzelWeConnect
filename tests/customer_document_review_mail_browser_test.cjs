const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const out=process.env.DOCUMENT_REVIEW_MAIL_OUT;assert.ok(out);fs.mkdirSync(out,{recursive:true});const checks=[],metrics=[],errors=[];
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 try{
  const page=await browser.newPage();await page.route('**/*',r=>r.abort());page.on('pageerror',e=>errors.push(e.message));
  for(const width of [1440,390])for(const kind of ['normal','empty','long'])for(const mode of ['all','any']){
   await page.setViewportSize({width,height:950});let before;
   for(const baseline of [true,false]){
    const html=execFileSync('php',[path.join(__dirname,'support/customer_document_review_mail_preview.php'),JSON.stringify({kind,mode,baseline})],{encoding:'utf8'});assert.ok(!/Warning:|Fatal error:/.test(html));await page.setContent(html);
    const data=await page.evaluate(()=>({text:document.body.textContent,table:document.querySelector('table').outerHTML,href:document.querySelector('a').getAttribute('href'),overflow:document.documentElement.scrollWidth,button:(()=>{const r=document.querySelector('a').getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height,right:r.right};})()}));
    if(baseline)before=data;else{
     assert.equal(data.text,before.text);assert.equal(data.table,before.table);assert.equal(data.href,before.href);assert.equal(await page.locator('script').count(),0);assert.equal(await page.locator('a').count(),1);
     assert.ok(data.overflow<=before.overflow,'no added horizontal overflow');assert.ok(data.button.height>=44&&data.button.x>=0&&data.button.right<=width,'shared button visible and usable');
     metrics.push({width,kind,mode,beforeOverflow:before.overflow,afterOverflow:data.overflow,button:data.button});checks.push(`content, details, link target, escaping and button ${width}/${kind}/${mode}`);
    }
    if(mode==='all')await page.screenshot({path:path.join(out,`${baseline?'before':'after'}-${width}-${kind}.png`),fullPage:true});
   }
  }
  const fixtures=process.env.DOCUMENT_REVIEW_MAIL_FIXTURES;
  if(fixtures)for(const width of [1440,390])for(const kind of ['normal','empty','long'])for(const mode of ['all','any']){
   await page.setViewportSize({width,height:950});let before;
   for(const baseline of [true,false]){
    const html=fs.readFileSync(path.join(fixtures,`${baseline?'before':'after'}-${kind}-${mode}.html`),'utf8');await page.setContent(html);
    const data=await page.evaluate(()=>{const a=document.querySelector('a[href*="/system/documents/show?id="]'),r=a.getBoundingClientRect();return {text:document.body.textContent,table:document.querySelector('th[scope="row"]').closest('table').outerHTML,href:a.getAttribute('href'),overflow:document.documentElement.scrollWidth,button:{height:r.height,x:r.x,right:r.right}};});
    if(baseline)before=data;else{assert.equal(data.text,before.text);assert.equal(data.table,before.table);assert.equal(data.href,before.href);assert.ok(data.overflow<=before.overflow);assert.ok(data.button.height>=44&&data.button.x>=0&&data.button.right<=width);checks.push(`full system frame ${width}/${kind}/${mode}`);metrics.push({fullFrame:true,width,kind,mode,...data,table:undefined,text:undefined});}
    if(mode==='all')await page.screenshot({path:path.join(out,`full-${baseline?'before':'after'}-${width}-${kind}.png`),fullPage:true});
   }
  }
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'results.json'),JSON.stringify({count:checks.length,passed:checks,metrics,browser_errors:errors,mail_client_rendering_tested:false,production_tested:false},null,2));console.log(JSON.stringify({count:checks.length,passed:checks}));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
