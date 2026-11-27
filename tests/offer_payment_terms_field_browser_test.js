'use strict';
// Nutzerauftrag 10.11.2026: Zahlungsbedingungen im Angebotsformular übersteuern – Bedienung und Darstellung Desktop/Mobil.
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
      const submit = async () => { posted = null; await Promise.all([page.waitForEvent('load'), page.getByRole('button', {name:'Angebot speichern'}).click()]); return posted; };

      // Unternehmensstandard: Felder verborgen und deaktiviert, Hinweis sichtbar, nichts Übersteuerndes gesendet.
      await open('standard');
      const custom = page.locator('#offerPaymentOverrideCustom');
      assert.equal(await page.locator('#offerPaymentOverrideMode').inputValue(), 'customer');
      assert.equal(await custom.isHidden(), true, 'Override fields visible in standard mode');
      assert.equal(await page.locator('#offerPaymentNetDays').isDisabled(), true, 'Hidden fields stay enabled');
      assert.match(await page.locator('#offerPaymentStandard').innerText(), /Unternehmensstandard\s+2 % Skonto in 7 Tagen, netto 21 Tage · Fakturenlauf: alle 14 Tage/);
      if (shots) await page.screenshot({path:path.join(shots, `zahlungsbedingungen-standard-${tag}.png`), fullPage:true});
      await noOverflow();
      let data = await submit();
      assert.equal(data.get('payment_override_mode'), 'customer');
      assert.equal(data.has('payment_terms_days') || data.has('invoice_cycle_mode') || data.has('payment_discount_days[]'), false, 'Hidden override values were submitted');

      // Abweichend: Felder sichtbar und aktiv, Fakturenlauf „pro Auftrag“ blendet den Zeitraum aus, Skonto hinzufügen/entfernen.
      await open('standard');
      await page.locator('#offerPaymentOverrideMode').selectOption('custom');
      assert.equal(await custom.isVisible(), true, 'Override fields hidden after choosing custom');
      assert.equal(await page.locator('#offerPaymentNetDays').isEnabled(), true);
      assert.equal(await page.locator('#customerInvoiceCycle').isEnabled(), true, 'Period input disabled in period mode');
      await page.locator('#customerInvoiceCycleMode').selectOption('order');
      assert.equal(await page.locator('#customerInvoiceCyclePeriod').isHidden(), true, 'Period stays visible for per-order cycle');
      assert.equal(await page.locator('#customerInvoiceCycle').isDisabled(), true, 'Period stays enabled for per-order cycle');
      await page.locator('#customerPaymentDiscountAdd').click();
      await page.locator('#customerPaymentDiscountAdd').click();
      assert.equal(await page.locator('.w-payment-discount-row').count(), 2);
      await page.locator('.w-payment-discount-remove').last().click();
      assert.equal(await page.locator('.w-payment-discount-row').count(), 1);
      await page.locator('#offerPaymentNetDays').fill('45');
      await page.locator('[name="payment_discount_percent[]"]').fill('2');
      await page.locator('[name="payment_discount_days[]"]').fill('10');
      if (shots) await page.screenshot({path:path.join(shots, `zahlungsbedingungen-abweichend-eingabe-${tag}.png`), fullPage:true});
      await noOverflow();
      // Native Prüfung: ungültiges Zahlungsziel verhindert das Absenden.
      await page.locator('#offerPaymentNetDays').fill('-1');
      assert.equal(await page.locator('form').evaluate(form => form.checkValidity()), false, 'Negative net days passed browser validation');
      await page.locator('#offerPaymentNetDays').fill('45');
      data = await submit();
      assert.deepEqual([data.get('payment_override_mode'), data.get('payment_terms_days'), data.get('invoice_cycle_mode'), data.has('invoice_cycle'), data.getAll('payment_discount_percent[]'), data.getAll('payment_discount_days[]')],
        ['custom', '45', 'order', false, ['2'], ['10']], 'Unexpected submitted override');

      // Zurück auf Unternehmensstandard deaktiviert wieder alle Felder.
      await open('custom');
      await page.locator('#offerPaymentOverrideMode').selectOption('customer');
      assert.equal(await page.locator('[name="payment_discount_days[]"]').first().isDisabled(), true);
      assert.equal(await page.locator('#customerPaymentDiscountAdd').isDisabled(), true);

      // Gespeicherte Übersteuerung: Werte geladen, Feldpaar fluchtet (Desktop) bzw. untereinander (Mobil), lange Texte ohne Überlauf.
      await open('custom');
      assert.equal(await page.locator('#offerPaymentNetDays').inputValue(), '60');
      assert.equal(await page.locator('#customerInvoiceCycleMode').inputValue(), 'period');
      assert.match(await page.locator('#customerInvoiceCycle').inputValue(), /^jeweils zum Monatsende/);
      assert.deepEqual(await page.locator('[name="payment_discount_percent[]"]').evaluateAll(list => list.map(input => input.value)), ['3.00', '1.50']);
      const net = await page.locator('#offerPaymentNetDays').boundingBox();
      const cycle = await page.locator('#customerInvoiceCycleMode').boundingBox();
      const mode = await page.locator('#offerPaymentOverrideMode').boundingBox();
      const standard = await page.locator('#offerPaymentStandard .wc-field__value').boundingBox();
      if (tag === 1440) {
        assert.ok(Math.abs(net.y - cycle.y) <= 1, `Field pair not aligned: ${net.y} vs ${cycle.y}`);
        assert.ok(cycle.x > net.x + net.width, 'Fakturenlauf not beside Netto-Zahlungsziel');
        assert.ok(standard.x > mode.x + mode.width, 'Standard hint not beside Vorgabe');
      } else {
        assert.ok(cycle.y > net.y + net.height, 'Mobile fields not stacked');
        assert.ok(Math.abs(cycle.x - net.x) <= 1, 'Mobile fields not left-aligned');
      }
      if (shots) await page.screenshot({path:path.join(shots, `zahlungsbedingungen-abweichend-${tag}.png`), fullPage:true});
      await noOverflow();

      // Unternehmenswechsel im Formular: veralteter Standardhinweis wird ausgeblendet.
      await page.locator('#offer-customer-select').evaluate(select => { select.value = '11'; select.dispatchEvent(new Event('change', {bubbles:true})); });
      assert.equal(await page.locator('#offerPaymentStandard').isHidden(), true, 'Stale company standard stays visible');

      // Serverseitige Prüfmeldung: Meldung am Abschnitt, betroffene Felder rot und fokussiert, Korrektur entfernt Markierung.
      await open('error');
      assert.match(await page.locator('#offerPaymentOverrideError').innerText(), /Prozentsatz muss mit jeder späteren Stufe sinken/);
      const focused = await page.evaluate(() => [document.activeElement.name, document.activeElement.getAttribute('aria-invalid'), document.activeElement.getAttribute('aria-describedby')]);
      assert.deepEqual(focused, ['payment_discount_percent[]', 'true', 'offerPaymentOverrideError'], 'First invalid field not focused');
      const colors = await page.locator('[name="payment_discount_percent[]"]').first().evaluate(input => [getComputedStyle(input).borderTopColor, getComputedStyle(document.getElementById('offerPaymentOverrideError')).color]);
      assert.equal(colors[0], colors[1], 'Invalid field border does not use the shared danger colour');
      if (shots) await page.screenshot({path:path.join(shots, `zahlungsbedingungen-fehler-${tag}.png`), fullPage:true});
      await page.locator('[name="payment_discount_percent[]"]').first().fill('2');
      assert.equal(await page.locator('[name="payment_discount_percent[]"]').first().getAttribute('aria-invalid'), null, 'Marking not removed after correction');

      // Neues Angebot ohne gespeichertes Unternehmen: kein Standardhinweis.
      await open('new');
      assert.equal(await page.locator('#offerPaymentStandard').count(), 0);
      await noOverflow();
      assert.deepEqual(errors, [], 'JavaScript errors: '+errors.join('; '));
      await page.close();
    }
  } finally { await browser.close(); }
  console.log('offer_payment_terms_field_browser_test: OK');
})().catch(error => { console.error(error); process.exit(1); });
