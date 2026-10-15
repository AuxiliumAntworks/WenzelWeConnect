'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname,'..');
const qa = process.env.SERVICE_PARAMETER_QA_DIR || path.join(root,'tmp/collection-qa');
fs.mkdirSync(qa,{recursive:true});
const render = view => view === 'services' ? execFileSync('php',['-r',"$_GET['state']='filled'; require $argv[1];",path.join(__dirname,'support/offer_service_piece_goods_scope_page.php')],{encoding:'utf8'}) : execFileSync('php',[path.join(__dirname,'support/offer_service_collection_page.php'),view],{encoding:'utf8'});
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  for(const width of [1440,390]) {
   const page=await browser.newPage({viewport:{width,height:950}});
   const errors=[];page.on('pageerror',e=>errors.push(e.message));
   await page.route('**/*',route=>{
    const url=new URL(route.request().url()); assert.equal(url.hostname,'fixture.invalid');
    if(['/texts','/rows','/services'].includes(url.pathname))return route.fulfill({contentType:'text/html; charset=utf-8',body:render(url.pathname.slice(1))});
    const file=path.join(root,'public',url.pathname);
    return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
   });
   await page.goto('http://fixture.invalid/texts');
   assert.equal(await page.locator('.w-page-hero .wc-page-header__back').count(),1);
   for(const mode of ['percent_collection','absolute_collection']) {
    const label=page.locator('#parameter-'+mode+'-label'),text=page.locator('#parameter-'+mode+'-text');
    assert.match(await label.inputValue(),/des einzuhebenden Betrags/);
    const a=await label.boundingBox(),b=await text.boundingBox();
    if(width>800)assert.ok(Math.abs(a.y-b.y)<1&&Math.abs(a.height-b.height)<1,'Misaligned fields');
    else assert.ok(b.y>a.y,'Mobile fields not stacked');
   }
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Text settings overflow');
   await page.screenshot({path:path.join(qa,'texts-'+width+'.png'),fullPage:true});
   await page.goto('http://fixture.invalid/rows');
   for(const [i,mode] of ['percent_collection','absolute_collection'].entries()) {
    const row=page.locator('[data-service-row]').nth(i);
    const select=row.locator('select[name*=price_mode]');
    assert.equal(await select.inputValue(),mode);
    assert.match(await row.locator('[data-service-summary-price]').innerText(),/des einzuhebenden Betrags/);
    await row.locator('summary').click();
    await row.locator('input[name*=price_value]').fill('8.50');
    assert.equal(await row.locator('[data-service-summary-price]').innerText(),mode==='percent_collection'?'8,50 % des einzuhebenden Betrags, mind. € 15,00':'€ 8,50 des einzuhebenden Betrags');
    await row.locator('input[name*=price_value]').fill('');
    assert.equal(await row.locator('[data-service-summary-price]').innerText(),'kein Aufpreis');
    await row.locator('input[name*=price_value]').fill('0');
    assert.match(await row.locator('[data-service-summary-price]').innerText(),/0.*des einzuhebenden Betrags/);
    await row.locator('input[name*=price_value]').fill('8.50');
   }
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Offer form overflow');
   assert.equal(await page.locator('.w-page-hero .wc-page-header__back').count(),1);
   await page.screenshot({path:path.join(qa,'rows-'+width+'.png'),fullPage:true});
   await page.goto('http://fixture.invalid/services');
   for(const mode of ['percent_collection','absolute_collection']) {
    await page.locator('select[name=price_mode]').selectOption(mode);
    assert.equal(await page.locator('select[name=price_mode]').inputValue(),mode);
   }
   assert.match(await page.locator('body').innerText(),/Nur bei.*% des einzuhebenden Betrags/);
   assert.equal(await page.locator('.w-page-hero .wc-page-header__back').count(),1);
   await page.screenshot({path:path.join(qa,'services-'+width+'.png'),fullPage:true});
   assert.deepEqual(errors,[]);
   await page.close();
  }
  console.log('Collection parameters: desktop/mobile choices, previews, empty/zero values, field alignment and overflow passed');
 } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1;});
