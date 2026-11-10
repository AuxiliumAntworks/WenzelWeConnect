'use strict';
// Lagerlogistik-Modul „Duplizieren“: echte Modulkarten + echte Assets, alle Anfragen lokal abgefangen (keine Server-/DB-Zugriffe).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
const html = execFileSync('php', [path.join(__dirname, 'support/offer_warehouse_duplicate_page.php')], {encoding:'utf8'});
const out = process.env.WAREHOUSE_DUPLICATE_SCREENSHOTS || '';
const types = {css:'text/css', js:'application/javascript'};

(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const width of [1440, 390]) {
      const page = await browser.newPage({viewport:{width, height:1000}});
      const errors = []; let posted = null;
      page.on('pageerror', e => errors.push(e.message));
      await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.pathname === '/offer') return route.fulfill({contentType:'text/html', body:html});
        if (url.pathname === '/save') { posted = route.request().postData(); return route.fulfill({contentType:'text/html', body:'ok'}); }
        const file = path.join(root, 'public', path.normalize(url.pathname));
        if (file.startsWith(path.join(root, 'public')) && fs.existsSync(file) && fs.statSync(file).isFile()) {
          return route.fulfill({contentType:types[path.extname(file).slice(1)] || 'application/octet-stream', body:fs.readFileSync(file)});
        }
        return route.fulfill({status:404, body:''});
      });
      await page.goto('http://warehouse.test/offer');
      const modules = page.locator('[data-warehouse-module]');
      assert.equal(await modules.count(), 2);
      // Quellmodul öffnen und eine ungespeicherte Änderung vornehmen: Die Kopie muss den aktuellen Stand übernehmen.
      await modules.nth(0).locator('summary').click();
      await modules.nth(0).locator('[name="warehouse_module_price_value[]"]').fill('5,10');
      await modules.nth(0).locator('[name="warehouse_module_storage_type[]"]').selectOption({index:1});
      const storageType = await modules.nth(0).locator('[name="warehouse_module_storage_type[]"]').inputValue();
      const before = await modules.nth(0).evaluate(el => Array.from(el.querySelectorAll('[name]')).map(f => [f.name, f.value]));
      const dup = modules.nth(0).getByRole('button', {name:'Duplizieren'});
      const rem = modules.nth(0).getByRole('button', {name:'Entfernen'});
      const [d, r] = [await dup.boundingBox(), await rem.boundingBox()];
      if (width > 640) assert.ok(Math.abs(d.y - r.y) < 1 && d.x < r.x, 'Duplizieren steht links neben Entfernen');
      if (out) { fs.mkdirSync(out, {recursive:true}); await page.screenshot({path:`${out}/warehouse-duplicate-before-${width}.png`, fullPage:true}); }
      await dup.click();
      assert.equal(await modules.count(), 3, 'Kopie fehlt');
      const copy = modules.nth(1);
      const after = await copy.evaluate(el => Array.from(el.querySelectorAll('[name]')).map(f => [f.name, f.value]));
      assert.deepEqual(after, before, 'Kopie übernimmt nicht alle aktuellen Eingaben');
      assert.equal(await copy.locator('[name="warehouse_module_storage_type[]"]').inputValue(), storageType);
      assert.deepEqual(await modules.evaluateAll(els => els.map(e => e.open)), [false, true, false], 'Nur die Kopie bleibt offen');
      assert.deepEqual(await page.locator('[data-module-no]').allTextContents(), ['1', '2', '3']);
      assert.equal(await copy.locator('[data-warehouse-summary-title]').textContent(), 'Einlagern Testkunde');
      assert.match(await copy.locator('[data-warehouse-summary-price]').textContent(), /^EUR 5,10 /);
      assert.equal(await copy.locator('[data-warehouse-module-title]').getAttribute('data-warehouse-title-auto'), '0', 'Eigene Bezeichnung darf beim Typwechsel nicht überschrieben werden');
      if (out) await copy.screenshot({path:`${out}/warehouse-duplicate-copy-${width}.png`});
      // Kopie ist unabhängig vom Original.
      await copy.locator('[name="warehouse_module_price_value[]"]').fill('6,00');
      assert.equal(await modules.nth(0).locator('[name="warehouse_module_price_value[]"]').inputValue(), '5,10');
      // Kopie der Kopie und Entfernen funktionieren weiter.
      await copy.getByRole('button', {name:'Duplizieren'}).click();
      assert.equal(await modules.count(), 4);
      await modules.nth(2).getByRole('button', {name:'Entfernen'}).click();
      assert.equal(await modules.count(), 3);
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Horizontaler Überlauf ' + width);
      if (out) await page.screenshot({path:`${out}/warehouse-duplicate-after-${width}.png`, fullPage:true});
      await page.getByRole('button', {name:'Speichern', exact:true}).click();
      await page.waitForURL('**/save');
      const form = new URLSearchParams(posted);
      assert.deepEqual(form.getAll('warehouse_module_price_value[]'), ['5,10', '6,00', '']);
      assert.deepEqual(form.getAll('warehouse_module_title[]').slice(0, 2), ['Einlagern Testkunde', 'Einlagern Testkunde']);
      assert.deepEqual(form.getAll('warehouse_module_description[]').slice(0, 2).map(v => v.replace(/\r\n/g, '\n')), ['Trocken\nStapeln', 'Trocken\nStapeln']);
      assert.equal(form.getAll('warehouse_module_active[]').length, 3);
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('Warehouse duplicate: Kopie mit aktuellen Eingaben direkt darunter, offen, nummeriert, unabhängig und korrekt übertragen (1440/390).');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exit(1); });
