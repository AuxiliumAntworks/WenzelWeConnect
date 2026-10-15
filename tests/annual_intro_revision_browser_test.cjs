'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
 const browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage({viewport:{width:1440,height:1000}});
  const submitted=[];
  await page.route('**/*', route => {
   const req=route.request(), url=new URL(req.url());
   if(req.method()==='POST') {
    submitted.push(req.postData());
    return route.fulfill({contentType:'application/json',body:JSON.stringify({ok:true,message:'Gespeichert.',form:{context:'next',signature:'next'}})});
   }
   if(url.pathname==='/fixture')return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/annual_intro_revision_page.php')],{env:{...process.env,QUERY_STRING:url.search.slice(1)}})});
   const asset=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(asset)&&fs.statSync(asset).isFile()?route.fulfill({path:asset}):route.abort();
  });
  await page.goto('http://layout.test/fixture');
  assert.equal(await page.locator('.wc-page-header__back').count(),1);
  for(const width of [1440,390]) {
   await page.setViewportSize({width,height:1000});
   for(const [id,expected] of [[11,'Jahrestext'],[12,'Tagestext']]) {
    await page.locator(`[data-pdf-tab="${id}"]`).click();
    const panel=page.locator(`#block-pdf-panel-${id}`);
    assert.equal(await panel.isVisible(),true);
    const control=panel.locator('[name="intro[contact_layout]"]');
    assert.equal(await control.count(),id===11?1:0);
    for(const [key,value] of Object.entries({title_display:'hide',sales_contact_display:'hide',text_divider:'line'})) {
     const field=panel.locator(`[name="intro[${key}]"]`);
     assert.equal(await field.count(),id===11?1:0);
     if(id===11) assert.equal(await field.inputValue(),value);
    }
    if(id===11) {
     assert.equal(await control.inputValue(),'grouped');
     const title=await panel.locator('[name="intro[title_display]"]').boundingBox(), sales=await panel.locator('[name="intro[sales_contact_display]"]').boundingBox();
     if(width===1440) assert.ok(Math.abs(title.y-sales.y)<1 && Math.abs(title.height-sales.height)<1,'Revision fields misaligned');
     const a=await control.boundingBox(),b=await panel.locator('[name="intro[contact_link_color]"]').boundingBox();
     if(width===1440) assert.ok(Math.abs(a.y-b.y)<1 && Math.abs(a.height-b.height)<1,'Contact setting field alignment');
    }
    assert.match(await panel.locator('textarea[name="intro_content"]').inputValue(),new RegExp(expected));
    await panel.locator('.w-editorjs-holder').waitFor({state:'visible'});
    assert.equal(await panel.locator('.w-editor-variable-toolbar').count(),1,'Variable selector missing');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`${width}: horizontal overflow`);
    await page.screenshot({path:`/private/tmp/weconnect-annual-intro-divider-20261014/evidence/settings-${width}-${id}.png`,fullPage:true,animations:'disabled'});
   }
  }
  await page.locator('[data-pdf-tab="12"]').click();
  await page.locator('#block-pdf-panel-12 button[type=submit]').click();
  await page.locator('#block-pdf-panel-12 [data-pdf-template-status]').waitFor({state:'visible'});
  assert.equal(submitted.length,1,'Form submitted more than once');
  assert.match(submitted[0],/name="intro_content"[\s\S]*Tagestext/);
  assert.doesNotMatch(submitted[0],/Jahrestext/);
  assert.equal(await page.locator('#block-pdf-panel-12 [name=context]').inputValue(),'next');
  await page.locator('[data-pdf-tab="11"]').click();
  await page.locator('#block-pdf-panel-11 [name="intro[contact_layout]"]').selectOption('inline');
  await page.locator('#block-pdf-panel-11 button[type=submit]').click();
  await page.locator('#block-pdf-panel-11 [data-pdf-template-status]').waitFor({state:'visible'});
  assert.equal(submitted.length,2);
  assert.match(submitted[1],/name="intro\[contact_layout\]"[\s\S]*inline/);
  assert.match(submitted[1],/name="intro\[contact_link_color\]"[\s\S]*#477e8e/);
  assert.match(submitted[1],/name="intro\[title_display\]"[\s\S]*hide/);
  assert.match(submitted[1],/name="intro\[sales_contact_display\]"[\s\S]*hide/);
  assert.match(submitted[1],/name="intro\[text_divider\]"[\s\S]*line/);
  console.log('PASS: annual/daily editor contents, variable picker, header return, desktop/mobile layout, single AJAX save.');
 } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
