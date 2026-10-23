'use strict';
const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'), assets=process.env.SOURCE_MAIL_ASSET_ROOT||root;
const out=process.env.SOURCE_MAIL_EVIDENCE; if(out)fs.mkdirSync(out,{recursive:true});
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});const results=[];try{
 for(const width of [1280,768,390,320]){
  const page=await browser.newPage({viewport:{width,height:1000}});let posted=null;
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{const req=route.request(),u=new URL(req.url());if(u.hostname!=='source-mail.test')return route.abort();
   if(req.method()==='POST'){posted=new URLSearchParams(req.postData());return route.fulfill({contentType:'text/plain',body:'Synthetisch aufgefangen; keine Speicherung.'});}
   if(u.pathname==='/fixture'){const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_source_mail_page_preview.php'),JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});return route.fulfill({contentType:'text/html;charset=utf-8',body:html});}
   const f=path.join(assets,'public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.abort();
  });
  const measurements={};
  for(const [name,query]of Object.entries({before:'baseline=1',legacy:'',after:'tenant=1',resume:'tenant=1&resume=1',empty:'tenant=1&empty=1',error:'tenant=1&error_state=1',long:'tenant=1&long=1'})){
   await page.goto('http://source-mail.test/fixture?'+query);await page.waitForLoadState('networkidle');
   if(name!=='before'){const back=page.locator('header .wc-page-header__back');assert.equal(await back.count(),1);const b=await back.boundingBox();assert.ok(b.x>=0&&b.x+b.width<=width+1,'Header return clipped');assert.equal(await page.locator('.w-actionbar a[href*="offers/documents"]').count(),0);}
   const write=page.locator('a,button').filter({hasText:/^\s*Mail als Dokument speichern\s*$/});
   measurements[name]={overflow:await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),button:await write.count()?await write.boundingBox():null};
   if(name!=='before' && await write.count()){
    const box=await write.boundingBox();assert.ok(box.x>=0&&box.x+box.width<=width+1,'Action clipped');assert.ok(box.height>=44,'Action touch target too small '+JSON.stringify({width,name,box,css:await write.evaluate(el=>({minHeight:getComputedStyle(el).minHeight,height:getComputedStyle(el).height,token:getComputedStyle(el).getPropertyValue('--wc-control-height')}))}));
    assert.ok(await write.evaluate(el=>{const b=el.getBoundingClientRect();return [...el.children].every(c=>{const r=c.getBoundingClientRect();return r.left>=b.left-1&&r.right<=b.right+1&&r.top>=b.top-1&&r.bottom<=b.bottom+1;});}),'Action content overflows');
    const table=page.locator('table.wc-table--responsive');assert.equal(await table.count(),1);
    if(width<=1000){assert.equal(await table.locator('thead').isVisible(),false);assert.equal(await table.locator('td[data-label]').count(),4);}
    const sender=await page.locator('.w-mail-inbox-from').boundingBox();assert.ok(sender.width>=Math.min(200,width-100),'Sender squeezed into letters');
   }
   if(out)await page.screenshot({path:path.join(out,`${name}-${width}.png`),fullPage:true});
   if(name==='after'){
    posted=null;await write.click();assert.ok(posted);for(const key of ['_csrf','context','signature','offer_id','connection_id','mailbox_id','folder_id','mail_message_id'])assert.ok(posted.get(key));
    assert.equal(posted.get('mail_message_id'),'message');assert.equal(posted.get('mailbox_id'),'56');
   }
  }
  assert.deepEqual(errors,[]);
  results.push({width,measurements,post_fields_verified:true,js_errors:errors});await page.close();
 }
 console.log(JSON.stringify({isolated_fixture:true,target_system_acceptance:false,results},null,2));
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1);});
