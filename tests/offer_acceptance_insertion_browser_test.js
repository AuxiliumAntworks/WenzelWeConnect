const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const out=process.env.ACCEPTANCE_INSERTION_VISUAL_DIR;assert.ok(out);fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_EXECUTABLE_PATH?{executablePath:process.env.CHROMIUM_EXECUTABLE_PATH}:{})}),errors=[],checks=[];
 try{
  const page=await browser.newPage();page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/show'){
    const args=[];
    if(u.searchParams.has('before')&&!process.env.ACCEPTANCE_CATALOG_BASELINE){assert.ok(process.env.ACCEPTANCE_POLICY_BASELINE);args.push('-d','auto_prepend_file='+process.env.ACCEPTANCE_POLICY_BASELINE);}
    const parameters=Object.fromEntries(u.searchParams);
    const env={...process.env};if(!u.searchParams.has('before'))delete env.ACCEPTANCE_CATALOG_BASELINE;
    const catalog=JSON.parse(execFileSync('php',[path.join(__dirname,'support/offer_acceptance_picker_catalog.php'),u.searchParams.has('tenant')?'tenant':'legacy'],{encoding:'utf8',env}));
    parameters.catalog_rows=catalog.rows;
    args.push(path.join(__dirname,'support/tenant_offer_group_overview_preview.php'),JSON.stringify(parameters));
    const html=execFileSync('php',args,{encoding:'utf8'});assert.ok(!/Warning:|Fatal error:/.test(html));
    return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390])for(const tenant of [false,true]){
   let beforeBoxes;
   for(const before of (process.env.ACCEPTANCE_POLICY_BASELINE||process.env.ACCEPTANCE_CATALOG_BASELINE)?[true,false]:[false]){
    await page.setViewportSize({width,height:900});
    await page.goto('http://acceptance.test/system/offers/show?'+new URLSearchParams({acceptance:'1',long:'1',...(tenant?{tenant:'1'}:{}),...(before?{before:'1'}:{})}));
    await page.waitForLoadState('networkidle');
    await page.evaluate(()=>{window.syntheticSubmits=0;document.querySelector('#offerBlockPickerForm').addEventListener('submit',e=>{e.preventDefault();window.syntheticSubmits++;});});
    await page.selectOption('#offerBlockPickerSelect','105');
    const boxes=await page.locator('#offerBlockPickerForm').evaluate(f=>Array.from(f.querySelectorAll('label,select,input:not([type=hidden]),button')).map(e=>{const r=e.getBoundingClientRect();return {id:e.id,x:r.x,y:r.y,w:r.width,h:r.height};}));
    if(before)beforeBoxes=boxes;else if(beforeBoxes)assert.deepEqual(boxes,beforeBoxes,'Unrequested picker layout change');
    await page.locator('#offerBlockPickerSubmit').click();
    assert.equal(await page.locator('#block-target-group').evaluate(e=>e.required),before);
    assert.equal(await page.evaluate(()=>window.syntheticSubmits),before?0:1);
    assert.equal(await page.locator('#block-target-group').getAttribute('aria-invalid'),before?'true':null);
    if(before)assert.equal(await page.locator('#block-target-group').evaluate(e=>e===document.activeElement),true);
    if(!before){
     await page.selectOption('#offerBlockPickerSelect','102');await page.locator('#offerBlockPickerSubmit').click();
     assert.equal(await page.locator('#block-target-group').getAttribute('aria-invalid'),'true');
     assert.equal(await page.locator('#block-target-group').evaluate(e=>e===document.activeElement),true);
     await page.selectOption('#offerBlockPickerSelect','105');
     assert.equal(await page.locator('#block-target-group').getAttribute('aria-invalid'),null);
     await page.locator('#offerBlockPickerSubmit').click();assert.equal(await page.evaluate(()=>window.syntheticSubmits),2);
     await page.selectOption('#block-target-group','20');await page.locator('#offerBlockPickerSubmit').click();
     assert.equal(await page.evaluate(()=>window.syntheticSubmits),3);
     await page.selectOption('#block-target-group','');
    }
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    if(tenant)assert.ok(await page.locator('#offerBlockPickerForm input[name=tenant_signature]').inputValue());
    await page.locator('#offerBlockPickerForm').screenshot({path:path.join(out,`${before?'before':'after'}-${width}-${tenant?'tenant':'legacy'}.png`)});
    checks.push({width,tenant,before,submissionAllowed:!before,layoutPreserved:true});
   }
  }
  assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'browser-checks.json'),JSON.stringify(checks,null,2));
  console.log('PASS: real catalog SQL feeds desktop/mobile, legacy/tenant; signature submits without group; service validation and focus retained; stale error cleared; header/overflow/unchanged picker geometry.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
