'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const html = execFileSync('php', [path.join(__dirname, 'support/dashboard_kpi_page.php')]);
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/') return route.fulfill({contentType: 'text/html', body: html});
      const file = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(file) ? route.fulfill({path: file}) : route.abort();
    });
    for (const [width, height, columns] of [[320, 740, 2], [390, 844, 2], [430, 932, 2], [640, 900, 2], [760, 1024, 2], [768, 1024, 2], [1440, 900, 5], [600, 360, 1]]) {
      await page.setViewportSize({width, height});
      await page.goto('http://dashboard.test/');
      await page.locator('.w-dashboard-kpi-grid svg').first().waitFor();
      // Wait for UIkit's grid update after icon insertion.
      await page.waitForTimeout(150);
      const cards = page.locator('.w-dashboard-kpi-grid .w-kpi');
      assert.equal(await cards.count(), 5);
      const boxes = await cards.evaluateAll(elements => elements.map(el => {
        const {x, y, width, height} = el.getBoundingClientRect();
        return {x, y, width, height};
      }));
      assert.equal(boxes.filter(box => Math.abs(box.y - boxes[0].y) < 1).length, columns, `${width}: column count`);
      for (let i = 1; i < columns; i++) {
        assert.ok(boxes[i].x >= boxes[i - 1].x + boxes[i - 1].width + 10, `${width}: horizontal spacing`);
      }
      if (columns === 2) {
        assert.ok(boxes[2].y >= boxes[0].y + boxes[0].height + 10, `${width}: row spacing`);
        assert.ok(Math.abs(boxes[4].width - boxes[0].width) < 1, `${width}: last card stays half width`);
      }
      const dataCards = page.locator('.w-dashboard-data-grid .w-kpi');
      assert.equal(await dataCards.count(), 8);
      const dataBoxes = await dataCards.evaluateAll(elements => elements.map(el => {
        const {x, y, width, height} = el.getBoundingClientRect();
        return {x, y, width, height};
      }));
      const dataColumns = width === 1440 ? 4 : columns;
      assert.equal(dataBoxes.filter(box => Math.abs(box.y - dataBoxes[0].y) < 1).length, dataColumns, `${width}: data dashboard columns`);
      if (dataColumns === 2) {
        assert.ok(dataBoxes[1].x >= dataBoxes[0].x + dataBoxes[0].width + 10, `${width}: data dashboard column gap`);
        assert.ok(dataBoxes[2].y >= dataBoxes[0].y + dataBoxes[0].height + 10, `${width}: data dashboard row gap`);
      }
      assert.equal(await dataCards.nth(5).locator('.w-kpi-value').innerText(), '—');
      assert.equal(await dataCards.first().locator('.w-kpi-value').innerText(), '1.234.567');
      const holidayRows = page.locator('.w-dashboard-holidays tbody tr');
      assert.equal(await holidayRows.count(), 3);
      const holidayBoxes = await holidayRows.evaluateAll(elements => elements.map(el => {
        const {x, y, width, height} = el.getBoundingClientRect();
        return {x, y, width, height};
      }));
      const portraitMobile = width <= 640 && height > width;
      assert.equal(holidayBoxes.filter(box => Math.abs(box.y - holidayBoxes[0].y) < 1).length, portraitMobile ? 2 : 1, `${width}: holiday columns`);
      if (portraitMobile) {
        assert.ok(holidayBoxes[1].x >= holidayBoxes[0].x + holidayBoxes[0].width + 10, `${width}: holiday column gap`);
        assert.ok(holidayBoxes[2].y >= holidayBoxes[0].y + Math.max(holidayBoxes[0].height, holidayBoxes[1].height) + 10, `${width}: holiday row gap`);
        assert.ok(Math.abs(holidayBoxes[2].width - holidayBoxes[0].width) < 1, `${width}: last holiday stays half width`);
        assert.equal(await holidayRows.evaluateAll(rows => rows.some(row => row.scrollWidth > row.clientWidth + 1)), false, `${width}: holiday content fits`);
      }
      assert.ok((await holidayRows.nth(2).innerText()).includes('AT, BE, DE, ES, FR, HR, IT, LU, PL, PT, SI, SK'));
      for (const row of await holidayRows.all()) {
        const badgeLayout = await row.locator('.uk-label').evaluate(badge => {
          const box = badge.getBoundingClientRect();
          const range = document.createRange();
          range.selectNodeContents(badge);
          const text = range.getBoundingClientRect();
          const cell = badge.closest('td').getBoundingClientRect();
          return {
            centered: Math.abs((text.top + text.bottom) / 2 - (box.top + box.bottom) / 2) < 2,
            fits: box.left >= cell.left && box.right <= cell.right + 1 && text.left >= box.left && text.right <= box.right + 1 && text.bottom <= box.bottom,
          };
        });
        assert.ok(badgeLayout.centered, `${width}: country badge text vertically centered`);
        assert.ok(badgeLayout.fits, `${width}: all country codes fit in the badge and cell`);
      }
      if (width <= 760) {
        for (const row of [holidayRows.nth(0), holidayRows.nth(1)]) {
          const date = await row.locator('.w-dashboard-holiday-date strong').boundingBox();
          const badge = await row.locator('.uk-label').boundingBox();
          const name = await row.locator('.w-dashboard-holiday-name').boundingBox();
          assert.ok(badge.x >= date.x + date.width + 3, `${width}: country sits right of date`);
          assert.ok(Math.abs(date.y + date.height / 2 - badge.y - badge.height / 2) < 2, `${width}: date and country share one line`);
          assert.ok(name.y >= badge.y + badge.height, `${width}: holiday name follows the header`);
        }
      } else {
        const date = await holidayRows.first().locator('.w-dashboard-holiday-date').boundingBox();
        const name = await holidayRows.first().locator('.w-dashboard-holiday-name').boundingBox();
        const countries = await holidayRows.first().locator('.w-dashboard-holiday-countries').boundingBox();
        assert.ok(date.x < name.x && name.x < countries.x, `${width}: desktop column order retained`);
      }
      const fuelRows = page.locator('.w-dashboard-fuel-table tbody tr');
      assert.equal(await fuelRows.count(), 5, 'Desktop history retained in document');
      assert.equal(await page.locator('.w-dashboard-fuel-table tbody tr:visible').count(), width <= 640 ? 1 : 5, `${width}: visible fuel entries`);
      assert.equal(await fuelRows.first().locator('td').first().innerText(), '28.09.2026');
      assert.ok((await fuelRows.first().innerText()).includes('1,567 EUR'));
      assert.equal(await page.locator('#treibstoffpreise .uk-alert-warning').isVisible(), true, 'Cache warning retained');
      assert.equal(await page.locator('#treibstoffpreise a[href="/system/tools/fuel-table"]').isVisible(), true, 'Full price history remains reachable');
      assert.equal(await page.locator('.w-dashboard-fuel-current-label').isVisible(), width <= 640);
      if (width === 390 || width === 320) {
        await page.locator('.w-dashboard-holidays').screenshot({path: `/tmp/weconnect-dashboard-holidays-${width}.png`});
        await page.locator('#datendashboard').screenshot({path: `/tmp/weconnect-dashboard-data-${width}.png`});
        await page.locator('#treibstoffpreise').screenshot({path: `/tmp/weconnect-dashboard-fuel-${width}.png`});
      }
      if (width === 390 || width === 1440) {
        const tooltip = page.locator('.uk-tooltip.uk-active');
        const countryBadge = holidayRows.first().locator('.uk-label');
        await countryBadge.hover();
        await tooltip.waitFor({state: 'visible'});
        assert.equal(await tooltip.innerText(), 'Deutschland', `${width}: full country name on hover`);
        assert.equal(await countryBadge.innerText(), 'DE', 'Badge retains country code');
        await page.mouse.move(0, 0);
        await tooltip.waitFor({state: 'hidden'});
        const countryGroup = holidayRows.nth(2).locator('.uk-label');
        await countryGroup.focus();
        await tooltip.waitFor({state: 'visible'});
        const fullNames = 'Österreich, Belgien, Deutschland, Spanien, Frankreich, Kroatien, Italien, Luxemburg, Polen, Portugal, Slowenien, Slowakei';
        assert.equal(await tooltip.innerText(), fullNames, `${width}: all full country names on keyboard focus`);
        assert.equal(await countryGroup.getAttribute('aria-label'), fullNames, 'Country names accessible to screen readers');
        await countryGroup.evaluate(el => el.blur());
        await tooltip.waitFor({state: 'hidden'});
      }
      assert.equal(await page.locator('.w-dashboard-kpi-grid .w-kpi, .w-dashboard-data-grid .w-kpi').evaluateAll(elements => elements.some(el => {
        const card = el.getBoundingClientRect();
        return [...el.querySelectorAll('.w-kpi-label, .w-kpi-value, .w-small, svg')].some(content => {
          const box = content.getBoundingClientRect();
          return box.left < card.left || box.right > card.right || box.bottom > card.bottom || content.scrollWidth > content.clientWidth + 1;
        });
      })), false, `${width}: card text and icons stay visible`);
      assert.deepEqual(await cards.evaluateAll(elements => elements.map(el => el.getAttribute('href'))), [
        '/system/offers?scope=mine', '/system/offers?status=draft', '/system/offers?status=sent', '/system/offers?status=accepted', '/system/customers',
      ]);
    }
    assert.deepEqual(errors, []);
    console.log('Dashboard layout: KPIs, holidays, data dashboard and fuel entries passed on mobile, tablet and desktop.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
