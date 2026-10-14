'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 try {
 const context=await browser.newContext({viewport:{width:1440,height:1000}});
 const page=await context.newPage();
 const origin=process.env.WECONNECT_CONTACT_HTTP||'http://127.0.0.1:8836';
 const url=origin+'/system/offers/blocks/?edit=3&pdf_template=12';
 const out=process.env.WECONNECT_CONTACT_BROWSER_OUTPUT;
 await page.goto(origin+'/fixture-login?actor=1');await page.goto(url);
 const panel=page.locator('#block-pdf-panel-12');const select=panel.getByLabel('Kontaktbausteine im PDF');
 assert.equal(await select.inputValue(),'hide');
 const company=panel.getByLabel('Unternehmensabschnitt im PDF');
 assert.equal(await company.inputValue(),'0');
 assert.equal(await panel.locator('[name="cover[layout]"]').count(),0);
 const save=async()=>{await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();};
 await company.selectOption('1');await select.selectOption('show');await save();await page.reload();assert.equal(await select.inputValue(),'show');assert.equal(await company.inputValue(),'1');
 await select.selectOption('hide');await save();await page.reload();assert.equal(await select.inputValue(),'hide');
 for(const width of [1440,390,320]){
   await page.setViewportSize({width,height:1000});
   assert.equal(await page.locator('.wc-page-header__back').count(),1);
   assert.equal(await page.locator('.wc-page-header__back').getAttribute('href'),'/system/settings/offers');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   const box=await select.boundingBox();const left=await company.boundingBox();assert.ok(box.height>=44);
   if(width===1440){assert.ok(Math.abs(box.y-left.y)<1);assert.equal(box.height,left.height);}else{assert.ok(box.y>left.y);}
   assert.ok(box.x>=0&&box.x+box.width<=width);
   if(out){await page.screenshot({path:out+'/settings-'+width+'.png',fullPage:true});await panel.screenshot({path:out+'/panel-'+width+'.png'});}
 }
 await page.setViewportSize({width:1440,height:1000});
 const other=await page.context().newPage();await other.goto(url);
 await select.selectOption('show');await save();
 await other.locator('#pdf-contact-blocks-12').selectOption('show');
 await other.locator('#block-pdf-panel-12 button[type="submit"]').click();
 await other.locator('#block-pdf-panel-12 [role="status"]').filter({hasText:'inzwischen geändert'}).waitFor();
 assert.equal(await other.locator('#pdf-contact-blocks-12').inputValue(),'show');
 if(out)await other.screenshot({path:out+'/conflict.png',fullPage:true});
 await page.reload();await select.selectOption('hide');await company.selectOption('0');await save();
 await page.getByRole('tab',{name:'Jahresofferte',exact:true}).click();
 assert.equal(await page.locator('#pdf-contact-blocks-11').inputValue(),'show');
 await page.getByRole('tab',{name:'Grunddaten',exact:true}).click();
 assert.ok(await page.locator('#block-pdf-panel-0').isVisible());
 if(out)await page.screenshot({path:out+'/base-data.png',fullPage:true});
 console.log('PASS: shared back action, desktop/mobile/320px, live signed save/reload, independent annual setting, conflict feedback and retained base editor.');
 } finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1)});
