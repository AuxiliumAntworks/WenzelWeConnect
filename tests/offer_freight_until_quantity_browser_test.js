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
    const html=execFileSync('php',['-r',script,JSON.stringify(query),path.join(__dirname,'support/offer_freight_until_quantity_page.php')],{encoding:'utf8'});
    assert.ok(!html.includes('Fatal error')&&!html.includes('Warning:'),html.slice(0,500));
    return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const geometries={};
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
    const last=await page.locator('#customerMatrixForm thead th').last().boundingBox();const scroller=await page.locator('.w-customer-matrix-scroll').boundingBox();const geometry={lastX:last.x,lastWidth:last.width,containerX:scroller.x,containerWidth:scroller.width};if(baseline)geometries[width]=geometry;else if(geometries[width])assert.deepEqual(geometry,geometries[width],'Existing horizontal table geometry changed');
    if(!baseline){
     assert.equal(await page.locator('#customerMatrixForm input[type=checkbox][name^=offer_row_from]').count(),8);
     assert.equal(await page.locator('#customerMatrixForm input[type=checkbox][name^=offer_row_until]').count(),8);
     await page.locator('.w-customer-matrix-scroll').evaluate(e=>e.scrollLeft=0);
     const control=page.locator('[data-freight-row-label]').first();
     const from=control.locator('[data-quantity-prefix=ab]'),until=control.locator('[data-quantity-prefix=bis]'),label=control.locator('[data-base-label]');
     await from.check(); assert.equal(await label.inputValue(),'ab 1 Pal.');
     await until.check();assert.equal(await from.isChecked(),false);assert.equal(await label.inputValue(),'bis 1 Pal.');
     await from.check();assert.equal(await until.isChecked(),false);assert.equal(await label.inputValue(),'ab 1 Pal.');
     await from.uncheck();assert.equal(await label.inputValue(),'1 Pal.');
     await until.focus();await page.keyboard.press('Space');assert.equal(await label.inputValue(),'bis 1 Pal.');
     const data=await page.locator('#customerMatrixForm').evaluate(form=>Object.fromEntries(new FormData(form)));
     const id=await until.getAttribute('name');assert.equal(data[id],'1');assert.equal(data[id.replace('until','from')],'0');
     const flags={offer_row_from:{},offer_row_until:{}};
     for(const [k,v] of Object.entries(data)){const m=k.match(/^(offer_row_(?:from|until))\[(\d+)\]$/);if(m)flags[m[1]][m[2]]=v;}
     await page.goto('http://matrix.test/system/offers/freight?flags='+encodeURIComponent(JSON.stringify(flags)));
     assert.equal(await page.locator('[data-freight-row-label]').first().locator('[data-quantity-prefix=bis]').isChecked(),true);
     assert.deepEqual(await page.locator('#customerMatrixForm input[name^=offer_line_price]').evaluateAll(es=>es.map(e=>e.value)),expectedValues);
     await page.locator('#customerMatrixForm').scrollIntoViewIfNeeded();
     if(out)await page.screenshot({path:path.join(out,`until-selected-${width}.png`),fullPage:true});
     const boxes=await page.locator('[data-freight-row-label]').first().locator('label').evaluateAll(es=>es.map(e=>{const r=e.getBoundingClientRect();return {x:r.x,y:r.y,right:r.right,bottom:r.bottom,height:r.height};}));
     assert.ok(boxes.every(r=>r.height>=44));assert.ok(boxes[0].bottom<=boxes[1].y||boxes[0].right<=boxes[1].x,'Checkbox hit areas overlap');
     assert.equal(await page.locator('header .wc-page-header__back').count(),1);
     const script=await page.locator('script[src*="offer-freight-row-label.js"]').getAttribute('src');
     assert.ok(script.endsWith(require('node:crypto').createHash('sha256').update(fs.readFileSync(path.join(__dirname,'../public/assets/admin/offer-freight-row-label.js'))).digest('hex')),'JS hash stale');
     await page.locator('.w-customer-matrix-scroll').evaluate(e=>e.scrollTop=e.scrollHeight);
     if(out)await page.locator('.w-customer-matrix-scroll').screenshot({path:path.join(out,`matrix-bottom-${width}.png`)});

     await page.goto('http://matrix.test/system/offers/freight?long=1');
     const longControl=page.locator('[data-freight-row-label]').first();
     assert.equal(await longControl.locator('[data-base-label]').getAttribute('title'),'bis 123 Europaletten mit sehr langer Lademittelbezeichnung');
     await longControl.locator('[data-quantity-prefix=ab]').check();
     assert.equal(await longControl.locator('[data-base-label]').inputValue(),'ab 123 Europaletten mit sehr langer Lademittelbezeichnung');
     if(out)await page.locator('.w-customer-matrix-scroll').screenshot({path:path.join(out,`long-${width}.png`)});

    }
   }
  }
  assert.deepEqual(errors,[]);console.log(`Quantity checkboxes: mutual exclusion, keyboard, payload/re-render, prices, full load, desktop/mobile, shared header, cache hash passed`);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
