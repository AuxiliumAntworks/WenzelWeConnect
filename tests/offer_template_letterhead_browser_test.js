'use strict';
const {chromium}=require('playwright');const assert=require('node:assert/strict');const fs=require('node:fs');const path=require('node:path');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 const out=process.env.LETTERHEAD_EVIDENCE_DIR;const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const url='http://127.0.0.1:8097/system/settings/pdf-templates';
 try{
  await page.goto(url);assert.equal(await page.getByRole('heading',{name:'Jahresofferte',exact:true}).count(),1);
  await page.locator('button[value=remove]').count().then(async n=>{if(n)await page.locator('button[value=remove]').click()});
  for(const width of [1440,390,320]){
   await page.setViewportSize({width,height:1000});await page.reload();
   assert.equal(await page.locator('.wc-page-header__back').count(),1);assert.equal(await page.locator('.w-form-panel .wc-page-header__back').count(),0);
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   if(width===1440){const a=await page.locator('#annual-letterhead-first').boundingBox(),b=await page.locator('#annual-letterhead-following').boundingBox();assert(Math.abs(a.y-b.y)<1);assert(Math.abs(a.height-b.height)<1);}
   await page.screenshot({path:path.join(out,`settings-empty-${width}.png`),fullPage:true});
  }
  const stale=await browser.newPage();await stale.goto(url);
  await page.locator('#annual-letterhead-first').setInputFiles({name:'Jahresofferte mit sehr langem Briefpapier-Dateinamen für europaweite Transportleistungen und Logistik.pdf',mimeType:'application/pdf',buffer:fs.readFileSync(path.join(out,'letterhead.pdf'))});
  await page.locator('#annual-letterhead-following').setInputFiles(path.join(out,'following.pdf'));
  await page.locator('button[value=upload]').click();await page.waitForURL('**saved=1');
  assert(await page.locator('button[value=remove]').isVisible());
  for(const width of [1440,390,320]){
   await page.setViewportSize({width,height:1000});await page.reload();assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   if(width===1440){const a=await page.locator('#annual-letterhead-first').boundingBox(),b=await page.locator('#annual-letterhead-following').boundingBox();assert(Math.abs(a.y-b.y)<1);assert(Math.abs(a.height-b.height)<1);}
   await page.screenshot({path:path.join(out,`settings-filled-${width}.png`),fullPage:true});
  }
  const download=await page.request.get(url+'?download=first');assert.equal(download.status(),200);assert.deepEqual(await download.body(),fs.readFileSync(path.join(out,'letterhead.pdf')));
  await stale.locator('#annual-letterhead-first').setInputFiles(path.join(out,'letterhead.pdf'));await stale.locator('button[value=upload]').click();assert(await stale.getByRole('alert').filter({hasText:'inzwischen geändert'}).isVisible());await stale.close();
  await page.locator('#annual-letterhead-first').setInputFiles({name:'bad.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-bad')});await page.locator('button[value=upload]').click();assert(await page.getByRole('alert').filter({hasText:'nicht importierbar'}).isVisible());await page.screenshot({path:path.join(out,'settings-error-320.png'),fullPage:true});
  await page.reload();await page.locator('#annual-letterhead-first').setInputFiles(path.join(out,'letterhead.pdf'));await page.locator('button[value=upload]').click();await page.waitForURL('**saved=1');
  const followingDownload=await page.request.get(url+'?download=following');assert.deepEqual(await followingDownload.body(),fs.readFileSync(path.join(out,'following.pdf')));
  const csrf=await page.locator('input[name=_csrf]').inputValue();await page.locator('input[name=_csrf]').evaluate(el=>el.value='invalid');await page.locator('button[value=remove]').click();assert(await page.getByText('Die Formularsitzung ist nicht mehr gültig.',{exact:false}).isVisible());
  await page.goto(url);assert(await page.locator('button[value=remove]').isVisible());await page.locator('button[value=remove]').click();await page.waitForURL('**saved=1');assert.equal(await page.locator('button[value=remove]').count(),0);
  assert.deepEqual(errors,[]);console.log('PASS: actual controller HTTP upload, download, replace/remove/reload, invalid PDF, stale form, CSRF; desktop/mobile/long filename/aligned fields/single header back.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
