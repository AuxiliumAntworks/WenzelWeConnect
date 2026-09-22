'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
 const browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage();
  await page.route('http://surface.test/**',route=>route.fulfill({path:path.join(__dirname,'../public',new URL(route.request().url()).pathname)}));
  await page.setContent(`<html><head><link rel="stylesheet" href="http://surface.test/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="http://surface.test/assets/admin/admin-pro.css"><link rel="stylesheet" href="http://surface.test/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container">
   <div class="w-actionbar">Aktionsfläche</div>
   <div class="wc-filter-surface"><form class="wc-filter-surface__form"><div><label class="wc-field__label" for="search">Suche</label><input id="search" class="wc-input" placeholder="Suchen …"></div><div><label for="status">Status</label><select id="status" class="wc-select"><option>Alle</option></select></div><button class="wc-button wc-button--primary">Filtern</button></form></div>
   <section class="wc-focus-surface"><div class="wc-focus-surface__main"><div class="wc-focus-surface__content"><h2 class="wc-focus-surface__title">Fokusbereich</h2><div class="wc-focus-surface__summary">Kontakt und Status im Überblick</div></div><div class="wc-focus-surface__actions"><button class="wc-button wc-button--secondary">Bearbeiten</button></div></div></section>
  </main></body></html>`);
  for(const width of [390,768,1440]) {
   await page.setViewportSize({width,height:700});
   const styles=await page.evaluate(()=>['.w-actionbar','.wc-filter-surface','.wc-focus-surface'].map(selector=>{
    const s=getComputedStyle(document.querySelector(selector));return {image:s.backgroundImage,color:s.color};
   }));
   assert.match(styles[0].image,/linear-gradient/);
   assert.equal(styles[1].image,styles[0].image);assert.equal(styles[2].image,styles[0].image);
   assert.equal(styles[1].color,'rgb(255, 255, 255)');assert.equal(styles[2].color,'rgb(255, 255, 255)');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await page.locator('#search').focus();
   const input=await page.locator('#search').evaluate(el=>({focused:document.activeElement===el,bg:getComputedStyle(el).backgroundColor,color:getComputedStyle(el).color}));
   assert.equal(input.focused,true);assert.equal(input.bg,'rgb(255, 255, 255)');assert.notEqual(input.color,input.bg);
  }
  await page.screenshot({path:'/tmp/weconnect-surface-gradient.png'});
  console.log('Shared surface gradient, text/input contrast, focus and responsive layout passed at 390, 768 and 1440 px.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
