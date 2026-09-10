'use strict';
const assert=require('node:assert/strict');
const path=require('node:path');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
  const page=await browser.newPage({viewport:{width:1280,height:1000}});
  const errors=[];const posts=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const u=new URL(route.request().url());
   if(route.request().method()==='POST'){posts.push(route.request().postData());return route.abort();}
   if(u.pathname==='/mail')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/offer_mail_recipient_page.php'),u.searchParams.get('mode')||'internal'])});
   const file=path.join(__dirname,'../public',u.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  await page.goto('http://offers.test/mail');
  const search=page.getByLabel('Benutzer suchen');const recipient=page.getByLabel('Empfänger *');
  const visible=page.locator('[data-recipient-email]:visible');
  assert.equal(await recipient.inputValue(),'self@example.test');
  assert.equal(await visible.count(),3);
  assert.equal(await page.locator('[data-recipient-name] b').count(),0,'Names escaped');
  await search.fill('JÖRG MÜLLER');assert.equal(await visible.count(),1);
  await search.press('Enter');assert.deepEqual(posts,[],'Search never sends mail');
  await search.press('ArrowDown');await page.keyboard.press('Enter');
  assert.equal(await recipient.inputValue(),'joerg@example.test');
  assert.equal(await visible.getAttribute('aria-pressed'),'true');
  await search.fill('nothing matches');assert.equal(await visible.count(),0);
  assert.equal(await page.locator('[data-recipient-empty]').isVisible(),true);
  assert.equal(await recipient.inputValue(),'joerg@example.test','Filtering preserves selected recipient');
  await search.fill('eva@');await visible.click();assert.equal(await recipient.inputValue(),'eva@example.test');
  await recipient.fill('manual@example.test');assert.equal(await page.locator('[aria-pressed=true]').count(),0);
  await search.fill('');assert.equal(await visible.count(),3);
  assert.equal(await page.locator('[name=subject]').inputValue(),'Interne Prüfung');
  assert.equal(await page.locator('[name=body]').inputValue(),'Bitte prüfen.');
  await page.screenshot({path:'/tmp/weconnect-offer-mail-recipient-desktop.png'});
  await page.setViewportSize({width:375,height:1000});
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No mobile overflow');
  await page.screenshot({path:'/tmp/weconnect-offer-mail-recipient-mobile.png'});
  assert.deepEqual(posts,[],'Choosing recipients does not send');
  await page.goto('http://offers.test/mail?mode=pdf');assert.equal(await page.locator('[data-offer-recipient-search]').count(),0,'Internal user search only in internal mode');
  assert.deepEqual(errors,[]);console.log('offer mail recipient browser tests passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
