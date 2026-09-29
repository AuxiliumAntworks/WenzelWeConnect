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
      if (url.hostname !== 'fixture.invalid') return route.abort();
      if (url.pathname === '/fixture') return route.fulfill({
        contentType:'text/html; charset=utf-8',
        body:execFileSync('php', [path.join(__dirname, 'support/intermodal_fixed_page.php'), 'block-spot', 'mixed']),
      });
      const asset = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.abort();
    });
    for (const width of [1887, 1440, 1024, 768, 390]) {
      await page.setViewportSize({width, height:1000});
      await page.goto('https://fixture.invalid/fixture');
      await page.locator('.js-toggle-relation').first().waitFor();
      const geometry = await page.locator('[data-block-edit-form]').evaluate(form => {
        const bounds = form.getBoundingClientRect();
        return {
          width:bounds.width,
          children:[...form.children].filter(el => el.getBoundingClientRect().width > 0).map(el => ({
            name:el.className || el.tagName,
            width:el.getBoundingClientRect().width,
          })),
          documentWidth:document.documentElement.scrollWidth,
          viewport:document.documentElement.clientWidth,
        };
      });
      for (const child of geometry.children) {
        assert.ok(child.width <= geometry.width + 1,
          `${width}px: ${child.name} exceeds form (${child.width} > ${geometry.width})`);
      }
      assert.ok(geometry.documentWidth <= geometry.viewport + 1, `${width}px: page overflows horizontally`);
      assert.equal(await page.locator('.w-block-save-dock__actions > *').count(), 5);
    }
    console.log('Offer block width: LTL/FTL editor and save actions fit desktop, tablet and mobile.');
  } finally {
    await browser.close();
  }
})().catch(error => {console.error(error); process.exitCode = 1;});
