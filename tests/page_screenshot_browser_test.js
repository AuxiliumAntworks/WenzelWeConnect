'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const output = process.env.SCREENSHOT_TEST_OUTPUT || '/private/tmp/weconnect-screenshot-test';
fs.mkdirSync(output, {recursive:true});
const render = mode => execFileSync('php', [path.join(__dirname, 'support/page_screenshot_page.php'), mode], {encoding:'utf8'});
for (const mode of ['normal','superadmin','locked','revoked','anonymous','view-role']) {
  assert.ok(!render(mode).includes('data-page-screenshot'), 'No button/assets for '+mode);
}
assert.ok(render('sysadmin').includes('data-page-screenshot'), 'Active sysadmin needs no individual grant');
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const context = await browser.newContext({permissions:['clipboard-read','clipboard-write']});
    const errors=[];
    await context.route('**/*', route => {
      const u = new URL(route.request().url());
      if (u.pathname === '/fixture') return route.fulfill({contentType:'text/html', body:render(u.searchParams.get('mode') || 'sysadmin')});
      const file = path.join(root, 'public', u.pathname);
      if (fs.existsSync(file) && fs.statSync(file).isFile()) return route.fulfill({path:file});
      return route.fulfill({status:404,body:''});
    });
    const page = await context.newPage();
    page.on('pageerror', e => errors.push(e.message));
    for (const width of [1440,390]) {
      await page.setViewportSize({width,height:900});
      let baseline;
      if (fs.existsSync(path.join(root,'Layout.before.php'))) {
        await page.goto('https://screenshot.test/fixture?mode=baseline');
        baseline = await page.locator('header, #draft, #last-content').evaluateAll(els=>els.map(el=>{const r=el.getBoundingClientRect();return [r.x,r.y,r.width,r.height];}));
      }
      await page.goto('https://screenshot.test/fixture');
      await page.waitForFunction(()=>!!window.WenzelToast);
      assert.equal(await page.evaluate(()=>typeof html2canvas),'undefined','Renderer lazy loaded');
      if (baseline) assert.deepEqual(await page.locator('header, #draft, #last-content').evaluateAll(els=>els.map(el=>{const r=el.getBoundingClientRect();return [r.x,r.y,r.width,r.height];})),baseline,'Content positions unchanged');
      assert.equal(await page.locator('header .wc-page-header__back').count(),1,'Back action remains in header');
      assert.equal(await page.locator('.wc-page-header__back').getAttribute('href'),'/system');
      await page.locator('#draft').fill('Nicht gespeichert – langer Inhalt äöü');
      await page.locator('[data-page-screenshot]').scrollIntoViewIfNeeded();
      const size=await page.locator('[data-page-screenshot]').boundingBox();
      assert.ok(size.height>=44 && size.x>=0 && size.x+size.width<=width,'Accessible button without overflow');
      await page.screenshot({path:path.join(output,'footer-'+width+'.png')});
      const before=await page.evaluate(()=>({x:scrollX,y:scrollY,height:document.documentElement.scrollHeight,width:document.documentElement.scrollWidth}));
      const started=Date.now();
      await page.locator('[data-page-screenshot]').click();
      await page.waitForFunction(()=>!document.querySelector('[data-page-screenshot]').disabled,{},{timeout:30000});
      assert.match(await page.locator('[data-page-screenshot-status]').textContent(),/kopiert\./);
      const copied=await page.evaluate(async()=>{
        const item=(await navigator.clipboard.read())[0];
        const blob=await item.getType('image/png');
        const bitmap=await createImageBitmap(blob);
        const b64=await new Promise(resolve=>{const r=new FileReader();r.onload=()=>resolve(r.result.split(',')[1]);r.readAsDataURL(blob);});
        const crop=document.createElement('canvas');crop.width=bitmap.width;crop.height=Math.min(800,bitmap.height);
        crop.getContext('2d').drawImage(bitmap,0,0);
        return {width:bitmap.width,height:bitmap.height,b64,top:crop.toDataURL('image/png').split(',')[1]};
      });
      assert.ok(copied.height>900,'Includes content below viewport');
      assert.ok(Math.abs(copied.width/copied.height-before.width/before.height)<0.002,'Full document aspect ratio');
      assert.deepEqual(await page.evaluate(()=>({x:scrollX,y:scrollY})),{x:before.x,y:before.y},'Scroll unchanged');
      assert.equal(await page.locator('#draft').inputValue(),'Nicht gespeichert – langer Inhalt äöü');
      assert.equal(await page.locator('#password').inputValue(),'secret-never-visible');
      assert.equal(await page.locator('.html2canvas-container').count(),0,'Clone removed');
      fs.writeFileSync(path.join(output,'clipboard-'+width+'.png'),Buffer.from(copied.b64,'base64'));
      fs.writeFileSync(path.join(output,'clipboard-top-'+width+'.png'),Buffer.from(copied.top,'base64'));
      console.log(JSON.stringify({width,image:[copied.width,copied.height],elapsedMs:Date.now()-started}));
    }
    // Permission rejection and retry, with the same synchronous gesture API.
    await page.evaluate(()=>{
      window.originalWrite=navigator.clipboard.write.bind(navigator.clipboard);
      navigator.clipboard.write=()=>Promise.reject(new DOMException('Denied','NotAllowedError'));
    });
    await page.locator('[data-page-screenshot]').click();
    await page.waitForFunction(()=>!document.querySelector('[data-page-screenshot]').disabled);
    assert.match(await page.locator('[data-page-screenshot-status]').textContent(),/Zugriff auf die Zwischenablage/);
    await page.evaluate(()=>{navigator.clipboard.write=window.originalWrite;});
    await page.locator('[data-page-screenshot]').click();
    await page.waitForFunction(()=>document.querySelector('[data-page-screenshot-status]').textContent.includes('kopiert.'));
    // Image failures cannot be reported as successful copies.
    await page.reload();
    await page.route('**/html2canvas-pro-2.5.2.min.js*',r=>r.abort());
    await page.locator('[data-page-screenshot]').click();
    await page.waitForFunction(()=>!document.querySelector('[data-page-screenshot]').disabled);
    assert.match(await page.locator('[data-page-screenshot-status]').textContent(),/konnte nicht erstellt/);
    await page.evaluate(()=>{Object.defineProperty(window,'ClipboardItem',{value:undefined});});
    await page.locator('[data-page-screenshot]').click();
    assert.match(await page.locator('[data-page-screenshot-status]').textContent(),/keine Bilder/);
    assert.deepEqual(errors,[],'No uncaught browser errors');
    console.log('Screenshot permission, rendering, clipboard, layout and error tests passed.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
