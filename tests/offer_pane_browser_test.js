'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs'), path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
// Exercise the detail pane under the enforced local router policy as well.
const routerSource = fs.readFileSync(path.join(__dirname, '../tools/local-test/web-router.php'), 'utf8');
const localCsp = routerSource.match(/header\("Content-Security-Policy: ([^"]+)"\)/)?.[1];
assert.ok(localCsp, 'Local router must declare its enforced CSP');
const localHeaders = {'X-Frame-Options':'SAMEORIGIN', 'Content-Security-Policy':localCsp};
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage({reducedMotion:'reduce'});
  const errors=[]; page.on('pageerror', e=>errors.push(e.message));
  let listLoads=0;
  const closePane = async () => {
   const button = page.frameLocator('[data-wc-offer-frame]').locator('[data-offer-pane-close]');
   if (await button.isVisible()) await button.click();
   else await page.locator('[data-offer-pane-close]').click();
  };

  await page.route('**/*', route => {
   const url = new URL(route.request().url());
   if (url.pathname.startsWith('/system/workspace/')) return route.fulfill({json:{ok:true,items:[],revision:'0',unavailable:[],date:'22.09.2026'}});
   if (url.pathname === '/system/offers') {
    listLoads++;
    let html=execFileSync('php',[path.join(__dirname,'support/offer_list_filters_page.php'),'layout_rows=1&workspace=1']).toString();
    html=html.replace('<main class=', '<nav class="w-top" style="height:72px">Navigation</nav><main class=');
    html=html.replace('<h1>Angebote</h1>', '<header class="wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">Angebote</h1></div></header>');
    html=html.replace('</main>','<div style="height:1600px"></div></main>');
    return route.fulfill({headers:localHeaders,contentType:'text/html',body:html});
   }
   if (url.pathname === '/system/offers/show' || url.pathname === '/system/offers/edit') {
    const id=url.searchParams.get('id');
    const denied=id==='403';
    return route.fulfill({status:denied?403:200,headers:localHeaders,contentType:'text/html',body:`<!doctype html><html><head><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/admin/offer-pane.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><nav class="w-top">Navigation</nav><main class="uk-container w-container"><header class="wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">${denied?'Zugriff verweigert':'Angebot '+id}</h1></div><div class="wc-page-header__actions"><a class="wc-button wc-page-header__back" href="/system/offers/">Zur Übersicht</a></div></header><section class="w-offer-action-surface"><div class="w-offer-action-cluster">Aktionen</div></section><div class="uk-card w-card w-offer-info-card">Kunde</div><a href="/system/offers/edit?id=${id}&tenant=5">Bearbeiten</a><form method="post"><label>Projekt <input name="title" value="Bestand"></label><button type="submit">Speichern</button></form><div style="height:1600px">Angebotsinhalt</div></main><script src="/assets/admin/offer-pane.js"></script></body></html>`});
   }
   const file=path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file)&&fs.statSync(file).isFile()?route.fulfill({path:file}):route.abort();
  });
  for (const width of [390,768,1920,2679,2680,2700,3011,3012,3200]) {
   await page.setViewportSize({width,height:1000});
   await page.goto('http://pane.test/system/offers?q=Bestand');
   const spacing=await page.locator('main').evaluate(el=>{const r=el.getBoundingClientRect(),s=getComputedStyle(el),nav=document.querySelector('nav').getBoundingClientRect();return {gap:parseFloat(s.paddingLeft),above:r.top-nav.bottom,content:r.width-parseFloat(s.paddingLeft)-parseFloat(s.paddingRight)};});
   assert.equal(spacing.above,spacing.gap,'Global left and header spacing match at '+width);
   if(width<2680) {
    await page.locator('#offer-1').focus(); await page.keyboard.press('Enter'); await page.waitForURL('**/system/offers/show?id=1');
    assert.equal(await page.locator('[data-offer-pane]').isVisible(),false,'Narrow display uses normal navigation');
    continue;
   }
   await page.locator('#offersLiveSearch').evaluate(el=>el.value='Beibehalten');
   const before=listLoads;
   await page.locator('.w-offer-list-open-action').evaluate(el=>el.href='/system/offers/show?id=1&tenant=5&return_to=%2Fadmin%2Foffers%3Fscope%3Dmine');
   await page.locator('.w-offer-list-open-action').click();
   const frame=page.frameLocator('[data-wc-offer-frame]');
   await frame.locator('h1').waitFor();
   assert.match(page.url(),/system\/offers\?q=Bestand$/);
   assert.equal(listLoads,before,'List never reloads');
   assert.equal(await page.locator('#offersLiveSearch').inputValue(),'Beibehalten');
   const box=await page.locator('[data-offer-pane]').boundingBox();
   assert.equal(box.x,1360); assert.equal(box.width,1280);
   assert.equal(box.y,72+40);
   const desk=page.locator('#wc-workspace-pins');
   assert.equal(await desk.isVisible(),width>=3012,'Desk opens automatically only when all three areas fit');
   if(width>=3012) {
    await page.waitForFunction(() => document.getElementById('wc-workspace-pins').getBoundingClientRect().x === 2680);
    const deskBox=await desk.boundingBox();
    assert.equal(deskBox.x,2680);assert.equal(deskBox.width,292);assert.equal(deskBox.y,box.y);
    assert.equal(deskBox.x-(box.x+box.width),40,'Shared gap before desk');
    await page.locator('main > header h1').click();
    assert.equal(await desk.isVisible(),true,'Docked desk survives clicks in the list');
   }

   assert.equal(await frame.locator('.w-top').isVisible(),false,'No duplicate navigation');
   const paneStyle=await page.locator('[data-offer-pane]').evaluate(el=>{const s=getComputedStyle(el);return {background:s.backgroundColor,border:s.borderWidth,outline:s.outlineStyle,shadow:s.boxShadow};});
   assert.deepEqual(paneStyle,{background:'rgba(0, 0, 0, 0)',border:'0px',outline:'none',shadow:'none'},'No second canvas or frame around the offer');
   for(const selector of ['html','body']) assert.equal(await frame.locator(selector).evaluate(el=>getComputedStyle(el).backgroundColor),'rgba(0, 0, 0, 0)','Embedded canvas is transparent');
   const radius=await page.locator('.w-actionbar').evaluate(el=>getComputedStyle(el).borderRadius);
   for(const selector of ['.w-offer-action-surface','.w-offer-info-card']) assert.equal(await frame.locator(selector).evaluate(el=>getComputedStyle(el).borderRadius),radius,'Offer surface uses the list surface radius');
   assert.equal(await frame.locator('.w-offer-action-surface').evaluate(el=>getComputedStyle(el).boxShadow),'none','No dark halo around offer actions');
   if(width===2700) {
    await frame.locator('html').evaluate(el=>el.style.setProperty('--wc-radius-surface','13px'));
    await page.waitForFunction(()=>{const doc=document.querySelector('[data-wc-offer-frame]').contentDocument;return ['.wc-page-header','.w-offer-action-surface','.w-offer-info-card'].every(selector=>doc.defaultView.getComputedStyle(doc.querySelector(selector)).borderRadius==='13px');});
    for(const selector of ['.wc-page-header','.w-offer-action-surface','.w-offer-info-card']) assert.equal(await frame.locator(selector).evaluate(el=>getComputedStyle(el).borderRadius),'13px','Surface responds to central radius changes: '+selector);
    await frame.locator('html').evaluate(el=>el.style.removeProperty('--wc-radius-surface'));
   }

   assert.equal(await page.locator('.wc-offer-pane__bar').count(),0,'No extra offer bar');
   assert.equal(await page.locator('[data-offer-pane-fallback]').isVisible(),false);
   const headerTab = frame.locator('.wc-page-header__actions [data-offer-pane-full]');
   assert.equal(await headerTab.textContent(),'In neuem Tab öffnen');
   assert.equal(await headerTab.getAttribute('target'),'_blank');
   assert.equal((await frame.locator('.wc-page-header').boundingBox()).height,(await page.locator('main > header').boundingBox()).height,'Both page headers have identical height');
   assert.equal((await frame.locator('.wc-page-header').boundingBox()).y,box.y,'Offer begins with its own header');

   if(width===2700) await page.screenshot({path:'/tmp/weconnect-offer-pane-desktop.png'});
   assert.match(await page.locator('[data-offer-pane-full]').getAttribute('href'),/tenant=5&return_to=/,'Full query context preserved');
   assert.equal(await page.locator('[data-offer-pane-full]').getAttribute('target'),'_blank');
   await page.evaluate(()=>scrollTo(0,300));
   const scroll=await page.evaluate(()=>scrollY);
   await frame.locator('input').fill('Ungespeichert');
   page.once('dialog',d=>d.dismiss());
   await closePane();
   assert.equal(await page.locator('[data-offer-pane]').isVisible(),true,'Cancel protects edits');
   await page.setViewportSize({width:1920,height:1000});
   await page.waitForFunction(()=>document.querySelector('[data-offer-pane]').dataset.layout==='overlay');
   assert.equal(await frame.locator('input').inputValue(),'Ungespeichert','Resize keeps the live document');
   page.once('dialog',d=>d.accept());
   await closePane();
   assert.equal(await page.evaluate(()=>scrollY),scroll,'Closing preserves list scroll');
   assert.equal(await page.locator('#offersLiveSearch').inputValue(),'Beibehalten');
  }

  await page.setViewportSize({width:2700,height:1000});
  await page.goto('http://pane.test/system/offers?scope=mine');
  await page.evaluate(()=>history.replaceState({unrelated:'preserve'},''));
  await page.locator('.w-offer-list-open-action').evaluate(el=>el.href='/system/offers/show?id=1&tenant=5#offer-comments');
  await page.locator('.w-offer-list-open-action').click();
  await page.frameLocator('iframe').locator('h1').waitFor();
  await page.reload();
  await page.frameLocator('iframe').locator('h1').waitFor();
  assert.equal(await page.locator('[data-offer-pane]').isVisible(),true,'Reload restores second page');
  assert.equal(await page.evaluate(()=>history.state.unrelated),'preserve','Other history state remains intact');
  assert.match(await page.locator('iframe').getAttribute('src'),/id=1&tenant=5#offer-comments$/,'Tenant, query and fragment survive reload');
  assert.match(page.url(),/offers\?scope=mine$/,'Reload keeps list URL');
  await page.frameLocator('iframe').getByRole('link',{name:'Bearbeiten',exact:true}).click();
  await page.waitForFunction(()=>history.state.wcOfferPane.includes('/edit?'));
  await page.setViewportSize({width:1920,height:1000});
  await page.reload();
  await page.frameLocator('iframe').locator('h1').waitFor();
  assert.match(await page.locator('iframe').getAttribute('src'),/\/edit\?id=1&tenant=5$/,'Current subpage is restored, including on smaller screens');
  assert.equal(await page.locator('[data-offer-pane]').getAttribute('data-layout'),'overlay');
  await closePane();
  await page.reload();
  assert.equal(await page.locator('[data-offer-pane]').isVisible(),false,'Explicit close clears reload state');
  assert.equal(await page.evaluate(()=>history.state.unrelated),'preserve');
  for(const invalid of ['https://other.test/system/offers/show?id=1','/system/offers/delete?id=1']) {
   await page.evaluate(url=>history.replaceState({wcOfferPane:url},''),invalid);
   await page.reload();
   assert.equal(await page.locator('[data-offer-pane]').isVisible(),false,'Only safe same-origin views are restored');
  }
  await page.setViewportSize({width:3012,height:1000});
  await page.goto('http://pane.test/system/offers');
  await page.locator('.w-offer-list-open-action').click();
  await page.frameLocator('iframe').locator('[data-offer-pane-close]').waitFor({state:'visible'});
  await page.locator('#wc-workspace-pins').waitFor({state:'visible'});
  await page.setViewportSize({width:3011,height:1000});
  await page.locator('#wc-workspace-pins').waitFor({state:'hidden'});
  await page.setViewportSize({width:3012,height:1000});
  await page.locator('#wc-workspace-pins').waitFor({state:'visible'});
  await page.locator('[data-workspace-close]').click();
  await page.evaluate(()=>scrollTo(0,20));
  assert.equal(await page.locator('#wc-workspace-pins').isVisible(),false,'Explicit close survives layout updates');
  await closePane();
  await page.reload();
  await page.locator('.w-offer-list-open-action').click();
  await page.frameLocator('iframe').locator('[data-offer-pane-close]').waitFor({state:'visible'});
  await page.locator('#wc-workspace-pins').waitFor({state:'visible'});
  await closePane();
  await page.locator('#wc-workspace-pins').waitFor({state:'visible'});
  await page.waitForFunction(() => document.getElementById('wc-workspace-pins').getBoundingClientRect().x === 1360);
  assert.equal((await page.locator('#wc-workspace-pins').boundingBox()).x,1360,'Desk returns alongside the main content');
  await page.setViewportSize({width:2680,height:1000});
  await page.goto('http://pane.test/system/offers');
  const row=page.locator('#offer-1');
  await row.focus();await page.keyboard.press('Enter');
  await page.frameLocator('iframe').locator('h1').waitFor();
  await page.frameLocator('iframe').getByRole('link',{name:'Bearbeiten',exact:true}).click();
  await page.waitForFunction(()=>document.querySelector('iframe').contentWindow.location.pathname.endsWith('/edit'));
  assert.equal(await page.frameLocator('iframe').getByRole('link',{name:'Zur Übersicht'}).count(),0);
  await closePane();
  assert.equal(await page.locator('[data-offer-pane]').isVisible(),false,'Header close returns to preserved list');
  await row.evaluate(el=>el.dataset.rowLink='/system/offers/show?id=403&tenant=5');
  await row.focus();await page.keyboard.press(' ');
  await page.frameLocator('iframe').getByRole('heading',{name:'Zugriff verweigert'}).waitFor();
  assert.equal(await page.locator('[data-offer-pane-status]').isVisible(),false,'Server error displayed without a stuck spinner');
  await page.screenshot({path:'/tmp/weconnect-offer-pane-2680.png'});
  await closePane();
  await page.locator('.w-offer-list-open-action').click();
  await page.frameLocator('iframe').locator('input').fill('Speichern ohne Rückfrage');
  let savePrompts=0;
  const saveDialog=dialog=>{savePrompts++;dialog.dismiss();};
  page.on('dialog',saveDialog);
  const response=page.waitForResponse(r=>r.url().includes('/system/offers/show')&&r.request().method()==='POST');
  await page.frameLocator('iframe').getByRole('button',{name:'Speichern',exact:true}).click();
  await response;
  await page.waitForFunction(()=>document.querySelector('iframe').contentDocument.querySelector('input')?.value==='Bestand');
  page.off('dialog',saveDialog);
  assert.equal(savePrompts,0,'Saving a form must not trigger the discard guard');
  await closePane();
  await page.locator('.w-offer-list-secondary-action[href^="/system/offers/edit"]').click();
  await page.waitForFunction(()=>history.state.wcOfferPane.includes('/edit?'));
  assert.equal(new URL(page.url()).pathname,'/system/offers','Direct edit action opens in the detail pane');

  assert.deepEqual(errors,[]);
  console.log('Offer pane: exact 2680px boundary, shared gutters, original URLs, independent navigation, dirty-state guard and resize preservation passed.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
