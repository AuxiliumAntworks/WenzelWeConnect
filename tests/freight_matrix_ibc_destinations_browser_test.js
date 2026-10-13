const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
 const caseName=process.env.IBC_DESTINATION_CASE||'original';
 let labels=['CH-6030','CH-8953','AT-5020','SI-4273'],prices=[[495,585,695,785,875,965,1085,1145,1225,1285],[522.5,621.5,742.5,841.5,940.5,1039.5,1160.5,1237.5,1314.5,1369.5],[148.7,275.09,401.48,434.96,468.44,515.82,563.18,657.92,681.12,710.55],[181.74,336.23,490.70,531.62,572.54,630.44,688.34,804.12,832.48,868.45]];
 if(caseName!=='original')({labels,prices}=JSON.parse(fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_ibc_destinations_de_at_expected.json'),'utf8')));
 if(caseName==='free')labels=['Lager Süd / Tor 2','GB-SW1A 1AA','NL-0123 AB','München & Umgebung <West>','Werk "Nord"; Rampe | 3'];
 const expectedValues=Array.from({length:10},(_,i)=>prices.map(p=>p[i].toFixed(2).replace('.',','))).flat();
 const out=process.env.MATRIX_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/freight'){
    const query=Object.fromEntries(u.searchParams);
    const script='$_GET=json_decode($argv[1],true);require $argv[2];';
    const html=execFileSync('php',['-r',script,JSON.stringify(query),path.join(__dirname,'support/offer_freight_ibc_destinations_page.php')],{encoding:'utf8'});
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
    assert.equal(await page.locator('#customerMatrixForm tbody tr').count(),10);
    assert.equal(await page.locator('#customerMatrixForm input[name^=offer_line_price]').count(),labels.length*10);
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
     await page.locator('.w-customer-matrix-scroll').evaluate(e=>e.scrollTop=e.scrollHeight);
     if(out)await page.locator('.w-customer-matrix-scroll').screenshot({path:path.join(out,`matrix-bottom-${width}.png`)});
     await page.locator('#customerMatrixForm input[name^=offer_line_price]').last().fill('900,25');
     assert.equal(await page.locator('#customerMatrixForm input[name^=offer_line_price]').last().inputValue(),'900,25');
     let source=fs.readFileSync(path.join(__dirname,caseName==='original'?'fixtures/freight_matrix_ibc_destinations.tsv':'fixtures/freight_matrix_ibc_destinations_de_at.tsv'),'utf8');
     if(caseName==='free'){const original=JSON.parse(fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_ibc_destinations_de_at_expected.json'),'utf8')).labels;original.forEach((s,i)=>source=source.replace(s,labels[i]));}
     await page.locator('#freight-excel-import > summary').click();
     await page.locator('[name=matrix_import_price_basis]').selectOption('VP');await page.locator('[name=excel_matrix_data]').fill(source);
     const typeBox=await page.locator('#freight-import-type').boundingBox(),basisBox=await page.locator('#freight-import-price-basis').boundingBox();
     if(width>800)assert.ok(Math.abs(typeBox.y-basisBox.y)<1&&Math.abs(typeBox.height-basisBox.height)<1,'Import field pair lost alignment');
     else assert.ok(basisBox.y>typeBox.y+typeBox.height,'Mobile fields overlap');
     if(out)await page.locator('#freight-excel-import').screenshot({path:path.join(out,`import-${width}.png`)});
     const data=await page.locator('[name=excel_matrix_data]').evaluate(e=>Object.fromEntries(new FormData(e.form)));
     assert.equal(data.matrix_import_price_basis,'VP');assert.equal(data.excel_matrix_data,source);
     assert.match(await page.locator('body').innerText(),/IBC-Ortsmatrizen bleiben die Gesamtpreise unverändert/);
    }
   }
  }
  assert.deepEqual(errors,[]);console.log(`Destination browser (${caseName}): unchanged grid/actions, ${labels.length} headings, 10 IBC rows, all prices, desktop/mobile, last column, escaped text and import payload passed`);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
