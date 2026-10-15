const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');

(async()=>{
 const baseline=process.env.DOCUMENTS_BASELINE_VIEW,staged=process.env.DOCUMENTS_STAGED_VIEW,out=process.env.DOCUMENTS_VISUAL_DIR;
 assert.ok(baseline&&staged&&out,'Document view paths and output directory are required');fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,executablePath:process.env.DOCUMENTS_CHROME||'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{const u=new URL(route.request().url());if(u.pathname==='/system/offers/documents'){
   const view=u.searchParams.has('baseline')?baseline:staged;
   const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_documents_preview.php'),view,JSON.stringify(Object.fromEntries(u.searchParams))],{encoding:'utf8'});
   assert.ok(!/Warning:|Fatal error:/.test(html),html);return route.fulfill({contentType:'text/html',body:html});}
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();});
  for(const width of [1440,390])for(const state of ['normal','empty','long']){
   await page.setViewportSize({width,height:950});let baselineText;
   for(const variant of ['baseline','tenant']){
    const query=new URLSearchParams({...(state==='normal'?{}:{[state]:'1'}),...(variant==='baseline'?{baseline:'1'}:{tenant:'1'})});
    await page.goto('http://offers.test/system/offers/documents?'+query);await page.waitForLoadState('networkidle');
    assert.equal(await page.locator('header').count(),1);assert.equal(await page.locator('h1').count(),1);
    const content=(await page.locator('main').innerText()).replace(/Zum Angebot/g,'').replace(/\s+/g,' ').trim();
    if(variant==='baseline')baselineText=content;else assert.equal(content,baselineText);
    if(variant==='tenant'){
     assert.equal(await page.locator('header .wc-page-header__back').count(),1);
     assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/offers/show?id=9&tenant=1');
     assert.equal(await page.locator('.wc-actionbar .wc-actions a').count(),1);
     assert.equal(await page.locator('.wc-actionbar .wc-actions a').getAttribute('href'),'/system/leads/mail-inbox?target=offer_document&offer_id=9');
    }else assert.equal(await page.locator('.wc-actionbar .wc-actions a').count(),2);
    await page.screenshot({path:path.join(out,`${variant}-${width}-${state}.png`),fullPage:true,animations:'disabled',caret:'hide'});
   }
  }
  assert.deepEqual(errors,[]);console.log('Offer documents back action: desktop/mobile content parity and common header passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
