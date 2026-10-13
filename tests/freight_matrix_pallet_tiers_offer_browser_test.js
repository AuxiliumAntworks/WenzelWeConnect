const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
 const labels=JSON.parse(fs.readFileSync(process.env.PALLET_TIER_VIEW || '/private/tmp/weconnect-pallet-tiers-20261013/view.json','utf8')).zones.map(z=>z.zone_name);
 const prices=JSON.parse(fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_pallet_tiers_expected.json'),'utf8'));
 const expectedValues=prices.flat().map(p=>p.toFixed(2).replace('.',','));
 const out=process.env.MATRIX_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/freight'){
    const query=Object.fromEntries(u.searchParams);
    const script='$_GET=json_decode($argv[1],true);require $argv[2];';
    const html=execFileSync('php',['-r',script,JSON.stringify(query),path.join(__dirname,'support/offer_freight_pallet_tiers_page.php')],{encoding:'utf8'});
    assert.ok(!html.includes('Fatal error')&&!html.includes('Warning:'),html.slice(0,500));
    return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   // Same saved data in the unchanged baseline/current view, including free headings.
   for(const baseline of (process.env.MATRIX_BASELINE_ROOT?[true,false]:[false])){
    await page.goto('http://matrix.test/system/offers/freight'+(baseline?'?baseline=1':''));
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.equal(await page.locator('#customerMatrixForm tbody tr').count(),9);
    assert.equal(await page.locator('#customerMatrixForm input[name^=offer_line_price]').count(),labels.length*9);
    const heads=await page.locator('#customerMatrixForm thead th strong').allTextContents();assert.deepEqual(heads,labels);
    const vals=await page.locator('#customerMatrixForm input[name^=offer_line_price]').evaluateAll(es=>es.map(e=>e.value));
    assert.deepEqual(vals,expectedValues);
    assert.equal(await page.locator('[name=action][value=convert_offer_matrix_prices]').count(),1);
    assert.equal(await page.locator('[name=action][value=add_offer_matrix_row]').count(),1);
    await page.locator('#customerMatrixForm').scrollIntoViewIfNeeded();
    if(out)await page.screenshot({path:path.join(out,`${baseline?'before':'after'}-${width}.png`),fullPage:true});
    await page.locator('.w-customer-matrix-scroll').evaluate(e=>e.scrollLeft=e.scrollWidth);
    const last=await page.locator('#customerMatrixForm thead th').last().boundingBox();assert.ok(last.x+last.width<=width+1,'Last place inaccessible');
    if(!baseline){
     assert.equal(await page.locator('#customerMatrixForm input[type=checkbox][name^=offer_row_from]').count(),8);
     assert.deepEqual(await page.locator('#customerMatrixForm .w-matrix-row-label-input').evaluateAll(es=>es.map(e=>e.value)),['1 Pal.','bis 3 Pal.','bis 5 Pal.','bis 10 Pal.','bis 15 Pal.','bis 20 Pal.','bis 25 Pal.','bis 30 Pal.','Komplettladung']);
     await page.locator('.w-customer-matrix-scroll').evaluate(e=>e.scrollTop=e.scrollHeight);
     if(out)await page.locator('.w-customer-matrix-scroll').screenshot({path:path.join(out,`matrix-bottom-${width}.png`)});
     await page.locator('#customerMatrixForm input[name^=offer_line_price]').last().fill('900,25');
     assert.equal(await page.locator('#customerMatrixForm input[name^=offer_line_price]').last().inputValue(),'900,25');
     let source=fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_pallet_tiers.tsv'),'utf8');
     await page.locator('#freight-excel-import > summary').click();
     await page.locator('[name=matrix_import_price_basis]').selectOption('VP');await page.locator('[name=excel_matrix_data]').fill(source);
     const typeBox=await page.locator('#freight-import-type').boundingBox(),basisBox=await page.locator('#freight-import-price-basis').boundingBox();
     if(width>800)assert.ok(Math.abs(typeBox.y-basisBox.y)<1&&Math.abs(typeBox.height-basisBox.height)<1,'Import field pair lost alignment');
     else assert.ok(basisBox.y>typeBox.y+typeBox.height,'Mobile fields overlap');
     if(out)await page.locator('#freight-excel-import').screenshot({path:path.join(out,`import-${width}.png`)});
     const data=await page.locator('[name=excel_matrix_data]').evaluate(e=>Object.fromEntries(new FormData(e.form)));
     assert.equal(data.matrix_import_price_basis,'VP');assert.equal(data.excel_matrix_data,source);
     assert.match(await page.locator('body').innerText(),/Palettenstaffeln mit „bis“\/„Komplett“ bleiben die Gesamtpreise unverändert/);
    }
   }
  }
  assert.deepEqual(errors,[]);console.log(`Pallet tiers browser: unchanged grid/actions, ${labels.length} headings, 9 tier/full load rows, all prices, desktop/mobile, last column, escaped text and import payload passed`);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
