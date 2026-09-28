'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const sample = '1x 120 x 80 x 190 cm, 230 kg\\\n2x 120 x 80 x 125 cm, 144 kg\\\n1x 200 x 120 x 90 cm, 190 kg\\\n1x 115 x 103 x 206 cm, 185 kg\\\n1x 140 x 123 x 210 cm, 408 kg';
(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/fixture') return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php', [path.join(__dirname, 'support/intermodal_fixed_page.php'), 'block-spot', 'ltl'])});
      if (url.hostname !== 'fixture.invalid') return route.abort();
      const asset = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.abort();
    });
    const fields = relation => relation.locator('[name]').evaluateAll(inputs => inputs.map(input => [input.name, input.value]));
    const positions = relation => relation.locator('.js-ltl-position');
    for (const width of [1440, 390]) {
      await page.setViewportSize({width, height:1000});
      await page.goto('https://fixture.invalid/fixture');
      const relation = page.locator('.js-spot-ltl-relation').first();
      const other = await fields(page.locator('.js-spot-ltl-relation').nth(1));
      const before = await fields(relation);
      await relation.getByRole('button', {name:'Lademittel importieren'}).click();
      const dialog = page.getByRole('dialog');
      await dialog.locator('[data-import-text]').fill(sample + '\ninvalid');
      assert.equal(await dialog.locator('[data-import-apply]').isDisabled(), true);
      await page.keyboard.press('Escape');
      assert.deepEqual(await fields(relation), before, 'Cancel leaves the relation untouched');
      await relation.getByRole('button', {name:'Lademittel importieren'}).click();
      await dialog.locator('[data-import-text]').fill(sample);
      assert.equal(await dialog.locator('tbody tr').count(), 5);
      const bounds = await dialog.boundingBox();
      assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width, 'Dialog fits mobile and desktop');
      await page.screenshot({path:'/tmp/offer-loading-import-dialog-' + width + '.png'});
      await dialog.locator('[data-import-unit]').selectOption('EUR');
      await dialog.locator('[data-import-apply]').click();
      assert.equal(await positions(relation).count(), 6, 'Existing position is retained');
      assert.equal(await positions(relation).nth(2).locator('[name$="[quantity]"]').inputValue(), '2');
      assert.equal(await positions(relation).nth(2).locator('[name$="[weight_kg]"]').inputValue(), '144');
      assert.equal(await positions(relation).nth(1).locator('[name$="[height_cm]"]').inputValue(), '190');
      assert.equal(await positions(relation).nth(1).locator('[name$="[loading_unit_code]"]').inputValue(), 'EUR');
      assert.deepEqual(await fields(page.locator('.js-spot-ltl-relation').nth(1)), other, 'Other relation is untouched');

      // New relations reuse their empty starter row; total weight must not overwrite imported values.
      await page.locator('#addSpotLtlRelation').click();
      const added = page.locator('.js-spot-ltl-relation').nth(3);
      await added.getByRole('button', {name:'Lademittel importieren'}).click();
      await dialog.locator('[data-import-text]').fill(sample);
      await dialog.locator('[data-import-apply]').click();
      assert.equal(await positions(added).count(), 5);
      await added.locator('.js-ltl-price-mode').selectOption('total');
      await added.locator('.js-ltl-total-price').fill('600');
      await added.locator('.js-ltl-weight-mode').selectOption('total');
      await added.locator('.js-ltl-total-weight').fill('1200');
      const oldWeight = await positions(added).first().locator('[name$="[weight_kg]"]').inputValue();
      await added.getByRole('button', {name:'Lademittel importieren'}).click();
      assert.equal(await dialog.locator('[data-import-weight-notice]').isVisible(), true);
      await dialog.locator('[data-import-text]').fill('2x 120 x 80 x 125 cm, 144 kg');
      await dialog.locator('[data-import-weight]').selectOption('unit');
      await dialog.locator('[data-import-apply]').click();
      assert.equal(await added.locator('.js-ltl-weight-mode').inputValue(), 'positions');
      assert.equal(await positions(added).first().locator('[name$="[weight_kg]"]').inputValue(), oldWeight);
      assert.equal(await positions(added).last().locator('[name$="[weight_kg]"]').inputValue(), '288');
      assert.equal(await positions(added).last().locator('[name$="[price]"]').inputValue(), '75');

      await positions(added).nth(2).locator('.js-remove-ltl-position').click();
      await added.getByRole('button', {name:'Relation duplizieren', exact:true}).click();
      const copy = page.locator('.js-spot-ltl-relation').last();
      const sourceCount = await positions(added).count();
      await copy.getByRole('button', {name:'Lademittel importieren'}).click();
      await dialog.locator('[data-import-text]').fill('1x 20 x 30 x 40 cm, 50 kg');
      await dialog.locator('[data-import-apply]').click();
      assert.equal(await positions(copy).count(), sourceCount + 1, 'Import works on a duplicate');
      assert.equal(await positions(added).count(), sourceCount, 'Duplicate import does not modify original');
      const posted = await page.locator('[data-block-edit-form]').evaluate(form => [...new FormData(form).entries()]);
      const names = posted.filter(([name]) => name.includes('[positions]')).map(([name]) => name);
      assert.equal(new Set(names).size, names.length, 'Position names remain unique after delete/duplicate/import');
      assert.ok(posted.some(([name, value]) => name.endsWith('[dimensions]') && value === '20 x 30 cm'));
      assert.ok(!posted.some(([name]) => name.startsWith('import')), 'Import helpers are not posted');
      const stored = JSON.parse(execFileSync('php', ['-r',
        'require $argv[1]; parse_str(stream_get_contents(STDIN), $post); echo json_encode(\\App\\Services\\OfferFreightSpotService::ltlGroups(\\App\\Services\\OfferFreightSpotService::rowsFromPost($post, ["EUR"=>"Europalette"])));',
        path.join(__dirname, 'support/offer_freight_spot_bootstrap.php')
      ], {input:new URLSearchParams(posted).toString(), encoding:'utf8'}));
      assert.equal(stored[0].positions[2].quantity, '2');
      assert.equal(stored[0].positions[2].weight_kg, '144');
      assert.equal(stored[0].positions[1].pallet_height_cm, '190');
      assert.equal(stored.at(-1).positions.at(-1).dimensions, '20 x 30 cm');
      assert.equal(stored.at(-1).positions.at(-1).weight_kg, '50');
      await page.screenshot({path:'/tmp/offer-loading-import-' + width + '.png'});
    }
    assert.deepEqual(errors, []);
    console.log('Loading import browser tests passed (desktop/mobile, existing/new/duplicated relations).');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
