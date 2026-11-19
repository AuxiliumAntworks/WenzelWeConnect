// Nutzerauftrag 11.11.2026: Tauschgebühren-Zeilen in der Bausteinbearbeitung (Desktop/Mobil).
// Start: php -S 127.0.0.1:8471 -t public tests/support/offer_swap_fees_page.php
// Optional: SWAP_FEES_URL, SWAP_FEES_SHOTS (Ordner für Screenshots), PLAYWRIGHT_CHROMIUM_EXECUTABLE.
const assert = require('assert');
const { chromium } = require('playwright');
const base = process.env.SWAP_FEES_URL || 'http://127.0.0.1:8471/';
const shots = process.env.SWAP_FEES_SHOTS || '';

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE || undefined });
  try {
    for (const [label, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
      const page = await browser.newPage({ viewport });
      const errors = [];
      page.on('pageerror', (e) => errors.push(e.message));

      // Altbestand: Vorschlag aus Text, Rest im Freitext
      await page.goto(base + '?state=legacy');
      await page.waitForSelector('#blockContent + .codex-editor, .codex-editor', { timeout: 10000 });
      assert.ok(await page.isVisible('[data-swap-fee-suggested]'), label + ': suggestion notice');
      const rows = page.locator('[data-swap-fee-row]');
      assert.strictEqual(await rows.count(), 2, label + ': two suggested rows');
      assert.strictEqual(await rows.nth(0).locator('[data-swap-fee-field="price"]').inputValue(), '3,15');
      assert.strictEqual(await rows.nth(0).locator('[data-swap-fee-field="note"]').inputValue(), 'Qualitat B – normale Tauschpalette');
      assert.ok((await page.locator('.codex-editor').innerText()).includes('Tausch nur gegen Lademittelschein.'), label + ': rest in editor');
      assert.ok(!(await page.locator('.codex-editor').innerText()).includes('3,15'), label + ': rows not duplicated in editor');
      const scrollWidth = await page.evaluate(() => document.documentElement.scrollWidth);
      assert.ok(scrollWidth <= viewport.width + 1, label + ': no horizontal overflow (' + scrollWidth + ')');
      if (shots) await page.screenshot({ path: `${shots}/tauschgebuehren-vorschlag-${label}.png`, fullPage: true });

      // Zeile hinzufügen, unvollständig -> Pflichtfeldfehler, kein Absenden
      await page.click('[data-swap-fee-add]');
      assert.strictEqual(await rows.count(), 3);
      const added = rows.nth(2);
      assert.ok(await added.locator('[data-swap-fee-field="loading_unit"]').evaluate((el) => el === document.activeElement), label + ': focus new row');
      await added.locator('[data-swap-fee-field="loading_unit"]').fill('Gitterbox');
      await added.locator('[data-swap-fee-field="price"]').fill('12,5x');
      let posted = false;
      page.on('request', (r) => { if (r.method() === 'POST') posted = true; });
      await page.click('.w-block-action--save');
      await page.waitForTimeout(400);
      assert.strictEqual(posted, false, label + ': invalid form not submitted');
      const priceField = added.locator('[data-swap-fee-field="price"]');
      assert.strictEqual(await priceField.getAttribute('aria-invalid'), 'true');
      assert.ok(await priceField.evaluate((el) => el === document.activeElement), label + ': focus invalid field');
      const border = await priceField.evaluate((el) => getComputedStyle(el).borderTopColor);
      assert.notStrictEqual(border, 'rgb(0, 0, 0)');
      if (shots) await page.screenshot({ path: `${shots}/tauschgebuehren-fehler-${label}.png`, fullPage: true });
      await priceField.fill('12,5');
      assert.strictEqual(await priceField.getAttribute('aria-invalid'), null, label + ': error cleared');

      // Zweite Zeile entfernen, speichern -> Server erzeugt Inhalt (Zeilen, dann Freitext)
      await rows.nth(1).locator('[data-swap-fee-remove]').click();
      assert.strictEqual(await rows.count(), 2);
      const [response] = await Promise.all([
        page.waitForResponse((r) => r.request().method() === 'POST'),
        page.click('.w-block-action--save'),
      ]);
      const result = await response.json();
      assert.strictEqual(response.status(), 200, JSON.stringify(result));
      assert.deepStrictEqual(result.data.swap_fees.rows.map((r) => [r.loading_unit, r.loading_unit_code, r.price]),
        [['Europalette', 'EUR_120X80', '3.15'], ['Gitterbox', 'GB', '12.50']]);
      assert.strictEqual(result.save_action, 'save');
      const html = result.html;
      assert.ok(html.indexOf('€ 3,15 pro Europalette (Qualitat B – normale Tauschpalette)') >= 0, html);
      assert.ok(html.indexOf('€ 12,50 pro Gitterbox') > html.indexOf('€ 3,15'), html);
      assert.ok(html.indexOf('Tausch nur gegen Lademittelschein.') > html.indexOf('€ 12,50'), html);
      assert.ok(!html.includes('H1 Palette'), 'removed row gone');

      // Reiner Text bleibt Freitext; letzte Zeile leeren statt entfernen
      await page.goto(base + '?state=text');
      await page.waitForSelector('.codex-editor');
      assert.strictEqual(await page.isVisible('[data-swap-fee-suggested]'), false);
      assert.strictEqual(await rows.count(), 1);
      await rows.nth(0).locator('[data-swap-fee-remove]').click();
      assert.strictEqual(await rows.count(), 1, label + ': last row kept empty');
      const [r2] = await Promise.all([page.waitForResponse((r) => r.request().method() === 'POST'), page.click('.w-block-action--save')]);
      const textOnly = await r2.json();
      assert.deepStrictEqual(textOnly.data.swap_fees.rows, []);
      assert.ok(textOnly.html.includes('kein Palettentausch'));
      if (shots) {
        await page.goto(base + '?state=empty');
        await page.waitForSelector('.codex-editor');
        await page.screenshot({ path: `${shots}/tauschgebuehren-leer-${label}.png`, fullPage: true });
      }
      assert.deepStrictEqual(errors, [], label + ': no page errors');
      await page.close();
      console.log(label + ': OK');
    }
  } finally {
    await browser.close();
  }
  console.log('offer_swap_fees_browser_test: OK');
})().catch((error) => { console.error(error); process.exit(1); });
