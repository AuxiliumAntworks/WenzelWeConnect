'use strict';
const {chromium}=require('playwright'),assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 const page=await browser.newPage();
 const output=process.env.PDF_LINES_OUTPUT;
 try {
  for(const kind of ['annual','daily']) for(const width of [1200,390,320]) {
   await page.setViewportSize({width,height:900});
   await page.goto('http://127.0.0.1:8879/template?kind='+kind);
   const field=page.getByLabel('Linie unter Baustein-Unterüberschriften',{exact:true});
   assert.equal(await field.count(),1); assert.equal(await field.inputValue(),'02');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   assert.equal(await page.locator('header a[href="/system/settings/offers"]').count(),1);
   for(const value of ['legacy','01','02']) {await field.selectOption(value);assert.equal(await field.inputValue(),value);}
   await field.scrollIntoViewIfNeeded();
   const box=await field.boundingBox(); assert.ok(box.x>=0 && box.x+box.width<=width);
   if(output) {
    await page.screenshot({path:`${output}/${kind}-settings-${width}.png`});
    await page.screenshot({path:`${output}/${kind}-settings-full-${width}.png`,fullPage:true});
   }
  }
  console.log('PASS: annual/daily label, selection retained, no horizontal overflow, header return in fixture; 1200/390/320px.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
