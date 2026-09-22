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
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/system/offers') return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php', [path.join(__dirname, 'support/offer_list_filters_page.php'), 'layout_rows=1&download_tooltip=1'])});
      const file = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
    });
    for (const width of [1440, 390]) {
      await page.setViewportSize({width, height:1000});
      await page.goto('http://offers.test/system/offers');
      const badge = page.locator(width > 760 ? '.w-offer-list-status > .uk-label' : '.w-mobile-offer-summary__status > .uk-label');
      await badge.hover();
      const tooltip = page.locator('.uk-tooltip.uk-active');
      await tooltip.waitFor({state:'visible'});
      assert.equal(await tooltip.innerText(), 'Zuletzt heruntergeladen am 21.09.2026 um 13:28 Uhr');
      assert.equal(page.url(), 'http://offers.test/system/offers');
      await page.mouse.move(0, 0);
      await badge.focus();
      await tooltip.waitFor({state:'visible'});
    }
    console.log('Download tooltip visible on hover and keyboard focus at desktop and mobile widths.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
