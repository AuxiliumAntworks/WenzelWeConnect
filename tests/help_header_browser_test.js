'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage();
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', route => {
   const url = new URL(route.request().url());
   if (url.pathname.startsWith('/system/workspace/')) return route.fulfill({json:{items:[],revision:'0',unavailable:[],date:'23.09.2026'}});
   if (url.pathname === '/system/offers/show') {
    const help = url.searchParams.has('help') ? '<a class="w-help-context-button wc-helper-icon" href="/system/help/context" aria-label="Hilfe"><span class="w-help-context-symbol wc-helper-icon__symbol">?</span></a>' : '';
    const actions = url.searchParams.has('empty') ? '' : `<div class="wc-page-header__actions w-page-header-aside"><a class="wc-button wc-button--secondary" href="/system/offers/">Zurück zur Übersicht</a>${help}</div>`;
    let html = execFileSync('php',[path.join(__dirname,'support/workspace_page.php')]).toString();
    html = html.replace('<link rel="stylesheet" href="/assets/design-system/wc-design-system.css">','<link rel="stylesheet" href="/assets/admin/helpdesk.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css">');
    html = html.replace('<header><h1>WeConnect · Testarbeitsplatz</h1></header>',`<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Wenzel Logistics GmbH</div><h1 class="wc-page-header__title">Angebot WEL26-00543</h1><p class="wc-page-header__subtitle">Anfrage Wasserspulentransporte</p></div>${actions}</header>`);
    return route.fulfill({contentType:'text/html',body:html});
   }
   const file = path.join(__dirname,'../public',url.pathname);
   return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
  });
  for (const width of [1920,1280,1024,768,390]) {
   await page.setViewportSize({width,height:1000});
   for (const variant of ['', '&help=1', '&empty=1']) {
    await page.goto('http://header.test/system/offers/show?id=3'+variant);
    const pin = page.locator('main > header .wc-pin-action');
    await pin.waitFor();
    assert.equal(await page.locator('main > header > .wc-pin-action').count(),0,'Pin belongs to the action group');
    const geometry = await page.locator('main > header').evaluate(header => {
     const actions = header.querySelector('.wc-page-header__actions');
     const pin = actions.querySelector('.wc-pin-action');
     const a=actions.getBoundingClientRect(), p=pin.getBoundingClientRect(), h=header.getBoundingClientRect(), s=getComputedStyle(header);
     const helpButton = actions.querySelector('.w-help-context-button');
     const help = helpButton?.getBoundingClientRect();
     const helpStyle = helpButton && getComputedStyle(helpButton);
     const pinStyle = getComputedStyle(pin);
     const primary = actions.querySelector('.wc-button')?.getBoundingClientRect();
     return {pinTop:p.top,helpTop:help?.top,primaryBottom:primary?.bottom,rightGap:h.right-a.right, padding:parseFloat(s.paddingRight),width:p.width,height:p.height,help:help && {width:help.width,height:help.height,color:helpStyle.color,background:helpStyle.backgroundColor,shadow:helpStyle.boxShadow,fontSize:getComputedStyle(helpButton.querySelector('.w-help-context-symbol')).fontSize,pinColor:pinStyle.color,pinBackground:pinStyle.backgroundColor},overflow:document.documentElement.scrollWidth>innerWidth+1};
    });
    if (width>960) assert.ok(Math.abs(geometry.rightGap-geometry.padding-1)<2,'Actions stay at the right edge');
    assert.equal(geometry.width,geometry.height,'Pin keeps a square hit target');
    if (geometry.primaryBottom !== undefined) {
     assert.ok(geometry.pinTop >= geometry.primaryBottom + 4,'Desk plus sits below the primary actions');
     if (geometry.help) assert.ok(geometry.helpTop >= geometry.primaryBottom + 4,'Help sits below the primary actions');
    }
    if (geometry.help) assert.equal(geometry.helpTop,geometry.pinTop,'Help and plus share the secondary row');
    if (geometry.help) {
     assert.equal(geometry.help.width,geometry.width,'Help uses the same hit target as the desk plus');
     assert.equal(geometry.help.height,geometry.height);
     assert.equal(geometry.help.color,geometry.help.pinColor,'Help is as muted as the desk plus');
     assert.equal(geometry.help.background,geometry.help.pinBackground,'Help and plus share the global helper surface');
     assert.equal(geometry.help.shadow,'none');
     assert.equal(geometry.help.fontSize,'14px');
    }
    assert.equal(geometry.overflow,false,'No horizontal page overflow');
    for (const icon of await page.locator('main > header .wc-helper-icon').all()) {
     const base = await icon.evaluate(el => ({background:getComputedStyle(el).backgroundColor}));
     assert.notEqual(base.background,'rgba(0, 0, 0, 0)','Helper icons have a permanent background');
     await icon.hover();
     const hover = await icon.evaluate(el => getComputedStyle(el).backgroundColor);
     assert.notEqual(hover,base.background,'Hover is distinct from the base surface');
     await page.mouse.move(0,0);
     await page.keyboard.press('Tab');
     await icon.focus();
     assert.notEqual(await icon.evaluate(el => getComputedStyle(el).boxShadow),'none','Keyboard focus remains visible');
     await icon.evaluate(el => el.blur());
    }
    if(width===1280 && variant==='&help=1') await page.locator('main > header').screenshot({path:require('node:os').tmpdir()+'/weconnect-help-header.png'});
    if(width===390 && variant==='&help=1') await page.locator('main > header').screenshot({path:require('node:os').tmpdir()+'/weconnect-help-header-mobile.png'});
   }
  }
  assert.deepEqual(errors,[]);
  console.log('Help header layout passed with help on/off and no existing actions at five viewport widths.');
 } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exit(1);});
