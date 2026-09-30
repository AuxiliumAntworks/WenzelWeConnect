'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
(async () => {
  const html = execFileSync('php', ['tests/support/price_request_stops_page.php'], {cwd: root, encoding: 'utf8'});
  const browser = await chromium.launch({headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || 'chrome'});
  try {
    const page = await browser.newPage();
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/') return route.fulfill({contentType: 'text/html', body: html});
      const file = path.join(root, 'public', url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
    });
    for (const width of [1440, 1024, 390, 320]) {
      await page.setViewportSize({width, height: 1000});
      await page.goto('http://price-request-stops.test/');
      const sender = page.locator('[data-stop-side=sender]');
      const recipient = page.locator('[data-stop-side=recipient]');
      assert.equal(await sender.locator('th').count(), 5);
      assert.deepEqual(await sender.locator('td').allTextContents(), Array(5).fill('06:00–13:00 Uhr'));
      assert.match(await sender.locator('.w-pr-stop-address').innerText(), /Alpinestraße 1\s+8740 Zeltweg\s+Österreich/);
      assert.match(await recipient.innerText(), /08:00–12:00, 13:00–16:00 Uhr/);
      assert.match(await recipient.innerText(), /Anmeldung bei Tor 2 erforderlich/);
      const heading = await sender.locator('h4').boundingBox();
      const name = await sender.locator('.w-pr-stop-name').boundingBox();
      const address = await sender.locator('.w-pr-stop-address').boundingBox();
      const hours = await sender.locator('.w-pr-stop-hours').boundingBox();
      assert.ok(name.y >= heading.y + heading.height);
      assert.ok(address.y >= name.y + name.height);
      assert.ok(hours.y >= address.y + address.height);
      const a = await sender.boundingBox(), b = await recipient.boundingBox();
      if (width === 1440) {
        assert.ok(Math.abs(a.y - b.y) < 1 && b.x > a.x);
        const otherHours = await recipient.locator('.w-pr-stop-hours').boundingBox();
        assert.ok(Math.abs(hours.y - otherHours.y) < 1, 'Lade- und Entladezeiten beginnen auf gleicher Höhe');
        // A longer address on either side must resize the shared address row.
        await recipient.locator('.w-pr-stop-name').evaluate(el => el.textContent = 'Empfangslager mit einer sehr langen Firmenbezeichnung und weiteren Adresszusätzen für die Warenannahme');
        const changedHours = await sender.locator('.w-pr-stop-hours').boundingBox();
        const changedOtherHours = await recipient.locator('.w-pr-stop-hours').boundingBox();
        assert.ok(Math.abs(changedHours.y - changedOtherHours.y) < 1);
      }
      if (width <= 390) assert.ok(b.y >= a.y + a.height);
      assert.equal(await sender.evaluate(el => el.scrollWidth <= el.clientWidth), true);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
      await page.screenshot({path: `/private/tmp/price-request-stops-${width}.png`, fullPage: true});
      if (width === 1440) {
        await page.locator('.w-pr-stop-group').evaluateAll(groups => groups.forEach(group => {
          group.style.gridRow = 'span 5';
          group.append(group.querySelector('article').cloneNode(true));
        }));
        for (const index of [0, 1]) {
          const load = await sender.locator('.w-pr-stop-hours').nth(index).boundingBox();
          const unload = await recipient.locator('.w-pr-stop-hours').nth(index).boundingBox();
          assert.ok(Math.abs(load.y - unload.y) < 1, 'Auch weitere Stopps teilen die Höhe ihrer Zeitbereiche');
        }
      }
    }
    console.log('price request stops browser tests passed (1440/1024/390/320)');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
