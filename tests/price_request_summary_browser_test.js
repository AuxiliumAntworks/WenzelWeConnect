'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const cases = ['standard','custom','empty','long','multiple'];
  const pages = Object.fromEntries(cases.map(scenario => [scenario, execFileSync('php', ['tests/support/price_request_summary_page.php', scenario], {cwd:root, encoding:'utf8'})]));
  const browser = await chromium.launch({headless:true, channel:process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (pages[url.pathname.slice(1)]) return route.fulfill({contentType:'text/html', body:pages[url.pathname.slice(1)]});
      const file = path.join(root, 'public', url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
    });
    for (const width of [1440,1024,768,390,320]) {
      await page.setViewportSize({width, height:1000});
      for (const scenario of cases) {
        await page.goto('http://price-summary.test/'+scenario);
        const summary = page.getByRole('region', {name:'Preisanfrage #16', exact:true});
        assert.equal(await summary.isVisible(), true);
        assert.equal(await summary.getByRole('heading', {name:'Preisanfrage #16', exact:true}).count(), 1);
        assert.equal(await page.getByRole('heading', {level:1}).count(), 1);
        assert.equal(await summary.getByText('0 Preisantworten', {exact:true}).isVisible(), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1), true, `No overflow at ${width}px / ${scenario}`);
        assert.equal(await summary.evaluate(el => el.scrollWidth <= el.clientWidth+1), true, 'Long content stays within focus surface');
        if (scenario !== 'empty') {
          const addresses = summary.locator('dd');
          assert.equal(await addresses.count(), 2);
          const from = await addresses.nth(0).boundingBox(), to = await addresses.nth(1).boundingBox();
          if (width>700) assert.ok(Math.abs(from.y-to.y)<=1, 'Desktop address columns align');
          else assert.ok(to.y>=from.y+from.height, 'Mobile addresses stack without overlap');
          assert.equal((await summary.innerText()).split('Grazer Straße 54a').length-1, 1);
        }
        if (scenario==='standard' && [1440,390].includes(width)) await summary.screenshot({path:`/private/tmp/price-request-summary-${width}.png`});
      }
    }
    assert.deepEqual(errors, []);
    console.log('Price request summary: five viewport widths, custom/long/missing routes and multiple relations passed.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
