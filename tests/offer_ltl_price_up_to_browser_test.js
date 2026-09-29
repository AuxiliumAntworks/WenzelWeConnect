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
    const errors = [];
    let payload = '';
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      if (url.pathname === '/fixture') return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php', [path.join(__dirname, 'support/intermodal_fixed_page.php'), 'block-spot', 'ltl-up-to'], {input:payload})});
      if (url.hostname !== 'fixture.invalid') return route.abort();
      const asset = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.abort();
    });
    const assertFits = async card => {
      const layout = await card.locator('.w-ltl-positions').evaluate(wrap => {
        const bounds = wrap.getBoundingClientRect();
        const elements = [...wrap.querySelectorAll('td,input,select,button,label')].filter(el => el.getClientRects().length);
        return {
          misalignedRows: [...wrap.querySelectorAll('.js-ltl-position')].filter(row => {
            const groups = new Map();
            for (const cell of row.cells) {
              const field = cell.querySelector('.uk-input,.uk-select');
              if (!field) continue;
              const cellTop = Math.round(cell.getBoundingClientRect().top);
              const group = groups.get(cellTop) || [];
              group.push(field.getBoundingClientRect());
              groups.set(cellTop, group);
            }
            return [...groups.values()].some(fields =>
              Math.max(...fields.map(rect => rect.top)) - Math.min(...fields.map(rect => rect.top)) > 1 ||
              Math.max(...fields.map(rect => rect.bottom)) - Math.min(...fields.map(rect => rect.bottom)) > 1);
          }).length,
          overflow: wrap.scrollWidth > wrap.clientWidth + 1,
          outsideViewport: bounds.left < -1 || bounds.right > innerWidth + 1,
          clipped: elements.filter(el => {
            const rect = el.getBoundingClientRect();
            return rect.left < bounds.left - 1 || rect.right > bounds.right + 1;
          }).map(el => el.tagName + ':' + (el.name || el.textContent)),
        };
      });
      assert.equal(layout.misalignedRows, 0, 'Inputs and loading-unit select must share top and bottom edges within each row');
      assert.equal(layout.overflow, false, 'LTL fields must never require horizontal scrolling');
      assert.equal(layout.outsideViewport, false, 'LTL editor must fit the viewport');
      assert.deepEqual(layout.clipped, [], 'Every field and the full checkbox label must fit');
    };
    for (const width of [1920,1440,1280,1024,768,390,320]) {
      payload = '';
      await page.setViewportSize({width,height:1000});
      await page.goto('https://fixture.invalid/fixture');
      const cards = page.locator('.js-spot-ltl-relation');
      const first = cards.first();
      const positions = first.locator('.js-ltl-position');
      await assertFits(first);
      await positions.first().screenshot({path:'/tmp/weconnect-ltl-responsive-'+width+'.png'});
      const flag = positions.first().getByLabel('Preis bis x Lademittel', {exact:true});
      assert.equal(await flag.isChecked(), true, 'Saved checkbox restored');
      assert.equal(await positions.first().locator('.js-spot-unit-price').inputValue(), '500');
      await flag.uncheck();
      assert.equal(await positions.first().locator('.js-ltl-price-basis').textContent(), 'Preis je Lademittel.');
      await flag.check();
      await first.getByRole('button', {name:'Position hinzufügen',exact:true}).click();
      assert.equal(await positions.count(), 2);
      assert.equal(await positions.last().locator('.js-ltl-price-up-to').isChecked(), false);
      await positions.last().locator('[name$="[quantity]"]').fill('3');
      await positions.last().locator('[name$="[loading_unit_code]"]').selectOption('EUR');
      await first.locator('.js-ltl-price-mode').selectOption('total');
      await first.locator('.js-ltl-total-price').fill('1000');
      assert.equal(await positions.first().locator('.js-spot-unit-price').inputValue(), '700');
      assert.equal(await positions.last().locator('.js-spot-unit-price').inputValue(), '100');
      await flag.uncheck();
      assert.equal(await positions.first().locator('.js-spot-unit-price').inputValue(), '100');
      await flag.check();
      await first.getByRole('button', {name:'Relation duplizieren',exact:true}).click();
      assert.equal(await cards.count(), 2);
      await assertFits(cards.last());
      assert.equal(await cards.last().locator('.js-ltl-price-up-to').first().isChecked(), true);
      assert.equal(await cards.last().locator('.js-spot-unit-price').first().inputValue(), '700');
      await cards.last().locator('.js-remove-ltl-position').last().click();
      assert.equal(await cards.last().locator('.js-spot-unit-price').inputValue(), '1000');
      await cards.last().locator('.js-remove-ltl-position').click();
      assert.equal(await cards.last().locator('.js-ltl-price-up-to').isChecked(), false, 'Reset must clear checkbox');
      assert.equal(await cards.last().locator('.js-ltl-price-up-to').getAttribute('value'), '1');
      await cards.last().locator('.js-remove-ltl-relation').click();
      payload = await page.locator('form').last().evaluate(form => new URLSearchParams(new FormData(form)).toString());
      assert.ok(payload.includes('price_up_to_quantity'), 'Checkbox is submitted');
      await page.reload();
      assert.equal(await cards.count(), 1);
      assert.equal(await flag.isChecked(), true, 'Save and reopen retain the checkbox');
      assert.equal(await positions.first().locator('.js-spot-unit-price').inputValue(), '700');
      await flag.scrollIntoViewIfNeeded();
      await page.screenshot({path:'/tmp/weconnect-ltl-up-to-editor-'+width+'.png'});
      await page.locator('#addSpotLtlRelation').click();
      const added = cards.last();
      assert.equal(await added.locator('.js-ltl-price-up-to').count(), 1);
      assert.equal(await added.locator('.js-ltl-price-up-to').isChecked(), false);
      await added.getByRole('button',{name:'Lademittel importieren'}).click();
      const dialog = page.getByRole('dialog');
      await dialog.locator('[data-import-text]').fill('2x 120 x 80 x 100 cm, 200 kg');
      await dialog.locator('[data-import-apply]').click();
      assert.equal(await added.locator('.js-ltl-position').count(), 1, 'Unchecked checkbox must not prevent import into empty starter row');
      assert.equal(await added.locator('.js-ltl-price-up-to').isChecked(), false);
      await assertFits(added);
    }
    assert.deepEqual(errors, []);
    console.log('LTL price up to quantity browser tests passed');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode=1; });
