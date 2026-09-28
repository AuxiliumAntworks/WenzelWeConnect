'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage({reducedMotion:'reduce',viewport:{width:2800,height:1000}});
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', route => {
   const url = new URL(route.request().url());
   if (url.pathname.startsWith('/assets/')) return route.fulfill({path:path.join(__dirname, '../public', url.pathname)});
   return route.fulfill({contentType:'text/html',body:`<!doctype html><html><head><link rel="stylesheet" href="/assets/admin/offer-pane.css"><style>:root{--wc-page-content-width:1280px}body{margin:0}main{width:1280px;padding:40px}</style></head><body><main class="w-container"><header class="wc-page-header"><h1>Details</h1></header><a id="detail" href="/system/offers/block-edit/?offer_id=562&id=8056">Bearbeiten</a></main><script src="/assets/admin/offer-pane.js"></script></body></html>`});
  });
  const overview = 'http://pane.test/system/offers/show?id=562';
  for (const href of [
   '/system/offers/block-edit/?offer_id=562&id=8056',
   '/system/offers/block-edit?offer_id=562&id=8038&confirm_sent_block_edit=1#details',
   '/system/offers/freight?offer_id=577&block_instance_id=8226',
   '/system/offers/freight/?offer_id=562&block_instance_id=8056&tenant=5&saved=1#customer-matrix',
   '/system/customers/show/?id=1',
   '/system/customer-contact/edit/?customer_id=2&id=1'
  ]) {
   for (const activation of ['click','Enter']) {
    await page.goto(overview);
    await page.locator('#detail').evaluate((el, href)=>el.href=href, href);
    if (activation === 'click') await page.locator('#detail').click();
    else { await page.locator('#detail').focus(); await page.keyboard.press('Enter'); }
    await page.frameLocator('iframe').locator('h1').waitFor();
    assert.equal(page.url(), overview, 'Overview remains in the main document');
    assert.equal(await page.locator('iframe').getAttribute('src'), 'http://pane.test'+href);
    assert.equal(await page.locator('[data-offer-pane]').getAttribute('data-layout'),'split');
    const box = await page.locator('[data-offer-pane]').boundingBox();
    assert.equal(box.x,1360);
    await page.reload();
    await page.frameLocator('iframe').locator('h1').waitFor();
    assert.equal(await page.locator('iframe').getAttribute('src'), 'http://pane.test'+href);
    await page.frameLocator('iframe').locator('[data-offer-pane-close]').click();
    assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
   }
  }
  for (const href of [
   '/system/offers/block-edit/?id=8056',
   '/system/offers/block-edit/?offer_id=562&id=0',
   '/system/offers/freight?offer_id=577',
   '/system/offers/freight?offer_id=577&block_instance_id=0',
   '/system/offers/freight-template?offer_id=577&block_instance_id=8226',
   '/system/offers/remove-block?offer_id=562&id=8056',
   '/system/customer-contact/edit/?id=1',
   'http://other.test/system/offers/block-edit/?offer_id=562&id=8056'
  ]) {
   await page.goto(overview);
   const intercepted = await page.locator('#detail').evaluate((el, href) => {
    el.href=href;
    let intercepted;
    document.addEventListener('click', e=>{intercepted=e.defaultPrevented;e.preventDefault();}, {once:true});
    const event=new MouseEvent('click',{bubbles:true,cancelable:true});
    el.dispatchEvent(event);
    return intercepted === undefined && event.defaultPrevented;
   },href);
   assert.equal(intercepted,false,'Invalid and action URLs keep ordinary navigation: '+href);
   assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
  }
  for (const editor of [
   '/system/offers/block-edit/?offer_id=577&id=8226',
   '/system/offers/freight?offer_id=577&block_instance_id=8226&tenant=5&workspace=test#customer-matrix'
  ]) {
   await page.goto('http://pane.test'+editor);
   await page.waitForURL('**/system/offers/show?**');
   await page.frameLocator('iframe').locator('h1').waitFor();
   assert.equal(new URL(page.url()).searchParams.get('id'),'577');
   assert.equal(await page.locator('iframe').getAttribute('src'),'http://pane.test'+editor);
   if (editor.includes('tenant=')) assert.equal(new URL(page.url()).searchParams.get('tenant'),'5');
   await page.reload();
   await page.frameLocator('iframe').locator('h1').waitFor();
   assert.equal(await page.locator('iframe').getAttribute('src'),'http://pane.test'+editor);
   const standalone = await page.frameLocator('iframe').locator('[data-offer-pane-full]').getAttribute('href');
   await page.goto(standalone);
   assert.equal(page.url(),standalone,'Explicit full-page opening stays standalone');
   assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
  }
  await page.goto(overview);
  await page.evaluate(()=>Storage.prototype.setItem=()=>{throw new Error('Storage disabled');});
  // Apply blocked storage before scripts on the next document.
  await page.addInitScript(()=>Storage.prototype.setItem=()=>{throw new Error('Storage disabled');});
  const direct = 'http://pane.test/system/offers/freight?offer_id=577&block_instance_id=8226';
  await page.goto(direct);
  assert.equal(page.url(),direct,'Without storage direct editors remain usable');
  await page.setViewportSize({width:1920,height:1000});
  await page.goto(overview);
  await page.locator('#detail').click();
  await page.waitForURL('**/block-edit/?offer_id=562&id=8056');
  assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
  await page.goto(direct);
  assert.equal(page.url(),direct,'Narrow direct opening stays standalone');
  assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
  assert.deepEqual(errors,[]);
  console.log('Block detail pane: mouse, keyboard, right positioning, reload, URL validation and narrow navigation passed.');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
