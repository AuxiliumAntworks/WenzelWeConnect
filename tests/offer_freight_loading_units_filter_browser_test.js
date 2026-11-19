// Nutzerauftrag 12.11.2026: Lademittelauswahl unter „Frachtkosten erfassen“ alphabetisch und mit Filterfeld.
// Ausführung: node tests/offer_freight_loading_units_filter_browser_test.js
// Optional: PLAYWRIGHT_CHROMIUM_EXECUTABLE, FILTER_VISUAL_DIR (Screenshots).
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),{execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const executablePath=process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined;
 const browser=await chromium.launch(executablePath?{headless:true,executablePath}:{headless:true,channel:'chrome'});
 const out=process.env.FILTER_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 try{
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/preview'){
    const body=execFileSync('php',[path.join(__dirname,'support/offer_freight_basis_page.php'),'stored'],{encoding:'utf8',input:'{}'});
    assert.ok(!/Warning:|Fatal error/.test(body));return route.fulfill({contentType:'text/html; charset=utf-8',body});
   }
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for(const width of [1440,390]){
   await page.setViewportSize({width,height:1000});
   await page.goto('http://basis.test/preview');
   const picker=page.locator('[data-freight-loading-units]');
   const names=await picker.locator('.wc-tag-picker__option-name').allTextContents();
   assert.ok(names.length>=4,'Testkatalog enthält mehrere Lademittel');
   const sorted=[...names].sort((a,b)=>a.trim().localeCompare(b.trim(),'de',{numeric:true,sensitivity:'accent'}));
   assert.deepEqual(names,sorted,'Lademittel alphabetisch nach sichtbarer Bezeichnung');
   const hidden=await page.locator('#matrix_basis_pallet_type_code option').evaluateAll(o=>o.slice(1).map(x=>x.textContent.trim()));
   assert.deepEqual(hidden,names,'verstecktes Select in gleicher Reihenfolge');
   const before={code:await page.locator('[name=matrix_basis_pallet_type_code]').inputValue(),checked:await picker.locator('input[type=checkbox]:checked').evaluateAll(i=>i.map(x=>x.value)),scope:await page.locator('[name=matrix_basis_country_scope]').inputValue()};
   await picker.locator('summary').click();
   const filter=picker.locator('[data-loading-filter]');
   assert.ok(await filter.isVisible(),'Filterfeld sichtbar');
   if(width===1440)await page.waitForFunction(()=>document.activeElement===document.querySelector('[data-loading-filter]'),null,{timeout:2000});
   await filter.fill('europ');
   assert.deepEqual(await picker.locator('.wc-tag-picker__option:visible .wc-tag-picker__option-name').allTextContents(),names.filter(n=>/europ/i.test(n)));
   assert.ok(await picker.locator('[data-loading-filter-empty]').isHidden());
   if(out)await page.screenshot({path:path.join(out,`filter-treffer-${width}.png`),fullPage:false});
   await filter.fill('EUP');
   assert.ok(await picker.locator('.wc-tag-picker__option:visible').count()>=1,'Suche auch über Kürzel/Code');
   await filter.fill('xyz-unbekannt');
   assert.equal(await picker.locator('.wc-tag-picker__option:visible').count(),0);
   assert.ok(await picker.locator('[data-loading-filter-empty]').isVisible(),'Hinweis bei keinem Treffer');
   if(out)await page.screenshot({path:path.join(out,`filter-leer-${width}.png`),fullPage:false});
   await filter.press('Enter');
   assert.equal(page.url(),'http://basis.test/preview','Enter im Filter sendet nicht ab');
   await filter.fill('');
   assert.equal(await picker.locator('.wc-tag-picker__option:visible').count(),names.length);
   // Filtern ändert weder Auswahl noch Geltungsbereich.
   await filter.fill('lang');await filter.dispatchEvent('change');
   assert.equal(await page.locator('[name=matrix_basis_pallet_type_code]').inputValue(),before.code);
   assert.deepEqual(await picker.locator('input[type=checkbox]:checked').evaluateAll(i=>i.map(x=>x.value)),before.checked);
   assert.equal(await page.locator('[name=matrix_basis_country_scope]').inputValue(),before.scope);
   assert.equal(await filter.getAttribute('name'),null,'Filterfeld wird nicht mitgesendet');
   // Auswahl über gefilterte Liste funktioniert weiter.
   await filter.fill('europ');
   await picker.locator('.wc-tag-picker__option:visible input[type=checkbox]').first().check();
   assert.equal(await page.locator('[name=matrix_basis_pallet_type_code]').inputValue(),'EUP');
   assert.match(await page.locator('[name=matrix_basis_country_scope]').inputValue(),/Europalette/);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'kein horizontaler Überlauf');
   // Schließen setzt den Filter zurück.
   await page.mouse.click(5,5);
   assert.equal(await picker.evaluate(d=>d.open),false);
   await page.waitForFunction(()=>document.querySelector('[data-loading-filter]').value==='',null,{timeout:2000});
   assert.equal(await picker.locator('.wc-tag-picker__option[hidden]').count(),0);
   await picker.locator('summary').click();
   if(out)await page.screenshot({path:path.join(out,`liste-${width}.png`),fullPage:false});
  }
  assert.deepEqual(errors,[]);
  console.log('PASS loading units picker: alphabetical order, filter field (label/code, no match hint, no submit, no value change, reset on close), desktop+mobile');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
