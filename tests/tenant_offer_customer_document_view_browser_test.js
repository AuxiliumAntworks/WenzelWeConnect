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
  for(const width of [1440,390])for(const state of ['normal','long']){
   await page.setViewportSize({width,height:950});let baselineImage,baselineText;
   for(const variant of ['baseline','tenant']){
    const query=new URLSearchParams({related:'1',tenant:'1',...(state==='long'?{long:'1'}:{}),...(variant==='baseline'?{baseline:'1'}:{})});
    await page.goto('http://offers.test/system/offers/documents?'+query);await page.waitForLoadState('networkidle');
    const buttons=page.getByRole('link',{name:'Datei öffnen'});assert.equal(await buttons.count(),1);
    const href=await buttons.getAttribute('href');
    assert.equal(href,variant==='baseline'?'/system/documents/download?id=21&disposition=inline':'/system/offers/customer-document-download?offer_id=9&document_id=21&disposition=inline');
    assert.equal(await page.getByRole('link',{name:'PDF öffnen'}).getAttribute('href'),'/system/documents/pdf?id=22&disposition=inline');
    const text=(await page.locator('main').innerText()).replace(/\s+/g,' ').trim();
    const image=await page.screenshot({path:path.join(out,`${variant}-${width}-${state}.png`),fullPage:true,animations:'disabled',caret:'hide'});
    if(variant==='baseline'){baselineImage=image;baselineText=text;}else{assert.equal(text,baselineText);assert.deepEqual(image,baselineImage);}
   }
  }
  await page.goto('http://offers.test/system/offers/documents?related=1');await page.waitForLoadState('networkidle');
  assert.equal(await page.getByRole('link',{name:'Datei öffnen'}).getAttribute('href'),'/system/documents/download?id=21&disposition=inline');
  assert.deepEqual(errors,[]);console.log('Offer customer document link: desktop/mobile visual parity and bound upload URL passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
