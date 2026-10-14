'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 const base=process.env.WECONNECT_COVER_HTTP||'http://127.0.0.1:8819';
 const out=process.env.WECONNECT_COVER_EVIDENCE;
 try{
 const context=await browser.newContext({viewport:{width:1440,height:1050}});
 const page=await context.newPage();
 await page.goto(base+'/fixture-login?actor=1');
 const url=base+'/system/offers/blocks/?edit=1&cover=1&pdf_template=12';
 await page.goto(url);await page.locator('#cover-left_mm-12').waitFor();
 const panel=page.locator('#block-pdf-panel-12');
 await page.locator('#cover-layout-12').selectOption('heading_top');await page.locator('#cover-heading-top-case-12').selectOption('upper');
 await page.locator('#cover-left_mm-12').fill('20');await page.locator('#cover-top_mm-12').fill('15');await page.locator('#cover-number-size-12').fill('20');await page.locator('#cover-heading-top-number-size-12').fill('18');
 await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 assert.equal(await page.locator('#cover-company_line_1-12').inputValue(),'Wenzel Logistics GmbH');
 await page.locator('#cover-company_line_1-12').fill('Wenzel Logistics GmbH & Partner mit langem Unternehmensnamen');
 await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 await page.reload();assert.equal(await page.locator('#cover-company_line_1-12').inputValue(),'Wenzel Logistics GmbH & Partner mit langem Unternehmensnamen');
 const geometry=[];
 for(const width of [1440,390,320]){
  await page.setViewportSize({width,height:1050});
  await panel.scrollIntoViewIfNeeded();
  const boxes=await panel.locator('input[type="number"]').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {id:e.id,x:r.x,y:r.y,width:r.width,height:r.height}}));
  if(width===1440){assert.ok(Math.abs(boxes[0].y-boxes[1].y)<1);assert.ok(Math.abs(boxes[2].y-boxes[3].y)<1); const a=boxes.find(b=>b.id==='cover-company_font_size_pt-12'),z=boxes.find(b=>b.id==='cover-company_bottom_mm-12');assert.ok(Math.abs(a.y-z.y)<1);assert.equal(a.height,z.height);}
  else assert.ok(boxes[0].y<boxes[1].y);
  assert.ok(boxes.every(b=>b.height>=44));
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  assert.equal(await page.locator('.wc-page-header__back').count(),1);
  geometry.push({width,boxes});
  if(out){await page.screenshot({path:out+'/settings-'+width+'.png',fullPage:true});await panel.screenshot({path:out+'/fields-'+width+'.png'});}
 }
 await page.setViewportSize({width:1440,height:1050});
 await page.locator('#cover-company_line_1-12').fill('');await page.locator('#cover-company_line_2-12').fill('');await page.locator('#cover-company_line_3-12').fill('');if(out)await panel.screenshot({path:out+'/company-empty.png'});await page.locator('#cover-left_mm-12').fill('');assert.equal(await page.locator('#cover-left_mm-12').evaluate(e=>e.checkValidity()),false);
 await page.locator('#cover-left_mm-12').fill('24.5');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();
 await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 await page.reload();assert.equal(await page.locator('#cover-left_mm-12').inputValue(),'24.5');assert.equal(await page.locator('#cover-heading-top-number-size-12').inputValue(),'18');assert.equal(await page.locator('#cover-heading-top-case-12').inputValue(),'upper');
 const other=await page.context().newPage();await other.goto(url);
 await page.locator('#cover-top_mm-12').fill('17');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 await other.locator('#cover-top_mm-12').fill('19');await other.locator('#block-pdf-panel-12 button[type="submit"]').click();
 await other.locator('#block-pdf-panel-12 [role="status"]').filter({hasText:'inzwischen geändert'}).waitFor();
 assert.equal(await other.locator('#cover-top_mm-12').inputValue(),'19');
 if(out)await other.screenshot({path:out+'/settings-conflict.png',fullPage:true});
 // Restore synthetic settings through the same current signed form.
 await page.reload();await page.locator('#cover-left_mm-12').fill('20');await page.locator('#cover-top_mm-12').fill('15');await page.locator('#cover-number-size-12').fill('20');await page.locator('#cover-heading-top-number-size-12').fill('12');await panel.getByRole('button',{name:'Vorlageneinstellung speichern'}).click();await panel.locator('[role="status"]').filter({hasText:'gespeichert'}).waitFor();
 await page.getByRole('tab',{name:'Jahresofferte'}).click();assert.equal(await page.locator('#cover-layout-11').inputValue(),'stacked');assert.equal(await page.locator('#cover-company_line_1-11').count(),0);assert.equal(await page.locator('#cover-heading-top-case-11').count(),0);assert.equal(await page.locator('#cover-heading-top-number-size-11').count(),0);
 if(out)fs.writeFileSync(out+'/browser-geometry.json',JSON.stringify(geometry,null,2));
 console.log('PASS: desktop/mobile field alignment, full page overflow/back action, real HTTP save/reload, concurrent conflict with input preservation, independent daily profile.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
