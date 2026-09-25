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
    const s=getComputedStyle(document.querySelector(selector));return {image:s.backgroundImage,color:s.color,background:s.backgroundColor,border:s.borderLeftColor,shadow:s.boxShadow};
   }));
   assert.match(styles[0].image,/linear-gradient/);
   assert.equal(styles[1].image,styles[0].image);
   assert.equal(styles[2].image,'none');
   assert.equal(styles[2].background,'rgb(231, 242, 255)');
   assert.equal(styles[2].border,'rgb(100, 155, 214)');
   assert.equal(styles[2].shadow,'none');
   assert.equal(styles[1].color,'rgb(255, 255, 255)');assert.equal(styles[2].color,'rgb(17, 20, 41)');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await page.locator('#search').focus();
   const input=await page.locator('#search').evaluate(el=>({focused:document.activeElement===el,bg:getComputedStyle(el).backgroundColor,color:getComputedStyle(el).color}));
   assert.equal(input.focused,true);assert.equal(input.bg,'rgb(255, 255, 255)');assert.notEqual(input.color,input.bg);
  }
  await page.addStyleTag({path:path.join(__dirname,'../public/assets/admin/leads.css')});
  await page.locator('.wc-focus-surface__content').evaluate(el=>{
   el.closest('section').classList.add('w-lead-editor-focus');
   el.insertAdjacentHTML('beforeend','<div class="wc-focus-surface__eyebrow w-lead-editor-aside__eyebrow">Lead</div><div class="wc-focus-surface__meta">Ergänzende Angaben</div><div class="w-lead-completion__line">Vollständigkeit</div><div class="w-lead-editor-summary"><div class="w-lead-editor-summary__row"><span class="w-lead-editor-summary__icon" aria-hidden="true">•</span><div><span>Unternehmen</span><strong>Musterfirma</strong></div></div></div>');
  });
  const contrast=await page.locator('.wc-focus-surface').evaluate(el=>{
   const rgb=s=>s.match(/[\d.]+/g).slice(0,3).map(Number);
   const luminance=c=>c.map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
   const bg=rgb(getComputedStyle(el).backgroundColor);
   return [...el.querySelectorAll('h2,.wc-focus-surface__summary,.wc-focus-surface__meta,.wc-focus-surface__eyebrow,.w-lead-completion__line,.w-lead-editor-summary span,.w-lead-editor-summary strong')].map(node=>{
    const s=getComputedStyle(node),opacity=Number(s.opacity),fg=rgb(s.color).map((v,i)=>v*opacity+bg[i]*(1-opacity));
    const a=luminance(bg),b=luminance(fg);return {text:node.textContent,ratio:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
   });
  });
  for(const item of contrast) assert.ok(item.ratio>=4.5,JSON.stringify(item));
  await page.screenshot({path:'/tmp/weconnect-surface-gradient.png'});
  // The focus surface follows the same tokens as record markings, independently of action surfaces.
  await page.addStyleTag({content:':root{--wc-color-record-highlight:rgb(220,235,250);--wc-color-record-accent:rgb(80,130,190)}'});
  assert.equal(await page.locator('.wc-focus-surface').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(220, 235, 250)');
  assert.equal(await page.locator('.wc-focus-surface').evaluate(el=>getComputedStyle(el).borderLeftColor),'rgb(80, 130, 190)');
  console.log('Distinct action/focus surfaces, text/input contrast, inherited record tokens and responsive layout passed at 390, 768 and 1440 px.');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
