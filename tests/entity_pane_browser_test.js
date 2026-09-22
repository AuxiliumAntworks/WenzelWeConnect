'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs'), path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  for (const entity of ['customers','leads']) {
   const page = await browser.newPage({viewport:{width:2680,height:1000},reducedMotion:'reduce'});
   const errors=[]; page.on('pageerror',e=>errors.push(e.message));
   const base='/system/'+entity, key=entity==='customers'?'wcCustomerPane':'wcLeadPane';
   const customerHtml = query => execFileSync('php',[path.join(__dirname,'support/customer_list_page.php'),query]).toString();
   const listHtml = query => {
    const html=customerHtml(query);
    if(entity==='customers') return html;
    // Exercise the same shared pane with the lead table's actual selector and URLs.
    const leadSource=fs.readFileSync(path.join(__dirname,'../app/Views/leads/index.php'),'utf8');
    assert.match(leadSource,/render\('shared\/detail-pane', \['paneEntity'=>'leads'/);
    assert.match(leadSource,/id="leadListTable"/);
    assert.match(leadSource,/data-row-link="\/system\/leads\/show/);
    return html.replaceAll('/system/customers','/system/leads').replace('data-offer-pane="customers"','data-offer-pane="leads"').replace('<table class=', '<table id="leadListTable" class=');
   };
   await page.route('**/*',route=>{
    const url=new URL(route.request().url());
    if(url.pathname===base) return route.fulfill({contentType:'text/html',body:listHtml(url.search.slice(1))});
    if([base+'/show',base+'/edit'].includes(url.pathname)) return route.fulfill({contentType:'text/html',body:`<!doctype html><html><head><link rel="stylesheet" href="/assets/admin/offer-pane.css"></head><body><main class="w-container"><header class="wc-page-header"><h1>Details ${entity}</h1><div class="wc-page-header__actions"><a class="wc-page-header__back" href="${base}">Übersicht</a></div></header><form><input name="name" value="Bestand"></form><a href="${base}/edit?id=1">Bearbeiten</a></main><script src="/assets/admin/offer-pane.js"></script></body></html>`});
    const file=path.join(__dirname,'../public',url.pathname);
    return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
   });
   const row=()=>page.locator(`tr[data-row-link="${base}/show?id=1"]`);
   const frame=page.frameLocator('[data-wc-offer-frame]');
   const close=()=>frame.locator('[data-offer-pane-close]').click();
   for(const width of [390,2679,2680]) {
    await page.setViewportSize({width,height:1000});await page.goto('http://entity.test'+base);
    await row().focus();await page.keyboard.press('Enter');
    if(width<2680) {await page.waitForURL('**/show?id=1');continue;}
    await frame.locator('h1').waitFor();
    assert.equal(new URL(page.url()).pathname,base);
    const box=await page.locator('[data-offer-pane]').boundingBox();assert.equal(box.x,1360);assert.equal(box.width,1280);
    assert.equal(await frame.locator('[data-offer-pane-full]').getAttribute('target'),'_blank');
   }
   if(entity==='customers') {
    await page.locator('#customerLiveSearchInput').fill('Äpfel');
    await page.waitForURL('**/*q=*');
    assert.ok(await page.evaluate(k=>history.state[k],key),'AJAX search preserves pane history');
    await close();
    await row().locator('a').filter({hasText:'Details'}).click();await frame.locator('h1').waitFor();
   }
   await page.reload();await frame.locator('h1').waitFor();
   await frame.getByRole('link',{name:'Bearbeiten',exact:true}).click();
   await page.waitForFunction(k=>history.state[k].includes('/edit?'),key);
   await page.reload();await frame.locator('input').waitFor();
   assert.match(await page.locator('iframe').getAttribute('src'),/\/edit\?id=1$/);
   await frame.locator('input').fill('Geändert');
   page.once('dialog',dialog=>dialog.dismiss());await close();
   assert.equal(await page.locator('[data-offer-pane]').isVisible(),true);
   await page.setViewportSize({width:1920,height:1000});
   await page.waitForFunction(()=>document.querySelector('[data-offer-pane]').dataset.layout==='overlay');
   assert.equal(await frame.locator('input').inputValue(),'Geändert');
   page.once('dialog',dialog=>dialog.accept());await close();
   await page.reload();assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
   for(const bad of [base+'/delete?id=1','https://other.test'+base+'/show?id=1']) {
    await page.evaluate(({key,bad})=>history.replaceState({[key]:bad},''),{key,bad});await page.reload();
    assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
   }
   await page.setViewportSize({width:2680,height:1000});await page.goto('http://entity.test'+base);
   await row().focus();await page.keyboard.press(' ');await frame.locator('h1').waitFor();await close();
   await row().locator(`a[href="${base}/edit?id=1"]`).click();await frame.locator('input').waitFor();
   await page.waitForFunction(k=>history.state[k].includes('/edit?'),key);
   assert.equal(new URL(page.url()).pathname,base);
   assert.deepEqual(errors,[]);await page.close();
  }
  console.log('Customer and lead panes: responsive boundary, keyboard, live results, reload, subviews, dirty guard and safe restore passed.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
