'use strict';
// Mautkosten je Relation im Tagespreis-Editor (Nutzerauftrag 11.11.2026):
// Feldposition Desktop/Mobil, neue/duplizierte Relationen, Speichern und erneutes Laden.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const evidence = process.env.SPOT_TOLL_EVIDENCE || '';

(async () => {
  const browser = await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const width of [1280, 390]) {
      const page = await browser.newPage({viewport:{width,height:950},hasTouch:width===390});
      page.setDefaultTimeout(5000);
      const errors = []; page.on('pageerror', e => errors.push(e.message));
      let saved = null;
      await page.route('**/*', route => {
        const request = route.request(), url = new URL(request.url());
        if (url.hostname !== 'spot-toll.test') return route.abort();
        if (url.pathname === '/fixture' || request.method() === 'POST') {
          if (request.method() === 'POST') saved = request.postData();
          const html = execFileSync('php', [path.join(__dirname, 'support/intermodal_fixed_page.php'), 'block-spot', saved ? 'country-roundtrip' : 'mixed'], {input:saved || '', encoding:'utf8'});
          return route.fulfill({contentType:'text/html; charset=utf-8', body:html});
        }
        const file = path.join(root, 'public', url.pathname);
        return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
      });
      await page.goto('http://spot-toll.test/fixture');
      const open = async card => { const t = card.locator('.js-toggle-relation'); if (await t.count() && await t.getAttribute('aria-expanded') === 'false') await t.click(); };
      const box = locator => locator.boundingBox();

      // Teilladung: drittes Feld der Box „Preiseingabe“, Hinweis darunter, fluchtend mit der Gewichtsbox.
      const ltl = page.locator('.js-spot-ltl-relation').first();
      await open(ltl);
      const toll = ltl.locator('.js-ltl-toll');
      assert.equal(await toll.count(), 1);
      assert.equal(await toll.getAttribute('name'), 'spot_ltl_relations[0][toll]');
      assert.equal(await ltl.locator('.js-ltl-price-box label').allTextContents().then(l => l.join('|')), 'Preiseingabe|Gesamtpreis der Relation|Mautkosten (EUR)| Maut extra ausweisen');
      const [mode, total, tollBox, summary, weightMode, weightTotal] = await Promise.all([
        box(ltl.locator('.js-ltl-price-mode')), box(ltl.locator('.js-ltl-total-price')), box(toll),
        box(ltl.locator('.js-ltl-price-summary')), box(ltl.locator('.js-ltl-weight-mode')), box(ltl.locator('.js-ltl-total-weight'))]);
      assert.ok(Math.abs(mode.x - weightMode.x) < 1 && Math.abs(total.x - weightTotal.x) < 1 && Math.abs(total.width - weightTotal.width) < 1, 'Price and weight boxes must stay aligned');
      assert.ok(Math.abs(tollBox.height - total.height) < 1, 'Toll input height matches');
      if (width === 1280) {
        assert.ok(Math.abs(tollBox.y - total.y) < 1 && tollBox.x > total.x + total.width, 'Toll stands next to the total price');
      } else {
        assert.ok(tollBox.y > total.y + total.height && Math.abs(tollBox.x - total.x) < 1, 'Mobile: fields stack in one column');
      }
      assert.ok(summary.y > tollBox.y + tollBox.height - 1, 'Hint text moves below the fields');
      assert.equal(await toll.isEnabled(), true);
      await ltl.locator('.js-ltl-price-mode').selectOption('total');
      assert.equal(await toll.isEnabled(), true, 'Toll stays editable in total-price mode');
      await ltl.locator('.js-ltl-price-mode').selectOption('positions');
      await toll.fill('45,50');
      // „Maut extra ausweisen“ direkt unter dem Mautfeld, Standard aus, vor dem Hinweistext.
      const extra = ltl.locator('.js-ltl-toll-extra');
      assert.equal(await extra.getAttribute('name'), 'spot_ltl_relations[0][toll_extra]');
      assert.equal(await extra.isChecked(), false);
      // Gleichzeitig messen: fill()/check() scrollen die Seite.
      const [tollNow, extraBox, hintBox] = await Promise.all([box(toll), box(extra), box(ltl.locator('.js-ltl-price-summary'))]);
      assert.ok(extraBox.y > tollNow.y + tollNow.height && extraBox.y < hintBox.y, 'Extra checkbox between toll field and hint');
      assert.ok(Math.abs(extraBox.x - tollNow.x) < 2, 'Extra checkbox aligned with toll field');
      await extra.check();

      // Komplettladung: nach den Frachtpositionen, über „Weitere Frachtposition hinzufügen“.
      const ftl = page.locator('.js-spot-ftl-relation').first();
      await open(ftl);
      const ftlToll = ftl.locator('.js-ftl-toll');
      assert.equal(await ftlToll.getAttribute('name'), 'spot_ftl_relations[0][toll]');
      const [lastPos, ftlTollBox, addPos, posPrice] = await Promise.all([
        box(ftl.locator('.js-ftl-position').last()), box(ftlToll), box(ftl.locator('.js-add-ftl-position')),
        box(ftl.locator('.js-ftl-position').last().locator('.js-spot-unit-price'))]);
      assert.ok(ftlTollBox.y > lastPos.y && ftlTollBox.y + ftlTollBox.height < addPos.y, 'FTL toll between positions and add button');
      if (width === 1280) assert.ok(Math.abs(ftlTollBox.x - posPrice.x) < 1 && Math.abs(ftlTollBox.width - posPrice.width) < 1, 'FTL toll aligned under the position price');
      await ftl.locator('.js-add-ftl-position').click();
      assert.ok((await box(ftlToll)).y > (await box(ftl.locator('.js-ftl-position').last())).y, 'New FTL position stays above the toll field');
      await ftl.locator('.js-ftl-position').last().locator('[name$="[price]"]').fill('80');
      await ftlToll.fill('120');
      // Kopfzeile: 150 + 80 + 120 Maut.
      assert.equal(await ftl.locator('.js-relation-price-summary').textContent(), 'Preis der Relation: 350,00 €');
      const ftlExtra = ftl.locator('.js-ftl-toll-extra');
      assert.equal(await ftlExtra.isChecked(), false);
      const [ftlTollNow, ftlExtraBox, addNow] = await Promise.all([box(ftlToll), box(ftlExtra), box(ftl.locator('.js-add-ftl-position'))]);
      assert.ok(ftlExtraBox.y > ftlTollNow.y + ftlTollNow.height && ftlExtraBox.y < addNow.y && Math.abs(ftlExtraBox.x - ftlTollNow.x) < 2, 'FTL extra checkbox under the toll field');
      await ftlExtra.check();
      assert.equal(await ftl.locator('.js-relation-price-summary').textContent(), 'Preis der Relation: 230,00 €', 'Extra toll leaves the relation price');
      if (evidence) {
        fs.mkdirSync(evidence, {recursive:true});
        await ftl.screenshot({path:path.join(evidence, `ftl-${width}.png`)});
        await open(ltl);
        await ltl.screenshot({path:path.join(evidence, `ltl-${width}.png`)});
      }

      // Duplizieren übernimmt den Wert; neue Relationen erhalten das Feld mit korrekter Nummer.
      await ltl.getByRole('button', {name:'Relation duplizieren', exact:true}).click();
      const ltlCopy = page.locator('.js-spot-ltl-relation').nth(1);
      assert.equal(await ltlCopy.locator('.js-ltl-toll').inputValue(), '45,50');
      assert.equal(await ltlCopy.locator('.js-ltl-toll').getAttribute('name'), 'spot_ltl_relations[1][toll]');
      assert.equal(await ltlCopy.locator('.js-ltl-toll-extra').isChecked(), true);
      assert.equal(await ltlCopy.locator('.js-ltl-toll-extra').getAttribute('name'), 'spot_ltl_relations[1][toll_extra]');
      await page.locator('#addSpotLtlRelation').click();
      const ltlCount = await page.locator('.js-spot-ltl-relation').count();
      const newLtl = page.locator('.js-spot-ltl-relation').last();
      assert.equal(await newLtl.locator('.js-ltl-toll').getAttribute('name'), `spot_ltl_relations[${ltlCount - 1}][toll]`);
      assert.equal(await newLtl.locator('.js-ltl-toll').inputValue(), '');
      assert.equal(await newLtl.locator('.js-ltl-toll-extra').isChecked(), false);
      assert.equal(await newLtl.locator('.js-ltl-toll-extra').getAttribute('name'), `spot_ltl_relations[${ltlCount - 1}][toll_extra]`);
      await page.locator('#addSpotFtlRelation').click();
      const ftlCount = await page.locator('.js-spot-ftl-relation').count();
      assert.equal(await page.locator('.js-spot-ftl-relation').last().locator('.js-ftl-toll').getAttribute('name'), `spot_ftl_relations[${ftlCount - 1}][toll]`);
      await newLtl.getByRole('button', {name:'Relation entfernen', exact:true}).click();
      await page.locator('.js-spot-ftl-relation').last().getByRole('button', {name:'Relation entfernen', exact:true}).click();

      await page.getByRole('button', {name:'Baustein speichern', exact:true}).click();
      await page.waitForURL('**/system/offers/block-edit/');
      assert.ok(saved && saved.includes(encodeURIComponent('spot_ltl_relations[0][toll]')), 'Toll posted');
      // Erneut geladen über rowsFromPost + normalizeRows + Editor.
      const tolls = await page.locator('.js-ltl-toll').evaluateAll(n => n.map(i => i.value));
      assert.deepEqual(tolls.slice(0, 2), ['45,50', '45,50']);
      assert.equal(await page.locator('.js-ftl-toll').first().inputValue(), '120');
      assert.deepEqual(await page.locator('.js-ltl-toll-extra').evaluateAll(n => n.slice(0, 2).map(i => i.checked)), [true, true]);
      assert.equal(await page.locator('.js-ftl-toll-extra').first().isChecked(), true);
      assert.equal(await page.locator('.js-spot-ftl-relation').first().locator('.js-relation-price-summary').textContent(), 'Preis der Relation: 230,00 €');
      assert.equal(await page.locator('.js-spot-ftl-relation').first().locator('.js-ftl-position').count(), 2, 'Toll does not create extra positions');
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('SPOT relation toll browser test passed: LTL/FTL position, alignment desktop/mobile, add/duplicate, POST and re-render.');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
