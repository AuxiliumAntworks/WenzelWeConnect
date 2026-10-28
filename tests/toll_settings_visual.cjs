const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const assert=require('node:assert/strict'),fs=require('node:fs');
(async()=>{
 const target='app/Views/settings/toll.php',original=fs.readFileSync(target),out='_manual/nachweise/mautgebuehren-20261028';
 const browser=await chromium.launch({channel:'chrome',headless:true}),page=await browser.newPage();const sizes=[{width:1440,height:1000},{width:390,height:844}],positions={};
 try{
  for(const phase of ['before','after']){
   fs.writeFileSync(target,phase==='before'?fs.readFileSync('before/'+target):original);
   for(const size of sizes){await page.setViewportSize(size);await page.goto('http://127.0.0.1:8126/system/settings/toll?actor=3&tenant=2&country=BE&view_role=0&impersonating=0&test_source_error=0');await page.evaluate(()=>scrollTo(0,0));await page.waitForTimeout(150);
    assert.equal(await page.locator('.wc-page-header__back').count(),1);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),size.width);
    positions[phase+size.width]=await page.locator('#nl-correction').boundingBox();await page.screenshot({path:out+'/settings-'+phase+'-'+size.width+'.png',fullPage:true});
    if(phase==='after'&&size.width===390){await page.locator('#official-tariffs').evaluate(e=>scrollTo(0,e.getBoundingClientRect().top+scrollY-80));await page.screenshot({path:out+'/tariff-controls-mobile.png'});await page.locator('[data-toll-rates]').evaluate(e=>scrollTo(0,e.getBoundingClientRect().top+scrollY-80));await page.screenshot({path:out+'/tariff-rows-mobile.png'});}
   }
  }
  for(const size of sizes)assert.deepEqual(positions['before'+size.width],positions['after'+size.width],'NL correction layout preserved at '+size.width);
  fs.writeFileSync(out+'/settings-layout.json',JSON.stringify(positions,null,2));console.log('OK: before/after NL field positions identical, common header return, no overflow, tariff controls and rows inspected at desktop/mobile sizes.');
 }finally{fs.writeFileSync(target,original);await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
