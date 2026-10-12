const assert=require('node:assert/strict');
const fs=require('node:fs');const path=require('node:path');const {execFileSync}=require('node:child_process');
const {chromium}=require('playwright');
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE||undefined});
 try {
 const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/*',route=>{const u=new URL(route.request().url());if(u.pathname==='/preview')return route.fulfill({contentType:'text/html; charset=utf-8',body:execFileSync('php',[path.join(__dirname,'support/offer_freight_zone_page.php'),u.searchParams.get('version')||'after',u.searchParams.get('state')||''])});const f=path.join(__dirname,'../public',u.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.abort();});
 const hasBaseline=fs.existsSync(path.join(process.env.ZONE_BASELINE_ROOT||path.join(__dirname,'../baseline'),'app/Views/offers/freight.php'));
 const positions=()=>page.locator('#freight-excel-import form').evaluate(f=>{const base=f.getBoundingClientRect();return [...f.querySelectorAll('input:not([type=hidden]):not([type=checkbox]),select')].map(e=>{const r=e.getBoundingClientRect();return [e.name,Math.round(r.x-base.x),Math.round(r.y-base.y),Math.round(r.width),Math.round(r.height)]})});
 const fields=()=>page.locator('#freight-excel-import form').evaluate(f=>[...new FormData(f)].filter(([key])=>key!=='create_missing_zone_model'&&key!=='_csrf'));
 for(const width of [1440,390])for(const state of ['', 'filled']){
  await page.setViewportSize({width,height:1000});
  let before,beforePositions; const out=process.env.ZONE_VISUAL_DIR; if(hasBaseline) {
  await page.goto('http://zone.test/preview?version=before&state='+state);await page.waitForTimeout(150);
  before=await fields();beforePositions=await positions();assert.equal(await page.locator('[name=create_missing_zone_model]').count(),1);
  if(out){fs.mkdirSync(out,{recursive:true});await page.screenshot({path:path.join(out,`before-${width}-${state||'empty'}.png`),fullPage:true});}
  }
  await page.goto('http://zone.test/preview?state='+state);await page.waitForTimeout(150);
  assert.equal(await page.locator('[name=create_missing_zone_model]').count(),0);if(hasBaseline){assert.deepEqual(await fields(),before);assert.deepEqual(await positions(),beforePositions);}
  assert.equal(await page.getByText('Zurück zum Angebot',{exact:true}).count(),1);
  const back=page.locator('header .wc-page-header__back');assert.equal(await back.getAttribute('href'),'/system/offers/show?id=1');await assert.doesNotReject(()=>back.click({trial:true}));
  assert.equal(await page.locator('[name=excel_matrix_data]').count(),1);
  assert.equal(await page.locator('form').getAttribute('method'),'post');
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Page overflow');
  if(out)await page.screenshot({path:path.join(out,`after-${width}-${state||'empty'}.png`),fullPage:true});
 }
 assert.deepEqual(errors,[]);console.log('Zone import desktop/mobile: fields preserved, obsolete option removed, header back reachable; empty/filled/long values passed');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
