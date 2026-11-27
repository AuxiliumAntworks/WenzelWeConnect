'use strict';
// Baustein „Projekt- u. Sondertransporte“ (Nutzerauftrag 26.11.2026, Nachbesserung): Adressübernahme (Kundenadressen
// und alle Unternehmen), Transportgut/Hinweis/Punkttext als Editor.js, Listenpunkte mit Aufpreis, Duplizieren,
// Speichern über den Editor-Submit, Fehlerdarstellung, Altdaten, Katalog (Einstellungsseite), Desktop/Mobil.
// Optional: SPECIAL_TRANSPORT_SCREENSHOTS=<Ordner> legt Bildnachweise ab.
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const project = path.resolve(__dirname, '..');
const fixture = path.join(__dirname, 'support/special_transport_page.php');
const shots = process.env.SPECIAL_TRANSPORT_SCREENSHOTS || '';
const customerAddress = {id: 11, customer_id: 77, customer_name: 'Kunde AG', label: 'Werk Graz', name: 'Kunde AG', street: 'Industriestraße 1', zip: '8020', city: 'Graz', country: 'AT', display: 'Werk Graz · Kunde AG — Industriestraße 1, 8020 Graz', subline: 'Kunde AG · Niederlassung'};
const otherAddress = {id: 99, customer_id: 5, customer_name: 'Dritter GmbH', label: '', name: 'Dritter GmbH', street: 'Hafenweg 2', zip: '20457', city: 'Hamburg', country: 'DE', display: 'Dritter GmbH — Hafenweg 2, 20457 Hamburg', subline: 'Dritter GmbH · Hauptadresse'};

async function open(browser, mode, width) {
  const page = await browser.newPage({viewport: {width, height: 900}});
  const errors = [], posts = [], searches = [];
  page.on('pageerror', e => errors.push(e.message));
  page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });
  await page.route('**/*', async route => {
    const request = route.request();
    const url = new URL(request.url());
    if (url.pathname === '/') return route.fulfill({contentType: 'text/html', body: execFileSync('php', [fixture, mode])});
    if (url.pathname === '/save') { posts.push(request.postData() || ''); return route.fulfill({contentType: 'text/html', body: '<p id="done">gespeichert</p>'}); }
    if (url.pathname === '/system/customer-addresses/search') {
      const customer = url.searchParams.get('customer_id'), q = (url.searchParams.get('q') || '').toLowerCase();
      searches.push(customer + ':' + q);
      const pool = customer === '77' ? [customerAddress] : [customerAddress, otherAddress];
      const items = pool.filter(a => q === '' || JSON.stringify(a).toLowerCase().includes(q));
      return route.fulfill({contentType: 'application/json', body: JSON.stringify({ok: true, items})});
    }
    const local = path.join(project, 'public', url.pathname);
    if (fs.existsSync(local) && fs.statSync(local).isFile()) return route.fulfill({path: local});
    return route.abort();
  });
  await page.goto('http://special.test/');
  await page.waitForFunction(() => window.WenzelEditorJs !== undefined);
  return {page, errors, posts, searches};
}
const save = (mode, body) => JSON.parse(execFileSync('php', [fixture, mode], {input: body}).toString());
async function noOverflow(page, label) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  assert.ok(overflow <= 1, label + ': kein horizontales Überlaufen (' + overflow + ' px)');
}
async function editorText(scope, field) {
  return scope.locator('textarea[name$="[' + field + ']"] + .w-editorjs-holder').textContent();
}

