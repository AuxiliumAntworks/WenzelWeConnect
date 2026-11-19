// Nutzerauftrag 11.11.2026: Seite „Preise erhöhen“ (Vorschau, Verlauf, gesperrt) auf Desktop und Mobil.
// Nutzerauftrag 16.11.2026: Erhöhung in einer Kopie – Hinweis, Rückfrage, Meldung; gesperrtes Ausgangsangebot mit Formular, ohne Rückgängig.
// Nutzerauftrag 18.11.2026: Kopie in der Maske wählbar (Standard aus, gelber Hinweis, eigene Rückfrage; gesperrt fest an).
// Start: php -S 127.0.0.1:8472 -t public tests/support/offer_price_increase_page.php
const assert = require('assert');
const { chromium } = require('playwright');
const base = process.env.PRICE_INCREASE_URL || 'http://127.0.0.1:8472/';
const shots = process.env.PRICE_INCREASE_SHOTS || '';
(async () => {
  const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined });
  try {
    for (const [label, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
      const page = await browser.newPage({ viewport });
      const errors = []; page.on('pageerror', (e) => errors.push(e.message));
      await page.goto(base + '?mode=preview');
      assert.strictEqual(await page.locator('[data-back]').count(), 1, 'Rücksprung im Kopf');
      assert.strictEqual(await page.locator('[data-price-increase-changed]').count(), 22);
      const matrix = page.locator('[data-price-increase-matrix]');
      assert.strictEqual(await matrix.count(), 1, label + ': eine Matrix');
      assert.deepStrictEqual(await matrix.locator('thead th').allInnerTexts().then((t) => t.slice(1).map((s) => s.trim().toUpperCase())), ['WIEN', 'NIEDERÖSTERREICH', 'TIROL', 'VORARLBERG'], label + ': Zonen als Spalten');
      assert.strictEqual(await matrix.locator('tbody tr').count(), 2, label + ': Preiszeilen als Zeilen');
      const firstCell = await matrix.locator('tbody tr').first().locator('td').first().innerText();
      assert.ok(firstCell.includes('Bisher € 700,00') && firstCell.includes('€ 721,00'), label + ': Zelle bisher/neu (' + firstCell + ')');
      const pageWidth = await page.evaluate(() => document.documentElement.scrollWidth);
      assert.ok(pageWidth <= viewport.width + 1, label + ': Matrix scrollt nur in ihrem Rahmen');
      assert.ok(await page.isChecked('[data-price-increase-validity]'), label + ': Gültigkeit standardmäßig an');
      const red = await page.locator('[data-price-increase-changed] .wc-text--changed').first().evaluate((el) => getComputedStyle(el).color);
      assert.strictEqual(red, 'rgb(180, 35, 24)', label + ': neuer Preis im Projekt-Rot --wc-color-danger (' + red + ')');
      const text = await page.locator('[data-price-increase-preview]').innerText();
      for (const expected of ['€ 721,00', '€ 2,11', '€ 10,18', '€ 15,45', 'Mindestwert', 'jede weitere Stunde € 66,95', 'pro Sendung € 4,28', 'unverändert (Grenzwert)', 'Grenzwerte unverändert', 'Gültigkeit +1 Jahr', '31.12.2027', 'Stückgut/Teil-/Komplettladung +3 %', '€ 1.493,50', 'Maut (Tagespreise) +5 %', '€ 90,72', 'unverändert (Prozentangabe)', 'Frachtmatrizen +3 %', 'Tauschgebühren +2,5 %', 'Lagerlogistik +3 %', '€ 1,80', '€ 3,035', 'Freigelände']) assert.ok(text.includes(expected), label + ': ' + expected);
      const mixed = page.locator('[data-price-increase-changed]', { hasText: 'Bei einen Warenwert' }).locator('.wc-text--changed');
      assert.deepStrictEqual(await mixed.allInnerTexts(), ['4,28'], label + ': nur der Preis in der Zelle rot');
      assert.ok(await page.isVisible('[data-price-increase-apply]'));
      assert.ok(await page.isVisible('[data-price-increase-undo]'));
      // Nutzerauftrag 18.11.2026: Kopie wählbar, standardmäßig aus; gesetzt gelb hervorgehoben, eigener Buttontext und eigene Rückfrage.
      const dialogText = async () => {
        let message = '';
        page.once('dialog', async (d) => { message = d.message(); await d.dismiss(); });
        await page.click('[data-price-increase-apply]');
        await page.waitForTimeout(100);
        return message;
      };
      assert.ok(!(await page.isChecked('[data-price-increase-copy]')), label + ': Kopie standardmäßig aus');
      assert.ok(!(await page.isVisible('[data-price-increase-copy-warning]')) && !(await page.isVisible('[data-price-increase-copy-preview]')), label + ': ohne Kopie kein gelber Hinweis');
      assert.strictEqual((await page.locator('[data-price-increase-apply]').innerText()).trim(), 'Erhöhung übernehmen', label + ': Button direkt');
      assert.strictEqual(await dialogText(), 'Erhöhung direkt in diesem Angebot übernehmen? Es wird keine Kopie angelegt.', label + ': Rückfrage direkt');
      assert.strictEqual(await page.locator('[data-price-increase-apply-form] input[name=copy]').inputValue(), '0', label + ': gesendet ohne Kopie');
      if (shots) await page.screenshot({ path: `${shots}/preiserhoehung-ohne-kopie-${label}.png`, fullPage: false });
      await page.check('[data-price-increase-copy]');
      assert.ok(await page.isVisible('[data-price-increase-copy-warning]') && await page.isVisible('[data-price-increase-copy-preview]'), label + ': Kopie gelb hervorgehoben');
      const warnBg = await page.locator('[data-price-increase-copy-warning]').evaluate((el) => getComputedStyle(el).backgroundColor);
      assert.notStrictEqual(warnBg, 'rgba(0, 0, 0, 0)', label + ': Hinweis hinterlegt (' + warnBg + ')');
      assert.strictEqual((await page.locator('[data-price-increase-apply]').innerText()).trim(), 'Kopie anlegen und Erhöhung übernehmen', label + ': Button Kopie');
      assert.strictEqual(await page.locator('[data-price-increase-apply-form] input[name=copy]').inputValue(), '1', label + ': gesendet mit Kopie');
      assert.strictEqual(await dialogText(), 'Wirklich eine KOPIE dieses Angebots anlegen (neue Angebotsnummer) und die Erhöhung dort übernehmen? Dieses Angebot bleibt unverändert.', label + ': Rückfrage Kopie');
      if (shots) await page.screenshot({ path: `${shots}/preiserhoehung-mit-kopie-${label}.png`, fullPage: true });
      await page.uncheck('[data-price-increase-copy]');
      assert.ok(!(await page.isVisible('[data-price-increase-copy-warning]')) && await page.locator('[data-price-increase-apply-form] input[name=copy]').inputValue() === '0', label + ': abgewählt = direkt');
      await page.goto(base + '?mode=preview&copy=1');
      assert.ok(await page.isChecked('[data-price-increase-copy]') && await page.isVisible('[data-price-increase-copy-warning]'), label + ': Kopie nach Vorschau erhalten');
      assert.strictEqual((await page.locator('[data-price-increase-apply]').innerText()).trim(), 'Kopie anlegen und Erhöhung übernehmen', label + ': Button Kopie (Server)');
      const formCopy = await page.locator('[data-price-increase-form] input[name=copy]').count();
      assert.strictEqual(formCopy, 1, label + ': Vorschauformular sendet Kopie-Wahl');
      await page.goto(base + '?mode=preview');
      const width = await page.evaluate(() => document.documentElement.scrollWidth);
      assert.ok(width <= viewport.width + 1, label + ': kein horizontales Überlaufen (' + width + ')');
      if (shots) await page.screenshot({ path: `${shots}/preiserhoehung-vorschau-${label}.png`, fullPage: true });
      assert.ok((await page.locator('#price-increase-history').innerText()).includes('Gültigkeit +1 Jahr'), label + ': Verlauf');
      await page.goto(base + '?mode=novalidity');
      assert.ok(!(await page.locator('[data-price-increase-preview]').innerText()).includes('Gültigkeit +1 Jahr'), label + ': ohne Häkchen keine Gültigkeit');
      await page.goto(base + '?mode=locked');
      assert.ok(await page.isVisible('[data-price-increase-locked]'));
      assert.strictEqual((await page.locator('[data-price-increase-locked]').innerText()).trim(), 'Das Angebot ist durch Versand, Status oder Freigabe gesperrt. Rückgängig ist hier nicht möglich.', label + ': Sperrhinweis');
      assert.ok(await page.isVisible('[data-price-increase-form]') && await page.isVisible('[data-price-increase-apply]'), label + ': gesperrt: Erhöhung in Kopie möglich');
      assert.ok(await page.isChecked('[data-price-increase-copy]') && await page.isDisabled('[data-price-increase-copy]'), label + ': gesperrt: Kopie fest gesetzt');
      assert.strictEqual(await page.locator('[data-price-increase-form] input[type=hidden][name=copy]').inputValue(), '1', label + ': gesperrt: Vorschau sendet Kopie');
      assert.ok(await page.isVisible('[data-price-increase-copy-warning]'), label + ': gesperrt: gelber Hinweis');
      assert.ok((await page.locator('#price-increase-percents').innerText()).includes('Gesperrte Angebote können nur in einer Kopie erhöht werden.'), label + ': gesperrt: Hinweis');
      assert.strictEqual((await page.locator('[data-price-increase-apply]').innerText()).trim(), 'Kopie anlegen und Erhöhung übernehmen', label + ': gesperrt: Button Kopie');
      assert.strictEqual(await page.locator('[data-price-increase-apply-form] input[name=copy]').inputValue(), '1', label + ': gesperrt: gesendet mit Kopie');
      assert.strictEqual(await page.locator('[data-price-increase-undo]').count(), 0, label + ': gesperrt ohne Rückgängig');
      const lockedWidth = await page.evaluate(() => document.documentElement.scrollWidth);
      assert.ok(lockedWidth <= viewport.width + 1, label + ': gesperrt kein Überlaufen');
      if (shots) await page.screenshot({ path: `${shots}/preiserhoehung-gesperrt-${label}.png`, fullPage: true });
      await page.goto(base + '?mode=applied');
      assert.strictEqual((await page.locator('.uk-alert-success').innerText()).trim(), 'Kopie WEL26-00839 angelegt, Preiserhöhung übernommen.', label + ': Meldung Kopie');
      if (shots) await page.screenshot({ path: `${shots}/preiserhoehung-kopie-angelegt-${label}.png`, fullPage: true });
      await page.goto(base + '?mode=applied-direct');
      assert.strictEqual((await page.locator('.uk-alert-success').innerText()).trim(), 'Die Preiserhöhung wurde übernommen.', label + ': Meldung direkt');
      await page.goto(base + '?mode=blocked');
      assert.strictEqual(await page.locator('[data-price-increase-undo]').count(), 0);
      assert.ok((await page.locator('#price-increase-history').innerText()).includes('Danach bearbeitet: 2.1 Frachtkosten Österreich'));
      if (shots) await page.screenshot({ path: `${shots}/preiserhoehung-verlauf-bearbeitet-${label}.png`, fullPage: true });
      assert.deepStrictEqual(errors, []);
      await page.close();
      console.log(label + ': OK');
    }
  } finally { await browser.close(); }
  console.log('offer_price_increase_browser_test: OK');
})().catch((e) => { console.error(e); process.exit(1); });
