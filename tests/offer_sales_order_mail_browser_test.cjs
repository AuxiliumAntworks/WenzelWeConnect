'use strict';
const {chromium}=require('playwright'),assert=require('node:assert/strict'),fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 const page=await browser.newPage();const origin=process.env.SALES_MAIL_TEST_ORIGIN||'http://127.0.0.1:8843';
 const out=process.env.SALES_MAIL_TEST_OUTPUT;if(out)fs.mkdirSync(out,{recursive:true});
 try {
  await page.goto(origin);const mail=page.locator('[data-sales-order-mail]');
  assert.equal(await mail.isChecked(),true);
  await page.locator('[name=template_id]').selectOption('11');assert.equal(await mail.isChecked(),false);
  await page.locator('[name=template_id]').selectOption('12');assert.equal(await mail.isChecked(),true);
  await mail.uncheck();await page.locator('[name=template_id]').selectOption('11');await page.locator('[name=template_id]').selectOption('12');assert.equal(await mail.isChecked(),false);
  await page.getByRole('button',{name:'Speichern',exact:true}).click();assert.equal(await mail.isChecked(),false);
  await mail.check();await page.getByRole('button',{name:'Speichern',exact:true}).click();assert.equal(await mail.isChecked(),true);
  await page.goto(origin+'/?annual=1');assert.equal(await mail.isChecked(),false);
  await mail.focus();await page.keyboard.press('Space');assert.equal(await mail.isChecked(),true);
  for (const query of ['','?long=1','?empty=1','?locked=1']) {
   await page.goto(origin+'/'+query);
   for(const width of [1440,390,320]){
    await page.setViewportSize({width,height:1000});
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Overflow '+width+query);
    const box=await mail.locator('..').boundingBox();assert.ok(box.height>=44);
    if(out)await page.locator('[data-sales-order-mails]').locator('..').screenshot({path:out+'/mail-'+width+query.replace(/\W/g,'')+'.png'});
   }
  }
  await page.goto(origin+'/settings');
  const field=page.getByLabel('Vertriebs-Auftragsmail vorauswählen');assert.equal(await field.inputValue(),'1');
  const position=page.getByLabel('Vertriebs-Auftragsmail ausgeben');assert.equal(await position.inputValue(),'cover');
  for(const width of [1440,390,320]){
   await page.setViewportSize({width,height:1000});
   assert.equal(await page.locator('.wc-page-header__back').count(),1);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Settings overflow');
   assert.ok((await field.boundingBox()).height>=44);
   const a=await field.boundingBox(),b=await position.boundingBox();
   if(width>800)assert.ok(Math.abs(a.y-b.y)<1 && Math.abs(a.height-b.height)<1,'Field alignment');
   else assert.ok(b.y>a.y,'Mobile fields not stacked');
   if(out)await field.locator('../..').screenshot({path:out+'/settings-fields-'+width+'.png'});
  }
  console.log('PASS: daily/annual defaults, manual choice retained over template changes, checkbox POST/reload, keyboard, empty/long/locked fields, desktop/mobile/320px and settings header.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
