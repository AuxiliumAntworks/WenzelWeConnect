// Ansprechpartner-Zusatzfelder (Nutzerauftrag 19.11.2026): Anordnung laut Freigabe, Sprach-Livesuche, Hinweis
// „nicht international“, Niederlassungen beim globalen Anlegen, Stand vor Migration 521, Desktop und Mobil.
// Aufruf: node tests/customer_contact_additional_fields_browser_test.cjs [Screenshot-Ordner]
const { spawn } = require('child_process');
const path = require('path');
const { chromium } = require('playwright');

const root = path.resolve(__dirname, '..');
const port = 18000 + Math.floor(Math.random() * 1000);
const base = `http://127.0.0.1:${port}`;
const shots = process.argv[2] || '';
const fail = (message) => { throw new Error(message); };

(async () => {
  const server = spawn('php', ['-S', `127.0.0.1:${port}`, path.join(root, 'tests/support/customer_contact_form_page.php')], { cwd: root, stdio: 'ignore' });
  await new Promise((resolve) => setTimeout(resolve, 700));
  const launch = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE } : {};
  const browser = await chromium.launch(launch);
  try {
    for (const [label, width] of [['desktop', 1280], ['mobil', 390]]) {
      const page = await browser.newPage({ viewport: { width, height: 900 } });
      const errors = [];
      page.on('pageerror', (e) => errors.push(e.message));
      await page.goto(`${base}/?filled=1`);
      await page.waitForSelector('#contactLanguage-search');
      const box = async (selector) => (await page.locator(selector).boundingBox()) || fail('fehlt: ' + selector);
      const ids = ['#contactPosition', '#contactDepartment', '#contactBranch', '#contactLanguage-search', '#contactEmail', '#contactEmail2', '#contactPhone', '#contactMobile', '#contactPhonePrivate', '#contactPhone2'];
      const boxes = {};
      for (const id of ids) boxes[id] = await box(id);
      const pairs = [['#contactPosition', '#contactDepartment'], ['#contactBranch', '#contactLanguage-search'], ['#contactPhone', '#contactMobile'], ['#contactPhonePrivate', '#contactPhone2']];
      for (const [left, right] of pairs) {
        if (width >= 960) {
          if (Math.abs(boxes[left].y - boxes[right].y) > 1 || Math.abs(boxes[left].height - boxes[right].height) > 1 || boxes[right].x <= boxes[left].x) fail(`${label}: Feldpaar ${left}/${right} fluchtet nicht`);
        } else if (boxes[right].y <= boxes[left].y) fail(`${label}: ${right} muss mobil unter ${left} stehen`);
      }
      for (let i = 1; i < ids.length; i++) {
        if (boxes[ids[i]].y + 1 < boxes[ids[i - 1]].y) fail(`${label}: Reihenfolge ${ids[i - 1]} vor ${ids[i]}`);
      }
      if (width >= 960 && Math.abs(boxes['#contactEmail2'].width - boxes['#contactEmail'].width) > 1) fail('E-Mail 2 nicht in voller Breite wie E-Mail');
      // Hinweis nur an der nationalen Mobilnummer.
      if (await page.locator('.w-contact-phone-hint').count() !== 1 || await page.locator('#contactMobileHint').innerText() !== 'nicht international') fail('Hinweis „nicht international“');
      if (await page.locator('#contactMobile').getAttribute('aria-describedby') !== 'contactMobileHint') fail('Hinweis nicht mit Feld verknüpft');
      // Zuständigkeiten in freigegebener Reihenfolge.
      const roles = await page.locator('[aria-label="Kontaktrollen"] .w-form-check span').allInnerTexts();
      if (roles.join('|') !== 'Hauptkontakt|Angebote|Rechnungen|Mahnung|CMR-Anfrage|Zahlungsavis|Dispo / Operativ') fail('Zuständigkeiten: ' + roles.join('|'));
      if (!(await page.locator('input[name="is_dunning_contact"]').isChecked()) || await page.locator('input[name="is_payment_advice_contact"]').isChecked()) fail('Zuständigkeiten vorbelegt falsch');
      // Sprache: gespeicherter Wert sichtbar, Livesuche wählt andere Sprache und löst change aus.
      if (await page.inputValue('#contactLanguage-search') !== 'Polnisch') fail('Gespeicherte Sprache nicht angezeigt');
      await page.evaluate(() => { window.languageChanges = 0; document.getElementById('contactLanguage').addEventListener('change', () => window.languageChanges++); });
      await page.fill('#contactLanguage-search', 'tsche');
      const option = page.locator('#contactLanguage-search-options [role="option"]', { hasText: 'Tschechisch' });
      await option.click();
      if (await page.inputValue('#contactLanguage') !== 'cs' || await page.evaluate(() => window.languageChanges) !== 1) fail('Sprachauswahl übernimmt nicht cs');
      if (await page.getAttribute('#contactLanguage-search', 'placeholder') !== 'Sprache suchen ...') fail('Platzhalter Sprache');
      await page.fill('#contactLanguage-search', 'xyzq');
      if (await page.locator('#contactLanguage-search-options').innerText() !== 'Keine Sprache gefunden') fail('Leertext Sprache');
      // Niederlassung: gespeicherte Niederlassung gewählt, Hauptadresse als erste Option.
      if (await page.inputValue('#contactBranch') !== '12' || (await page.locator('#contactBranch option').first().innerText()) !== 'Hauptadresse') fail('Niederlassungsauswahl');
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      if (overflow > 0) fail(`${label}: horizontaler Überlauf ${overflow}px`);
      if (errors.length) fail(`${label}: JS-Fehler ${errors.join('|')}`);
      if (shots) await page.locator('section', { hasText: 'Funktion und Kontakt' }).screenshot({ path: path.join(shots, `bearbeiten-${label}.png`) });
      await page.close();
    }

    // Leerer Kontakt: kein Hinweis, Sprache leer.
    const empty = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    await empty.goto(`${base}/`);
    if (await empty.locator('.w-contact-phone-hint').count() !== 0 || await empty.inputValue('#contactLanguage') !== '' || await empty.inputValue('#contactBranch') !== '') fail('Leerer Kontakt');
    await empty.close();

    // Vor Migration 521: nur Niederlassung (vorhandene Spalte), keine neuen Felder.
    const pre = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    await pre.goto(`${base}/?premigration=1`);
    if (await pre.locator('#contactLanguage, #contactEmail2, #contactPhone2, #contactPhonePrivate, input[name="is_cmr_contact"]').count() !== 0 || await pre.locator('#contactBranch').count() !== 1) fail('Vor Migration: Felder ausblenden');
    await pre.close();

    // Globales Anlegen: Niederlassungen erst nach Unternehmensauswahl, Entfernen setzt zurück.
    for (const [label, width] of [['desktop', 1280], ['mobil', 390]]) {
      const create = await browser.newPage({ viewport: { width, height: 900 } });
      const errors = [];
      create.on('pageerror', (e) => errors.push(e.message));
      await create.goto(`${base}/create`);
      await create.waitForSelector('#customerContactLanguageCode-search');
      if (!(await create.locator('#customerContactCustomerAddressId').isDisabled())) fail('Niederlassung ohne Unternehmen aktiv');
      await create.fill('#customerContactCustomerSearch', 'Muster');
      await create.locator('.wc-company-picker__results [role="option"]').first().click();
      await create.waitForFunction(() => document.querySelectorAll('#customerContactCustomerAddressId option').length === 3);
      if (await create.locator('#customerContactCustomerAddressId').isDisabled()) fail('Niederlassung nach Auswahl gesperrt');
      await create.selectOption('#customerContactCustomerAddressId', '11');
      await create.evaluate(() => { const v = document.getElementById('customerContactCustomerId'); v.value = ''; v.dispatchEvent(new Event('change', { bubbles: true })); });
      if (await create.locator('#customerContactCustomerAddressId option').count() !== 1 || !(await create.locator('#customerContactCustomerAddressId').isDisabled())) fail('Niederlassung nach Entfernen nicht zurückgesetzt');
      const roles = await create.locator('[aria-label="Kontaktrollen"] .w-form-check span').allInnerTexts();
      if (roles.join('|') !== 'Hauptkontakt|Angebot|Rechnung|Mahnung|CMR-Anfrage|Zahlungsavis|Dispo/Operativ') fail('Anlegen: Zuständigkeiten ' + roles.join('|'));
      const overflow = await create.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      if (overflow > 0) fail(`Anlegen ${label}: horizontaler Überlauf ${overflow}px`);
      if (errors.length) fail(`Anlegen ${label}: JS-Fehler ${errors.join('|')}`);
      if (shots) await create.locator('form#customer-contact-create-form').screenshot({ path: path.join(shots, `anlegen-${label}.png`) });
      await create.close();
    }
    console.log('Ansprechpartner-Zusatzfelder (Browser): Anordnung, Feldpaare, Hinweis, Zuständigkeiten, Sprach-Livesuche, Niederlassungen, Stand vor Migration, Desktop/Mobil geprüft.');
  } finally {
    await browser.close();
    server.kill();
  }
})().catch((error) => { console.error(error.message || error); process.exit(1); });
