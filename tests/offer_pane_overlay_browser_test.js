'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');

(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport:{width:2800,height:1000},reducedMotion:'reduce'});
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname.startsWith('/assets/')) return route.fulfill({path:path.join(__dirname,'../public',url.pathname)});
      const detail = url.pathname.endsWith('/show');
      return route.fulfill({contentType:'text/html',body:`<!doctype html><html><head><meta charset="utf-8"><link rel="stylesheet" href="/assets/admin/offer-pane.css"><style>:root{--wc-page-content-width:1280px;--wc-page-gutter:40px;--wc-color-background:#f5f5f5}body{margin:0;background:#f5f5f5}main{width:1280px;padding:40px;box-sizing:content-box}.card{background:white;margin-bottom:40px;padding:30px}</style></head><body><main class="w-container"><header class="wc-page-header card"><h1>${detail?'Angebot':'Meine Angebote'}</h1></header>${detail?'<form class="card"><label>Notiz<input name="note" value="Gespeichert"></label></form>':'<a href="/system/offers/show?id=577">Angebot öffnen</a><div class="card" style="height:1400px">Angebotsliste darunter</div>'}</main><script src="/assets/admin/offer-pane.js"></script></body></html>`});
    });
    await page.goto('http://pane.test/system/offers?scope=mine&q=karl+bachl');
    await page.getByRole('link',{name:'Angebot öffnen',exact:true}).click();
    const pane = page.locator('[data-offer-pane]');
    const frame = page.frameLocator('[data-wc-offer-frame]');
    await frame.getByRole('heading',{name:'Angebot',exact:true}).waitFor();
    const visibility = () => page.locator('main.w-container').evaluate(el=>getComputedStyle(el).visibility);
    assert.equal(await pane.getAttribute('data-layout'),'split');
    assert.equal(await visibility(),'visible');
    await frame.getByLabel('Notiz').fill('Ungespeichert');
    await page.setViewportSize({width:1600,height:1000});
    await page.waitForFunction(()=>document.querySelector('[data-offer-pane]').dataset.layout==='overlay');
    assert.equal(await visibility(),'hidden','Overview cannot shine through gaps or receive focus');
    assert.equal(await pane.evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(245, 245, 245)');
    assert.equal(await page.locator('body').evaluate(el=>getComputedStyle(el).overflow),'hidden','Only the detail scrolls');
    assert.equal(await frame.getByLabel('Notiz').inputValue(),'Ungespeichert','Resize preserves unsaved input');
    await page.setViewportSize({width:2800,height:1000});
    await page.waitForFunction(()=>document.querySelector('[data-offer-pane]').dataset.layout==='split');
    assert.equal(await visibility(),'visible','Wide layout restores both columns');
    assert.equal(await frame.getByLabel('Notiz').inputValue(),'Ungespeichert');
    await page.setViewportSize({width:1600,height:1000});
    page.once('dialog',dialog=>dialog.accept());
    await page.reload();
    await frame.getByRole('heading',{name:'Angebot',exact:true}).waitFor();
    assert.equal(await visibility(),'hidden','Reload restores an opaque single-column detail');
    await frame.locator('[data-offer-pane-close]').click();
    assert.equal(await pane.isVisible(),false);
    assert.equal(await visibility(),'visible','Closing restores the filtered overview');
    assert.notEqual(await page.locator('body').evaluate(el=>getComputedStyle(el).overflow),'hidden');
    assert.equal(new URL(page.url()).searchParams.get('q'),'karl bachl');
    console.log('Offer pane overlay: resize, opaque background, overview visibility, unsaved input, reload and close passed.');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
