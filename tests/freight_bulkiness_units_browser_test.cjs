'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname,'..');
(async () => {
 const browser = await chromium.launch({headless:true,channel:'chrome'});
 const out = process.env.BULKINESS_UNITS_VISUAL_DIR;
 if (out) fs.mkdirSync(out,{recursive:true});
 try {
  const page = await browser.newPage();
  const errors=[];page.on('pageerror', e=>errors.push(e.message));
  await page.route('**/*',route=>{
   const url=new URL(route.request().url());
   let script=null,arg=url.searchParams.get('state')||'new';
   if(url.pathname==='/settings') script='freight_bulkiness_units_page.php';
   if(url.pathname==='/matrix') {script='offer_freight_bulkiness_page.php';arg=url.searchParams.get('state')||'filled';}
   if(url.pathname==='/navigation') {script='settings_scope_page.php';arg='settings_active=1';}
   if(script) {
    const html=execFileSync('php',[path.join(__dirname,'support',script),arg],{encoding:'utf8'});
    assert.ok(!/Fatal error|Warning:/.test(html));
    return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
   }
   const file=path.join(root,'public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  const shot=async(name)=>out&&page.screenshot({path:path.join(out,name+'.png'),fullPage:true});
  for(const width of [1440,800,390,320]) {
   await page.setViewportSize({width,height:1000});
   for(const state of ['new','edit','error']) {
    await page.goto('http://units.test/settings?state='+state);
    assert.equal(await page.locator('h1').count(),1);
    assert.equal(await page.locator('header .wc-page-header__back').count(),1);
    assert.equal(await page.locator('header [data-settings-back]').count(),1);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    assert.match(await page.locator('script[src*="bulkiness-units.js"]').getAttribute('src'),/\?v=[a-f0-9]{64}$/);
    const field=page.locator('#bulkiness-unit-name');
    if(state==='error') {
     assert.equal(await field.evaluate(e=>document.activeElement===e),true);
     assert.equal(await field.getAttribute('aria-invalid'),'true');
    }
    await shot(`settings-${state}-${width}`);
    if(state==='new') {
     await page.getByRole('button',{name:'Einheit hinzufügen'}).click();
     assert.equal(await field.getAttribute('aria-invalid'),'true');
     assert.equal(await field.evaluate(e=>document.activeElement===e),true);
     assert.equal(await page.locator('[data-unit-error]').isVisible(),true);
     await shot(`settings-required-${width}`);
     await field.fill('Europalette');
     assert.equal(await field.getAttribute('aria-invalid'),null);
     assert.equal(await page.locator('[data-unit-error]').isVisible(),false);
    }
   }
   await page.goto('http://units.test/matrix?state=before-filled');
   const unrelated=f=>[...new FormData(f)].filter(([name])=>name!=='_csrf'&&!name.startsWith('bulkiness_rows'));
   const original=await page.locator('#customerMatrixForm').evaluate(unrelated);
   await shot(`matrix-before-${width}`);
   await page.goto('http://units.test/matrix?state=filled');
   assert.deepEqual(await page.locator('#customerMatrixForm').evaluate(unrelated),original,'Unrelated matrix form values changed');
   assert.equal(await page.locator('header .wc-page-header__back').count(),1);
   const section=page.locator('[data-freight-bulkiness]');
   assert.equal(await section.locator('select').count(),0);
   assert.equal(await section.locator('[data-bulkiness-row] input').first().inputValue(),'1.750 kg je ldm');
   assert.equal(await section.locator('[data-bulkiness-row] input').nth(1).inputValue(),'333,5 kg je cbm');
   assert.match(await page.locator('script[src*="offer-freight-bulkiness.js"]').getAttribute('src'),/\?v=[a-f0-9]{64}$/);
   await shot(`matrix-after-${width}`);
   await page.goto('http://units.test/matrix?state=text');
   assert.equal(await section.locator('[data-bulkiness-row] input').first().inputValue(),'bis 1.750 kg / Stellplatz – nach Vereinbarung');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   const inputRect=await section.locator('[data-bulkiness-row] input').first().boundingBox();
   const removeRect=await section.locator('[data-bulkiness-remove]').first().boundingBox();
   assert.equal(inputRect.y,removeRect.y);assert.equal(inputRect.height,removeRect.height);
   await shot(`matrix-text-${width}`);
   await section.getByRole('button',{name:'Zeile hinzufügen'}).click();
   const empty=section.locator('[data-bulkiness-row]').last();
   await page.locator('#customerMatrixForm').evaluate(f=>f.reportValidity());
   assert.equal(await empty.locator('input').getAttribute('aria-invalid'),'true');
   assert.equal(await empty.locator('input').evaluate(e=>document.activeElement===e),true);
   await shot(`matrix-required-${width}`);
   await empty.locator('input').fill('   ');
   assert.equal(await empty.locator('input').getAttribute('aria-invalid'),'true');
   await empty.locator('input').fill('nach Vereinbarung');
   assert.equal(await empty.locator('[aria-invalid="true"]').count(),0);
   assert.equal(await empty.locator('input').evaluate(e=>e.checkValidity()),true);
   assert.equal(await empty.locator('input').getAttribute('aria-describedby'),await empty.locator('[data-bulkiness-field-error]').getAttribute('id'));
   await empty.locator('[data-bulkiness-remove]').click();
   assert.equal(await section.locator('[data-bulkiness-row]').count(),2);
   await page.goto('http://units.test/matrix?state=error');
   assert.equal(await section.locator('input[aria-invalid="true"]').first().evaluate(e=>document.activeElement===e),true);
   await section.locator('[data-bulkiness-row] input').first().fill('korrigierter Text');
   assert.equal(await section.locator('[aria-invalid="true"]').count(),0);
   await shot(`matrix-corrected-${width}`);
   await page.goto('http://units.test/matrix?state=empty');
   assert.equal(await section.locator('[data-bulkiness-row]').count(),0);
   await shot(`matrix-empty-${width}`);
   await page.goto('http://units.test/navigation');
   const href='/system/settings/bulkiness-units';
   assert.equal(await page.locator(`a[href="${href}"]:not(.w-submenu-new-tab)`).count(),3,'Overview, desktop and mobile entries missing');
   await shot(`navigation-${width}`);
  }
  assert.deepEqual(errors,[]);
  console.log('Units browser passed: 1440/800/390/320, create/edit/error, required focus/clear, header back once, long names, shared row links, asset version, unchanged unrelated matrix payload, historical numeric text, free text, dynamic add/remove, three navigation surfaces.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
