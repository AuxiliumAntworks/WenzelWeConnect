const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 const out=process.env.BASIS_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 const cases={saved:{freight_matrix_basis_pallet_type_code:'KG',freight_matrix_basis_weight_from:'125.50',freight_matrix_basis_weight_to:'24000'},empty:{freight_matrix_basis_pallet_type_code:'',freight_matrix_basis_weight_from:'',freight_matrix_basis_weight_to:''},legacy:{}};
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/preview'){
    const data=cases[url.searchParams.get('case')||'saved'];
    const env={...process.env,BASIS_VIEW_ROOT:url.searchParams.has('before')?process.env.BASIS_BASELINE_ROOT:''};
    const body=execFileSync('php',[path.join(__dirname,'support/offer_freight_basis_page.php'),'stored'],{encoding:'utf8',input:JSON.stringify(data),env});
    assert.ok(!/Warning:|Fatal error/.test(body));return route.fulfill({contentType:'text/html; charset=utf-8',body});
   }
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   let previous;
   if(process.env.BASIS_BASELINE_ROOT){
    await page.goto('http://basis.test/preview?case=saved&before=1');
    previous=await page.locator('#customerMatrixForm').evaluate(f=>[...new FormData(f)].filter(([n])=>!['_csrf','matrix_basis_pallet_type_code'].includes(n)));
    assert.equal(await page.locator('[name=matrix_basis_pallet_type_code]').inputValue(),'IBC','Baseline failure not reproduced');
    if(out)await page.screenshot({path:path.join(out,`before-${width}.png`),fullPage:true});
   }
   for(const state of Object.keys(cases)){
    await page.goto('http://basis.test/preview?case='+state);
    const data=cases[state];
    assert.equal(await page.locator('[name=matrix_basis_pallet_type_code]').inputValue(),data.freight_matrix_basis_pallet_type_code??'IBC');
    assert.equal(await page.locator('[name=matrix_basis_weight_from]').inputValue(),data.freight_matrix_basis_weight_from??'0');
    assert.equal(await page.locator('[name=matrix_basis_weight_to]').inputValue(),data.freight_matrix_basis_weight_to??'');
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    if(previous&&state==='saved')assert.deepEqual(await page.locator('#customerMatrixForm').evaluate(f=>[...new FormData(f)].filter(([n])=>!['_csrf','matrix_basis_pallet_type_code'].includes(n))),previous);
    if(out){await page.screenshot({path:path.join(out,`${state}-${width}.png`),fullPage:true});await page.locator('#customer-matrix-basis').screenshot({path:path.join(out,`fields-${state}-${width}.png`)});}
   }
  }
  assert.deepEqual(errors,[]);console.log('Basis browser: saved load unit and weights, explicit empty choice, catalog fallback, unchanged form payload/header/layout at 1440/390 passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