(async () => {
  const browser = await chromium.launch({headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    let {page, errors, posts, searches} = await open(browser, 'offer', 1280);
    const items = page.locator('[data-special-transport-list] > [data-special-transport-item]');
    const first = items.first();
    assert.equal(await first.locator('[data-special-transport-summary]').textContent(), 'Wien → Hamburg · € 5.450');
    await first.locator('summary').click();
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-item] .w-editorjs-holder').length === 2);
    assert.ok((await editorText(first, 'goods')).includes('Ponton + Zubehör'), 'Transportgut im Editor');
    assert.equal(await first.locator('[name$="[loading_country]"]').inputValue(), 'AT');
    assert.equal(await first.locator('.wc-company-picker').count(), 2, 'Adressübernahme je Lade-/Entladestelle');
    if (shots) await page.screenshot({path: path.join(shots, 'angebot-desktop.png'), fullPage: true});

    // Adressübernahme: ohne Suchbegriff Kundenadressen, mit Suchbegriff zusätzlich alle Unternehmen.
    const unloading = first.locator('[data-special-transport-address="unloading"]');
    const search = unloading.locator('[data-special-transport-address-search]');
    await search.click();
    await unloading.locator('[role="option"]').first().waitFor();
    assert.equal(await unloading.locator('[role="option"]').count(), 1, 'ohne Suchbegriff nur Kundenadressen');
    await search.fill('hafen');
    await page.waitForFunction(() => [...document.querySelectorAll('[data-special-transport-address="unloading"] [role="option"]')].some(o => o.textContent.includes('Dritter GmbH')));
    assert.ok(searches.includes('77:hafen') && searches.includes('0:hafen'), 'Suche über Kunde und alle Unternehmen');
    await unloading.locator('[role="option"]', {hasText: 'Dritter GmbH'}).click();
    assert.equal(await first.locator('[name$="[unloading_name]"]').inputValue(), 'Dritter GmbH');
    assert.equal(await first.locator('[name$="[unloading_street]"]').inputValue(), 'Hafenweg 2');
    assert.equal(await first.locator('[name$="[unloading_city]"]').inputValue(), 'Hamburg');
    assert.equal(await first.locator('[name$="[unloading_country]"]').inputValue(), 'DE');
    await first.locator('[name$="[unloading_street]"]').fill('Hafenweg 2a');
    assert.equal(await first.locator('[name$="[unloading_street]"]').inputValue(), 'Hafenweg 2a', 'übernommene Werte frei änderbar');
    const loading = first.locator('[data-special-transport-address="loading"]');
    await loading.locator('[data-special-transport-address-search]').click();
    await loading.locator('[role="option"]').first().click();
    assert.equal(await first.locator('[name$="[loading_name]"]').inputValue(), 'Kunde AG – Werk Graz', 'Standortname mit Adressbezeichnung');
    assert.equal(await first.locator('[data-special-transport-summary]').textContent(), 'Graz → Hamburg · € 5.450');

    // Neuer Transport mit eigenen Editoren und Adresssuche; Duplizieren übernimmt Editorinhalte; Entfernen.
    await page.locator('[data-special-transport-add]').click();
    const second = items.nth(1);
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-item] .w-editorjs-holder').length === 4);
    assert.equal(await second.locator('.wc-company-picker').count(), 2, 'Adresssuche im neuen Transport');
    assert.equal(await second.locator('[id*="__UID__"]').count(), 0);
    await second.locator('[name$="[loading_city]"]').fill('Linz');
    await second.locator('[name$="[price]"]').fill('12.800');
    await second.locator('textarea[name$="[goods]"] + .w-editorjs-holder [contenteditable="true"]').first().click();
    await page.keyboard.type('Transformator');
    await second.locator('[data-special-transport-duplicate]').click();
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-list] > [data-special-transport-item]').length === 3);
    const third = items.nth(2);
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-item] .w-editorjs-holder').length === 6);
    assert.ok((await editorText(third, 'goods')).includes('Transformator'), 'Transportgut dupliziert');
    assert.equal(await third.locator('[name$="[loading_city]"]').inputValue(), 'Linz');
    await third.locator('[name$="[price]"]').fill('9.900');
    await second.locator('[data-special-transport-remove]').click();
    assert.equal(await items.count(), 2);
    assert.equal(await items.nth(1).locator('[data-special-transport-title]').textContent(), 'Transport 2');

    // Listenpunkte: Standard-Punkte angehakt, Aufpreis/Einheit, Text-Editor, eigener Punkt mit Editor, Entfernen nur eigene.
    const included = page.locator('[data-special-transport-items="included"]');
    const excluded = page.locator('[data-special-transport-items="excluded"]');
    assert.equal(await included.locator('[data-special-transport-item-row]').count(), 6);
    assert.equal(await excluded.locator('[data-special-transport-item-row]').count(), 14);
    assert.equal(await included.locator('[data-special-transport-remove-item]').count(), 0, 'Katalogpunkte nur abwählbar');
    // Wie Zusatzleistungen: eingeklappte Akkordeons mit Sortiergriff; Haken im Kopf auch eingeklappt bedienbar.
    assert.equal(await included.locator('details[data-special-transport-item-row][open]').count(), 0, 'Punkte eingeklappt');
    assert.equal(await included.locator('[data-accordion-sort-handle]:not([disabled])').count(), 6, 'Sortiergriffe aktiv');
    const permits = included.locator('[data-special-transport-item-row]').nth(3);
    await permits.locator('summary [data-special-transport-item-enabled]').uncheck();
    assert.equal(await permits.evaluate(el => el.open), false, 'Haken klappt nicht auf');
    assert.equal(await permits.locator('[data-special-transport-item-summary]').textContent(), 'nicht im PDF');
    // Sortieren per Tastatur: „Genehmigungen“ an die erste Stelle.
    await permits.locator('[data-accordion-sort-handle]').focus();
    await page.keyboard.press('Home');
    assert.equal(await included.locator('[data-special-transport-item-summary-title]').first().textContent(), 'Genehmigungen');
    const demurrage = excluded.locator('[data-special-transport-item-row]').nth(3);
    await demurrage.locator('summary .wc-accordion__title').click();
    assert.equal(await demurrage.locator('[name$="[title]"]').inputValue(), 'Standgeld');
    assert.ok((await editorText(demurrage, 'text')).includes('je angefangene Stunde'), 'Punkttext im Editor');
    await demurrage.locator('[name$="[surcharge]"]').fill('115');
    assert.equal(await demurrage.locator('[data-special-transport-item-summary]').textContent(), '€ 115', 'Kopf zeigt Aufpreis');
    const police = excluded.locator('[data-special-transport-item-row]').nth(11);
    await police.locator('summary .wc-accordion__title').click();
    await police.locator('[name$="[surcharge]"]').fill('5');
    assert.deepEqual(await police.locator('[name$="[surcharge_unit]"] option').evaluateAll(o => o.map(x => x.textContent)), ['€ pauschal', '%', 'je Std. und Fahrzeug', 'je Tag und Fahrzeug'], 'Einheiten aus der Liste');
    await police.locator('[name$="[surcharge_unit]"]').selectOption('per_day_vehicle');
    assert.equal(await police.locator('[data-special-transport-item-summary]').textContent(), '€ 5 je Tag und Fahrzeug', 'Kopf mit Ausgabetext');
    await police.locator('[name$="[surcharge_unit]"]').selectOption('percent');
    await included.locator('[data-special-transport-add-item]').click();
    const own = included.locator('[data-special-transport-item-row]').last();
    assert.equal(await own.locator('[name$="[title]"]').evaluate(el => el === document.activeElement), true);
    await own.locator('[name$="[title]"]').fill('Eigener Punkt');
    assert.equal(await own.evaluate(el => el.open), true, 'neuer Punkt aufgeklappt');
    assert.equal(await own.locator('[data-special-transport-item-summary-title]').textContent(), 'Eigener Punkt');
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-items="included"] [data-special-transport-item-row]:last-child .w-editorjs-holder').length === 1);
    await excluded.locator('[data-special-transport-add-item]').click();
    await excluded.locator('[data-special-transport-remove-item]').click();
    assert.equal(await excluded.locator('[data-special-transport-item-row]').count(), 14);
    await noOverflow(page, 'Desktop');

    await page.locator('#save').click();
    await page.waitForSelector('#done');
    let result = save('save', posts[0]);
    assert.equal(result.error, undefined, String(result.error));
    const [t1, t2] = result.data.transports;
    assert.equal(result.data.transports.length, 2);
    assert.deepEqual([t1.loading_name, t1.loading_city, t1.unloading_name, t1.unloading_street, t1.unloading_country], ['Kunde AG – Werk Graz', 'Graz', 'Dritter GmbH', 'Hafenweg 2a', 'DE']);
    assert.ok(t1.goods.includes('Ponton + Zubehör') && t2.goods.includes('Transformator') && t2.price === '9900', 'Editor.js gespeichert');
    assert.equal(result.data.included.length, 7);
    assert.equal(result.data.included[0].title, 'Genehmigungen', 'Reihenfolge gespeichert');
    assert.equal(result.data.included[0].enabled, false);
    assert.equal(result.data.included[6].custom, true);
    assert.equal(result.data.excluded[3].surcharge, '115');
    assert.deepEqual([result.data.excluded[11].surcharge, result.data.excluded[11].surcharge_unit], ['5', 'percent']);
    assert.ok(result.pdf.includes('€ 115,00') && result.pdf.includes('5 %') && result.pdf.includes('Hafenweg 2a, 20457 Hamburg, Deutschland'), 'PDF');
    assert.deepEqual(errors, []);
    await page.close();

    // Stand vom 26.11.2026: wird gelesen und neu gespeichert.
    ({page, errors, posts} = await open(browser, 'legacy', 1280));
    await page.locator('[data-special-transport-item] summary').first().click();
    assert.equal(await page.locator('[name$="[loading_name]"]').first().inputValue(), 'A-1220 Wien, Donau 289');
    assert.equal(await page.locator('[data-special-transport-items="excluded"] [name$="[title]"]').first().inputValue(), 'Standgeld');
    await page.locator('#save').click();
    await page.waitForSelector('#done');
    result = save('save', posts[0]);
    assert.equal(result.data.transports[0].loading_name, 'A-1220 Wien, Donau 289');
    assert.ok(result.data.excluded[0].text.includes('je LKW € 115,00'), 'alter Wert als Text');
    assert.deepEqual(errors, []);
    await page.close();

    // Prüfungsfehler am Transport und am Listenpunkt: Feld markiert, fokussiert, Eingabe erhalten.
    for (const [mode, name, value, message] of [
      ['error', 'special_transport_transports[1][price]', '12,3,4', 'Bitte bei „Betrag“ eine gültige Zahl angeben.'],
      ['item-error', 'special_transport_excluded[3][surcharge]', 'fünf', 'Bitte beim Aufpreis eine gültige Zahl angeben.'],
    ]) {
      ({page, errors} = await open(browser, mode, 1280));
      const invalid = page.locator('[aria-invalid="true"]');
      if (mode === 'item-error') assert.equal(await page.locator('[data-special-transport-items="excluded"] [data-special-transport-item-row]').nth(3).evaluate(el => el.open), true, 'Punkt mit Fehler aufgeklappt');
      assert.equal(await invalid.count(), 1, mode);
      assert.equal(await invalid.getAttribute('name'), name);
      assert.equal(await invalid.inputValue(), value);
      await page.waitForFunction(() => document.activeElement && document.activeElement.getAttribute('aria-invalid') === 'true');
      assert.equal(await page.locator('.wc-field__error').textContent(), message);
      if (mode === 'error') assert.equal(await page.locator('[data-special-transport-item]').nth(1).evaluate(el => el.open), true);
      if (shots) await page.screenshot({path: path.join(shots, mode + '-desktop.png')});
      await invalid.fill('1.234,50');
      assert.equal(await page.locator('[aria-invalid="true"]').count(), 0);
      assert.deepEqual(errors, []);
      await page.close();
    }

    // Katalog (Einstellungsseite): Haken „Standard“, Aufpreis/Einheit, Text-Editor, Punkt hinzufügen/entfernen.
    ({page, errors, posts} = await open(browser, 'catalog', 1280));
    const catIncluded = page.locator('[data-special-transport-items="included"]');
    assert.ok((await catIncluded.locator('[data-special-transport-item-enabled]').first().getAttribute('aria-label')).startsWith('Standard'));
    await catIncluded.locator('[data-special-transport-add-item]').click();
    const newRow = catIncluded.locator('[data-special-transport-item-row]').last();
    await newRow.locator('[name$="[title]"]').fill('Neuer Katalogpunkt');
    await newRow.locator('[name$="[surcharge]"]').fill('12,5');
    await newRow.locator('[name$="[surcharge_unit]"]').selectOption('percent');
    await newRow.locator('[name$="[enabled]"][type=checkbox]').uncheck();
    assert.equal(await newRow.locator('[data-special-transport-item-summary]').textContent(), '12,5 % · kein Standard');
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-items="included"] [data-special-transport-item-row]:last-child .w-editorjs-holder').length === 1);
    await newRow.locator('.w-editorjs-holder [contenteditable="true"]').first().click();
    await page.keyboard.type('Nur auf Anfrage');
    // Einheiten: hinzufügen und entfernen (Grundwerte 4).
    const units = page.locator('[data-special-transport-unit-rows] [data-special-transport-unit-row]');
    assert.equal(await units.count(), 4);
    await page.locator('[data-special-transport-add-unit]').click();
    await units.last().locator('[name$="[label]"]').fill('je Kranstunde');
    await units.last().locator('[name$="[text]"]').fill('€ {betrag} je Kranstunde');
    await page.locator('[data-special-transport-add-unit]').click();
    await units.last().locator('[data-special-transport-remove-unit]').click();
    assert.equal(await units.count(), 5);
    const catExcluded = page.locator('[data-special-transport-items="excluded"]');
    while (await catExcluded.locator('[data-special-transport-item-row]').count() > 0) {
      const row = catExcluded.locator('[data-special-transport-item-row]').first();
      if (!(await row.evaluate(el => el.open))) await row.locator('summary .wc-accordion__title').click();
      await row.locator('[data-special-transport-remove-item]').click();
    }
    assert.equal(await catExcluded.locator('[data-special-transport-items-empty]').isVisible(), true);
    if (shots) await page.screenshot({path: path.join(shots, 'katalog-desktop.png'), fullPage: true});
    await page.locator('#save').click();
    await page.waitForSelector('#done');
    const catalog = save('catalog-save', posts[0]);
    assert.equal(catalog.included.length, 7);
    const added = catalog.included[6];
    assert.deepEqual([added.title, added.surcharge, added.surcharge_unit, added.enabled], ['Neuer Katalogpunkt', '12.5', 'percent', false]);
    assert.ok(added.text.includes('Nur auf Anfrage'));
    assert.deepEqual(catalog.excluded, []);
    assert.deepEqual(catalog.units.map(u => u.label), ['€ pauschal', '%', 'je Std. und Fahrzeug', 'je Tag und Fahrzeug', 'je Kranstunde'], 'Einheiten gespeichert');
    assert.equal(catalog.units[4].text, '€ {betrag} je Kranstunde');
    assert.deepEqual(errors, []);
    await page.close();

    // „Bausteinstandard ohne Preise laden“: Katalogstand übernehmen, Angebotspreis und eigener Punkt bleiben.
    ({page, errors, posts} = await open(browser, 'reload', 1280));
    const reIncluded = page.locator('[data-special-transport-items="included"]');
    const reExcluded = page.locator('[data-special-transport-items="excluded"]');
    assert.equal(await reIncluded.locator('[data-special-transport-item-summary-title]').last().textContent(), 'Eigener Punkt');
    await reIncluded.locator('[data-special-transport-reload-items]').click();
    await page.locator('.uk-modal.uk-open .uk-button-primary').click();
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-items="included"] [data-special-transport-item-summary-title]')[3].textContent === 'Genehmigungen auf direkter Strecke');
    const titles = await reIncluded.locator('[data-special-transport-item-summary-title]').allTextContents();
    assert.equal(titles[titles.length - 1], 'Eigener Punkt', 'eigener Punkt am Ende');
    assert.equal(titles.length, 7);
    assert.equal(await reIncluded.locator('[data-special-transport-item-enabled]').nth(4).isChecked(), false, 'Standard-Haken aus dem Katalog');
    assert.equal(await reExcluded.locator('[data-special-transport-item-summary-title]').nth(3).textContent(), 'Standgeld (alt)', 'anderer Bereich unverändert');
    await reExcluded.locator('[data-special-transport-reload-items]').click();
    await page.locator('.uk-modal.uk-open .uk-button-primary').click();
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-items="excluded"] [data-special-transport-item-summary-title]')[3].textContent === 'Standgeld');
    const demurrageRow = reExcluded.locator('[data-special-transport-item-row]').nth(3);
    assert.equal(await demurrageRow.locator('[data-special-transport-item-surcharge]').inputValue(), '115', 'Angebotspreis bleibt');
    assert.equal(await demurrageRow.locator('[data-special-transport-item-unit]').inputValue(), 'per_hour_vehicle', 'Einheit des Angebotspreises bleibt');
    assert.equal(await demurrageRow.locator('[data-special-transport-item-summary]').textContent(), '€ 115 je Std. und Fahrzeug');
    await page.waitForFunction(() => document.querySelectorAll('[data-special-transport-items="excluded"] .w-editorjs-holder').length === 14);
    assert.equal(await page.locator('[data-special-transport-list] > [data-special-transport-item]').count(), 1, 'Transporte unberührt');
    await page.locator('#save').click();
    await page.waitForSelector('#done');
    const reloaded = save('save', posts[0]);
    assert.equal(reloaded.data.included[3].title, 'Genehmigungen auf direkter Strecke');
    assert.equal(reloaded.data.included[6].title, 'Eigener Punkt');
    assert.equal(reloaded.data.excluded[3].title, 'Standgeld');
    assert.ok(reloaded.data.excluded[3].text.includes('je LKW pro angefangene halbe Stunde'), 'Text aus dem Katalog');
    assert.deepEqual([reloaded.data.excluded[3].surcharge, reloaded.data.excluded[3].surcharge_unit], ['115', 'per_hour_vehicle']);
    assert.equal(reloaded.data.transports[0].loading_name, 'Polizeisteg');
    if (shots) await page.screenshot({path: path.join(shots, 'reload-desktop.png'), fullPage: false});
    assert.deepEqual(errors, []);
    await page.close();

    // Neuer Baustein und Mobil.
    ({page, errors} = await open(browser, 'empty', 1280));
    assert.equal(await page.locator('[data-special-transport-item]').first().evaluate(el => el.open), true);
    assert.deepEqual(errors, []);
    await page.close();
    for (const mode of ['offer', 'catalog']) {
      ({page, errors} = await open(browser, mode, 390));
      if (mode === 'offer') await page.locator('[data-special-transport-item] summary').first().click();
      await noOverflow(page, 'Mobil ' + mode);
      if (shots) await page.screenshot({path: path.join(shots, mode + '-mobil.png'), fullPage: true});
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('special_transport_browser_test: OK');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exit(1); });
