/*
 * Checkbox „je Lademittel“ im Matrix-Editor (Nutzerentscheidungen 10.11.2026): echte Ansicht app/Views/offers/freight.php
 * mit synthetischer Sendungspreis-Matrix (Importbasis VP) und Palettenpreis-Matrix (FP) in Chromium, 1440 px und 390 px.
 * Geprüft: Sichtbarkeit bei jeder Mengenzeile (immer wie Ab/Bis, auch FP), Vorbelegung, Live-Vorschau zusammen mit Ab/Bis, gesendete Werte,
 * Rücksprung im Seitenkopf, kein waagrechter Seitenüberlauf, keine JavaScript-Fehler.
 *
 * Aufruf: node tests/offer_freight_per_unit_browser_test.cjs [nachweis-ordner]
 */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');

const out = process.argv[2] || '';
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'wc-per-unit-'));
const labels = ['1 Pal.', '2 Pal.', '3 Pal.', 'bis 10 Pal.', 'ab 11 Pal. je Pal.'];
const view = basis => {
    const zones = [{id: 801, zone_number: 1, zone_name: 'Zone 1'}, {id: 802, zone_number: 2, zone_name: 'Zone 2'}];
    const rows = labels.map((label, i) => ({id: 701 + i, row_label: label, pallet_count: [1, 2, 3, 10, 11][i], sort_order: (i + 1) * 10}));
    const lines = [];
    rows.forEach((row, i) => zones.forEach((zone, z) => lines.push({id: lines.length + 1, price_row_id: row.id, zone_id: zone.id, net_price: [72, 130, 180, 500, 45][i] + z * 8, from_text: row.row_label})));
    return {set: {id: 50, tariff_basis: 'PAL', country_code: 'AT', name: 'Sendungspreise', pallet_type_code: 'EUP', pallet_type_name: 'Europalette', import_price_basis: basis}, rows, zones, lines};
};

(async () => {
    const browser = await chromium.launch(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? {executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE} : {});
    try {
        for (const basis of ['VP', 'FP']) {
            const file = path.join(work, basis + '.json');
            fs.writeFileSync(file, JSON.stringify(view(basis)));
            for (const width of [1440, 390]) {
                const page = await browser.newPage({viewport: {width, height: 1000}});
                const errors = [];
                page.on('pageerror', e => errors.push(e.message));
                let posted = null;
                await page.route('**/*', async route => {
                    const u = new URL(route.request().url());
                    if (u.pathname === '/system/offers/freight' && route.request().method() === 'GET') {
                        const html = execFileSync('php', ['-r', '$_GET=[];require $argv[1];', path.join(__dirname, 'support/offer_freight_until_quantity_page.php')], {encoding: 'utf8', env: {...process.env, PALLET_TIER_VIEW: file}});
                        assert.ok(!html.includes('Fatal error') && !html.includes('Warning:'), html.slice(0, 800));
                        return route.fulfill({contentType: 'text/html', body: html});
                    }
                    if (route.request().method() === 'POST') { posted = route.request().postData(); return route.fulfill({contentType: 'text/plain', body: 'ok'}); }
                    const f = path.join(__dirname, '../public', u.pathname);
                    return fs.existsSync(f) && fs.statSync(f).isFile() ? route.fulfill({path: f}) : route.abort();
                });
                await page.goto('http://matrix.test/system/offers/freight');
                assert.equal(await page.locator('header .wc-page-header__back').count(), 1, 'Rücksprung im Seitenkopf');
                const boxes = page.locator('#customerMatrixForm input[type=checkbox][data-per-unit]');
                const rowLabel = i => page.locator('#customerMatrixForm [data-freight-row-label]').nth(i).locator('[data-base-label]');
                if (basis === 'FP') {
                    // Nutzerentscheidung 10.11.2026: immer wie Ab/Bis, auch ohne Sendungspreis-Basis.
                    assert.equal(await boxes.count(), 5, 'FP: jede Mengenzeile mit Checkbox');
                    assert.deepEqual(await boxes.evaluateAll(es => es.map(e => e.checked)), [false, false, false, false, true], 'FP: Vorbelegung');
                } else {
                    assert.equal(await boxes.count(), 5, 'VP: jede Mengenzeile mit Checkbox');
                    assert.deepEqual(await boxes.evaluateAll(es => es.map(e => e.checked)), [false, false, false, false, true], 'Vorbelegung');
                    assert.equal(await rowLabel(4).inputValue(), 'ab 11 EUP je EUP', 'Lademittel wie definiert eingesetzt');
                    // Live-Vorschau: „je Lademittel“ zusammen mit Ab/Bis, unabhängig voneinander.
                    const control = page.locator('#customerMatrixForm [data-freight-row-label]').nth(1);
                    await control.locator('[data-per-unit]').check();
                    assert.equal(await rowLabel(1).inputValue(), '2 EUP je EUP');
                    await control.locator('[data-quantity-prefix=ab]').check();
                    assert.equal(await rowLabel(1).inputValue(), 'ab 2 EUP je EUP');
                    await control.locator('[data-quantity-prefix=bis]').check();
                    assert.equal(await rowLabel(1).inputValue(), 'bis 2 EUP je EUP');
                    await control.locator('[data-per-unit]').uncheck();
                    assert.equal(await rowLabel(1).inputValue(), 'bis 2 EUP');
                    await page.locator('#customerMatrixForm [data-freight-row-label]').nth(4).locator('[data-per-unit]').uncheck();
                    assert.equal(await rowLabel(4).inputValue(), 'ab 11 EUP');
                    await page.locator('#customerMatrixForm [data-freight-row-label]').nth(4).locator('[data-per-unit]').check();
                    const form = await page.locator('#customerMatrixForm').evaluate(f => [...new FormData(f)].filter(([k]) => k.startsWith('offer_row_per_unit')).map(([k, v]) => k + '=' + v));
                    assert.deepEqual(form.filter(x => x.endsWith('=1')), ['offer_row_per_unit[705]=1'], 'Gesendete Auswahl');
                    assert.equal(form.filter(x => x.endsWith('=0')).length, 5, 'Abwahlwerte für alle Zeilen');
                    if (out) {
                        fs.mkdirSync(out, {recursive: true});
                        await page.locator('#customerMatrixForm').scrollIntoViewIfNeeded();
                        await page.locator('#customerMatrixForm').screenshot({path: path.join(out, `editor-vp-${width}.png`)});
                        // Zeilenfeld: Checkboxen in der Zeilenzelle, ohne Überlauf über die Zelle hinaus.
                        const cell = await page.locator('#customerMatrixForm td.w-matrix-row-cell').nth(4).boundingBox();
                        const lastCheck = await page.locator('#customerMatrixForm [data-freight-row-label]').nth(4).locator('label').last().boundingBox();
                        assert.ok(lastCheck.x + lastCheck.width <= cell.x + cell.width + 1, `Checkbox ragt aus der Zeilenzelle (${width}px)`);
                    }
                }
                const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
                assert.ok(overflow <= 0, `waagrechter Seitenüberlauf ${overflow}px (${basis}, ${width}px)`);
                assert.deepEqual(errors, []);
                await page.close();
            }
        }
    } finally {
        await browser.close();
        fs.rmSync(work, {recursive: true, force: true});
    }
    console.log('OK: Checkbox „je Lademittel“ im Matrix-Editor (VP/FP, 1440/390 px): Sichtbarkeit, Vorbelegung, Vorschau mit Ab/Bis, gesendete Werte');
})().catch(e => { console.error('FEHLER', e); process.exit(1); });
