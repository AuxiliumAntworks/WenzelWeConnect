'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true});
 try {
  const page = await browser.newPage();
  await page.setContent(execFileSync('php',[path.join(__dirname,'support/offer_transit_focus_page.php')],{encoding:'utf8'}));
  for (const file of ['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css']) {
   await page.addStyleTag({path:path.join(__dirname,'../public',file)});
  }
  const focus=page.locator('[data-transit-time-service-editor] .wc-focus-surface');
  for (const width of [1440,768,390]) {
   await page.setViewportSize({width,height:850});
   assert.equal(await focus.count(),1);
   const styles=await focus.evaluate(el=>{
    const ref=document.createElement('div');ref.className='wc-focus-surface';document.body.append(ref);
    const result={fill:getComputedStyle(el).backgroundColor,background:getComputedStyle(el).backgroundImage,reference:getComputedStyle(ref).backgroundImage,title:getComputedStyle(el.querySelector('h3')).color,text:getComputedStyle(el.querySelector('[data-transit-time-service-preview]')).color,surface:getComputedStyle(ref).color};ref.remove();return result;
   });
   assert.equal(styles.background,'none');
   assert.equal(styles.fill,'rgb(231, 242, 255)');
   assert.equal(styles.text,'rgb(17, 20, 41)');
   assert.equal(styles.background,styles.reference);
   assert.equal(styles.title,styles.surface);
   assert.equal(styles.text,styles.surface);
   const select=page.getByRole('combobox',{name:'Enthaltene Leistung'});
   assert.equal(await select.inputValue(),'1');
   assert.equal(await select.isEnabled(),true);
   const area=await focus.boundingBox(),field=await select.boundingBox();
   assert.ok(field.x>=area.x && field.x+field.width<=area.x+area.width);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
   await select.focus();
   assert.notEqual(await select.evaluate(el=>getComputedStyle(el).boxShadow),'none');
   await page.screenshot({path:`/tmp/offer-transit-focus-${width}.png`,fullPage:true});
  }
  console.log('offer_transit_focus_browser_test: ok');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
