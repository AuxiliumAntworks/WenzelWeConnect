'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const view = fs.readFileSync(path.join(__dirname, '../app/Views/offers/block-edit.php'), 'utf8');
assert.match(view, /page_back_action\('\/system\/offers\/show\?id='/);
assert.match(view, /'data-offer-overview-back' => true/);
const editor = '/system/offers/block-edit/?offer_id=562&id=8038&detail_full=1';
const overview = '/system/offers/show?id=562';
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', route => {
   const url = new URL(route.request().url());
   if (url.pathname.startsWith('/assets/')) return route.fulfill({path:path.join(__dirname, '../public', url.pathname)});
   const isEditor = url.pathname.includes('block-edit');
   return route.fulfill({contentType:'text/html', body:`<!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/admin/offer-pane.css"><style>:root{--wc-page-content-width:1280px;--wc-page-gutter:40px}body{margin:0}main.w-container{width:1280px;padding:40px;box-sizing:content-box}</style></head><body><main class="w-container"><header class="wc-page-header"><h1>${isEditor?'Baustein':'Übersicht'}</h1>${isEditor?`<a data-offer-overview-back href="${overview}">Zurück zur Übersicht</a>`:""}</header>${isEditor?`<form><input value="Gespeichert"></form>`:'<p>Angebotsübersicht</p>'}</main><script src="/assets/admin/offer-pane.js"></script></body></html>`});
  });
  for (const activation of ['click', 'Enter']) {
   await page.setViewportSize({width:2800,height:1000});
   await page.goto('http://pane.test'+editor);
   const back = page.getByRole('link', {name:'Zurück zur Übersicht'});
   if (activation === 'click') await back.click();
   else { await back.focus(); await page.keyboard.press('Enter'); }
   await page.waitForURL('http://pane.test'+overview);
   const frame = page.frameLocator('[data-wc-offer-frame]');
   await frame.getByRole('heading', {name:'Baustein',exact:true}).waitFor();
   assert.equal(await page.locator('main h1').textContent(),'Übersicht');
   const left = await page.locator('main').boundingBox();
   const right = await page.locator('[data-offer-pane]').boundingBox();
   assert.ok(right.x >= left.x + left.width, 'Details are to the right of the overview');
   assert.equal(await page.evaluate(()=>sessionStorage.getItem('wcOfferOverviewTransfer')),null,'Transfer consumed once');
   await page.reload();
   await frame.getByRole('heading', {name:'Baustein',exact:true}).waitFor();
   await frame.locator('[data-offer-pane-close]').click();
   assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
   assert.equal(page.url(),'http://pane.test'+overview);
  }
  await page.setViewportSize({width:1920,height:1000});
  await page.goto('http://pane.test'+editor);
  await page.getByRole('link',{name:'Zurück zur Übersicht'}).click();
  await page.waitForURL('http://pane.test'+overview);
  assert.equal(await page.locator('[data-offer-pane]').isVisible(),false,'Small screens retain ordinary back navigation');
  await page.setViewportSize({width:2800,height:1000});
  await page.goto('http://pane.test'+editor);
  await page.evaluate(()=>Storage.prototype.setItem=()=>{throw new Error('Storage disabled');});
  await page.getByRole('link',{name:'Zurück zur Übersicht'}).click();
  await page.waitForURL('http://pane.test'+overview);
  assert.equal(await page.locator('[data-offer-pane]').isVisible(),false,'Unavailable storage still navigates overview to the left');
  assert.deepEqual(errors,[]);
  console.log('Offer overview return: left overview, right editor, keyboard, reload, close, narrow viewport and storage fallback passed.');
 } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
