const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 const out=process.env.MATRIX_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  const input=fs.readFileSync(path.join(__dirname,'fixtures/freight_matrix_weight_additional.tsv'),'utf8');
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());let html;
   if(u.pathname==='/preview')html=execFileSync('php',[path.join(__dirname,'support/freight_matrix_import_selection_page.php'),JSON.stringify({matrix_import_price_basis:'GW',matrix_import_text:input,matrix_import_sender_location:'Synthetischer Absender'})],{encoding:'utf8'});
   else if(u.pathname==='/offer')html=execFileSync('php',['-d','error_reporting=22527','-r','$_GET=json_decode($argv[1],true);require $argv[2];',JSON.stringify(Object.fromEntries(u.searchParams)),path.join(__dirname,'support/freight_matrix_weight_additional_page.php')],{encoding:'utf8'});
   if(html!==undefined){assert.ok(!/Fatal error|Warning:/.test(html),html.slice(0,1000));return route.fulfill({contentType:'text/html; charset=utf-8',body:html});}
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   let original;
   for(const baseline of [true,false]){
    await page.goto('http://matrix.test/offer'+(baseline?'?baseline=1':''));
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    const rows=page.locator('#customerMatrixForm tbody tr');assert.equal(await rows.count(),baseline?21:22);
    const prices=await page.locator('#customerMatrixForm input[name^=offer_line_price]').evaluateAll(es=>es.map(e=>e.value));
    if(baseline)original=prices;else{
     assert.deepEqual(prices.slice(0,105),original);assert.deepEqual(prices.slice(105),['10,25','0,00','12,35','14,50','20,99']);
     assert.equal(await rows.last().locator('[data-freight-row-label] input[readonly]').inputValue(),'je weitere 100 kg');
     assert.equal(await rows.last().locator('[data-freight-row-label] input[readonly]').getAttribute('title'),'je weitere 100 kg');
     const last=rows.last().locator('input[name^=offer_line_price]').first();await last.fill('11,50');assert.equal(await last.inputValue(),'11,50');await last.fill('10,25');
    }
    await page.locator('#customerMatrixForm').scrollIntoViewIfNeeded();
    await page.locator('.w-customer-matrix-scroll').evaluate(e=>e.scrollTop=e.scrollHeight);
    if(out)await page.screenshot({path:path.join(out,`offer-${baseline?'before':'after'}-${width}.png`)});
   }
   await page.goto('http://matrix.test/preview');
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   const last=page.locator('tbody tr').last();assert.equal(await page.locator('tbody tr').count(),22);
   assert.deepEqual(await last.locator('td').allTextContents(),['je weitere 100 kgZeile 25','—','—','—','Preis je weitere 100 kg (unverändert)','10,25 €','0,00 €','12,35 €','14,50 €','20,99 €']);
   await last.scrollIntoViewIfNeeded();if(out)await page.screenshot({path:path.join(out,`preview-extra-${width}.png`)});
   await page.locator('.w-matrix-scroll').evaluate(e=>e.scrollLeft=e.scrollWidth);
   const edge=await last.locator('td').last().boundingBox();assert.ok(edge.x+edge.width<=width+1,'Last zone unreachable');
  }
  assert.deepEqual(errors,[]);console.log('Additional weight row: actual offer/preview views, desktop/mobile, unchanged 105 prices, 5 editable added prices, full label, shared back header and horizontal scrolling passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
