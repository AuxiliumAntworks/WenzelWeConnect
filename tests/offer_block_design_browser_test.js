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
  for (const width of [1440,1024,768,390,320]) {
   await page.setViewportSize({width,height:1100});
   assert.equal(await page.locator('[data-block-details=text-tools], #blockTextTemplate, .js-insert-text-template').count(),0,'Text tools removed from structured blocks');
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`${width}: no horizontal overflow`);
   const surface = await page.locator('[data-block-action-surface]').evaluate(el=>{
    const reference=document.createElement('div');
    reference.className='w-offer-action-surface tone-info';
    document.body.append(reference);
    const actual=getComputedStyle(el), expected=getComputedStyle(reference);
    const result={background:actual.backgroundImage,reference:expected.backgroundImage,titleColor:getComputedStyle(el.querySelector('h2')).color};
    reference.remove();
    return result;
   });
   assert.match(surface.background,/gradient/);
   assert.equal(surface.background,surface.reference,'Uses the global action surface');
   assert.equal(surface.titleColor,'rgb(255, 255, 255)','Heading remains readable on the dark surface');
   assert.equal(await page.getByRole('button',{name:'Bausteinstandard laden',exact:true}).isVisible(),true,`${width}: standard action directly visible`);
   if (width===390) { const title=await page.locator('[data-block-action-surface] h2').boundingBox(),actions=await page.locator('[data-block-action-surface] .w-actions').boundingBox();assert.ok(actions.y>=title.y+title.height,'Mobile navigation below title'); }
   if (width >= 1024) {
    const bounds = await Promise.all(['from','to'].map(f=>page.locator(`.js-spot-ftl-relations [name$="[${f}_terminal_id]"]`).boundingBox()));
    assert.ok(Math.max(...bounds.map(b=>b.y))-Math.min(...bounds.map(b=>b.y))<2,`${width}: long labels retain aligned controls`);
   }
   assert.equal(await page.locator('.w-block-save-dock').evaluate(el=>getComputedStyle(el).backdropFilter),'none');
   const actionBoxes = await page.locator('.w-block-save-dock__actions').evaluate(el => {
    const row=el.getBoundingClientRect();
    return [...el.children].map(button => {const b=button.getBoundingClientRect();return {x:b.x,y:b.y,width:b.width,height:b.height,inside:b.left>=row.left-.5 && b.right<=row.right+.5};});
   });
   assert.equal(actionBoxes.length,5);
   for (const box of actionBoxes) {
    assert.ok(box.width>=44 && box.height>=44 && box.inside,`${width}: icon action fits with a 44 px target`);
    assert.ok(Math.abs(box.y-actionBoxes[0].y)<1,`${width}: all actions stay in one row`);
   }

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
   assert.equal(await page.locator('[data-block-details=text-tools], #blockTextTemplate, .js-insert-text-template').count(),0,`${mode}: text tools removed`);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`${mode}: mobile overflow`);
   if (mode==='block-text') assert.match(await page.locator('textarea[name=content]').inputValue(),/Österreich, Straße, Übergabe/);
   else {assert.equal(await page.locator('.js-spot-ftl-relations [data-intermodal-terminal-fields] select').count(),2);assert.equal(await page.locator('.leaflet-container').count(),0);}
   await page.locator('[data-block-details=advanced-settings] summary').click();
   await page.locator('#blockTitle').fill('Geänderter Titel mit Umlauten');
   assert.equal(await page.locator('#blockTitle').evaluate(el=>el.form.hasAttribute('data-block-edit-form')),true);
  }
  const loadStandard = page.getByRole('button',{name:'Bausteinstandard laden',exact:true});
  assert.equal(await loadStandard.locator('xpath=ancestor::details').count(),0);
  submitted = undefined;
  page.once('dialog', dialog => dialog.dismiss());
  await loadStandard.click();
  assert.equal(submitted,undefined,'Cancelling must not submit or replace the block');
  page.once('dialog', dialog => {assert.match(dialog.message(),/Inhalt.*ersetzt/);return dialog.accept();});
  await loadStandard.click();
  await page.waitForURL('**/system/offers/block-edit/');
  assert.equal(submitted.get('offer_id'),'486');
  assert.equal(submitted.get('id'),'7340');
  assert.equal(submitted.get('w_save_action'),'load_current_block_template');
  assert.equal(submitted.get('load_current_block_template'),'1');
  assert.equal(submitted.has('content'),false,'Reload uses its separate form');
  await page.addInitScript({path:path.join(__dirname,'../public/assets/admin/country-select.js')});
  await page.goto('http://layout.test/fixture?mode=block-freight');
  assert.equal(await page.getByRole('link',{name:'Nächster Baustein',exact:true}).getAttribute('href'),'/system/offers/freight?offer_id=486&block_instance_id=7340','Freight step is reachable even for the last block');
  for (const name of ['Speichern und weiter','Fertig, Speichern und weiter']) {
   assert.match(await page.getByRole('button',{name,exact:true}).getAttribute('title'),/Frachtkosten-Seite/);
  }
  assert.equal(await page.getByRole('heading',{name:'Frachtkosten-Matrix laden',exact:true}).count(),0);
  assert.equal(await page.locator('[name=tariff_set_id], [name=matrix_preview], [name=matrix_check]').count(),0);
  assert.equal(await page.getByRole('link',{name:'Matrix laden',exact:true}).getAttribute('href'),'/system/offers/freight?offer_id=486&block_instance_id=7340');
  for (const width of [1440,1024,768,390,320]) {
   await page.setViewportSize({width,height:1100});
   assert.equal(await page.locator('.wc-page-header [data-offer-overview-back]').count(),1);
   assert.equal(await page.locator('[data-block-edit-form] [name=content], [data-block-edit-form] [name=post_content]').count(),2);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`${width}: freight block has no horizontal overflow`);
  }
  assert.deepEqual(errors,[]);
  console.log('offer block design browser tests passed');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
