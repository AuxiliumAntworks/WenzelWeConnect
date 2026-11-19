const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
// Nutzerauftrag 12.11.2026: Lademittel nach Kategorie der Frachtart, Absenderland in den Grunddaten, Gültig ab/bis ausgeblendet.
// Optional: FREIGHT_CATEGORY_VISUAL_DIR (Bilder), FREIGHT_CATEGORY_BASELINE_ROOT (Vorher-Bilder), PLAYWRIGHT_CHROMIUM_EXECUTABLE.
const {chromium}=require('playwright');const root=path.join(__dirname,'..'),out=process.env.FREIGHT_CATEGORY_VISUAL_DIR||'';if(out)fs.mkdirSync(out,{recursive:true});
const saved={freight_matrix_basis_country_code:'AT',freight_matrix_basis_valid_from:'2026-01-01',freight_matrix_basis_valid_to:'2026-12-31',freight_matrix_basis_pallet_type_code:'IM_40',freight_matrix_basis_pallet_type_name:'40" Ladeeinheit'};
(async()=>{const browser=await chromium.launch(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE?{headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE}:{headless:true,channel:'chrome'});try{
 const page=await browser.newPage();const errors=[];const assets=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const u=new URL(route.request().url());
  if(u.pathname==='/preview'){const env={...process.env,BASIS_VIEW_ROOT:u.searchParams.has('before')?process.env.FREIGHT_CATEGORY_BASELINE_ROOT:''};
   const body=execFileSync('php',[path.join(__dirname,'support/offer_freight_category_page.php'),'stored'],{encoding:'utf8',input:JSON.stringify(saved),env});
   assert.ok(!/Warning:|Fatal error|Deprecated/.test(body),'PHP-Meldung');return route.fulfill({contentType:'text/html; charset=utf-8',body});}
  if(route.request().method()==='POST')return route.fulfill({contentType:'text/html',body:'ok'});
  if(u.pathname.includes('freight-load-unit-category.js'))assets.push(u.search);
  const f=path.join(root,'public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.abort();});
 const importOpts=()=>page.locator('select[name=freight_load_unit_code][data-load-unit-category-for]').evaluate(s=>[...s.options].map(o=>o.value).sort());
 const pickerVisible=()=>page.locator('[data-freight-loading-units] .wc-tag-picker__option').evaluateAll(l=>l.filter(x=>!x.hidden).map(x=>x.querySelector('input').value));
 for(const w of [1440,390]){await page.setViewportSize({width:w,height:1000});
  if(out&&process.env.FREIGHT_CATEGORY_BASELINE_ROOT){await page.goto('http://x.test/preview?before=1');await page.locator('#freight-excel-import').evaluate(d=>d.open=true);await page.evaluate(()=>document.fonts.ready);
  await page.locator('#customer-matrix-basis').screenshot({path:`${out}/basis-before-${w}.png`});await page.locator('#freight-excel-import').screenshot({path:`${out}/import-before-${w}.png`});}
  await page.goto('http://x.test/preview',{waitUntil:'load'});await page.locator('#freight-excel-import').evaluate(d=>d.open=true);await page.evaluate(()=>document.fonts.ready);
  // Import form
  assert.deepEqual(await importOpts(),['','CONT','EUR_120X80'],'Import Stückgut');
  assert.equal(await page.locator('select[name=freight_load_unit_code][data-load-unit-category-for]').inputValue(),'EUR_120X80','Vorbelegung Europalette');
  await page.locator('#freight-import-type').selectOption('ltl');
  assert.deepEqual(await importOpts(),['','EUR_120X80','LDM'],'Import Teilladung');
  await page.locator('select[name=freight_load_unit_code][data-load-unit-category-for]').selectOption('LDM');
  await page.locator('#freight-import-type').selectOption('piece_goods');
  assert.deepEqual(await importOpts(),['','CONT','EUR_120X80','LDM'],'gewähltes LDM bleibt');
  assert.equal(await page.locator('select[name=freight_load_unit_code][data-load-unit-category-for]').inputValue(),'LDM');
  // Basis
  const basisVisible0=await pickerVisible();console.log(w,'Grunddaten Stückgut sichtbar:',basisVisible0.join(','));
  assert.deepEqual([...basisVisible0].sort(),['CONT','IBC','IM_40'].sort(),'Grunddaten Stückgut + gewähltes IM_40');
  const ft=page.locator('select[name=freight_type][form=customerMatrixForm]');await ft.selectOption('ftl');
  assert.deepEqual([...await pickerVisible()].sort(),['IBC','IM_40','LDM'].sort(),'Grunddaten Komplettladung');
  await page.locator('[data-freight-loading-units] summary').click();await page.locator('[data-loading-filter]').fill('Ladeeinheit');
  assert.deepEqual(await pickerVisible(),['IM_40'],'Suche + Kategorie');
  await page.locator('[data-loading-filter]').fill('');
  assert.deepEqual([...await pickerVisible()].sort(),['IBC','IM_40','LDM'].sort());
  await page.keyboard.press('Escape');await ft.selectOption('piece_goods');
  // Absenderland
  assert.equal(await page.locator('#matrix_basis_sender_country').inputValue(),'AT');
  const fd=await page.evaluate(()=>Object.fromEntries(new FormData(document.getElementById('customerMatrixForm'))));
  assert.equal(fd.matrix_basis_sender_country,'AT');assert.equal(fd.matrix_basis_valid_from,'2026-01-01');assert.equal(fd.matrix_basis_country_code,'AT');
  const lab=t=>page.locator('#customer-matrix-basis label').filter({hasText:new RegExp('^'+t+'$')}).first().boundingBox();
  const [a,b,c]=[await lab('Frachtart'),await lab('Absenderland'),await lab('Bestimmungsland')];
  const ctrl=async sel=>page.locator(sel).first().boundingBox();
  const [ca,cb,cc]=[await ctrl('select[name=freight_type][form=customerMatrixForm]'),await ctrl('#matrix_basis_sender_country-search, #matrix_basis_sender_country'),await ctrl('#matrix_basis_country_code-search, #matrix_basis_country_code')];
  console.log(w,'Labels y',a.y,b.y,c.y,'Controls y/h',ca.y,ca.height,cb.y,cb.height,cc.y,cc.height);
  if(w>=800){assert.ok(Math.abs(a.y-b.y)<1&&Math.abs(b.y-c.y)<1,'Labels fluchten');assert.ok(Math.abs(ca.y-cb.y)<1&&Math.abs(cb.y-cc.y)<1&&Math.abs(ca.height-cb.height)<1&&Math.abs(cb.height-cc.height)<1,'Felder fluchten');}
  else assert.ok(a.y<b.y&&b.y<c.y,'mobil untereinander');
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'kein Querscroll');
  // Länder-Livesuche öffnen
  const search=page.locator('#matrix_basis_sender_country-search');if(await search.count()){await search.click();await search.fill('Deutsch');await page.locator('#matrix_basis_sender_country-search-options button').filter({hasText:'Deutschland'}).click();assert.equal(await page.locator('#matrix_basis_sender_country').inputValue(),'DE');}
  if(out){await page.locator('#customer-matrix-basis').screenshot({path:`${out}/basis-after-${w}.png`});await page.locator('#freight-excel-import').screenshot({path:`${out}/import-after-${w}.png`});}
 }
 assert.ok(assets.length&&assets.every(v=>/^\?v=[a-f0-9]{64}$/.test(v)),'Asset-Version');
 assert.deepEqual(errors,[]);console.log('PASS freight load unit category UI 1440/390: import/basis category filter, kept selection, search combination, sender country, alignment, overflow, versioned asset');}finally{await browser.close();}})().catch(e=>{console.error(e);process.exit(1)});
