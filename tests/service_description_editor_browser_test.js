'use strict';
// Nutzerauftrag 25.11.2026: Leistungsbeschreibung mit Editor.js und Variablenauswahl in Einstellungen
// (echte Seite „Leistungen“) und Angebot (Zusatzleistungen), Speichern/Neuladen, Desktop und Mobil.
// Synthetische Fixture, alle Anfragen abgefangen (fixture.invalid), keine Produktivverbindung.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
const shots = process.env.SHOT_DIR || '';
const page_php = path.join(__dirname, 'support/service_description_editor_page.php');
const render = (mode, env = {}) => execFileSync('php', [page_php, mode], {encoding:'utf8', env:{...process.env, ...env}});

(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const viewport of [{width:1440, height:1000, name:'1440'}, {width:390, height:844, name:'390'}]) {
      const page = await browser.newPage({viewport});
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      let settingsDesc = 'Bestehende Beschreibung';
      let posted = null;
      await page.route('**/*', route => {
        const request = route.request(), url = new URL(request.url());
        assert.equal(url.hostname, 'fixture.invalid');
        if (request.method() === 'POST' && url.pathname === '/system/settings/services') {
          posted = Object.fromEntries(new URLSearchParams(request.postData()));
          posted.category_codes = new URLSearchParams(request.postData()).getAll('category_codes[]');
          posted.countries = new URLSearchParams(request.postData()).getAll('countries[]');
          delete posted['category_codes[]']; delete posted['countries[]'];
          settingsDesc = render('settings-save', {POST_JSON:JSON.stringify(posted)});
          // Nach dem Speichern dieselbe Seite neu aus der gespeicherten Beschreibung (statt Redirect-Nachbildung).
          return route.fulfill({contentType:'text/html; charset=utf-8', body:render('settings', {DESC:settingsDesc})});
        }
        if (request.method() === 'POST') { posted = new URLSearchParams(request.postData()); return route.fulfill({contentType:'text/plain', body:'ok'}); }
        if (url.pathname === '/system/settings/services') return route.fulfill({contentType:'text/html; charset=utf-8', body:render('settings', {DESC:settingsDesc})});
        if (url.pathname === '/offer') return route.fulfill({contentType:'text/html; charset=utf-8', body:render('offer')});
        const asset = path.join(root, 'public', url.pathname);
        return fs.existsSync(asset) && fs.statSync(asset).isFile() ? route.fulfill({path:asset}) : route.fulfill({status:404, body:''});
      });
      const ready = () => page.evaluate(async () => {
        await Promise.all(Array.from(document.querySelectorAll('textarea')).map(t => t._wenzelEditorJS?.isReady));
      });

      // 1) Einstellungen: Editor.js mit Variablenauswahl am Feld „Beschreibung“.
      await page.goto('https://fixture.invalid/system/settings/services?edit=3');
      await ready();
      const desc = page.locator('textarea[name="description"]');
      assert.equal(await desc.isVisible(), false, 'Textarea ist durch Editor ersetzt');
      const holder = page.locator('textarea[name="description"] + .w-editorjs-holder');
      assert.equal(await holder.count(), 1, 'Editor-Holder fehlt');
      assert.match(await holder.innerText(), /Bestehende Beschreibung/, 'Bestand als Editorinhalt');
      const varButton = holder.locator('[data-editor-variable-button]');
      assert.equal(await varButton.count(), 1, 'Variablenauswahl fehlt');
      await holder.locator('[contenteditable="true"]').first().click();
      await page.evaluate(() => {
        const editable = document.querySelector('textarea[name="description"] + .w-editorjs-holder [contenteditable="true"]');
        const range = document.createRange(); range.selectNodeContents(editable); range.collapse(false);
        const selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
      });
      await page.keyboard.type(' – Ab Werk Österreich bis frei Haus ');
      await varButton.click();
      const dialog = page.locator('dialog.w-editor-variable-dialog[open]');
      await dialog.locator('input[type="search"]').fill('Abholadresse');
      const choices = await dialog.locator('.w-editor-variable-choice code').allInnerTexts();
      assert.deepEqual(choices, ['{pickup.zip}', '{pickup.city}', '{pickup.country}'], 'Abholadress-Variablen in der Auswahl');
      await dialog.locator('input[type="search"]').fill('Unternehmensname');
      assert.ok((await dialog.locator('.w-editor-variable-choice code').allInnerTexts()).includes('{customer.name}'), 'Angebotstext-Variablen in der Auswahl');
      await dialog.locator('input[type="search"]').fill('Seitenumbruch');
      assert.equal(await dialog.locator('.w-editor-variable-choice').count(), 0, 'Seitenumbruch nicht angeboten');
      await dialog.locator('input[type="search"]').fill('pickup.zip');
      await dialog.locator('.w-editor-variable-choice').first().click();
      await page.waitForFunction(() => document.querySelector('textarea[name="description"] + .w-editorjs-holder').innerText.includes('{pickup.zip}'), null, {timeout:5000}).catch(() => {});
      assert.match(await holder.innerText(), /frei Haus \{pickup\.zip\}/, 'Variable eingefügt');
      if (shots) await page.locator('.w-services-formcol').screenshot({path:path.join(shots, `settings-${viewport.name}.png`)});
      // Speichern → echte Serververarbeitung → Neuladen zeigt den gespeicherten Editorinhalt.
      await Promise.all([page.waitForRequest(r => r.method() === 'POST'), page.waitForEvent('load'), page.locator('.w-services-formcol button.w-primary.uk-width-1-1').click()]);
      await ready();
      const stored = JSON.parse(settingsDesc);
      assert.ok(Array.isArray(stored.blocks) && JSON.stringify(stored).includes('{pickup.zip}'), 'Gespeichert als Editor.js mit Variable: ' + settingsDesc);
      assert.match(await page.locator('textarea[name="description"] + .w-editorjs-holder').innerText(), /Bestehende Beschreibung – Ab Werk Österreich bis frei Haus \{pickup\.zip\}/, 'Neu geladen');
      // Leeren und speichern: leere Beschreibung bleibt leer (kein leeres JSON-Dokument).
      await page.evaluate(() => document.querySelector('textarea[name="description"]')._wenzelEditorJS.clear());
      await Promise.all([page.waitForRequest(r => r.method() === 'POST'), page.waitForEvent('load'), page.locator('.w-services-formcol button.w-primary.uk-width-1-1').click()]);
      await ready();
      assert.equal(settingsDesc, '', 'Leerer Editor speichert leere Beschreibung');

      // 2) Angebot: Zusatzleistungen mit Editor.js je Leistung, auch für neue Zeilen.
      await page.goto('https://fixture.invalid/offer');
      await ready();
      const rows = page.locator('[data-service-row]');
      assert.equal(await rows.count(), 2);
      for (let i = 0; i < 2; i++) await rows.nth(i).locator('summary').click();
      const rowEditor = i => rows.nth(i).locator('textarea[name$="_description[' + i + ']"] + .w-editorjs-holder');
      assert.match(await rowEditor(0).innerText(), /Telefonische Avisierung\.\s*Zweite Zeile/, 'Klartext-Bestand im Editor');
      assert.match(await rowEditor(1).innerText(), /Für \{customer\.name\}/, 'Editor.js-Bestand im Editor');
      assert.equal(await rowEditor(0).locator('[data-editor-variable-button]').count(), 1, 'Variablenauswahl je Leistung');
      assert.equal(await rows.nth(0).locator('textarea[name$="_scale_rows[0]"]').isVisible(), true, 'Staffel-Datenbasis bleibt Textfeld');
      if (shots) await page.locator('form').screenshot({path:path.join(shots, `offer-${viewport.name}.png`)});
      // Aus dem Katalog übernehmen (Beschreibung mit Variablen) und leere Leistung hinzufügen.
      const catalog = page.locator('[data-service-catalog-select]');
      const option = await catalog.locator('option', {hasText:'Waren-Rücksendungen'}).getAttribute('value');
      await catalog.selectOption(option);
      await page.locator('[data-service-catalog-add]').click();
      await page.locator('[data-service-add]').click();
      await ready();
      assert.equal(await rows.count(), 4);
      await rows.nth(2).locator('summary').click();
      assert.match(await rows.nth(2).locator('.w-editorjs-holder').innerText(), /Ab Werk Österreich bis frei Haus \{pickup\.zip\} \{pickup\.city\}, \{pickup\.country\}/, 'Katalogbeschreibung im neuen Editor');
      assert.equal(await rows.nth(3).locator('.w-editorjs-holder').count(), 1, 'Neue leere Zeile mit Editor');
      await page.locator('button[name="save_action"]').click();
      await page.waitForFunction(() => document.body.innerText.trim() === 'ok');
      const descriptions = [0, 1, 2, 3].map(i => posted.get('service_description[' + i + ']'));
      descriptions.forEach((value, i) => assert.ok(Array.isArray(JSON.parse(value).blocks), 'Editor.js-Inhalt gesendet: ' + i));
      assert.ok(descriptions[0].includes('Telefonische Avisierung.<br>Zweite Zeile'), 'Zeilenumbruch erhalten');
      assert.ok(descriptions[2].includes('{pickup.zip}'), 'Variablen gesendet');
      assert.deepEqual(JSON.parse(descriptions[3]).blocks, [], 'Leere neue Zeile ohne Inhalt');
      assert.deepEqual(errors, [], 'JavaScript-Fehler: ' + errors.join(' | '));
      await page.close();
    }
  } finally { await browser.close(); }
  console.log('Leistungsbeschreibung Editor.js: Einstellungen (Variablenauswahl, Speichern/Neuladen, Leeren) und Angebot (Bestand, Katalog, neue Zeile, Senden) auf 1440 und 390 px geprüft.');
})().catch(error => { console.error(error); process.exit(1); });
