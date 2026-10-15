'use strict';
const {chromium}=require('playwright'),assert=require('node:assert/strict'),fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 const page=await browser.newPage();const origin=process.env.DAILY_MAIL_TEST_ORIGIN||'http://127.0.0.1:8897';
 const out=process.env.DAILY_MAIL_TEST_OUTPUT;if(out)fs.mkdirSync(out,{recursive:true});
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const daily=page.getByLabel('Auftragsmail Tagespreis',{exact:true});
 const auto=page.locator('[data-derived-order-mails]');
 const template=page.locator('[name=template_id]');
 try {
  await page.goto(origin);
  const asset=await page.locator('script[src*="offer-contact-departments.js"]').getAttribute('src');
  const hash=require('node:crypto').createHash('sha256').update(fs.readFileSync(require('node:path').join(__dirname,'../public/assets/admin/offer-contact-departments.js'))).digest('hex').slice(0,12);
  assert.ok(asset.endsWith('?v='+hash),'Current asset content hash');
  assert.equal(await daily.isChecked(),true,'Create daily defaults on');
  assert.equal(await auto.isVisible(),false,'Automatic controls suppressed');
  assert.equal(await page.locator('[data-sales-order-mails]').isVisible(),false,'Old supplemental sales controls suppressed');
  assert.match(await page.locator('[data-daily-order-mail-source]').innerText(),/sales@example.test/);
  await daily.uncheck();assert.equal(await auto.isVisible(),true,'Off restores automatic controls');
  const mail=auto.locator('[type=checkbox]').first();assert.equal(await mail.isChecked(),true,'Automatic mail defaults restored');
  await page.getByRole('button',{name:'Speichern',exact:true}).click();
  assert.equal(await daily.isChecked(),false,'Off save/reload');assert.equal(await auto.isVisible(),true);
  await daily.check();await page.getByRole('button',{name:'Speichern',exact:true}).click();
  assert.equal(await daily.isChecked(),true,'On save/reload');assert.equal(await auto.isVisible(),false);
  await page.goto(origin+'/?annual=1');assert.equal(await daily.isVisible(),false);
  await template.selectOption('12');assert.equal(await daily.isChecked(),true);
  await daily.uncheck();await template.selectOption('11');await template.selectOption('12');assert.equal(await daily.isChecked(),false,'Manual choice over template changes');
  await page.getByRole('button',{name:'Zurücksetzen',exact:true}).click();await page.waitForTimeout(30);
  await template.selectOption('12');assert.equal(await daily.isChecked(),true,'Reset restores automatic default');
  await daily.focus();await page.keyboard.press('Space');assert.equal(await daily.isChecked(),false,'Keyboard');
  const dept=page.locator('[data-offer-contact-choice]').filter({has:page.locator('[data-offer-dispatcher][value="3"]')}).locator('[data-offer-department]');
  await dept.selectOption('11');assert.equal(await mail.isChecked(),true,'New automatic department selected when off');
  await daily.check();await dept.selectOption('10');assert.equal(await auto.isVisible(),false,'Department change cannot override daily switch');
  await daily.uncheck();await mail.uncheck();await daily.check();await daily.uncheck();assert.equal(await mail.isChecked(),false,'Manual automatic exclusion retained while toggling');
  await page.goto(origin+'/?existing=1');assert.equal(await daily.isChecked(),false,'Existing offer not silently enabled');
  for(const query of ['', '?long=1','?empty=1','?locked=1','?missing=1']){
   await page.goto(origin+'/'+query);
   for(const width of [1440,390,320]){
    await page.setViewportSize({width,height:1000});await page.waitForTimeout(150);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Overflow '+query+width);
    assert.equal(await page.locator('header .wc-page-header__back').count(),1,'Shared header back action exactly once');
    assert.ok(await page.locator('header .wc-page-header__back').isVisible(),'Back action visible');
    assert.ok((await daily.locator('..').boundingBox()).height>=44,'Minimum checkbox height');
    if(out)await daily.locator('xpath=ancestor::section[1]').screenshot({path:out+'/card-on-'+width+query.replace(/\W/g,'')+'.png'});
    if(out)await page.screenshot({path:out+'/on-'+width+query.replace(/\W/g,'')+'.png',fullPage:true});
    await daily.uncheck();assert.equal(await auto.isVisible(),true);
    if(out)await daily.locator('xpath=ancestor::section[1]').screenshot({path:out+'/card-off-'+width+query.replace(/\W/g,'')+'.png'});
    if(out)await page.screenshot({path:out+'/off-'+width+query.replace(/\W/g,'')+'.png',fullPage:true});
    await daily.check();
   }
  }
  await page.goto(origin+'/baseline');
  for(const width of [1440,390]){await page.setViewportSize({width,height:1000});if(out)await page.screenshot({path:out+'/baseline-'+width+'.png',fullPage:true});}
  assert.deepEqual(errors,[],'Browser JS errors');
  console.log('PASS daily checkbox: create on, annual/existing, exclusive override, on/off POST/reload, automatic restoration, manual exclusions, template change/reset, keyboard, department change, missing/long/empty/locked, 1440/390/320px.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
