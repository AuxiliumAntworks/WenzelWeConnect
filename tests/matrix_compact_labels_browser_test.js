const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
 const out=process.env.MATRIX_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/freight'){
    const html=execFileSync('php',['-r','$_GET=json_decode($argv[1],true);require $argv[2];',JSON.stringify(Object.fromEntries(u.searchParams)),path.join(__dirname,'support/offer_freight_country_parcel_page.php')],{encoding:'utf8'});
    assert.ok(!html.includes('Fatal error')&&!html.includes('Warning:'),html.slice(0,500));return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390])for(const legacy of [true,false]){
   await page.setViewportSize({width,height:1000});let originalPrices,originalHeight;
   for(const baseline of (process.env.MATRIX_BASELINE_ROOT?[true,false]:[false])){
    await page.goto('http://matrix.test/system/offers/freight?'+new URLSearchParams({...legacy?{legacy:'1'}:{},...baseline?{baseline:'1'}:{}}));
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.equal(await page.locator('#customerMatrixForm tbody tr').count(),34);
    const prices=await page.locator('#customerMatrixForm input[name^=offer_line_price]').evaluateAll(es=>es.map(e=>e.value));assert.equal(prices.length,263);
    if(baseline)originalPrices=prices;else if(originalPrices)assert.deepEqual(prices,originalPrices);
    const th=page.locator('#customerMatrixForm thead th').last();
    assert.match(await th.innerText(),baseline?/Rückholer/i:/RH/);
    if(!baseline){assert.match(await th.locator('strong').getAttribute('title'),/^Rückholer/);assert.match(await page.locator('#customerMatrixForm td[data-tariff]').last().getAttribute('data-tariff'),/^RH/);assert.match(await page.locator('#customerMatrixForm input[name^=offer_line_price]').last().getAttribute('aria-label'),/Rückholer/);}
    const row=page.locator('#customerMatrixForm tbody tr').first();
    if(legacy){
     const labels=row.locator('[data-freight-row-label] label');
     assert.deepEqual((await labels.allTextContents()).map(v=>v.trim()),baseline?['ab Menge','bis Menge']:['Ab','Bis']);
     const boxes=await labels.evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height};}));
     const height=(await row.boundingBox()).height;
     if(baseline)originalHeight=height;else{
      assert.ok(boxes.every(b=>b.height>=44),'Click target shrunk');if(width>800){assert.ok(Math.abs(boxes[0].y-boxes[1].y)<1,'Desktop Ab/Bis still stacked');if(originalHeight)assert.ok(height<originalHeight,'Desktop row did not become more compact');}else if(originalHeight)assert.ok(height<=originalHeight,'Mobile row became taller');
      console.log(JSON.stringify({width,before:originalHeight,after:height}));
     }
    }
    await page.locator('#customerMatrixForm').scrollIntoViewIfNeeded();
    if(out)await page.screenshot({path:path.join(out,`${baseline?'before':'after'}-${legacy?'legacy':'parcel'}-${width}.png`)});
    await page.locator('.w-customer-matrix-scroll').evaluate(e=>{e.scrollTop=e.scrollHeight;e.scrollLeft=e.scrollWidth;});
    if(out)await page.screenshot({path:path.join(out,`${baseline?'before':'after'}-end-${legacy?'legacy':'parcel'}-${width}.png`)});
   }
  }
  assert.deepEqual(errors,[]);console.log('Compact matrix: Ab/Bis same row, shorter rows, 44px targets, RH desktop/mobile, expanded tooltip/aria, all 263 prices and shared back header passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
