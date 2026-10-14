'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 const base=process.env.WECONNECT_COVER_HTTP||'http://127.0.0.1:8785';
 const out=process.env.WECONNECT_COVER_EVIDENCE;
 try{
 const context=await browser.newContext({viewport:{width:1440,height:1050}});
 const page=await context.newPage();
 await page.goto(base+'/fixture-login?actor=1');
 const url=base+'/system/offers/blocks/?edit=1&cover=1&pdf_template=11';
 await page.goto(url);await page.locator('#cover-left_mm-11').waitFor();
 const panel=page.locator('#block-pdf-panel-11');
 await page.locator('#cover-layout-11').selectOption('stacked');
 await page.locator('#cover-left_mm-11').fill('20');await page.locator('#cover-top_mm-11').fill('15');
 await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 assert.equal(await page.locator('#cover-heading-case-11').inputValue(),'upper');
 assert.equal(await page.locator('#cover-number-size-11').inputValue(),'12');
 assert.equal(await page.locator('#cover-customer-weight-11').inputValue(),'bold');
 assert.equal(await page.locator('#cover-repeat-heading-11').inputValue(),'all_pages');
 const geometry=[];
 for(const width of [1440,390,320]){
  await page.setViewportSize({width,height:1050});
  await panel.scrollIntoViewIfNeeded();
  const boxes=await panel.locator('input[type="number"]').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {id:e.id,x:r.x,y:r.y,width:r.width,height:r.height}}));
  if(width===1440){assert.ok(Math.abs(boxes[0].y-boxes[1].y)<1);assert.ok(Math.abs(boxes[2].y-boxes[3].y)<1);}
  else assert.ok(boxes[0].y<boxes[1].y);
  assert.ok(boxes.every(b=>b.height>=44));
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  assert.equal(await page.locator('.wc-page-header__back').count(),1);
  const typeBoxes=await panel.locator('#cover-heading-case-11, #cover-number-size-11').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height}}));
  assert.ok(typeBoxes.every(b=>b.height>=44));
  if(width===1440)assert.ok(Math.abs(typeBoxes[0].y-typeBoxes[1].y)<1);else assert.ok(typeBoxes[0].y<typeBoxes[1].y);
  const weightBox=await panel.locator('#cover-customer-weight-11').evaluate(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height}});
  const repeatBox=await panel.locator('#cover-repeat-heading-11').evaluate(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height}});
  assert.ok(weightBox.height>=44);assert.ok(weightBox.y>typeBoxes[0].y);
  assert.ok(repeatBox.height>=44);
  if(width===1440)assert.ok(Math.abs(weightBox.y-repeatBox.y)<1);else assert.ok(weightBox.y<repeatBox.y);
  geometry.push({width,boxes,typeBoxes,weightBox,repeatBox});
  if(out){await page.screenshot({path:out+'/settings-'+width+'.png',fullPage:true});await panel.screenshot({path:out+'/fields-'+width+'.png'});}
 }
 await page.setViewportSize({width:1440,height:1050});
 await page.locator('#cover-left_mm-11').fill('');assert.equal(await page.locator('#cover-left_mm-11').evaluate(e=>e.checkValidity()),false);
 await page.locator('#cover-heading-case-11').selectOption('original');await page.locator('#cover-number-size-11').fill('14');await page.locator('#cover-customer-weight-11').selectOption('regular');await page.locator('#cover-repeat-heading-11').selectOption('cover_only');
 await page.locator('#cover-left_mm-11').fill('24.5');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();
 await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 await page.reload();assert.equal(await page.locator('#cover-left_mm-11').inputValue(),'24.5');
 assert.equal(await page.locator('#cover-heading-case-11').inputValue(),'original');assert.equal(await page.locator('#cover-number-size-11').inputValue(),'14');assert.equal(await page.locator('#cover-customer-weight-11').inputValue(),'regular');assert.equal(await page.locator('#cover-repeat-heading-11').inputValue(),'cover_only');
 const other=await page.context().newPage();await other.goto(url);
 await page.locator('#cover-top_mm-11').fill('17');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 await other.locator('#cover-top_mm-11').fill('19');await other.locator('#block-pdf-panel-11 button[type="submit"]').click();
 await other.locator('#block-pdf-panel-11 [role="status"]').filter({hasText:'inzwischen geändert'}).waitFor();
 assert.equal(await other.locator('#cover-top_mm-11').inputValue(),'19');
 if(out)await other.screenshot({path:out+'/settings-conflict.png',fullPage:true});
 // Restore synthetic settings through the same current signed form.
 await page.reload();await page.locator('#cover-heading-case-11').selectOption('upper');await page.locator('#cover-number-size-11').fill('12');await page.locator('#cover-customer-weight-11').selectOption('bold');await page.locator('#cover-repeat-heading-11').selectOption('all_pages');await page.locator('#cover-left_mm-11').fill('20');await page.locator('#cover-top_mm-11').fill('15');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 await page.getByRole('tab',{name:'Tagespreisofferte'}).click();assert.equal(await page.locator('#cover-layout-12').inputValue(),'legacy');
 assert.equal(await page.locator('#cover-repeat-heading-12').count(),0);
 if(out)fs.writeFileSync(out+'/browser-geometry.json',JSON.stringify(geometry,null,2));
 console.log('PASS: typography selection/font save and reload, desktop/mobile field alignment, full page overflow/back action, real HTTP save/reload, concurrent conflict with input preservation, independent daily profile.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
