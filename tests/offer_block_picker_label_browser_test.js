// Bausteinauswahl: Standardnummern nicht sichtbar, aber suchbar; Desktop/Mobil ohne Überlauf.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process'),{chromium}=require('playwright');
(async()=>{
 const out=process.env.PICKER_LABEL_VISUAL_DIR;assert.ok(out,'PICKER_LABEL_VISUAL_DIR required');fs.mkdirSync(out,{recursive:true});
 const browser=await chromium.launch({headless:true,...(process.env.PLAYWRIGHT_CHANNEL?{channel:process.env.PLAYWRIGHT_CHANNEL}:{})}),errors=[];
 try{
  const page=await browser.newPage();page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',async route=>{
   const u=new URL(route.request().url());
   if(u.pathname==='/system/offers/show'){
    const catalog=JSON.parse(execFileSync('php',[path.join(__dirname,'support/offer_acceptance_picker_catalog.php'),'legacy'],{encoding:'utf8',env:{...process.env,PICKER_FIXTURE_STRUCTURE:'1'}}));
    const html=execFileSync('php',[path.join(__dirname,'support/tenant_offer_group_overview_preview.php'),JSON.stringify({acceptance:'1',catalog_rows:catalog.rows})],{encoding:'utf8'});
    assert.ok(!/Warning:|Fatal error:/.test(html));
    return route.fulfill({contentType:'text/html',body:html});
   }
   const file=path.join(__dirname,'../public',u.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:900});
   await page.goto('http://picker.test/system/offers/show');
   await page.waitForLoadState('networkidle');
   const option=await page.locator('#offerBlockPickerSelect option[value="102"]').textContent();
   assert.equal(option,'Lagerleistungen (Allgemein) · Lagerlogistik [warehouse.logistics]','Standard number still visible: '+option);
   await page.fill('#offerBlockPickerFilter','3.2');
   assert.deepEqual(await page.locator('#offerBlockPickerSelect option').evaluateAll(o=>o.map(x=>x.value)),['102'],'Number no longer searchable');
   await page.selectOption('#offerBlockPickerSelect','102');
   assert.equal(await page.locator('#offerBlockPickerInfo').textContent(),'Gewählt: Lagerleistungen (Allgemein) · Lagerlogistik · warehouse.logistics');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true,'Horizontal overflow');
   await page.locator('#offerBlockPickerForm').screenshot({path:path.join(out,'picker-'+width+'.png')});
   console.log('PASS: '+width+' px picker label without standard number; number searchable; no overflow.');
  }
  assert.deepEqual(errors,[]);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
