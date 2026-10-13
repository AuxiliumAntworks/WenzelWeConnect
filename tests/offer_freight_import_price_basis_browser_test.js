const assert=require('node:assert/strict');
const fs=require('node:fs');const path=require('node:path');const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,channel:'chrome'});
 try {
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/preview'){
 const html=execFileSync('php',[path.join(__dirname,'support/offer_freight_import_price_basis_page.php'),u.searchParams.get('version')||'after',u.searchParams.get('state')||'',u.searchParams.get('basis')||''],{encoding:'utf8'});
 assert.ok(!/Warning:|Fatal error/.test(html));return route.fulfill({contentType:'text/html; charset=utf-8',body:html});}
 const f=path.join(__dirname,'../public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.abort();});
 const fields=()=>page.locator('#freight-excel-import form').evaluate(f=>[...new FormData(f)].filter(([key])=>!['_csrf','matrix_import_price_basis'].includes(key)));
 const out=process.env.OFFER_IMPORT_VISUAL_DIR;if(out)fs.mkdirSync(out,{recursive:true});
 for(const width of [1440,390])for(const state of ['', 'filled']){
  await page.setViewportSize({width,height:1000});let before;
  if(process.env.OFFER_IMPORT_BASELINE_ROOT){
   await page.goto('http://offer.test/preview?version=before&state='+state);before=await fields();
   assert.equal(await page.locator('[name=matrix_import_price_basis]').count(),1);
   if(out)await page.screenshot({path:path.join(out,`before-${width}-${state||'empty'}.png`),fullPage:true});
  }
  for(const basis of ['', 'FP','VP','PP','GW']){
   await page.goto('http://offer.test/preview?state='+state+'&basis='+basis);
   if(before)assert.deepEqual(await fields(),before,'Existing form values changed');
   const select=page.getByLabel('Preisbasis der Importdaten');assert.equal(await select.inputValue(),basis);
   assert.equal(await select.evaluate(e=>e.checkValidity()),basis!=='');
   assert.deepEqual(await select.locator('option').allTextContents(),['Bitte auswählen','Palettenpreise','Sendungspreise','Paketpreise','Gewichtsabhängige Frachtmatrix']);
   const type=page.getByLabel('Frachtart'),a=await type.boundingBox(),b=await select.boundingBox();
   if(width>800){assert.ok(Math.abs(a.y-b.y)<1&&Math.abs(a.height-b.height)<1,'Desktop fields misaligned');assert.ok(b.x>a.x+a.width,'Fields not in two columns');}
   else{assert.ok(b.y>a.y+a.height,'Mobile fields not stacked');assert.ok(Math.abs(a.x-b.x)<1&&Math.abs(a.width-b.width)<1);}
   await select.selectOption(basis==='FP'?'VP':'FP');assert.equal(await select.inputValue(),basis==='FP'?'VP':'FP');await select.selectOption(basis);
   assert.equal(await page.getByText('Zurück zum Angebot',{exact:true}).count(),1);
   const back=page.locator('header .wc-page-header__back');assert.equal(await back.getAttribute('href'),'/system/offers/show?id=1');await back.click({trial:true});
   assert.equal(await page.locator('[name=excel_matrix_data]').count(),1);
   assert.match(await page.locator('form').getAttribute('onsubmit'),/confirm/);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Page overflow');
   if(out)await page.screenshot({path:path.join(out,`after-${width}-${state||'empty'}-${basis||'none'}.png`),fullPage:true});
  }
 }
 assert.deepEqual(errors,[]);console.log('Offer import desktop/mobile: aligned fields, required selection, FP/VP, error draft, preserved fields/actions and header back passed');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
