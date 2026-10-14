const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
 const out=process.env.MATRIX_VISUAL_DIR; if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/freight'){
    const html=execFileSync('php',['-r','$_GET=json_decode($argv[1],true);require $argv[2];',JSON.stringify(Object.fromEntries(u.searchParams)),path.join(__dirname,'support/offer_freight_country_parcel_page.php')],{encoding:'utf8'});
    assert.ok(!html.includes('Fatal error')&&!html.includes('Warning:'),html.slice(0,500));
    return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   let before;
   for(const baseline of (process.env.MATRIX_BASELINE_ROOT?[true,false]:[false])){
    await page.goto('http://matrix.test/system/offers/freight'+(baseline?'?baseline=1':''));
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.equal(await page.locator('header .wc-page-header__back').getAttribute('href'),'/system/offers/show?id=1');
    assert.equal(await page.locator('#customerMatrixForm tbody tr').count(),34);
    assert.equal(await page.locator('#customerMatrixForm input[name^=offer_line_price]').count(),263);
    const values=await page.locator('#customerMatrixForm input[name^=offer_line_price]').evaluateAll(es=>es.map(e=>e.value));
    if(baseline)before=values;else if(before) assert.deepEqual(values,before);
    const note=page.locator('p').filter({hasText:baseline?'** Inselzuschlag: auf Anfrage.':'** Inselzuschlag (PLZ-Liste auf Anfrage).'});
    assert.equal(await note.count(),1);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Page overflow');
    if(out){await page.screenshot({path:path.join(out,`${baseline?'before':'after'}-${width}.png`),fullPage:true});await note.scrollIntoViewIfNeeded();await page.screenshot({path:path.join(out,`${baseline?'before':'after'}-note-${width}.png`)});}
    await page.locator('.w-customer-matrix-scroll').evaluate(e=>e.scrollTop=e.scrollHeight);
    if(out)await page.locator('.w-customer-matrix-scroll').screenshot({path:path.join(out,`${baseline?'before':'after'}-last-rows-${width}.png`)});
    if(!baseline){
     await page.locator('#freight-excel-import > summary').click();
     await page.locator('[name=matrix_import_price_basis]').selectOption('PP');
     const source=fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_country_parcel.tsv'),'utf8');
     await page.locator('[name=excel_matrix_data]').fill(source);
     const data=await page.locator('[name=excel_matrix_data]').evaluate(e=>Object.fromEntries(new FormData(e.form)));
     assert.equal(data.matrix_import_price_basis,'PP');assert.equal(data.excel_matrix_data,source);
    }
   }
  }
  assert.deepEqual(errors,[]);console.log('Parcel browser: before/after desktop/mobile, header back link, 34 countries/263 prices unchanged, note, table end and PP import payload passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
