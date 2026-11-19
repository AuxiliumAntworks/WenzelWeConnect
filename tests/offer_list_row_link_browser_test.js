'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

(async () => {
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 1000}});
    await page.context().route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/system/offers') return route.fulfill({contentType: 'text/html; charset=utf-8', body: execFileSync('php', [path.join(__dirname, 'support/offer_list_filters_page.php'), url.search.slice(1)])});
      if (url.pathname.startsWith('/system/offers/')) return route.fulfill({contentType: 'text/html', body: 'Destination'});
      const file = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path: file}) : route.abort();
    });
    const list = 'http://offers.test/system/offers?scope=mine&layout_rows=1&approval=1';
    for (const selector of ['.w-offer-number-nowrap', 'td.wc-owner-cell .wc-owner-avatar', '.w-offer-list-customer', '.w-offer-list-valid-until', '.w-offer-list-status > .uk-label']) {
      await page.goto(list);
      assert.equal(await page.locator('#offer-1').getAttribute('data-row-link'), '/system/offers/show?id=1');
      await page.locator('#offer-1 ' + selector).first().click();
      await page.waitForURL('**/system/offers/show?id=1');
    }
    for (const key of ['Enter', 'Space']) {
      await page.goto(list);
      await page.locator('#offer-1').focus();
      await page.keyboard.press(key);
      await page.waitForURL('**/system/offers/show?id=1');
    }
    for (const action of ['edit', 'approval']) {
      await page.goto(list);
      await page.locator('.w-offer-list-actions a[href*="/offers/' + action + '?"]').click();
      await page.waitForURL(url => url.pathname === '/system/offers/' + action);
    }
    await page.goto(list);
    const popupPromise = page.waitForEvent('popup');
    // Nutzerauftrag 12.11.2026: PDF-Icon steht links vom Status, nicht mehr in der Aktionszeile.
    assert.equal(await page.locator('.w-offer-list-actions a[href*="/offers/pdf?"]').count(), 0);
    await page.locator('.w-offer-list-status-row > a[href*="/offers/pdf?"]').click();
    const popup = await popupPromise;
    await popup.waitForURL('**/system/offers/pdf?id=1');
    assert.equal(page.url(), list);
    await popup.close();
    await page.setViewportSize({width: 390, height: 844});
    await page.locator('.w-mobile-offer-card-link').click({position: {x: 10, y: 10}});
    await page.waitForURL('**/system/offers/show?id=1');
    console.log('Offer row navigation: cells, keyboard, separate actions and mobile passed.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
