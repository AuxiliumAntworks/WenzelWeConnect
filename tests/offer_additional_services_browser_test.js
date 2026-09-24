'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
const render = mode => execFileSync('php', [path.join(__dirname, 'support/offer_additional_services_page.php'), mode], {encoding:'utf8'});

(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const javaScriptEnabled of [true, false]) {
      const page = await browser.newPage({javaScriptEnabled});
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.route('**/*', route => {
        const request = route.request(), url = new URL(request.url());
        assert.equal(url.hostname, 'fixture.invalid');
        if (request.method() === 'POST') return route.fulfill({contentType:'text/html; charset=utf-8', body:render('snapshot')});
        if (url.pathname === '/fixture') return route.fulfill({contentType:'text/html; charset=utf-8', body:render('central')});
        const asset = path.join(root, 'public', url.pathname);
        return fs.existsSync(asset) ? route.fulfill({path:asset}) : route.abort();
      });
      async function ready() {
        if (javaScriptEnabled) await page.evaluate(async () => {
          await Promise.all(Array.from(document.querySelectorAll('textarea')).map(t => t._wenzelEditorJS?.isReady));
        });
      }
      async function clickPost(label) {
        const posted = page.waitForRequest(request => request.method() === 'POST');
        await Promise.all([page.waitForEvent('load'), page.getByRole('button', {name:label, exact:true}).click()]);
        const request = await posted;
        await ready();
        return {url:new URL(request.url()), data:new URLSearchParams(request.postData())};
      }
      await page.goto('https://fixture.invalid/fixture');
      await ready();
      assert.equal(await page.locator('[data-service-filter="country"]').inputValue(), 'AT');
      assert.equal(await page.locator('[data-service-filter="freight-type"]').inputValue(), 'ltl');
      assert.equal(await page.locator('[data-service-filter="service-type"]').inputValue(), 'additional_service');
      assert.equal(await page.locator('[data-service-filter="country"]').isDisabled(), true);
      const takeover = await clickPost('Leistungen übernehmen und bearbeiten');
      assert.equal(takeover.url.pathname, '/system/offers/block-edit/', 'Takeover must avoid DirectorySlash redirects');
      assert.equal(takeover.url.searchParams.get('force_takeover_additional_services'), '1');
      assert.equal(takeover.data.getAll('takeover_additional_services_marker').at(-1), '1', 'PHP must receive the clicked takeover marker after the hidden default');
      assert.equal(takeover.data.get('_csrf'), 'fixture-csrf');
      assert.equal(takeover.data.get('offer_id'), '1');
      assert.equal(takeover.data.get('id'), '10');
      if (javaScriptEnabled) assert.equal(JSON.parse(takeover.data.get('content')).blocks[0].data.text, 'Einleitung');
      const price = page.locator('[name="service_price_value[0]"]');
      assert.equal(await price.inputValue(), '8.50');
      await price.fill('12.50');
      const saved = await clickPost('Baustein speichern');
      assert.equal(saved.data.get('service_price_value[0]'), '12.50');
      assert.equal(saved.data.get('save_action'), 'save');
      assert.equal(saved.url.search, '', 'Regular save must not repeat the takeover');
      assert.equal(saved.data.has('takeover_additional_services_marker'), false);
      const next = await clickPost('Speichern und weiter');
      assert.equal(next.data.get('save_action'), 'save_next', 'Editor must retain the selected navigation action');
      await page.goto('https://fixture.invalid/fixture');
      await ready();
      const ordinary = await clickPost('Baustein speichern');
      assert.equal(ordinary.url.search, '');
      assert.equal(ordinary.data.get('takeover_additional_services_marker'), '0', 'Ordinary save must not take over central services');
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('offer additional services browser test passed (with and without JavaScript)');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
