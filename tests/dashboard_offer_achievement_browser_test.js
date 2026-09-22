'use strict';
const {chromium}=require('playwright');
const {execFileSync}=require('node:child_process');
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
  const page=await browser.newPage();
  const root=path.join(__dirname,'..');
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/') return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/dashboard_achievements_page.php')])});
   return route.fulfill({body:fs.readFileSync(path.join(root,'public',url.pathname)),contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript'});
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:900});await page.goto('http://fixture.test/');
   await page.locator('[aria-label="Deine Angebotserfolge"] svg').first().waitFor();
   assert.equal(await page.locator('.w-card').count(),2);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
   await page.screenshot({path:'/tmp/weconnect-achievements-'+width+'.png'});
  }
  console.log('Dashboard achievement browser tests passed.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
