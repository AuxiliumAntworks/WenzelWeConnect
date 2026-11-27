'use strict';
// Nutzerauftrag 25.11.2026: Zusatztext der Zahlungsbedingungen im Angebotsformular überschreiben – Bedienung,
// Pflichtfeld-/Fehlermarkierung und Darstellung Desktop/Mobil (eigene Auswahl neben der Zahlungsvorgabe).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.join(__dirname, '..');
const shots = process.env.EVIDENCE_DIR || '';
const render = mode => execFileSync('php', [path.join(__dirname, 'support/offer_payment_terms_field_page.php'), mode], {encoding:'utf8'});

(async () => {
  const browser = await chromium.launch({headless:true, executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined});
  try {
    for (const viewport of [{width:1440, height:1000}, {width:390, height:844}]) {
      const tag = viewport.width;
      const page = await browser.newPage({viewport});
      const errors = [];
      let posted = null;
      page.on('pageerror', error => errors.push(error.message));
      await page.route('**/*', route => {
        const request = route.request(), url = new URL(request.url());
        assert.equal(url.hostname, 'fixture.invalid');
        if (request.method() === 'POST') { posted = new URLSearchParams(request.postData() || ''); return route.fulfill({contentType:'text/html; charset=utf-8', body:'<!doctype html><p>gespeichert</p>'}); }
        if (url.pathname === '/fixture') return route.fulfill({contentType:'text/html; charset=utf-8', body:render(url.searchParams.get('mode') || 'standard')});
        const asset = path.join(root, 'public', url.pathname);
        return fs.existsSync(asset) ? route.fulfill({path:asset}) : route.abort();
      });
      const open = async mode => { await page.goto('https://fixture.invalid/fixture?mode='+mode); await page.waitForFunction(() => !!window.UIkit); };
      const noOverflow = async () => assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Horizontal overflow at '+tag);
      const box = sel => page.locator(sel).boundingBox();

      // Standard: Auswahl „Mandantenstandard übernehmen“, Mandantentext sichtbar, Textfeld verborgen und nicht gesendet.
      await open('standard');
      assert.equal(await page.locator('#offerPaymentNoteMode').inputValue(), 'tenant');
      assert.match(await page.locator('#offerPaymentNoteStandard').innerText(), /Rechnungsversand: ausschließlich elektronisch per Mail/);
      assert.ok(await page.locator('#offerPaymentNoteCustom').isHidden() && await page.locator('#offerPaymentNoteText').isDisabled());
      const select = await box('#offerPaymentNoteMode'), standardLabel = await box('#offerPaymentNoteStandard .wc-field__label'), label = await box('label[for=offerPaymentNoteMode]');
      if (tag > 800) {
        assert.ok(Math.abs(label.y - standardLabel.y) <= 2, 'Labels of the note row do not align at '+tag);
        const vorgabe = await box('#offerPaymentOverrideMode');
        assert.ok(Math.abs(vorgabe.x - select.x) <= 1 && Math.abs(vorgabe.width - select.width) <= 1, 'Note select not aligned with „Vorgabe“');
      } else {
        assert.ok(standardLabel.y > select.y + select.height - 1, 'Mobile must stack the note row');
      }
      await noOverflow();
      if (shots) await page.screenshot({path:path.join(shots, 'zusatztext-standard-'+tag+'.png'), fullPage:true});
      await page.locator('button[type=submit]').click();
      await page.waitForSelector('text=gespeichert');
      assert.equal(posted.get('payment_note_mode'), 'tenant');
      assert.equal(posted.has('payment_note_text'), false, 'Hidden note text must not be sent');

      // Abweichend: Textfeld erscheint mit voller Breite, Wert wird gesendet; unabhängig von der Zahlungsvorgabe.
      await open('standard');
      await page.locator('#offerPaymentNoteMode').selectOption('custom');
      assert.ok(await page.locator('#offerPaymentNoteText').isVisible() && await page.locator('#offerPaymentNoteText').isEnabled());
      assert.ok(await page.locator('#offerPaymentOverrideCustom').isHidden(), 'Payment override must stay independent');
      await page.locator('#offerPaymentNoteText').fill('Rechnung per Post');
      await page.locator('button[type=submit]').click();
      await page.waitForSelector('text=gespeichert');
      assert.equal(posted.get('payment_note_mode'), 'custom');
      assert.equal(posted.get('payment_note_text'), 'Rechnung per Post');
      assert.equal(posted.get('payment_override_mode'), 'customer');

      // Gespeicherter langer Text und zurück auf Standard.
      await open('note-custom');
      assert.equal(await page.locator('#offerPaymentNoteMode').inputValue(), 'custom');
      assert.match(await page.locator('#offerPaymentNoteText').inputValue(), /^Rechnung per Post an die Buchhaltung/);
      const text = await box('#offerPaymentNoteText'), form = await box('#offerPaymentNoteCustom');
      assert.ok(text.width >= form.width - 2, 'Note text must use the full row');
      await noOverflow();
      if (shots) await page.screenshot({path:path.join(shots, 'zusatztext-abweichend-'+tag+'.png'), fullPage:true});
      await page.locator('#offerPaymentNoteMode').selectOption('tenant');
      assert.ok(await page.locator('#offerPaymentNoteCustom').isHidden());

      // Fehler: Textfeld rot markiert, fokussiert, Meldung am Abschnitt, Zahlungsfelder nicht markiert; Markierung weg nach Eingabe.
      await open('note-error');
      assert.equal(await page.locator('#offerPaymentNoteText').getAttribute('aria-invalid'), 'true');
      assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.id), 'offerPaymentNoteText');
      assert.equal(await page.locator('#offerPaymentOverrideMode').getAttribute('aria-invalid'), null);
      assert.match(await page.locator('#offerPaymentOverrideError').innerText(), /Zusatztext/);
      const message = await box('#offerPaymentOverrideError'), field = await box('#offerPaymentNoteText');
      assert.ok(message.y > field.y && await page.locator('#offerPaymentOverrideError').count() === 1, 'Note error must be shown directly below the note field');
      const border = await page.locator('#offerPaymentNoteText').evaluate(el => getComputedStyle(el).borderTopColor);
      assert.notEqual(border, 'rgba(0, 0, 0, 0)');
      if (shots) await page.screenshot({path:path.join(shots, 'zusatztext-fehler-'+tag+'.png'), fullPage:true});
      await page.locator('#offerPaymentNoteText').fill('Korrigiert');
      assert.equal(await page.locator('#offerPaymentNoteText').getAttribute('aria-invalid'), null);

      // Mandant ohne Text.
      await open('note-none');
      assert.match(await page.locator('#offerPaymentNoteStandard').innerText(), /kein Zusatztext/);
      assert.deepEqual(errors, []);
      await page.close();
    }
    console.log('offer_payment_note_field_browser_test: OK');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
