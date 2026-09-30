'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');

(async () => {
  const html = execFileSync('php', ['tests/support/mail_offer_page.php', 'price'], {cwd: root, encoding: 'utf8'});
  const browser = await chromium.launch({headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/') return route.fulfill({contentType: 'text/html; charset=utf-8', body: html});
      const file = path.join(root, 'public', url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
    });
    for (const width of [1440, 1024, 390]) {
      await page.setViewportSize({width, height: 1000});
      await page.goto('http://price-alignment.test/');
      await page.locator('#spotQuickContactSearch').waitFor();
      const check = async () => {
        const boxes = await Promise.all(['#spotQuickCustomerSearch', '#spotQuickContactSearch', '#spotQuickRequestType'].map(id => page.locator(id).boundingBox()));
        assert.ok(boxes.every(Boolean));
        if (width >= 960) {
          assert.ok(Math.max(...boxes.map(b => b.y)) - Math.min(...boxes.map(b => b.y)) <= 1, `Field tops align at ${width}px: ${JSON.stringify(boxes)}`);
          assert.ok(Math.max(...boxes.map(b => b.height)) - Math.min(...boxes.map(b => b.height)) <= 1, 'Matching control heights');
        } else {
          assert.ok(boxes[1].y >= boxes[0].y + boxes[0].height && boxes[2].y >= boxes[1].y + boxes[1].height, 'Mobile fields stack without overlap');
        }
        assert.ok(boxes.every(b => b.x >= 0 && b.x + b.width <= width + 1), 'All three controls stay within viewport');
      };
      await check();
      await page.screenshot({path: `/private/tmp/price-request-alignment-${width}.png`, fullPage: true});
      await page.getByRole('button', {name: 'Unternehmen entfernen', exact: true}).click();
      assert.equal(await page.locator('#spotQuickCustomer').inputValue(), '');
      assert.equal(await page.locator('#spotQuickContactSearch').isDisabled(), true);
      await check();
    }
    assert.deepEqual(errors, []);
    console.log('Price-request field alignment passed: 1440/1024/390px, selected and empty customer.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
