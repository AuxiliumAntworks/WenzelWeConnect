'use strict';
// Lokale synthetische Webkopie (127.0.0.1:8088): „bis auf Widerruf“ in Einstellungen, Formular, Liste, Ansicht, PDF.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {chromium} = require('playwright');
const runtime = '/private/tmp/weconnect-web-' + process.getuid();
const base = 'http://127.0.0.1:8088';
const out = process.argv[2];
fs.mkdirSync(out, {recursive: true});
const password = fs.readFileSync(runtime + '/ACCESS.txt', 'utf8').match(/^Passwort: (.+)$/m)[1];
const log = [];
const note = (m) => { log.push(m); console.log(m); };
const pick = (page, v) => page.evaluate(v => { const s = document.getElementById('offer-company-select'); s.value = v; s.dispatchEvent(new Event('change', {bubbles: true})); }, v);
(async () => {
  const browser = await chromium.launch({headless: true, channel: 'chrome'});
  try {
    const context = await browser.newContext();
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(String(e)));
    const login = await page.request.get(base + '/system/login/');
    const csrf = (await login.text()).match(/name="_csrf"[^>]*value="([^"]+)"/)[1];
    const response = await page.request.post(base + '/system/login/', {form: {_csrf: csrf, login: 'local-admin', password}});
    assert.ok(!response.url().includes('/system/login'), 'Login fehlgeschlagen');

    // 1. Einstellungen je anbietendem Unternehmen (Mandant Wenzel, Firma 1).
    await page.setViewportSize({width: 1440, height: 1000});
    await page.goto(base + '/system/settings/tenant-company-contact?tenant=1');
    const enabled = page.locator('input[name="company_validity[1][enabled]"]');
    assert.equal(await enabled.count(), 1, 'Einstellung fehlt');
    assert.equal(await page.locator('input[name="company_validity[1][label]"]').getAttribute('placeholder'), 'Gültigkeit');
    await enabled.check();
    await page.locator('input[name="company_validity[1][default]"]').check();
    const card = enabled.locator('xpath=ancestor::div[contains(@class,"uk-card")][1]');
    await card.screenshot({path: out + '/einstellungen-1440.png'});
    await Promise.all([page.waitForNavigation(), page.locator('button', {hasText: 'Firmendaten speichern'}).click()]);
    assert.ok(page.url().includes('saved=1'), 'Speichern der Einstellung fehlgeschlagen: ' + page.url());
    assert.ok(await page.locator('input[name="company_validity[1][enabled]"]').isChecked(), 'Einstellung nach Neuladen nicht gesetzt');
    note('Einstellungen: gespeichert und nach Neuladen gesetzt (Firma 1).');
    await page.setViewportSize({width: 390, height: 900});
    await page.reload();
    assert(!(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)), 'Horizontaler Überlauf Einstellungen 390');
    await page.locator('h4', {hasText: 'Angebotsgültigkeit'}).first().locator('xpath=ancestor::div[contains(@class,"uk-card")]').screenshot({path: out + '/einstellungen-390.png'});

    // 2. Angebotsformular (Angebot 3, Firma 1, Jahresofferte).
    for (const width of [1440, 390]) {
      await page.setViewportSize({width, height: 1000});
      await page.goto(base + '/system/offers/edit?id=3');
      const box = page.locator('#offer-validity-revocable');
      assert.ok(await box.isVisible(), 'Checkbox nicht sichtbar ' + width);
      const field = box.locator('xpath=ancestor::div[contains(@class,"wc-field")]');
      const grid = field.locator('xpath=ancestor::div[contains(@class,"wc-form-grid")][1]');
      // Feldpaar „Angebotsdatum/Gültig von/Gültig bis“: obere Eingabekanten fluchten (Desktop).
      const tops = await grid.locator('input.uk-input').evaluateAll(els => els.map(e => Math.round(e.getBoundingClientRect().top)));
      if (width === 1440 && tops.length > 1) assert.equal(new Set(tops).size, 1, 'Eingabekanten fluchten nicht: ' + tops);
      assert(!(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)), 'Horizontaler Überlauf Formular ' + width);
      await grid.screenshot({path: out + `/formular-${width}.png`});
      note(`Formular ${width}: Checkbox sichtbar, Eingabekanten ${JSON.stringify(tops)}.`);
    }
    await page.setViewportSize({width: 1440, height: 1000});
    await page.goto(base + '/system/offers/edit?id=3');
    await page.locator('#offer-validity-revocable-check').check();
    await Promise.all([page.waitForNavigation(), page.locator('button[name="save_action"][value="save"]').first().click()]);
    await page.goto(base + '/system/offers/edit?id=3');
    assert.ok(await page.locator('#offer-validity-revocable-check').isChecked(), 'Kennzeichen nach Speichern/Neuladen nicht gesetzt');
    note('Formular: Haken gespeichert und nach Neuladen gesetzt.');
    // Firmenwechsel auf nicht freigeschaltete Firma: gespeicherter Vorbehalt bleibt sichtbar.
    const options = await page.locator('#offer-company-select option').evaluateAll(o => o.map(x => [x.value, x.dataset.validityRevocable || '']));
    note('Firmenoptionen: ' + JSON.stringify(options));
    await pick(page, '2');
    assert.ok(await page.locator('#offer-validity-revocable').isVisible(), 'Gespeicherter Vorbehalt bei Firmenwechsel ausgeblendet');
    await pick(page, '1');

    // 3. Liste und Ansicht.
    for (const width of [1440, 390]) {
      await page.setViewportSize({width, height: 1000});
      await page.goto(base + '/system/offers');
      const row = page.locator('#offer-row-3, tr[data-row-link*="id=3"]').first();
      const text = await row.innerText();
      assert.ok(text.includes('bis auf Widerruf'), 'Liste ohne Zusatz ' + width + ': ' + text.slice(0, 300));
      assert(!(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)), 'Horizontaler Überlauf Liste ' + width);
      await row.screenshot({path: out + `/liste-${width}.png`});
      await page.goto(base + '/system/offers/show?id=3');
      const fact = page.locator('.w-offer-action-facts > div', {hasText: 'Gültig bis'});
      assert.ok((await fact.innerText()).includes('bis auf Widerruf'), 'Ansicht ohne Zusatz ' + width);
      await page.locator('.w-offer-action-facts').screenshot({path: out + `/ansicht-${width}.png`});
      note(`Liste/Ansicht ${width}: Zusatz vorhanden.`);
    }

    // 4. Neues Angebot: Vorbelegung je Firma.
    await page.goto(base + '/system/offers/edit');
    if (await page.locator('#offer-company-select').count()) {
      await pick(page, '1');
      assert.ok(await page.locator('#offer-validity-revocable-check').isChecked(), 'Vorbelegung bei Firma 1 fehlt');
      await pick(page, '2');
      assert.ok(!(await page.locator('#offer-validity-revocable').isVisible()) && !(await page.locator('#offer-validity-revocable-check').isChecked()), 'Nicht freigeschaltete Firma zeigt Checkbox');
      note('Neues Angebot: Vorbelegung Firma 1 gesetzt, Firma 2 ausgeblendet/leer.');
    }

    // 5. PDF (Jahresofferte).
    const pdf = await page.request.get(base + '/system/offers/pdf?id=3');
    const body = await pdf.body();
    note('PDF: HTTP ' + pdf.status() + ', ' + (pdf.headers()['content-type'] || '') + ', ' + body.length + ' Bytes');
    if ((pdf.headers()['content-type'] || '').includes('pdf')) fs.writeFileSync(out + '/angebot-3-jahresofferte.pdf', body);
    assert.deepEqual(errors, [], 'JavaScript-Fehler: ' + errors.join('; '));
    fs.writeFileSync(out + '/browser.log', log.join('\n') + '\n');
    console.log('OK');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exit(1); });
