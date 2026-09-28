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
    async function assertFlushHeader(card) {
      const edges = await card.evaluate(el => {
        const card = el.getBoundingClientRect(), head = el.querySelector('.w-spot-relation-head').getBoundingClientRect();
        const style = getComputedStyle(el);
        return [head.left - card.left - parseFloat(style.borderLeftWidth),
          card.right - head.right - parseFloat(style.borderRightWidth),
          head.top - card.top - parseFloat(style.borderTopWidth)];
      });
      assert.ok(edges.every(gap => Math.abs(gap) <= 1), 'Header is flush left, right and top: ' + edges);
    }
    async function assertAccordion(card, open) {
      await assertFlushHeader(card);
      const button = card.locator('.js-toggle-relation');
      assert.equal(await button.textContent(), '', 'Accordion toggle has no visible text');
      const buttonBox = await button.boundingBox();
      assert.ok(buttonBox.width >= 48 && buttonBox.height >= 48, 'Icon has a minimum 48 × 48 px hit area');
      assert.equal(await button.evaluate(el => getComputedStyle(el).borderRightWidth), '1px', 'Icon and text have a vertical divider');
      assert.equal(await button.getAttribute('aria-expanded'), String(open));
      assert.equal(await button.getAttribute('aria-label'), open ? 'Relation zuklappen' : 'Relation aufklappen');
      const icon = button.locator('[uk-icon="' + (open ? 'chevron-down' : 'chevron-right') + '"][aria-hidden="true"]');
      assert.equal(await icon.count(), 1);
      await icon.locator('svg').waitFor();
      const iconBox = await icon.boundingBox(), textBox = await card.locator('.js-relation-route-summary').boundingBox();
      assert.ok(textBox.x - iconBox.x - iconBox.width >= 23, 'Chevron has at least 24 px spacing to text');
      assert.equal(await button.evaluate(el => el.getAttribute('aria-controls').split(' ').every(id => {
        const content = document.getElementById(id);
        return content && content.parentElement === el.closest('.w-collapsible-relation');
      })), true, 'Accordion controls its own content');
    }
    async function assertRelationActions(card) {
      await assertFlushHeader(card);
      for (const [name, icon] of [['Relation duplizieren', 'copy'], ['Relation entfernen', 'trash']]) {
        const button = card.getByRole('button', {name, exact:true});
        assert.equal((await button.textContent()).trim(), '', 'Relation action shows only its icon');
        assert.equal(await button.getAttribute('title'), name);
        assert.equal(await button.locator('[uk-icon="' + icon + '"][aria-hidden="true"]').count(), 1);
      }
    }
    async function assertFtlHeader(card, number, price) {
      await assertRelationActions(card);
      const title = card.locator('.js-spot-relation-title');
      assert.equal(await title.locator('..').textContent(), 'FTL | Relation ' + number);
      const route = card.locator('.js-relation-route-summary');
      assert.equal(await route.evaluate(el => getComputedStyle(el).fontWeight), '700');
      const priceLine = card.locator('.js-relation-price-summary');
      assert.equal(await priceLine.textContent(), 'Preis der Relation: ' + price);
      assert.equal(await priceLine.isVisible(), true);
      const titleBox = await title.boundingBox(), routeBox = await route.boundingBox(), priceBox = await priceLine.boundingBox();
      assert.ok(routeBox.y >= titleBox.y + titleBox.height - 1);
      assert.ok(priceBox.y >= routeBox.y + routeBox.height - 1);
    }
    async function assertAddressAlignment(card) {
      const contentLeft = await card.evaluate(el => el.getBoundingClientRect().left + parseFloat(getComputedStyle(el).borderLeftWidth) + parseFloat(getComputedStyle(el).paddingLeft));
      const editors = await card.locator('.w-spot-stop-editor').all();
      assert.equal(editors.length, 2);
      for (const editor of editors) {
        const title = await editor.locator('strong').boundingBox();
        assert.ok(Math.abs(title.x - contentLeft) <= 1, 'Address heading aligns with relation content');
        for (const stop of await editor.locator('.js-spot-stop').all()) {
          const surface = await stop.boundingBox();
          assert.ok(Math.abs(surface.x - contentLeft) <= 1, 'Address surface aligns with relation content');
          assert.deepEqual(await stop.evaluate(el => {
            const style = getComputedStyle(el);
            return [style.paddingTop, style.paddingRight, style.paddingBottom, style.paddingLeft, style.backgroundColor, style.borderTopWidth];
          }), ['16px', '16px', '16px', '16px', 'rgb(243, 244, 246)', '1px']);
          for (const field of await stop.locator('input, select, button, label').all()) {
            const box = await field.boundingBox();
            if (!box) continue;
            assert.ok(box.x >= surface.x + 16 && box.x + box.width <= surface.x + surface.width - 16 + 1, 'Address controls retain horizontal inner spacing');
            assert.ok(box.y >= surface.y + 16 && box.y + box.height <= surface.y + surface.height - 16 + 1, 'Address controls retain vertical inner spacing');
          }
        }
      }
    }
    let submitted;
    await page.route('**/*', route => {
      const request = route.request(), url = new URL(request.url());
      if (request.method() === 'POST') {
        submitted = new URLSearchParams(request.postData());
        return route.fulfill({contentType:'text/html', body:'Gespeichert'});
      }
      if (url.pathname === '/fixture') return route.fulfill({contentType:'text/html; charset=utf-8', body:execFileSync('php',[path.join(__dirname,'support/intermodal_fixed_page.php'),'block-spot',url.searchParams.get('relations') || ''])});
      if (url.hostname !== 'fixture.invalid') return route.abort();
      const asset = path.join(__dirname, '../public', url.pathname);
      return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.abort();
    });
    await page.goto('https://fixture.invalid/fixture');
    for (const width of [1440, 390]) {
      await page.setViewportSize({width, height:1000});
      for (const [scenario, count] of [['ftl', 3], ['ltl', 3], ['mixed', 4], ['empty', 0]]) {
        await page.goto('https://fixture.invalid/fixture?relations=' + scenario);
        const initialCards = page.locator('.js-spot-ltl-relation, .js-spot-ftl-relation');
        assert.equal(await initialCards.count(), count);
        for (let index = 0; index < count; index++) {
          const card = initialCards.nth(index);
          const button = card.locator('.js-toggle-relation');
          assert.equal(await button.getAttribute('aria-expanded'), String(index === 0));
          await assertAccordion(card, index === 0);
          assert.equal(await card.locator('.js-ftl-positions, .js-ltl-positions').isVisible(), index === 0);
        }
        if (count > 1) {
          await initialCards.nth(1).locator('.js-relation-route-summary').click();
          await assertAccordion(initialCards.nth(1), true);
          await initialCards.nth(1).locator('.js-toggle-relation svg polyline').click();
          await assertAccordion(initialCards.nth(1), false);
          await initialCards.nth(1).locator('.js-toggle-relation svg').click();
          await assertAccordion(initialCards.nth(1), true);
          await assertAccordion(initialCards.first(), false);
          assert.equal(await initialCards.first().locator('.js-ftl-positions, .js-ltl-positions').isVisible(), false);
          await initialCards.nth(1).locator('.js-toggle-relation').focus();
          await page.keyboard.press('Space');
          await assertAccordion(initialCards.nth(1), false);
          await page.keyboard.press('Enter');
          await assertAccordion(initialCards.nth(1), true);
          await initialCards.last().locator('.js-toggle-relation').click({position:{x:4, y:4}});
          await assertAccordion(initialCards.last(), true);
          await assertAccordion(initialCards.nth(1), false);
          assert.equal(await page.locator('.js-toggle-relation[aria-expanded="true"]').count(), 1);
          // Creating or duplicating a card also switches the active accordion panel.
          await initialCards.last().getByRole('button', {name:'Relation duplizieren', exact:true}).click();
          assert.equal(await page.locator('.js-toggle-relation[aria-expanded="true"]').count(), 1);
          await assertAccordion(initialCards.last(), true);
          await page.locator('#addSpotFtlRelation').click();
          assert.equal(await page.locator('.js-toggle-relation[aria-expanded="true"]').count(), 1);
          await assertAccordion(page.locator('.js-spot-ftl-relation').last(), true);
          if (scenario === 'ftl') {
            for (const card of [initialCards.first(), initialCards.nth(1)]) {
              await card.locator('[name$="[description]"]').first().evaluate(input => {input.required=true; input.value='';});
            }
            await page.getByRole('button', {name:'Baustein speichern', exact:true}).click();
            assert.equal(await initialCards.first().locator('[name$="[description]"]').first().evaluate(el => el === document.activeElement), true);
            await assertAccordion(initialCards.first(), true);
            await assertAccordion(initialCards.nth(1), true);
          }
          await page.reload();
          assert.equal(await initialCards.nth(1).locator('.js-toggle-relation').getAttribute('aria-expanded'), 'false');
        } else {
          await page.locator('#addSpotFtlRelation').click();
          assert.equal(await initialCards.first().locator('.js-toggle-relation').getAttribute('aria-expanded'), 'true');
        }
      }
      await page.goto('https://fixture.invalid/fixture');
      const cards = page.locator('.js-spot-ftl-relation');
      const first = cards.first();
      await assertFtlHeader(first, 1, '150,00 €');
      const quantity = first.locator('[name$="[positions][0][quantity]"]');
      const price = first.locator('[name$="[positions][0][price]"]');
      await quantity.fill('2');
      await price.fill('1.250,50');
      await assertFtlHeader(first, 1, '2.501,00 €');
      await price.fill('1,250.50');
      await assertFtlHeader(first, 1, '2.501,00 €');
      await quantity.fill('');
      await assertFtlHeader(first, 1, '1.250,50 €');
      await quantity.fill('0,5');
      await assertFtlHeader(first, 1, '625,25 €');
      await price.fill('');
      await assertFtlHeader(first, 1, '—');
      await price.fill('0');
      await assertFtlHeader(first, 1, '0,00 €');
      await quantity.fill('1');
      await price.fill('150');
      await first.locator('.js-add-ftl-position').click();
      await first.locator('[name$="[positions][1][quantity]"]').fill('2');
      await first.locator('[name$="[positions][1][price]"]').fill('20,50');
      await assertFtlHeader(first, 1, '191,00 €');
      await first.locator('.js-remove-ftl-position').last().click();
      await assertFtlHeader(first, 1, '150,00 €');
      await assertAddressAlignment(first);
      await first.locator('.w-spot-stop-editor[data-stop-side="sender"] .js-spot-stop-add').click();
      await assertAddressAlignment(first);
      await first.locator('.w-spot-stop-editor[data-stop-side="sender"] .js-spot-stop-remove').last().click();
      await first.locator('.w-spot-stop-editor').first().screenshot({path:'/private/tmp/weconnect-address-alignment-'+width+'.png'});
      const toggle = first.locator('.js-toggle-relation');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
      await assertAccordion(first, true);
      assert.equal(await first.locator('.js-relation-route-summary').textContent(), '8401 Kalsdorf → 80331 München');
      const before = await page.locator('[data-block-edit-form]').evaluate(form => [...new FormData(form).entries()]);
      await toggle.click();
      await assertAccordion(first, false);
      await assertFtlHeader(first, 1, '150,00 €');
      assert.equal(await first.locator('.js-ftl-positions').isVisible(), false);
      assert.deepEqual(await page.locator('[data-block-edit-form]').evaluate(form => [...new FormData(form).entries()]), before, 'Collapse preserves all form data');
      await toggle.focus();
      await page.keyboard.press('Enter');
      assert.equal(await first.locator('.js-ftl-positions').isVisible(), true);
      await first.locator('[name$="[sender_stops][0][city]"]').fill('Graz');
      await toggle.click();
      assert.match(await first.locator('.js-relation-route-summary').textContent(), /Graz/);
      await first.getByRole('button', {name:'Relation duplizieren',exact:true}).click();
      const copy = cards.nth(1);
      await assertFtlHeader(copy, 2, '150,00 €');
      await assertAddressAlignment(copy);
      assert.equal(await copy.locator('.js-toggle-relation').getAttribute('aria-expanded'), 'true');
      assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
      assert.notEqual(await first.getAttribute('id'), await copy.getAttribute('id'));
      await assertAccordion(copy, true);
      await copy.locator('.js-toggle-relation').click();
      await copy.getByRole('button', {name:'Relation entfernen',exact:false}).click();
      assert.equal(await cards.count(), 1);
      await page.locator('#addSpotFtlRelation').click();
      const added = cards.nth(1);
      await assertFtlHeader(added, 2, '—');
      await added.getByRole('button', {name:'Relation entfernen',exact:false}).click();
      // A required field inside a closed card must reopen before native validation focuses it.
      await first.locator('[name$="[description]"]').evaluate(input => {input.required=true;input.value='';});
      await page.getByRole('button', {name:'Baustein speichern',exact:true}).click();
      assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
      assert.equal(await first.locator('[name$="[description]"]').evaluate(input => input === document.activeElement), true);
      await first.locator('[name$="[description]"]').fill('Validiert');
      await toggle.click();
      await page.locator('#addSpotLtlRelation').click();
      const ltl = page.locator('.js-spot-ltl-relation').last();
      await assertRelationActions(ltl);
      await assertAddressAlignment(ltl);
      assert.equal(await ltl.locator('.js-toggle-relation').getAttribute('aria-expanded'), 'true');
      await ltl.locator('[name$="[positions][0][price]"]').fill('88,50');
      await ltl.locator('.js-toggle-relation').click();
      await assertAccordion(ltl, false);
      assert.equal(await ltl.locator('.js-ltl-positions').isVisible(), false);
      await ltl.getByRole('button',{name:'Relation duplizieren',exact:true}).click();
      const ltlCopy = page.locator('.js-spot-ltl-relation').last();
      await assertRelationActions(ltlCopy);
      await assertAddressAlignment(ltlCopy);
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
      assert.equal(submitted.get('spot_ltl_relations[1][positions][0][price]'),'88,50');
    }
    assert.deepEqual(errors,[]);
    console.log('offer relation collapse browser test passed');
  } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
