'use strict';
// Intermodal-Zuschläge (05.11.2026): Auswahl „Berechnung“ im Baustein „Zuschläge“ der Leistungsgruppe Intermodal
// und in Einstellungen → Leistungen; Desktop/Mobil, Katalogübernahme, Speichern. Synthetische Daten, keine Netzzugriffe.
// Aufruf: node tests/intermodal_service_surcharge_browser_test.js [Nachweisordner]
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
const page_ = path.join(__dirname, 'support/intermodal_service_surcharge_page.php');
const render = (mode, arg, input) => execFileSync('php', [page_, mode].concat(arg ? [arg] : []), {encoding:'utf8', input: input || ''});
const out = process.argv[2] || '';

(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    const page = await browser.newPage({viewport:{width:1440, height:1000}});
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    let lastPost = null;
    await page.route('**/*', route => {
      const request = route.request(), url = new URL(request.url());
      assert.equal(url.hostname, 'fixture.invalid');
      if (request.method() === 'POST' && url.pathname === '/save') { lastPost = request.postData(); return route.fulfill({contentType:'application/json', body:render('offer-save', '', lastPost)}); }
      if (url.pathname === '/offer') return route.fulfill({contentType:'text/html; charset=utf-8', body:render('offer')});
      if (url.pathname === '/settings') return route.fulfill({contentType:'text/html; charset=utf-8', body:render('settings', url.searchParams.get('edit') || '30')});
      const asset = path.join(root, 'public', url.pathname);
      return fs.existsSync(asset) ? route.fulfill({path:asset}) : route.abort();
    });

    // Baustein „Zuschläge“ (Angebotskopie) in der Leistungsgruppe Intermodal.
    await page.goto('https://fixture.invalid/offer');
    const titles = await page.locator('[data-service-summary-title]').allTextContents();
    assert.deepEqual(titles.slice(0, 2), ['Infrastrukturbeitrag', 'ADR-Zuschlag'], 'Nur Intermodal-Einträge aus dem Katalog');
    const freight = page.locator('[data-service-filter="freight-type"] option:checked');
    assert.match(await freight.textContent(), /Intermodal/);
    await page.locator('details[data-service-row]').first().evaluate(d => { d.open = true; });
    const first = page.locator('select[name="service_relation_calculation[0]"]');
    assert.equal(await first.inputValue(), 'per_relation', 'Vorgabe aus dem Katalog übernommen');
    assert.equal(await page.locator('select[name="service_relation_calculation[1]"]').inputValue(), '', 'ADR bleibt „nur ausweisen“');
    // Feldreihe Parameter | Aufpreis | Mindestwert | Berechnung fluchtet oben.
    const tops = await page.evaluate(() => ['price_mode', 'price_value', 'minimum_value', 'relation_calculation']
      .map(key => Math.round(document.querySelector('[name="service_' + key + '[0]"]').getBoundingClientRect().top)));
    assert.equal(new Set(tops).size, 1, 'Eingaben einer Zeile fluchten: ' + tops.join(','));
    if (out) await page.screenshot({path:path.join(out, 'intermodal-zuschlag-baustein-1440.png'), fullPage:true, animations:'disabled'});
    await page.setViewportSize({width:390, height:900});
    const widths = await page.evaluate(() => ({doc:document.documentElement.scrollWidth, view:window.innerWidth}));
    assert.ok(widths.doc <= widths.view + 1, 'Kein horizontales Scrollen mobil');
    if (out) await page.screenshot({path:path.join(out, 'intermodal-zuschlag-baustein-390.png'), fullPage:true, animations:'disabled'});
    await page.setViewportSize({width:1440, height:1000});

    // Umstellen und Speichern: Wert je Zeile, neue Zeile aus dem Katalog übernimmt die Vorgabe.
    await page.locator('details[data-service-row]').nth(1).evaluate(d => { d.open = true; });
    await page.locator('select[name="service_relation_calculation[1]"]').selectOption('per_relation');
    await first.selectOption('');
    const catalog = page.locator('[data-service-catalog-select]');
    if (await catalog.count()) {
      const value = await catalog.locator('option').evaluateAll(options => options.find(o => o.textContent.startsWith('Infrastrukturbeitrag')).value);
      await catalog.selectOption(value);
      await page.locator('[data-service-catalog-add]').click();
      const added = page.locator('select[name^="service_relation_calculation["]').last();
      assert.equal(await added.inputValue(), 'per_relation', 'Katalogübernahme setzt die Vorgabe');
    }
    const [response] = await Promise.all([page.waitForResponse(r => r.url().endsWith('/save')), page.getByRole('button', {name:'Baustein speichern'}).click()]);
    const saved = JSON.parse(await response.text());
    assert.equal(saved[0].title, 'Infrastrukturbeitrag');
    assert.equal(saved[0].relation_calculation, undefined, 'Nur ausweisen ohne Zusatzschlüssel');
    assert.equal(saved[1].relation_calculation, 'per_relation', 'ADR-Zeile umgestellt');

    // Einstellungen → Leistungen: Feld „Berechnung (Intermodal)“ und Frachtart „Intermodal“.
    await page.goto('https://fixture.invalid/settings?edit=30');
    assert.equal(await page.locator('#service-relation-calculation').inputValue(), 'per_relation');
    assert.ok(await page.locator('input[name="category_codes[]"][value="intermodal"]').isChecked(), 'Frachtart Intermodal gewählt');
    const settingsForm = page.locator('form.w-form-panel');
    if (out) await settingsForm.screenshot({path:path.join(out, 'intermodal-zuschlag-einstellungen-1440.png'), animations:'disabled'});
    await page.setViewportSize({width:390, height:900});
    const settingsWidths = await page.evaluate(() => ({doc:document.documentElement.scrollWidth, view:window.innerWidth}));
    assert.ok(settingsWidths.doc <= settingsWidths.view + 1, 'Einstellungen ohne horizontales Scrollen mobil');
    if (out) await settingsForm.screenshot({path:path.join(out, 'intermodal-zuschlag-einstellungen-390.png'), animations:'disabled'});
    assert.deepEqual(errors, []);
  } finally {
    await browser.close();
  }
  // Speichern im Katalog (serverseitig): neue Zeile und Änderung; alte Formulare ohne Feld setzen nichts zurück.
  const base = {_csrf:'synthetic', custom_parameters_present:'1', title:'Infrastrukturbeitrag Test', service_type:'surcharge', 'category_codes[]':'intermodal', price_mode:'percent_freight', price_value:'2,5', is_active:'1', sort_order:'100'};
  const post = values => new URLSearchParams(values).toString();
  let result = JSON.parse(render('settings-save', '', post({...base, relation_calculation:'per_relation'})));
  assert.equal(result.row.relation_calculation, 'per_relation');
  assert.equal(result.row.category_codes_json, '["intermodal"]');
  result = JSON.parse(render('settings-save', '', post({...base, relation_calculation:''})));
  assert.equal(result.row.relation_calculation, null, 'nur ausweisen = NULL');
  result = JSON.parse(render('settings-save', '', post({...base, id:'30', title:'Infrastrukturbeitrag'})));
  assert.equal(result.row.relation_calculation, 'per_relation', 'Altes Formular ohne Feld behält den Wert');
  console.log('Intermodal-Zuschläge Browser: Baustein (Desktop/Mobil, Vorgabe, Katalogübernahme, Speichern) und Einstellungen geprüft.');
})().catch(error => { console.error(error); process.exit(1); });
