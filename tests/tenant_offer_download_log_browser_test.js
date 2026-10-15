const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.DOWNLOAD_LOG_CHROME||'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'}),out=process.env.DOWNLOAD_LOG_VISUAL_DIR;assert.ok(out);fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{const u=new URL(route.request().url());if(u.pathname==='/system/offers/download-log'){
   const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_download_log_preview.php'),JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8',env:process.env});assert.ok(!/Warning:|Fatal error:/.test(html),html);return route.fulfill({contentType:'text/html',body:html});}
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();});
  for(const width of [1440,390])for(const state of ['normal','empty','long']){
   await page.setViewportSize({width,height:950});let baselineText;
   for(const variant of ['baseline','tenant']){
    const query=new URLSearchParams({...(state==='normal'?{}:{[state]:'1'}),...(variant==='baseline'?{baseline:'1'}:{tenant:'1'})});await page.goto('http://offers.test/system/offers/download-log?'+query);await page.waitForLoadState('networkidle');
    assert.equal(await page.locator('header').count(),1);assert.equal(await page.locator('h1').count(),1);
    const text=await page.locator('.w-actionbar,.w-offer-archive-summary,.w-table-card').allTextContents();
    const normalized=text.join('|').replace(/Zum Angebot/g,'').replace(/\s+/g,' ').trim();if(variant==='baseline')baselineText=normalized;else assert.equal(normalized,baselineText);
    if(variant==='tenant'){
     assert.equal(await page.locator('header .wc-page-header__back').count(),1);
     assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/offers/show?id=9&tenant=1');
     assert.equal(await page.locator('.w-actionbar a').count(),1);
     assert.equal(await page.locator('.w-actionbar a').getAttribute('href'),'/system/offers/pdf?id=9&tenant=1');
    }else assert.equal(await page.locator('.w-actionbar a').count(),2);
    await page.screenshot({path:path.join(out,`${variant}-${width}-${state}.png`),fullPage:true,animations:'disabled',caret:'hide'});
    if(width===390&&state!=='empty'){
     const table=page.locator('.uk-overflow-auto');
     if(variant==='tenant')assert.ok(await table.evaluate(e=>e.scrollWidth>e.clientWidth),'Mobile protocol table must remain horizontally scrollable');
     await table.evaluate(e=>e.scrollLeft=e.scrollWidth);
     if(variant==='tenant')assert.ok(await page.locator('summary:has-text("Technische Daten")').isVisible(),'Details must remain reachable on mobile');
     await page.screenshot({path:path.join(out,`${variant}-${width}-${state}-scrolled.png`),fullPage:true,animations:'disabled',caret:'hide'});
    }
   }
  }
  await page.goto('http://offers.test/system/offers/download-log?tenant=1&no_pdf=1');assert.equal(await page.locator('.w-actionbar a').count(),0);
  assert.deepEqual(errors,[]);console.log('Download log desktop/mobile, normal/empty/long: content parity, shared back action and PDF permission passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
