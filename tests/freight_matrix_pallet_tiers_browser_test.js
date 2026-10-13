const assert=require('node:assert/strict');
const fs=require('node:fs');const path=require('node:path');const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 const out=process.env.MATRIX_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));page.on('dialog',d=>d.accept());
  await page.route('**/*',async route=>{
   const req=route.request(),url=new URL(req.url());
   if(url.pathname==='/system/settings/tariff-matrix'){
    const post={};if(req.method()==='POST'){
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
  const input=fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_pallet_tiers.tsv'),'utf8');
  const prices=JSON.parse(fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_pallet_tiers_expected.json'),'utf8'));
  const regions=['Graz','Stmk., südl.Bgld.','Wien, nördl.Bgld. Ktn.','Sbg., NÖ, OÖ','Tirol, Osttirol','Vorarlberg'];
  const shot=async name=>out&&page.screenshot({path:path.join(out,name+'.png'),fullPage:true});
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   let baseline;
   if(process.env.MATRIX_BASELINE_ROOT){await page.goto('http://matrix.test/system/settings/tariff-matrix?set_id=1&baseline=1');baseline=await page.screenshot({fullPage:true});}
   await page.goto('http://matrix.test/system/settings/tariff-matrix?set_id=1');
   // Only the import help text differs; common field geometry and header are checked below.
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   const form=page.locator('#import-matrix form'),select=form.locator('[name=matrix_import_price_basis]'),sender=form.locator('[name=matrix_import_sender_location]');
   assert.equal(await select.inputValue(),'');assert.equal(await select.evaluate(e=>e.checkValidity()),false);
   await sender.fill('Standort Premstätten – sehr langer Standortname für die Feldprüfung');
   const a=await sender.boundingBox(),b=await select.boundingBox();
   if(width>800)assert.ok(Math.abs(a.y-b.y)<1&&Math.abs(a.height-b.height)<1,'Field edges/heights differ');else assert.ok(b.y>a.y+a.height,'Mobile fields not stacked');
   for(const basis of ['PP','VP','VP'])await select.selectOption(basis);
   await form.locator('textarea').fill(input);await form.scrollIntoViewIfNeeded();await shot(`form-${width}`);
   await form.getByRole('button',{name:'Vorschau prüfen'}).click();
   await page.locator('[name=matrix_import_price_basis][type=hidden]').waitFor({state:'attached'});
   assert.equal(await page.locator('[name=matrix_import_price_basis]').inputValue(),'VP');
   assert.equal(await page.locator('tbody tr').count(),9);assert.equal(await page.locator('thead th').count(),11);
   for(let i=0;i<6;i++)assert.equal(await page.locator('thead th').nth(i+5).locator('.w-small').textContent(),regions[i]);
   for(let row=0;row<9;row++)for(let zone=0;zone<6;zone++)assert.equal(await page.locator('tbody tr').nth(row).locator('td').nth(zone+5).innerText(),prices[row][zone].toLocaleString('de-DE',{minimumFractionDigits:2,maximumFractionDigits:2})+' €');
   assert.match(await page.locator('body').innerText(),/Textzonen-Struktur ist importfähig/);
   assert.match(await page.locator('tbody tr').last().innerText(),/Komplettladung/);
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   assert.equal(await page.locator('a[href="/system/settings/tariff-matrix?set_id=1"]').count(),2); // shared back + distinct cancel
   await shot(`preview-${width}`);
   await page.locator('.w-matrix-scroll').evaluate(e=>e.scrollLeft=e.scrollWidth);
   const zone=await page.locator('thead th').last().boundingBox(),box=await page.locator('.w-matrix-scroll').boundingBox();
   assert.ok(zone.x>=box.x&&zone.x+zone.width<=box.x+box.width+2,'Last zone unreachable');await shot(`preview-last-zone-${width}`);
   await page.getByRole('button',{name:'Import jetzt durchführen'}).click();await page.waitForFunction(()=>document.body.textContent.trim().startsWith('{'));
   const saved=JSON.parse(await page.locator('body').innerText());assert.equal(saved.price_basis,'VP');assert.equal(saved.prices[1],72.07);
   for(const [basis,text,error] of [['VP',input.replace('30,41',''),'Fehlender oder ungültiger Sendungspreis'],['PP',input,'Sendungspreise']]){
    await page.goto('http://matrix.test/system/settings/tariff-matrix?set_id=1');await page.locator('#import-matrix [name=matrix_import_price_basis]').selectOption(basis);await page.locator('#import-matrix textarea').fill(text);await page.getByRole('button',{name:'Vorschau prüfen'}).click();
    await page.getByText('CSV ist nicht importfähig.',{exact:true}).waitFor();assert.equal(await page.getByRole('button',{name:'Import jetzt durchführen'}).count(),0);assert.ok((await page.locator('body').innerText()).includes(error));await shot(`invalid-${width}-${basis}`);
   }
   await page.goto('http://matrix.test/system/settings/tariff-matrix?set_id=1');await page.locator('#import-matrix [name=matrix_import_price_basis]').selectOption('VP');await page.locator('#import-matrix [name=matrix_import_file]').setInputFiles({name:'pallet-tiers.tsv',mimeType:'text/plain',buffer:Buffer.from(input)});await page.getByRole('button',{name:'Direkt importieren'}).click();await page.waitForFunction(()=>document.body.textContent.trim().startsWith('{'));
   const direct=JSON.parse(await page.locator('body').innerText());assert.equal(direct.price_basis,'VP');assert.equal(direct.prices[6],295.53);
  }
  assert.deepEqual(errors,[]);console.log('Pallet tier browser: desktop/mobile, common form geometry, 54 prices, 6 regions, field geometry, preview, back navigation, errors and file input passed.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
