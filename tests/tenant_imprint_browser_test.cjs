'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
const root=path.resolve(__dirname,'..');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 const out=process.env.IMPRINT_SCREENSHOTS || '/private/tmp/weconnect-imprint-screenshots';fs.mkdirSync(out,{recursive:true});
 try {
  const page=await browser.newPage();let variant=[];const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/system/impressum'||url.pathname==='/system')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/tenant_imprint_page.php'),...variant])});
   const file=path.join(root,'public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const mode of [[],['long'],['empty'],['no-tenant'],['sysadmin'],['xss']]){
   variant=mode;
   for(const width of [320,390,1440]){
    await page.setViewportSize({width,height:1000});await page.goto('http://imprint.test/system/impressum');
    assert.equal(await page.locator('h1').count(),1);
    const project=page.locator('section[aria-labelledby="imprint-project"]');
    assert.match(await project.innerText(),/Projektidee und Umsetzung\nWerner Moritz/);
    assert.match(await project.innerText(),/Visual Studio, ChatGPT, Claude/);
    assert.equal(await project.locator('time').getAttribute('datetime'),'2026-06-01');
    assert.equal(await project.locator('time').innerText(),'01.06.2026');
    assert.equal(await page.locator('.wc-page-header .wc-page-header__back').count(),1);
    assert.equal(await page.locator('.wc-page-header__back').getAttribute('href'),'/system');
    const link=page.locator('.w-footer-note a[href="/system/impressum"]');assert.equal(await link.count(),1);
    await link.focus();assert.equal(await link.evaluate(el=>el===document.activeElement),true);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false,`${width}/${mode}: no horizontal overflow`);
    const boxes=await page.locator('.uk-grid-small > div > .wc-section').evaluateAll(els=>els.map(el=>{const r=el.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,right:r.right};}));
    if(boxes.length){if(width>=960)assert.ok(Math.abs(boxes[0].y-boxes[1].y)<2);else assert.ok(boxes[1].y>boxes[0].y);}
    if(mode.includes('empty'))assert.match(await page.locator('main').innerText(),/noch keine rechtlichen Angaben/);
    if(mode.includes('no-tenant'))assert.equal(boxes.length,0);
    if(mode.includes('xss'))assert.equal(await page.locator('.wc-section script').count(),0);
    if(mode.includes('sysadmin'))assert.equal(await page.locator('form[action="/system/system/debug-mode"]').count(),1);
    if([390,1440].includes(width))await page.screenshot({path:path.join(out,`${width}-${mode.join('-')||'normal'}.png`),fullPage:true});
    await link.click();assert.equal(new URL(page.url()).pathname,'/system/impressum');
    await page.locator('.wc-page-header__back').click();assert.equal(new URL(page.url()).pathname,'/system');
   }
  }
  if(fs.existsSync(path.join(root,'baseline/app/Admin/Layout.php'))){
   variant=['baseline'];await page.setViewportSize({width:390,height:1000});await page.goto('http://imprint.test/system/impressum');
   assert.equal(await page.locator('.w-footer-note a[href="/system/impressum"]').count(),0);
   assert.equal(await page.locator('[data-improvement-open]').count(),1);
   await page.screenshot({path:path.join(out,'390-baseline.png'),fullPage:true});
  }
  assert.deepEqual(errors,[]);console.log('Imprint browser: 18 viewport/state combinations, footer/back navigation, focus, empty/long/XSS and Sysadmin states passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
