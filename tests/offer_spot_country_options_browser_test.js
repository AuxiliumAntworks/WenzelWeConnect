'use strict';
// Standalone DOM/browser regression; no production connection or application login.
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');
const asset = name => path.join(__dirname, '../public/assets/admin/', name);
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport:{width:1280,height:800}});
    await page.setContent('<style>body{margin:32px}.fixture{width:160px;margin-left:auto}input{box-sizing:border-box;width:100%;height:40px}</style><div class="fixture"><select class="js-country-select js-spot-lazy-options" data-spot-options="country" data-selected="CH"><option value="CH">CH</option></select></div>');
    await page.addStyleTag({path:asset('admin-pro.css')});
    await page.addScriptTag({path:asset('offer-spot-options.js')});
    await page.evaluate(() => {
      window.catalog = '<option value="AT" selected>Österreich</option><option value="CH">Schweiz</option><option value="FR">Frankreich</option><option value="NL">Niederlande</option><option value="GB">Vereinigtes Königreich Großbritannien und Nordirland</option>';
      WenzelSpotOptions.hydrate(document, catalog, '');
    });
    assert.equal(await page.locator('select').inputValue(), 'CH');
    assert.equal(await page.locator('select option').count(), 5);
    await page.evaluate(() => {
      const select = document.querySelector('select');
      select.value = 'NL';
      WenzelSpotOptions.hydrate(document, catalog, '');
    });
    assert.equal(await page.locator('select').inputValue(), 'NL', 'Repeated initialization preserves user selection');
    const newStops = await page.evaluate(() => ['FR','AX'].map(country => {
      const select = document.createElement('select');
      select.innerHTML = WenzelSpotOptions.countryHtml(catalog, country);
      return {value:select.value, count:select.options.length, selected:select.querySelectorAll('[selected]').length};
    }));
    assert.deepEqual(newStops, [{value:'FR',count:5,selected:1},{value:'AX',count:6,selected:1}]);
    assert.equal(await page.evaluate(() => {
      const root = document.createElement('div');
      root.innerHTML = '<select class="js-spot-lazy-options" data-spot-options="country" data-selected="AX"><option value="AX">Åland</option></select>';
      WenzelSpotOptions.hydrate(root, catalog, '');
      return root.querySelector('select').value;
    }), 'AX', 'Historical country absent from active catalog remains selected');
    await page.evaluate(() => {
      for (let i = 0; i < 85; i++) document.querySelector('select').add(new Option('Testland ' + i, 'TEST' + i));
    });
    await page.addScriptTag({path:asset('country-select.js')});
    await page.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
    const input = page.locator('.w-country-combobox-input');
    await input.focus();
    assert.equal(await page.locator('.w-country-combobox-option').count(), 90, 'Full catalog is visible without an arbitrary 80-country limit');
    const list = page.locator('.w-country-combobox-list');
    const desktop = await list.boundingBox();
    assert.ok(desktop.width >= 380, 'Dropdown is wider than the 160px field');
    assert.ok(desktop.x >= 16 && desktop.x + desktop.width <= 1264, 'Right edge remains within desktop viewport');
    await input.fill('konigreich');
    assert.equal(await page.locator('.w-country-combobox-option').count(), 1);
    await page.locator('.w-country-combobox-option').click();
    assert.equal(await page.locator('select').inputValue(), 'GB', 'Long country name remains selectable');
    await input.evaluate(el => el.blur());
    await page.waitForTimeout(160);
    await input.focus();
    for (const width of [375, 320]) {
      await page.setViewportSize({width,height:800});
      await page.waitForTimeout(80);
      const rect = await list.boundingBox();
      assert.ok(rect.x >= 15 && rect.x + rect.width <= width - 15, 'Dropdown fits mobile viewport '+width);
      assert.equal(await list.evaluate(el => el.scrollWidth <= el.clientWidth), true, 'Long names wrap without horizontal scrolling');
    }
    await page.screenshot({path:require('node:os').tmpdir() + '/weconnect-country-dropdown-mobile.png'});
    console.log('offer spot country options browser tests passed');
  } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exitCode=1;});
