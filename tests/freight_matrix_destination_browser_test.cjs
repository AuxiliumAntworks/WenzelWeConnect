const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 const out=process.env.DESTINATION_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 const saved={freight_matrix_basis_country_code:'DE',freight_matrix_sender_country:'AT',freight_matrix_sender_zip:'8200',freight_matrix_sender_city:'Synthetischer Absenderort mit sehr langem Namen',freight_matrix_basis_pallet_type_code:'IBC'};
 try{
  const page=await browser.newPage();page.setDefaultTimeout(15000);const errors=[],assets=[];let posted=null;
  page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.type()==='beforeunload'?d.accept():d.accept());
  await page.route('**/*',route=>{
   const u=new URL(route.request().url());
   if(route.request().method()==='POST'){posted=Object.fromEntries(new URLSearchParams(route.request().postData()));return route.fulfill({contentType:'text/html',body:'<p>synthetic POST accepted</p>'});}
   if(u.pathname==='/preview'){
    const env={...process.env,BASIS_VIEW_ROOT:u.searchParams.has('before')?process.env.DESTINATION_BASELINE_ROOT:''};
    let body=execFileSync('php',[path.join(__dirname,'support/offer_freight_basis_page.php'),'stored'],{encoding:'utf8',input:JSON.stringify(saved),env});
    assert.ok(!/Warning:|Fatal error/.test(body));return route.fulfill({contentType:'text/html; charset=utf-8',body});
   }
   if(u.pathname.includes('offer-freight-import-validation.js'))assets.push(u.search);
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const shot=async name=>{if(out){await page.screenshot({path:path.join(out,name+'-full.png'),fullPage:true});await page.locator('#freight-excel-import').screenshot({path:path.join(out,name+'-import.png')});}};
  for(const width of [1440,390]){
   
   await page.setViewportSize({width,height:1000});
   if(process.env.DESTINATION_BASELINE_ROOT){await page.goto('http://destination.test/preview?before=1');await page.locator('#freight-excel-import').evaluate(d=>d.open=true);await shot('before-'+width);}
   await page.goto('http://destination.test/preview',{waitUntil:'domcontentloaded'});await page.locator('#freight-excel-import').evaluate(d=>d.open=true);
   await page.evaluate(async()=>{await document.fonts.ready;await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));});
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   assert.equal(await page.locator('#freight_destination_country').inputValue(),'DE');
   assert.equal(await page.locator('#freight_sender_country').inputValue(),'AT');
   assert.equal(await page.locator('#matrix_basis_country_code').inputValue(),'DE');
   assert.equal(await page.locator('#customer-matrix-basis label').filter({hasText:'Bestimmungsland'}).innerText(),'Bestimmungsland');
   const a=await page.locator('#freight-import-stackable').boundingBox(),b=await page.locator('#freight_destination_country-search').boundingBox();
   if(width>=800){assert.ok(Math.abs(a.y-b.y)<1,'Country pair alignment');assert.ok(Math.abs(a.height-b.height)<1,'Country pair height');}else assert.ok(b.y>a.y,'Mobile pair order');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await shot('saved-'+width);if(out)await page.locator('#customer-matrix-basis').screenshot({path:path.join(out,'basis-'+width+'.png')});
   const form=page.locator('[data-freight-ai-import]');
   await form.locator('[name=matrix_import_price_basis]').selectOption('FP');
   await form.locator('[name=excel_matrix_data]').fill('\tZone 1\nPLZ\t7xxxx\n1 Palette\t99,24');
   const country=page.locator('#freight_destination_country-search');
   await country.click();await page.locator('#freight_destination_country-search-options button').filter({hasText:'Bitte auswählen'}).click();
   await form.locator('[data-freight-ai-direct]').click();
   assert.equal(await country.getAttribute('aria-invalid'),'true');assert.equal(await country.evaluate(e=>document.activeElement===e),true);
   assert.match(await page.locator('[data-freight-field-error=freight_destination_country]').innerText(),/Bestimmungsland/);
   assert.equal(posted,null);assert.equal(await form.locator('[name=excel_matrix_data]').inputValue(),'\tZone 1\nPLZ\t7xxxx\n1 Palette\t99,24');
   await shot('empty-error-'+width);
   await country.fill('Langes ungültiges Bestimmungsland '.repeat(8));assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await shot('long-'+width);
   await country.fill('Deutsch');await page.locator('#freight_destination_country-search-options button').filter({hasText:'Deutschland'}).click();
   assert.equal(await page.locator('#freight_destination_country').inputValue(),'DE');assert.equal(await country.getAttribute('aria-invalid'),null);
   await country.click();await page.getByRole('option',{name:'Österreich',exact:true}).click();assert.equal(await page.locator('#freight_destination_country').inputValue(),'AT');
   await country.click();await page.getByRole('option',{name:'Deutschland',exact:true}).click();
   assert.equal(await page.locator('#freight_sender_country').inputValue(),'AT');
   const payload=await form.evaluate(f=>Object.fromEntries(new FormData(f)));assert.equal(payload.freight_destination_country,'DE');assert.equal(payload.freight_sender_country,'AT');
   await shot('corrected-'+width);
  }
  assert.ok(assets.every(v=>/^\?v=[a-f0-9]{64}$/.test(v))&&assets.length>0,'Asset content hash absent');
  assert.deepEqual(errors,[]);console.log('PASS destination UI 1440/390: baseline comparison, saved country, search/change, empty/error/focus/correction, long input, unchanged origin, header, alignment, overflow and versioned asset');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
