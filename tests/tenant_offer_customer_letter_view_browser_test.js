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
  for(const width of [1440,390])for(const state of ['normal','long','empty']){
   await page.setViewportSize({width,height:950});let baselineImage,baselineText;
   for(const variant of ['baseline','tenant']){
    const query=new URLSearchParams({...(state==='empty'?{empty:'1'}:{related:'1'}),tenant:'1',...(state==='long'?{long:'1'}:{}),...(variant==='baseline'?{baseline:'1'}:{})});
    await page.goto('http://offers.test/system/offers/documents?'+query);await page.waitForLoadState('networkidle');
    const back=page.locator('header .wc-page-header__back');
    assert.equal(await back.count(),1);assert.equal(await back.getAttribute('href'),'/system/offers/show?id=9&tenant=1');
    assert.equal(await page.getByRole('link',{name:'Zum Angebot',exact:true}).count(),1);await back.focus();assert.ok(await back.evaluate(e=>e===document.activeElement));
    await page.locator('h1').click();
    if(state!=='empty'){
     const button=page.getByRole('link',{name:'PDF öffnen'});
     assert.equal(await button.getAttribute('href'),variant==='baseline'?'/system/documents/pdf?id=22&disposition=inline':'/system/offers/customer-letter-pdf?tenant=1&offer_id=9&document_id=22&disposition=inline');
     assert.equal(await button.getAttribute('target'),'_blank');assert.equal(await button.getAttribute('rel'),'noopener');
     assert.equal(await page.getByRole('link',{name:'Datei öffnen'}).getAttribute('href'),'/system/offers/customer-document-download?offer_id=9&document_id=21&disposition=inline');
    }
    const text=(await page.locator('main').innerText()).replace(/\s+/g,' ').trim();
    const image=await page.screenshot({path:path.join(out,`${variant}-${width}-${state}.png`),fullPage:true,animations:'disabled',caret:'hide'});
    if(variant==='baseline'){baselineImage=image;baselineText=text;}else{assert.equal(text,baselineText);assert.deepEqual(image,baselineImage);}
    if(width===390 && state!=='empty'){
     const button=page.getByRole('link',{name:'PDF öffnen'}),wrap=button.locator('xpath=ancestor::div[contains(@class,"wc-table-wrap")]');
     await wrap.evaluate(e=>{e.scrollLeft=e.scrollWidth;});
     const box=await button.boundingBox(),container=await wrap.boundingBox();assert.ok(box.x>=container.x && box.x+box.width<=container.x+container.width+1);
     await page.screenshot({path:path.join(out,`${variant}-${width}-${state}-actions.png`),fullPage:true,animations:'disabled'});
    }

   }
  }
  await page.goto('http://offers.test/system/offers/documents?related=1');await page.waitForLoadState('networkidle');
  assert.equal(await page.getByRole('link',{name:'Datei öffnen'}).getAttribute('href'),'/system/documents/download?id=21&disposition=inline');
  assert.equal(await page.getByRole('link',{name:'PDF öffnen'}).getAttribute('href'),'/system/documents/pdf?id=22&disposition=inline');
  assert.deepEqual(errors,[]);console.log('Letter PDF link: 6 desktop/mobile full-page pairs pixel equal; normal/long/empty, header back action, explicit tenant/offer/document and legacy link passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
