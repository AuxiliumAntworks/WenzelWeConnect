'use strict';
const {chromium}=require('playwright');const assert=require('node:assert/strict');const fs=require('node:fs');
(async()=>{const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});const page=await browser.newPage();const out=process.env.INTRO_EVIDENCE;const results=[];
try{
 for(const width of [1440,390,320]){
  await page.setViewportSize({width,height:1000});
  for(const state of ['baseline','empty','filled','long','error']){
   await page.goto('http://127.0.0.1:8894/system/offers/create?edit=1&'+state+'=1');
   assert.equal(await page.locator('.wc-page-header__back').count(),1);
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   if(state!=='baseline'){
    const a=await page.locator('[name=valid_from]').boundingBox(),b=await page.locator('[name=valid_until]').boundingBox();
    assert(Math.abs(a.height-b.height)<1);if(width===1440)assert(Math.abs(a.y-b.y)<1);else assert(b.y>a.y);
    results.push({width,state,start:a,end:b});
   }
   await page.screenshot({path:out+`/form-${state}-${width}.png`,fullPage:true});
   if(state==='filled')await page.locator('[name=valid_from]').locator('..').locator('..').screenshot({path:out+`/date-fields-${width}.png`});
  }
  for(const state of ['','&long=1','&error=1']){
   await page.goto('http://127.0.0.1:8894/settings?pdf_template=11'+state);
   assert.equal(await page.locator('.wc-page-header__back').count(),1);
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   const a=await page.locator('#intro-layout-11').boundingBox(),b=await page.locator('#intro-gap-11').boundingBox();
   assert(Math.abs(a.height-b.height)<1);if(width===1440)assert(Math.abs(a.y-b.y)<1);
   const c=await page.locator('#intro-title-date-gap-11').boundingBox(),d=await page.locator('#intro-date-contact-gap-11').boundingBox();
   assert(Math.abs(c.height-d.height)<1);if(width===1440)assert(Math.abs(c.y-d.y)<1);else assert(d.y>c.y);
   await page.screenshot({path:out+`/settings-${state?'long-error':'normal'}-${width}.png`,fullPage:true});
   await page.locator('#intro-layout-11').locator('..').locator('..').screenshot({path:out+`/intro-fields-${width}.png`});
  }
 }
 await page.goto('http://127.0.0.1:8894/system/offers/create?filled=1');
 await page.locator('[name=valid_from]').fill('2027-02-01');await page.locator('[name=template_id]').selectOption('101');
 await page.locator('form').evaluate(f=>f.requestSubmit());await page.waitForURL('**saved=1');assert.equal(await page.locator('[name=valid_from]').inputValue(),'2027-02-01');
 fs.writeFileSync(out+'/browser-geometry.json',JSON.stringify(results,null,2));console.log('PASS: full form/settings 1440/390/320, empty/filled/long/error, paired fields, header back, synthetic save/reload.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
