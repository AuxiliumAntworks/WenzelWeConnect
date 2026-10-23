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
    page.on('pageerror', error => errors.push(error.message));
    async function assertHeaderPageBreak(card) {
      const control = card.locator('.js-relation-page-break');
      assert.equal(await control.count(), 1, 'Each relation has one PDF setting');
      assert.equal(await control.evaluate(el =>
        el.parentElement.matches('.w-spot-relation-head > .w-actions') &&
        el.previousElementSibling === null &&
        el.nextElementSibling.matches('.js-duplicate-ftl-relation, .js-duplicate-ltl-relation')
      ), true, 'PDF setting remains in the actions before duplicate');
      assert.equal(await control.locator('label').count(), 0, 'No visible label');
      assert.equal(await control.getByRole('combobox', {name:'Seitenumbruch im PDF'}).isVisible(), true);
      const select = await control.locator('select').boundingBox();
      for (const button of await card.locator('.w-spot-relation-head > .w-actions > button').all()) {
        const buttonBox = await button.boundingBox();
        assert.ok(Math.abs(select.height - buttonBox.height) <= 1, 'PDF setting matches action button height');
      }
      const head = await card.locator('.w-spot-relation-head').boundingBox();
      assert.equal(await card.locator('.w-spot-relation-head').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(243, 244, 246)', 'Relation header has a light grey background');
      assert.ok(select.width <= 237, 'PDF setting stays compact');
      assert.ok(select.x >= head.x && select.x + select.width <= head.x + head.width + 1, 'PDF setting fits header');
      assert.ok(select.y >= head.y && select.y + select.height <= head.y + head.height + 1, 'PDF setting stays inside header');
    }
    let submitted;
    await page.route('**/*', route => {
      const request = route.request(), url = new URL(request.url());
      if (request.method() === 'POST') {
        submitted = new URLSearchParams(request.postData());
        return route.fulfill({contentType:'text/html', body:'Gespeichert'});
      }
      if (url.pathname === '/fixture') return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php',[path.join(__dirname,'support/intermodal_fixed_page.php'),'block-spot'])});
      if (url.hostname !== 'fixture.invalid') return route.abort();
      const asset = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.abort();
    });
    await page.goto('https://fixture.invalid/fixture');
    for (const width of [1440, 390]) {
      await page.setViewportSize({width, height:1000});
      await page.goto('https://fixture.invalid/fixture');
      const cards = page.locator('.js-spot-ftl-relation');
      const first = cards.first();
      await assertHeaderPageBreak(first);
      for (const card of await page.locator('.js-spot-ltl-relation').all()) await assertHeaderPageBreak(card);
      const toggle = first.locator('.js-toggle-relation');
      const breakSelect = first.locator('[name$="[relation_page_break]"]');
      assert.equal(await breakSelect.inputValue(), 'none');
      await breakSelect.selectOption('both');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
      assert.equal(await first.locator('.js-relation-route-summary').textContent(), '8401 Kalsdorf → 80331 München');
      const before = await page.locator('[data-block-edit-form]').evaluate(form => [...new FormData(form).entries()]);
      await toggle.click();
      assert.equal(await first.locator('.js-ftl-positions').isVisible(), false);
      await assertHeaderPageBreak(first);
      assert.deepEqual(await page.locator('[data-block-edit-form]').evaluate(form => [...new FormData(form).entries()]), before, 'Collapse preserves all form data');
      await toggle.focus();
      await page.keyboard.press('Enter');
      assert.equal(await first.locator('.js-ftl-positions').isVisible(), true);
      await first.locator('[name$="[sender_stops][0][city]"]').fill('Graz');
      await toggle.click();
      assert.match(await first.locator('.js-relation-route-summary').textContent(), /Graz/);
      await breakSelect.selectOption('after');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'false', 'PDF selection does not expand relation');
      await breakSelect.selectOption('both');
      await first.getByRole('button', {name:'Relation duplizieren',exact:true}).click();
      const copy = cards.nth(1);
      await assertHeaderPageBreak(copy);
      assert.equal(await copy.locator('[name$="[relation_page_break]"]').inputValue(), 'both');
      assert.equal(await copy.locator('.js-toggle-relation').getAttribute('aria-expanded'), 'true');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
      assert.notEqual(await first.getAttribute('id'), await copy.getAttribute('id'));
      assert.notEqual(await copy.locator('.js-toggle-relation').getAttribute('aria-controls'), await toggle.getAttribute('aria-controls'));
      await copy.locator('.js-toggle-relation').click();
      await copy.getByRole('button', {name:'Relation entfernen',exact:false}).click();
      assert.equal(await cards.count(), 1);
      await page.locator('#addSpotFtlRelation').click();
      const newFtl = cards.last();
      await assertHeaderPageBreak(newFtl);
      assert.equal(await newFtl.locator('[name$="[relation_page_break]"]').inputValue(), 'none');
      await newFtl.getByRole('button', {name:'Relation entfernen',exact:true}).click();
      // A required field inside a closed card must reopen before native validation focuses it.
      await first.locator('[name$="[description]"]').evaluate(input => {input.required=true;input.value='';});
      await page.getByRole('button', {name:'Baustein speichern',exact:true}).click();
      assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
      assert.equal(await first.locator('[name$="[description]"]').evaluate(input => input === document.activeElement), true);
      await first.locator('[name$="[description]"]').fill('Validiert');
      await toggle.click();
      await page.locator('#addSpotLtlRelation').click();
      const ltl = page.locator('.js-spot-ltl-relation').last();
      await ltl.locator('[name$="[spot_type]"]').selectOption('ltl');
      await assertHeaderPageBreak(ltl);
      await ltl.locator('.js-relation-page-break').screenshot({path:'/private/tmp/weconnect-page-break-'+width+'.png'});
      assert.equal(await ltl.locator('.js-toggle-relation').getAttribute('aria-expanded'), 'true');
      await ltl.locator('[name$="[positions][0][price]"]').fill('88,50');
      assert.equal(await ltl.locator('[name$="[relation_page_break]"]').inputValue(), 'none');
      await ltl.locator('[name$="[relation_page_break]"]').selectOption('before');
      await ltl.locator('.js-toggle-relation').click();
      assert.equal(await ltl.locator('.js-ltl-positions').isVisible(), false);
      await assertHeaderPageBreak(ltl);
      await ltl.getByRole('button',{name:'Relation duplizieren',exact:true}).click();
      const ltlCopy = page.locator('.js-spot-ltl-relation').last();
      await assertHeaderPageBreak(ltlCopy);
      assert.equal(await ltlCopy.locator('.js-toggle-relation').getAttribute('aria-expanded'), 'true');
      assert.equal(await ltlCopy.locator('[name$="[positions][0][price]"]').inputValue(),'88,50');
      await ltlCopy.locator('.js-toggle-relation').click();
      const head = first.locator('.w-spot-relation-head');
      await head.screenshot({path:'/private/tmp/weconnect-relation-collapse-'+width+'.png'});
      assert.equal(await head.evaluate(el => el.getBoundingClientRect().right <= window.innerWidth),true, 'Header fits viewport');
      await page.getByRole('button',{name:'Baustein speichern',exact:true}).click();
      await page.waitForURL('**/system/offers/block-edit/');
      assert.equal(submitted.get('spot_ftl_relations[0][sender_stops][0][city]'),'Graz');
      assert.equal(submitted.get('spot_ftl_relations[0][positions][0][price]'),'150');
      assert.equal(submitted.get('spot_ftl_relations[0][description]'),'Validiert');
      assert.equal(submitted.get('spot_ftl_relations[0][relation_page_break]'),'both');
      assert.equal(submitted.get('spot_ltl_relations[1][relation_page_break]'),'before');
      assert.equal(submitted.get('spot_ltl_relations[1][positions][0][price]'),'88,50');
    }
    assert.deepEqual(errors,[]);
    console.log('offer relation page break browser test passed');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
