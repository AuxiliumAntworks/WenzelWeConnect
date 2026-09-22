'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
// Every declared existing-object show/edit route must work without a list-specific pane.
const routes = [...new Set([...fs.readFileSync(path.join(root, 'app/Http/routes.php'), 'utf8')
  .matchAll(/'(\/system\/[^']+\/(?:show|edit))'/g)].map(match => match[1]))];
const shell = body => `<!doctype html><html><head><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/offer-pane.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body><main class="uk-container w-container">${body}</main><script src="/assets/admin/offer-pane.js"></script><script src="/assets/admin/row-link.js"></script></body></html>`;
const contact = '/system/customer-contact/edit?customer_id=5716&id=265';
const price = '/system/offers/price-requests/show?id=17&tenant=5#details';
const list = '/system/offers/price-requests';
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage({viewport:{width:2680,height:1000},reducedMotion:'reduce'});
  const errors = []; page.on('pageerror', e => errors.push(e.message));
  await page.route('**/*', route => {
   const url = new URL(route.request().url());
   if (url.pathname === list) return route.fulfill({contentType:'text/html',body:shell(`<a id="detail" href="${price}">Details</a><a id="contact" href="${contact}">Ansprechpartner</a><table><tbody><tr id="inferred"><td>Preisanfrage</td><td class="w-table-actions"><a href="${price}">Details</a></td></tr></tbody></table>`)});
   if (routes.includes(url.pathname)) return route.fulfill({contentType:'text/html',body:shell(`<header class="wc-page-header"><h1>Detail</h1></header><form method="post"><input name="name" value="Bestand"><button>Speichern</button></form><a id="cross" href="${contact}">Kontakt</a>`)});
   const file = path.join(root,'public',url.pathname);
   return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
  });
  const frame = page.frameLocator('[data-wc-offer-frame]');
  const close = () => frame.locator('[data-offer-pane-close]').click();
  for (const route of routes) {
   await page.goto('http://global.test'+list);
   const url=route+'?id=265&customer_id=5716&tenant=5#details';
   await page.locator('#detail').evaluate((el,url)=>el.href=url,url);
   await page.locator('#detail').click(); await frame.locator('h1').waitFor();
   assert.equal(new URL(page.url()).pathname,list,route);
   assert.equal(await frame.locator('[data-offer-pane-full]').getAttribute('href'),'http://global.test'+url);
   await page.reload(); await frame.locator('h1').waitFor();
   assert.equal(await page.locator('iframe').getAttribute('src'),'http://global.test'+url);
   await close();
  }
  for (const width of [390,2679,2680]) {
   await page.setViewportSize({width,height:1000});await page.goto('http://global.test'+list);
   await page.locator('#inferred').focus();await page.keyboard.press('Enter');
   if(width<2680) {await page.waitForURL('**/show?id=17&tenant=5#details');continue;}
   await frame.locator('h1').waitFor();
   assert.equal(await page.locator('#inferred').evaluate(el=>el.classList.contains('wc-offer-pane-selected')),true);
   const box=await page.locator('[data-offer-pane]').boundingBox();assert.equal(box.x,1360);assert.equal(box.width,1280);
  }
  await frame.locator('#cross').click();await frame.locator('input').waitFor();
  await page.waitForFunction(()=>history.state.wcDetailPane.includes('customer-contact/edit'));
  await page.reload();await frame.locator('input').fill('Geändert');
  page.once('dialog', d=>d.dismiss());await page.locator('#detail').click();
  assert.equal(await frame.locator('input').inputValue(),'Geändert');
  await page.setViewportSize({width:1920,height:1000});
  await page.waitForFunction(()=>document.querySelector('[data-offer-pane]').dataset.layout==='overlay');
  page.once('dialog', d=>d.dismiss());await close();
  assert.equal(await frame.locator('input').inputValue(),'Geändert');
  page.once('dialog', d=>d.accept());await close();
  for(const bad of ['/system/offers/price-requests/reject?id=17','/system/offers/delete?id=1','/system/customer-contact/edit?id=265','/system/customer-contact/edit?customer_id=5716','/system/users/edit?id=0','https://other.test/system/offers/show?id=1']) {
   await page.evaluate(bad=>history.replaceState({wcDetailPane:bad},''),bad);await page.reload();
   assert.equal(await page.locator('[data-offer-pane]').isVisible(),false,bad);
  }
  await page.setViewportSize({width:2680,height:1000});await page.goto('http://global.test'+list);
  await page.locator('#contact').evaluate(el=>el.target='_blank');
  const popupPromise=page.waitForEvent('popup');await page.locator('#contact').click();
  const popup=await popupPromise;await popup.waitForLoadState();await popup.close();
  assert.equal(await page.locator('[data-offer-pane]').isVisible(),false);
  assert.deepEqual(errors,[]);
  console.log(`Global detail pane: ${routes.length} routes, prices, contacts, inferred rows, reload, context, dirty guard, responsive layout and excluded actions passed.`);
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
