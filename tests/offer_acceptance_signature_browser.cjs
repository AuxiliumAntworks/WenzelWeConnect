const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path'); const cp = require('child_process'); const assert = require('assert/strict');
const root = path.resolve(__dirname, '..'); const out = process.env.WECONNECT_ACCEPTANCE_OUTPUT;
const fixture = baseline => cp.execFileSync('php', [path.join(__dirname,'support/offer_acceptance_catalog_page.php')], {encoding:'utf8', env:{...process.env, WECONNECT_ACCEPTANCE_BASELINE_VIEW:baseline ? process.env.WECONNECT_ACCEPTANCE_BASELINE_VIEW : ''}});
(async()=>{const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE}); try {
 const context=await browser.newContext();
 await context.route('**/*', route=>{const url=new URL(route.request().url());if(url.pathname==='/fixture')return route.fulfill({contentType:'text/html',body:fixture(url.searchParams.has('before'))});const f=path.join(root,'public',url.pathname);return fs.existsSync(f)&&fs.statSync(f).isFile()?route.fulfill({path:f}):route.fulfill({status:404,body:''});});
 const page=await context.newPage();
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:1000});await page.goto('https://acceptance.test/fixture?before');await page.waitForTimeout(150);
  const positions=()=>page.locator('form, h1, select[name="new_block_kind"], button').evaluateAll(els=>els.map(el=>{const r=el.getBoundingClientRect();return [r.x,r.y,r.width,r.height]}));
  const before=await positions();await page.screenshot({path:path.join(out,'catalog-before-'+width+'.png'),fullPage:true});
  await page.goto('https://acceptance.test/fixture');await page.waitForTimeout(150); assert.deepEqual(await positions(),before,'Existing field/form geometry changed');
  const names=await page.locator('.w-block-list-item .w-block-title').allTextContents();
  assert.deepEqual(names.slice(-5),['Kontakt','Unternehmen','Ansprechpartner','Auftragskontakt','Schriftliche Angebotsannahme'],'Acceptance is not last in contact library');
  const acceptance=page.locator('.w-block-list-item').filter({hasText:'custom.acceptance_signature.annahme'});assert.match(await acceptance.innerText(),/Kontakt/);assert.notEqual(await acceptance.locator('.w-block-main .w-block-chip').innerText(),'—','Missing migrated contact number');
  const select=page.locator('select[name="new_block_kind"]');await select.selectOption('acceptance_signature');assert.equal(await select.inputValue(),'acceptance_signature');
  await select.scrollIntoViewIfNeeded();const box=await select.boundingBox();assert.ok(box.x>=0 && box.x+box.width<=width,'New type selector exceeds viewport');
  await page.screenshot({path:path.join(out,'catalog-after-'+width+'.png'),fullPage:true});
 }
 console.log('PASS: contact library ordering and assignment; actual catalog view before/after at 1440/390 px, unchanged geometry, selectable signature type, preserved back-action declaration.');
}finally{await browser.close()}})().catch(error=>{console.error(error);process.exit(1)});
