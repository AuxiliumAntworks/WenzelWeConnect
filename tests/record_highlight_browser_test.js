'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright');
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    await page.route('http://records.test/**', route => route.fulfill({path:path.join(__dirname,'../public',new URL(route.request().url()).pathname)}));
    await page.setContent(`<html><head>
      <link rel="stylesheet" href="http://records.test/vendor/uikit/uikit.min.css">
      <link rel="stylesheet" href="http://records.test/assets/admin/admin-pro.css">
      <link rel="stylesheet" href="http://records.test/assets/admin/offer-pane.css">
      <link rel="stylesheet" href="http://records.test/assets/design-system/wc-design-system.css">
      </head><body class="wc-design-system"><table class="wc-table uk-table uk-table-hover"><tbody>
      <tr id="record" class="w-row-link-enabled" tabindex="0"><td>Datensatz</td><td><span class="wc-badge wc-badge--success">Erledigt</span></td></tr>
      <tr id="plain"><td>Weiterer Datensatz</td><td>Offen</td></tr>
      </tbody></table></body></html>`);
    const row = page.locator('#record');
    const color = locator => locator.evaluate(el => getComputedStyle(el).backgroundColor);
    const statusBefore = await color(page.locator('.wc-badge--success'));
    for (const width of [390,1440]) {
      await page.setViewportSize({width,height:700});
      await row.hover();
      await assert.doesNotReject(() => page.waitForFunction(() => getComputedStyle(document.querySelector('#record')).backgroundColor === 'rgb(231, 242, 255)'));
      await page.mouse.move(0,600);
      await row.focus();
      assert.equal(await color(row),'rgb(231, 242, 255)');
      assert.match(await row.evaluate(el => getComputedStyle(el).outlineColor), /rgb\(100, 155, 214\)/);
      await row.evaluate(el => el.blur());
      await page.locator('#plain').hover();
      await page.waitForFunction(() => getComputedStyle(document.querySelector('#plain')).backgroundColor === 'rgb(231, 242, 255)');
    }
    await page.mouse.move(0,600);
    await row.evaluate(el => el.classList.add('wc-offer-pane-selected'));
    for (const width of [390,1440]) {
      await page.setViewportSize({width,height:700});
      assert.equal(await color(row.locator('td').first()),'rgb(231, 242, 255)');
      await row.hover();
      assert.equal(await color(row.locator('td').first()),'rgb(231, 242, 255)');
      assert.equal(await color(page.locator('.wc-badge--success')),statusBefore);
    }
    await row.evaluate(el => el.classList.remove('wc-offer-pane-selected'));
    assert.equal(await color(row.locator('td').first()),'rgba(0, 0, 0, 0)');
    await page.mouse.move(0,600);
    await page.evaluate(() => {location.hash = 'record';});
    await page.locator('#record td').first().evaluate(el => {
      for (const animation of el.getAnimations()) { animation.pause(); animation.currentTime = 500; }
    });
    assert.equal(await color(page.locator('#record td').first()),'rgb(231, 242, 255)');
    await page.emulateMedia({reducedMotion:'reduce'});
    assert.equal(await color(page.locator('#record td').first()),'rgb(231, 242, 255)');
    assert.equal(await color(page.locator('.wc-badge--success')),statusBefore);
    await page.screenshot({path:'/tmp/weconnect-record-highlight.png'});
    console.log('Record hover, keyboard focus, pane selection, target highlight, reduced motion and unchanged status colors passed.');
  } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exitCode=1;});
