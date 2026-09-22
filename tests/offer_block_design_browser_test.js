'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
 const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage({viewport: {width:1440,height:1100}});
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  let submitted;
  await page.route('**/*', route => {
   const request = route.request(), url = new URL(request.url());
   if (request.method() === 'POST') {
    submitted = new URLSearchParams(request.postData());
    return route.fulfill({contentType:'text/html',body:'Gespeichert'});
   }
   if (url.pathname === '/fixture') return route.fulfill({contentType:'text/html',body:execFileSync('php',[path.join(__dirname,'support/intermodal_fixed_page.php'),url.searchParams.get('mode') || 'block'])});
   if (url.pathname === '/system/intermodal/road-route') return route.fulfill({json:{ok:false}});
   if (url.hostname !== 'layout.test') return route.abort();
   const asset = path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.abort();
  });
  await page.goto('http://layout.test/fixture');
  await page.locator('.js-spot-ftl-relations').waitFor({state:'visible'});
  const form = page.locator('[data-block-edit-form]');
  assert.equal(await form.locator('form').count(),0,'No nested forms');
  assert.equal(await page.locator('.wc-section .wc-section').count(),0,'Sections are not nested');
  assert.deepEqual(await form.locator('.w-block-save-dock__actions :is(a,button)').allTextContents(),['Schließen','Baustein speichern','Speichern und zur Übersicht','Speichern und weiter','Fertig, Speichern und weiter']);
  assert.equal(await page.getByRole('link',{name:'Zurück zur Übersicht',exact:true}).getAttribute('href'),'/system/offers/show?id=486');
  assert.equal(await page.locator('[data-block-details][open]').count(),0);
  const colors = await page.locator('.w-block-save-dock__actions :is(a,button)').evaluateAll(nodes=>nodes.map(el=>getComputedStyle(el).backgroundColor));
  assert.equal(new Set(colors).size,5,'Five distinct action colors survive the UIkit compatibility layer');
  const names = await form.locator('input[name],select[name],textarea[name]').evaluateAll(nodes=>nodes.map(n=>n.name));
  for (const side of ['sender','recipient']) for (const field of ['name','street','zip','city','country']) assert.equal(names.filter(n=>n===`spot_request_ftl_relations[0][${side}_stops][0][${field}]`).length,1,'FTL input occurs once in save form');
  for (const width of [1440,1024,768,390]) {
   await page.setViewportSize({width,height:1100});
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`${width}: no horizontal overflow`);
   if (width===390) { const title=await page.locator('.wc-card__title').boundingBox(),actions=await page.locator('.wc-card .w-actions').boundingBox();assert.ok(actions.y>=title.y+title.height,'Mobile navigation below title'); }
   if (width >= 1024) {
    const bounds = await Promise.all(['from','to'].map(f=>page.locator(`.js-spot-ftl-relations [name$="[${f}_terminal_id]"]`).boundingBox()));
    assert.ok(Math.max(...bounds.map(b=>b.y))-Math.min(...bounds.map(b=>b.y))<2,`${width}: long labels retain aligned controls`);
   }
   assert.equal(await page.locator('.w-block-save-dock').evaluate(el=>getComputedStyle(el).backdropFilter),'none');
   if ([1440,390].includes(width)) await page.screenshot({path:`/tmp/weconnect-block-design-${width}.png`,fullPage:true,animations:'disabled'});
  }
  // Fields remain associated with the actual save form after the layout changes.
  await page.locator('[name="spot_request_ftl_relations[0][sender_stops][0][street]"]').fill('Übergabe-Straße 42');
  await page.getByRole('button',{name:'Speichern und zur Übersicht',exact:true}).click();
  await page.waitForURL('**/system/offers/block-edit/');
  assert.equal(submitted.get('offer_id'),'486');
  assert.equal(submitted.get('id'),'7340');
  assert.equal(submitted.get('save_action'),'save_overview');
  assert.equal(submitted.get('w_save_action'),'save_overview');
  assert.equal(submitted.get('spot_request_ftl_relations[0][sender_stops][0][street]'),'Übergabe-Straße 42');
  assert.equal(submitted.get('intermodal_ftl_quick_present'),'1');
  assert.equal(submitted.has('intermodal_show_map_pdf'),false);
  for (const mode of ['block-text','block-empty']) {
   await page.goto(`http://layout.test/fixture?mode=${mode}`);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`${mode}: mobile overflow`);
   if (mode==='block-text') assert.match(await page.locator('textarea[name=content]').inputValue(),/Österreich, Straße, Übergabe/);
   else {assert.equal(await page.locator('.js-spot-ftl-relations [data-intermodal-terminal-fields] select').count(),2);assert.equal(await page.locator('.leaflet-container').count(),0);}
   await page.locator('[data-block-details=advanced-settings] summary').click();
   await page.locator('#blockTitle').fill('Geänderter Titel mit Umlauten');
   assert.equal(await page.locator('#blockTitle').evaluate(el=>el.form.hasAttribute('data-block-edit-form')),true);
  }
  assert.deepEqual(errors,[]);
  console.log('offer block design browser tests passed');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
