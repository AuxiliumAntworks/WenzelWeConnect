'use strict';
// Checkbox „vice versa“ je Komplettladungs-Relation im Tagespreis-Editor (Nutzerauftrag 11.11.2026):
// Position in der Optionszeile, Doppelpfeil im Relationstitel, neue/duplizierte Relationen, Speichern und erneutes Laden.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const evidence = process.env.SPOT_VICE_VERSA_EVIDENCE || '';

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
        if (url.hostname !== 'spot-vv.test') return route.abort();
        if (url.pathname === '/fixture' || request.method() === 'POST') {
          if (request.method() === 'POST') saved = request.postData();
          const html = execFileSync('php', [path.join(__dirname, 'support/intermodal_fixed_page.php'), 'block-spot', saved ? 'country-roundtrip' : 'mixed'], {input:saved || '', encoding:'utf8'});
          return route.fulfill({contentType:'text/html; charset=utf-8', body:html});
        }
        const file = path.join(root, 'public', url.pathname);
        return fs.existsSync(file) && fs.statSync(file).isFile() ? route.fulfill({path:file}) : route.abort();
      });
      await page.goto('http://spot-vv.test/fixture');
      const open = async card => { const t = card.locator('.js-toggle-relation'); if (await t.count() && await t.getAttribute('aria-expanded') === 'false') await t.click(); };

      const ftl = page.locator('.js-spot-ftl-relation').first();
      await open(ftl);
      const vv = ftl.locator('input[name$="[vice_versa]"]');
      assert.equal(await vv.count(), 1);
      assert.match(await vv.getAttribute('name'), /^spot_ftl_relations\[\d+\]\[vice_versa\]$/);
      assert.equal(await vv.isChecked(), false, 'Default off');
      const pallet = ftl.locator('input[name$="[pallet_exchange]"]');
      const [vvBox, palletBox] = [await vv.boundingBox(), await pallet.boundingBox()];
      assert.ok(Math.abs(vvBox.height - palletBox.height) < 1, 'Same checkbox size as the other options');
      if (width === 1280) assert.ok(Math.abs(vvBox.y - palletBox.y) < 1 && vvBox.x > palletBox.x, 'Desktop: next to Lademitteltausch');
      else assert.ok(vvBox.y >= palletBox.y - 1, 'Mobile: wraps after Lademitteltausch');
      assert.equal((await vv.locator('xpath=..').textContent()).trim(), 'vice versa');

      const title = ftl.locator('.js-relation-route-summary');
      assert.ok((await title.textContent()).includes(' → '));
      await vv.check();
      assert.ok((await title.textContent()).includes(' ↔ '), 'Title shows double arrow when checked');
      if (evidence) await ftl.screenshot({path:path.join(evidence, `editor-vice-versa-${width}.png`)});
      await vv.uncheck();
      assert.ok((await title.textContent()).includes(' → '), 'Title returns to single arrow');
      await vv.check();

      // Duplizieren übernimmt den Zustand, neue Relation startet ohne Haken.
      const before = await page.locator('.js-spot-ftl-relation').count();
      await ftl.locator('.js-duplicate-ftl-relation').click();
      const dup = page.locator('.js-spot-ftl-relation').nth(1);
      assert.equal(await page.locator('.js-spot-ftl-relation').count(), before + 1);
      assert.equal(await dup.locator('input[name$="[vice_versa]"]').isChecked(), true, 'Duplicate keeps vice versa');
      assert.ok((await dup.locator('.js-relation-route-summary').textContent()).includes(' ↔ '));
      const addButton = page.locator('#addSpotFtlRelation, .js-add-ftl-relation, [data-add-ftl-relation]').first();
      if (await addButton.count()) {
        await addButton.click();
        const added = page.locator('.js-spot-ftl-relation').last();
        assert.equal(await added.locator('input[name$="[vice_versa]"]').isChecked(), false, 'New relation starts unchecked');
        await added.locator('.js-remove-ftl-relation').click().catch(() => {});
      }
      // Namen eindeutig je Relation.
      const names = await page.locator('.js-spot-ftl-relation input[name$="[vice_versa]"]').evaluateAll(l => l.map(i => i.name));
      assert.equal(new Set(names).size, names.length, 'Unique field names: '+names.join(','));

      // Speichern und erneutes Laden.
      await Promise.all([page.waitForLoadState('load'), page.evaluate(() => { const f = document.querySelector('.js-spot-ftl-relation').closest('form'); f.noValidate = true; HTMLFormElement.prototype.submit.call(f); })]);
      await page.waitForSelector('.js-spot-ftl-relation');
      assert.ok(saved && /vice_versa%5D=1/.test(saved), 'POST contains vice_versa');
      const states = await page.locator('.js-spot-ftl-relation input[name$="[vice_versa]"]').evaluateAll(l => l.map(i => i.checked));
      assert.equal(states.filter(Boolean).length, 2, 'Both checked relations restored: '+JSON.stringify(states));
      const reloaded = page.locator('.js-spot-ftl-relation').first();
      assert.ok((await reloaded.locator('.js-relation-route-summary').textContent()).includes(' ↔ '), 'Reloaded title shows double arrow');
      if (evidence) { await open(reloaded); await reloaded.screenshot({path:path.join(evidence, `editor-vice-versa-reloaded-${width}.png`)}); }
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('offer_spot_vice_versa_browser_test: OK');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exit(1); });
