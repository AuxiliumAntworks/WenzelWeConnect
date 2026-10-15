const assert = require('node:assert/strict');
const fs = require('node:fs'), path = require('node:path'), {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true, channel:'chrome'});
 const out = process.env.BASIS_VISUAL_DIR;
 const data = {freight_matrix_basis_country_code:'AT', freight_matrix_basis_zone_model_id:'5', freight_matrix_basis_pallet_type_code:'EUP', freight_matrix_basis_pallet_length_cm:'115', freight_matrix_basis_pallet_width_cm:'75', freight_matrix_basis_pallet_height_cm:'200', freight_matrix_basis_weight_from:'', freight_matrix_basis_weight_to:'600', freight_matrix_basis_country_scope:'AT 8101 Gratkorn'};
 try {
  const page = await browser.newPage(); const errors=[]; page.on('pageerror', e=>errors.push(e.message));
  await page.route('**/*', route=>{
   const url=new URL(route.request().url());
   if(url.pathname==='/preview') {
    const env={...process.env, BASIS_VIEW_ROOT:url.searchParams.has('before') ? process.env.BASIS_BASELINE_ROOT : ''};
    const body=execFileSync('php',[path.join(__dirname,'support/offer_freight_basis_page.php'),'stored'],{encoding:'utf8',input:JSON.stringify(data),env});
    assert.ok(!/Warning:|Fatal error/.test(body));
    return route.fulfill({contentType:'text/html; charset=utf-8',body});
   }
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const f=n=>page.locator('[name="matrix_basis_'+n+'"]');
  for(const width of [1440,800,390]) {
   await page.setViewportSize({width,height:1100});
   if(process.env.BASIS_BASELINE_ROOT) {
    await page.goto('http://scope.test/preview?before=1');
    if(out) await page.locator('#customer-matrix-basis').screenshot({path:path.join(out,`scope-before-${width}.png`)});
   }
   await page.goto('http://scope.test/preview');
   assert.equal(await f('pallet_length_cm').inputValue(),'115','Opening must preserve offer dimensions');
   assert.equal(await f('country_scope').inputValue(),'Österreich · 115 × 75 × 200 cm · bis 600 kg · Europalette (EUP)');
   assert.equal(await f('zone_model_id').getAttribute('type'),'hidden');
   assert.equal(await f('zone_model_id').inputValue(),'5');
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   const a=await f('weight_from').boundingBox(), b=await f('weight_to').boundingBox();
   if(width>=800) {assert.ok(Math.abs(a.y-b.y)<1,'Weight pair must align');assert.equal(a.height,b.height);}
   else assert.ok(b.y>a.y,'Mobile weights stack');
   await f('pallet_type_code').selectOption('IBC');
   assert.equal(await f('pallet_length_cm').inputValue(),'115','Unit without stored dimensions preserves values');
   await f('pallet_type_code').selectOption('EUP');
   assert.equal(await f('pallet_length_cm').inputValue(),'120');
   assert.equal(await f('pallet_width_cm').inputValue(),'80');
   assert.equal(await f('pallet_height_cm').inputValue(),'200');
   await f('weight_from').fill('25.50');
   assert.equal(await f('country_scope').inputValue(),'Österreich · 120 × 80 × 200 cm · 25,5–600 kg · Europalette (EUP)');
   await f('country_code').selectOption('DE',{force:true});
   assert.ok((await f('country_scope').inputValue()).startsWith('Deutschland · '));
   const payload=await page.locator('#customerMatrixForm').evaluate(form=>Object.fromEntries(new FormData(form)));
   assert.equal(payload.matrix_basis_scope_mode,'composed_v1');
   assert.equal(payload.matrix_basis_pallet_length_cm,'120');
   assert.equal(payload.matrix_basis_pallet_type_name,'Europalette');
   if(out) await page.locator('#customer-matrix-basis').screenshot({path:path.join(out,`scope-after-${width}.png`)});
   await f('pallet_type_code').selectOption('LONG');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   if(out) await page.locator('#customer-matrix-basis').screenshot({path:path.join(out,`scope-long-${width}.png`)});
   await f('pallet_type_code').selectOption('');
   for(const n of ['pallet_length_cm','pallet_width_cm','pallet_height_cm','weight_from','weight_to']) await f(n).fill('');
   assert.equal(await f('country_scope').inputValue(),'Deutschland');
   await f('pallet_width_cm').fill('80');
   assert.equal(await f('country_scope').inputValue(),'Deutschland · Breite 80 cm');
   assert.equal(await page.locator('#matrix_basis_country_scope_display').textContent(),'Deutschland · Breite 80 cm');
   if(out) await page.locator('#customer-matrix-basis').screenshot({path:path.join(out,`scope-empty-${width}.png`)});
  }
  assert.deepEqual(errors,[]);
  console.log('Scope browser: dimensions, country, bounds, empty/partial/long values, hidden zone, form payload, header and aligned responsive grid passed (1440/800/390).');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
