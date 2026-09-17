'use strict';
const assert=require('node:assert/strict'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try{
  const page=await browser.newPage({viewport:{width:1200,height:850}});
  await page.route('**/*',r=>r.abort());
  await page.setContent(execFileSync('php',[path.join(__dirname,'support/lead_imported_mail_page.php')]).toString());
  const frame=page.frameLocator('iframe');
  await frame.getByText('Transport Wien – Graz').waitFor();
  assert.equal(await frame.locator('strong').textContent(),'Müller');
  assert.equal(await frame.locator('.price').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(238, 245, 227)');
  assert.equal(await frame.locator('script,meta[http-equiv="refresh"],form').count(),0);
  assert.equal(await page.locator('body').getAttribute('data-compromised'),null);
  assert.equal(await frame.locator('a').getAttribute('target'),'_blank');
  await frame.locator('img').evaluate(img=>img.decode());
  for(const width of [1200,390]){
   await page.setViewportSize({width,height:850});
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'No outer overflow at '+width);
   assert.equal(await frame.locator('table').evaluate(el=>el.getBoundingClientRect().width<=innerWidth),true,'Mail table fits frame');
  }
  if(process.env.LEAD_MAIL_SCREENSHOT)await page.screenshot({path:process.env.LEAD_MAIL_SCREENSHOT,fullPage:true});
  console.log('Lead imported mail browser: formatting, links, images, isolation and mobile layout passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
