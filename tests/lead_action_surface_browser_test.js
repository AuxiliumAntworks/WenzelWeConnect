"use strict";
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
 const view = fs.readFileSync(path.join(__dirname, '../app/Admin/lead_detail_view.php'), 'utf8');
 const section = view.match(/<section class="([^"]+)" aria-label="Lead im Überblick">([\s\S]*?)<div class="w-lead-action-surface__actions">/);
 assert.ok(section);
 assert.ok(section[1].split(' ').includes('w-actionbar'));
 assert.ok(!section[0].includes('wc-focus-surface'));
 const header = section[0].replace(/<\?php[\s\S]*?\?>|<\?=[\s\S]*?\?>/g, '');
 const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
 try {
  const page = await browser.newPage();
  await page.route('http://surface.test/**', route => route.fulfill({path:path.join(__dirname, '../public', new URL(route.request().url()).pathname)}));
  await page.setContent(`<html><head>${['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/lead-detail-workspace-v1442.css','assets/admin/leads.css','assets/admin/lead-detail-design-system.css'].map(p=>`<link rel="stylesheet" href="http://surface.test/${p}">`).join('')}</head><body class="wc-design-system"><main class="uk-container w-container"><div class="w-actionbar" id="reference">Referenz</div><div class="w-lead-workspace">${header}<button class="wc-button wc-button--secondary">Stammdaten bearbeiten</button><button class="wc-button wc-button--primary">Aktivität erfassen</button><button class="wc-button wc-button--secondary">PDF mit Dokumenten</button></div></div></section></div></main></body></html>`);
  for (const width of [390,768,1440]) {
   await page.setViewportSize({width,height:800});
   const result = await page.evaluate(() => {
    const el = document.querySelector('.w-lead-action-surface');
    const css = getComputedStyle(el);
    return {background:css.backgroundImage, reference:getComputedStyle(document.querySelector('#reference')).backgroundImage, colors:[el.querySelector('h2'),el.querySelector('.w-lead-action-surface__meta')].map(n=>getComputedStyle(n).color), overflow:document.documentElement.scrollWidth > innerWidth + 1};
   });
   assert.match(result.background,/linear-gradient/);
   assert.equal(result.background,result.reference);
   assert.deepEqual(result.colors,['rgb(255, 255, 255)','rgb(255, 255, 255)']);
   assert.equal(result.overflow,false);
   await page.getByRole('button',{name:'Stammdaten bearbeiten'}).focus();
   assert.equal(await page.getByRole('button',{name:'Stammdaten bearbeiten'}).evaluate(el=>document.activeElement===el),true);
  }
  console.log('Lead action surface: shared background, readable text, keyboard focus and responsive layout passed.');
 } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
