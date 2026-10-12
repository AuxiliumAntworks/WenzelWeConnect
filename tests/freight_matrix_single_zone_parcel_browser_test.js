const assert=require('node:assert/strict');
const fs=require('node:fs');const path=require('node:path');const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 const out=process.env.MATRIX_VISUAL_DIR;
 if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];
  page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
  await page.route('**/*',async route=>{
   const req=route.request(),url=new URL(req.url());
   if(url.pathname==='/system/settings/tariff-matrix'){
    const post={};
    if(req.method()==='POST'){
     const form=await new Response(req.postDataBuffer(),{headers:{'content-type':req.headers()['content-type']}}).formData();
     let uploaded=null;for(const [key,val] of form.entries())if(typeof val==='string')post[key]=val;else if(val.size)uploaded=await val.text();if(uploaded!==null)post.matrix_import_text=uploaded;
    }
    const html=execFileSync('php',[path.join(__dirname,'support/freight_matrix_import_selection_page.php'),JSON.stringify(post)],{encoding:'utf8',env:{...process.env,MATRIX_VIEW_BASELINE:url.searchParams.has('baseline')?(process.env.MATRIX_BASELINE_ROOT||''):''}});
    assert.ok(!html.includes('Fatal error')&&!html.includes('Warning:'),html.slice(0,500));
    return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
   }
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const input=fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_single_zone_parcel.md'),'utf8');
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   if(process.env.MATRIX_BASELINE_ROOT&&out){await page.goto('http://matrix.test/system/settings/tariff-matrix?set_id=1&baseline=1');await page.screenshot({path:path.join(out,`baseline-${width}.png`),fullPage:true});}
   for(const basis of ['PP']){
    await page.goto('http://matrix.test/system/settings/tariff-matrix?set_id=1');
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.equal(await page.locator('a[href="/system/settings/tariff-matrix"]').count(),1);
    const form=page.locator('#import-matrix form'),select=form.locator('[name=matrix_import_price_basis]');
    assert.equal(await select.inputValue(),'');assert.equal(await select.evaluate(e=>e.checkValidity()),false);
    const sender=form.locator('[name=matrix_import_sender_location]');
    await sender.fill('Standort Premstätten – sehr langer Standortname für die Feldprüfung');
    if(width>800){const a=await sender.boundingBox(),b=await select.boundingBox();assert.ok(Math.abs(a.y-b.y)<1&&Math.abs(a.height-b.height)<1,'Field pair not aligned');}
    else {const a=await sender.boundingBox(),b=await select.boundingBox();assert.ok(b.y>a.y+a.height,'Mobile fields not stacked');}
    await select.selectOption(basis);await form.locator('textarea').fill(input);
    await form.scrollIntoViewIfNeeded();
    if(out)await page.screenshot({path:path.join(out,`form-${width}-${basis}.png`),fullPage:true});
    await Promise.all([page.waitForURL(/set_id=1/,{waitUntil:'load'}),form.getByRole('button',{name:'Vorschau prüfen'}).click()]);
    await page.locator('[name=matrix_import_price_basis][type=hidden]').waitFor({state:'attached'});
    assert.equal(await page.locator('[name=matrix_import_price_basis]').inputValue(),basis);
    assert.equal(await page.locator('tbody tr').count(),7);
    assert.equal(await page.locator('thead th').count(),6);
    assert.match(await page.locator('body').innerText(),/Keine PLZ-Struktur im Import gefunden/);
    assert.match(await page.locator('tbody tr').last().innerText(), /31,500 kg/);
    assert.match(await page.locator('tbody tr').last().innerText(), /26,64 €/);
    assert.equal(await page.getByText('Paketpreis je Paket',{exact:true}).count(),7);
    assert.equal(await page.getByText('Paketpreise je Paket und Gewichtsstaffel',{exact:true}).count(),1);
    assert.match(await page.locator('tbody tr').nth(1).innerText(),/12,45 €/);
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    if(out)await page.screenshot({path:path.join(out,`preview-${width}-${basis}.png`),fullPage:true});
    await page.locator('.w-matrix-scroll').evaluate(e=>e.scrollLeft=e.scrollWidth);
    const zone=await page.locator('thead th').last().boundingBox();assert.ok(zone.x+zone.width<=width+1,'Last zone unreachable');
    if(out)await page.screenshot({path:path.join(out,`preview-last-zone-${width}.png`),fullPage:true});
    await page.getByRole('button',{name:'Import jetzt durchführen'}).click();
    await page.waitForFunction(()=>document.body.textContent.trim().startsWith('{'));
    const saved=JSON.parse(await page.locator('body').innerText());assert.equal(saved.price_basis,basis);assert.equal(saved.prices[1],12.45);
   }
   await page.goto('http://matrix.test/system/settings/tariff-matrix?set_id=1');
   await page.locator('#import-matrix [name=matrix_import_price_basis]').selectOption('PP');
   await page.locator('#import-matrix textarea').fill(input.replace('10,64 €',''));
   await page.getByRole('button',{name:'Vorschau prüfen'}).click();
   await page.getByText('CSV ist nicht importfähig.',{exact:true}).waitFor();
   assert.equal(await page.getByRole('button',{name:'Import jetzt durchführen'}).count(),0);
   assert.match(await page.locator('body').innerText(),/Zeile 3, Zone 1/);
   if(out)await page.screenshot({path:path.join(out,`invalid-${width}.png`),fullPage:true});
   await page.goto('http://matrix.test/system/settings/tariff-matrix?set_id=1');
   await page.locator('#import-matrix [name=matrix_import_price_basis]').selectOption('PP');
   await page.locator('#import-matrix [name=matrix_import_file]').setInputFiles({name:'tarif.tsv',mimeType:'text/plain',buffer:Buffer.from(input)});
   await page.getByRole('button',{name:'Direkt importieren'}).click();
   await page.waitForFunction(()=>document.body.textContent.trim().startsWith('{'));
   const direct=JSON.parse(await page.locator('body').innerText());assert.equal(direct.price_basis,'PP');assert.equal(direct.prices[1],12.45);
  }
  assert.deepEqual(errors,[]);console.log('Single-zone package import: desktop/mobile, required selection, aligned fields, preview, hidden basis, repeat and direct file import passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
