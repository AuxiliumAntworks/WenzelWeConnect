'use strict';
const assert=require('node:assert/strict'), fs=require('node:fs'), {chromium}=require('playwright');
(async()=>{
 const runtime='/private/tmp/weconnect-web-'+process.getuid(),base='http://127.0.0.1:8088';
 assert.equal(fs.readFileSync(runtime+'/instance-marker','utf8').trim(),'weconnect-local-web-synthetic-only-v1');
 const ready=JSON.parse(fs.readFileSync(runtime+'/ready.json','utf8'));assert.equal(ready.synthetic_only,true);
 const browser=await chromium.launch({headless:true,channel:process.env.PLAYWRIGHT_CHANNEL || undefined});
 try {
  const page=await browser.newPage();
  const login=await page.request.get(base+'/system/login/');
  const csrf=(await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
  await page.request.post(base+'/system/login/',{form:{_csrf:csrf,login:'local-admin',password:fs.readFileSync(runtime+'/ACCESS.txt','utf8').match(/^Passwort: (.+)$/m)[1]}});
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:900});
   const detail=await page.goto(base+'/system/offers/show?id=1&tenant=1');assert.equal(detail.status(),200,(await page.locator('body').innerText()).slice(-1500));
   await page.getByRole('link',{name:'PDF-Archiv',exact:true}).click();
   assert.match(page.url(),/pdf-archives/);
   await page.getByRole('heading',{name:'Gespeicherte PDF-Stände'}).waitFor();
   assert.ok((await page.locator('body').innerText()).includes('Keine PDF-Archivstände'));
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Horizontal overflow at '+width);
   await page.screenshot({path:runtime+'/archive-'+width+'.png',fullPage:true});
  }
  for(const path of ['/system/offers/pdf-archives?id=1&tenant=2','/system/offers/pdf-archive-download?id=1&offer_id=1&tenant=2','/system/offers/pdf-archive-download?id=999999&offer_id=1&tenant=1','/system/offers/pdf-archive-download?id=1&tenant=1','/system/offers/pdf?id=1&tenant=1'])assert.equal((await page.request.get(base+path)).status(),403,path);
  console.log('Archive browser: authenticated detail entry, desktop/mobile empty state, no overflow, foreign/missing context and closed PDF generation passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
