/*
 * Frachtmatrix-Import mit Excel-Datei (Nutzerauftrag 10.11.2026, Gestaltung Vorschlag A):
 * Bedienung auf der Frachtseite im echten Browser (Chromium, isolierte Testseite ohne Datenbank).
 * Geprüft: Datei füllt das Tabellenfeld, Blattauswahl nur bei mehreren Blättern, Blattwechsel,
 * Bestätigung „Vorhandenen Tabellentext ersetzen?“ (Abbrechen/OK), Fehlermeldung ohne Textverlust,
 * „Matrix importieren“ sendet den Tabellentext und keine Datei, Desktop 1280 px und Mobil 390 px.
 *
 * Aufruf: node tests/freight_matrix_xlsx_import_browser_test.cjs [nachweis-ordner]
 */
'use strict';
const assert = require('node:assert/strict');
const {chromium} = require('playwright');
const {execFileSync, spawn} = require('child_process');
const fs = require('fs');
const net = require('net');
const os = require('os');
const path = require('path');

const root = path.resolve(__dirname, '..');
const evidence = process.argv[2] || '';
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'wc-xlsx-ui-'));

const freePort = () => new Promise(resolve => { const s = net.createServer(); s.listen(0, '127.0.0.1', () => { const {port} = s.address(); s.close(() => resolve(port)); }); });

(async () => {
    execFileSync('python3', ['-I', path.join(root, 'tests/support/freight_matrix_xlsx_fixture.py'), path.join(root, 'tests/fixtures'), work], {stdio: 'ignore'});
    const multi = path.join(work, 'freight_matrix_europallet.tsv.xlsx');
    const expected = JSON.parse(fs.readFileSync(path.join(work, 'freight_matrix_europallet.tsv.expected.json'), 'utf8')).map(r => r.join('\t')).join('\n');
    const single = path.join(work, 'Einzelblatt.xlsx');
    execFileSync('python3', ['-I', '-c', `import zipfile,sys
src,dst=sys.argv[1],sys.argv[2]
zi=zipfile.ZipFile(src);zo=zipfile.ZipFile(dst,'w',zipfile.ZIP_DEFLATED)
for n in zi.namelist():
    d=zi.read(n)
    if n=='xl/workbook.xml': d=d.replace(b'<sheet name="Deckblatt" sheetId="1"',b'<sheet name="Deckblatt" sheetId="1" state="hidden"')
    zo.writestr(n,d)
zo.close()`, multi, single]);
    const broken = path.join(work, 'Defekt.xlsx');
    fs.writeFileSync(broken, Buffer.from('PK\x03\x04 kaputt'));

    const port = await freePort();
    const server = spawn('php', ['-S', `127.0.0.1:${port}`, path.join(root, 'tests/support/freight_matrix_ai_browser_router.php')], {cwd: root, stdio: 'ignore'});
    await new Promise(r => setTimeout(r, 600));
    const browser = await chromium.launch(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? {executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE} : {});
    const checks = [];
    try {
        for (const width of [1280, 390]) {
            const page = await browser.newPage({viewport: {width, height: 900}});
            const errors = [];
            page.on('pageerror', e => errors.push(e.message));
            await page.goto(`http://127.0.0.1:${port}/import`);
            await page.evaluate(() => { document.querySelector('[data-freight-ai-import]').closest('details').open = true; });
            const source = page.locator('[name="excel_matrix_data"]');
            const picker = page.locator('#freight-ai-file');
            const message = page.locator('[data-freight-ai-message]');
            const box = page.locator('[data-freight-xlsx-sheet]');
            const select = page.locator('#freight-xlsx-sheet');
            assert.equal(await box.isHidden(), true, 'Blattauswahl anfangs ausgeblendet');
            assert.equal(await page.locator('label[for="freight-ai-file"]').textContent(), 'Excel-Datei, CSV-Datei oder Screenshot (optional)');
            assert.match(await picker.getAttribute('accept'), /^\.xlsx,/);

            // 1. Leeres Feld: Datei mit Deckblatt und Matrixblatt → erstes sichtbares Blatt, Auswahl sichtbar
            await source.fill('');
            await picker.setInputFiles(multi);
            await page.waitForFunction(() => /eingelesen/.test(document.querySelector('[data-freight-ai-message]').textContent));
            assert.equal(await box.isVisible(), true, 'Blattauswahl bei mehreren Blättern');
            assert.deepEqual(await select.locator('option').allTextContents(), ['Deckblatt', 'Frachtmatrix'], 'ausgeblendetes Blatt nicht angeboten');
            assert.equal(await source.inputValue(), 'Frachttarif 2027\t\nGültig ab\t01.01.2027\nHinweis: Preise netto\t');
            assert.equal(await picker.evaluate(p => p.files.length), 0, 'Datei wird nicht gesendet');
            assert.equal(await source.isDisabled(), false, 'Tabellenfeld bleibt bearbeitbar');
            if (width === 1280 && evidence) await page.locator('[data-freight-ai-import]').screenshot({path: path.join(evidence, 'desktop-deckblatt.png')});

            // 2. Blattwechsel ohne eigene Änderung: keine Rückfrage
            let dialogs = 0;
            page.on('dialog', d => { dialogs++; d.dismiss(); });
            await select.selectOption({label: 'Frachtmatrix'});
            await page.waitForFunction(() => /„Frachtmatrix“/.test(document.querySelector('[data-freight-ai-message]').textContent));
            assert.equal(await source.inputValue(), expected, 'Matrixblatt zellgenau');
            assert.equal(dialogs, 0);
            assert.match(await message.textContent(), /aus „freight_matrix_europallet\.tsv\.xlsx“ eingelesen: \d+ Zeilen\. Bitte den Inhalt prüfen\./);

            // 3. Eigene Änderung + Blattwechsel → Rückfrage, Abbrechen erhält Text und Auswahl
            await source.fill(expected + '\nEigene Zeile');
            await select.selectOption({label: 'Deckblatt'});
            await page.waitForFunction(() => /nicht ersetzt/.test(document.querySelector('[data-freight-ai-message]').textContent));
            assert.equal(dialogs, 1, 'Rückfrage beim Ersetzen');
            assert.equal(await source.inputValue(), expected + '\nEigene Zeile');
            assert.equal(await select.inputValue(), '1', 'Auswahl zurückgesetzt');

            // 4. Fehlerhafte Datei: Meldung, Text erhalten, Auswahl ausgeblendet
            await picker.setInputFiles(broken);
            await page.waitForFunction(() => document.querySelector('[data-freight-ai-message]').classList.contains('uk-text-danger'));
            assert.match(await message.textContent(), /beschädigt|keine gültige/);
            assert.equal(await source.inputValue(), expected + '\nEigene Zeile');
            assert.equal(await box.isHidden(), true);

            // 5. Einzelblatt bei vorhandenem Text: Rückfrage mit OK ersetzt, keine Blattauswahl
            page.removeAllListeners('dialog');
            let confirmText = '';
            page.once('dialog', d => { confirmText = d.message(); d.accept(); });
            await picker.setInputFiles(single);
            await page.waitForFunction(() => /„Frachtmatrix“/.test(document.querySelector('[data-freight-ai-message]').textContent));
            assert.equal(confirmText, 'Vorhandenen Tabellentext ersetzen?');
            assert.equal(await source.inputValue(), expected);
            assert.equal(await box.isHidden(), true, 'keine Blattauswahl bei einem Blatt');

            // 6. Bestehender Screenshot-/CSV-Weg unverändert: CSV bleibt als Datei für die KI ausgewählt
            const csv = path.join(work, 'tabelle.csv');
            fs.writeFileSync(csv, 'AT;Zone 1\nPLZ;10\n1 EUP;72,00');
            await picker.setInputFiles(csv);
            assert.match(await message.textContent(), /Datei für die KI-Erkennung ausgewählt/);
            assert.equal(await picker.evaluate(p => p.files.length), 1);
            assert.equal(await source.isDisabled(), true, 'bisheriges Verhalten bei CSV');
            await page.locator('[data-freight-ai-remove]').click();

            // 7. „Matrix importieren“ sendet den Tabellentext ohne Datei
            await picker.setInputFiles(multi);
            page.once('dialog', d => d.accept()); // Ersetzen-Rückfrage entfällt (Text = eingelesen?) – sonst bestätigen
            await page.waitForFunction(() => /eingelesen/.test(document.querySelector('[data-freight-ai-message]').textContent));
            await select.selectOption({label: 'Frachtmatrix'});
            await page.waitForFunction(() => /„Frachtmatrix“/.test(document.querySelector('[data-freight-ai-message]').textContent));
            if (width === 390 && evidence) await page.locator('[data-freight-ai-import]').screenshot({path: path.join(evidence, 'mobil-blattauswahl.png')});
            if (width === 1280 && evidence) await page.locator('[data-freight-ai-import]').screenshot({path: path.join(evidence, 'desktop-blattauswahl.png')});
            await page.locator('[name="matrix_import_price_basis"]').selectOption('FP'); // Pflichtfeld ohne Vorbelegung
            const direct = page.locator('[data-freight-ai-direct]');
            assert.equal(await direct.isDisabled(), false, 'Matrix importieren aktiv');
            const posted = page.waitForResponse(r => r.url().includes('/system/offers/freight/') && r.request().method() === 'POST');
            page.removeAllListeners('dialog');
            page.on('dialog', d => d.accept());
            await direct.click();
            const response = await (await posted).json();
            assert.equal(response.source.replace(/\r\n/g, '\n'), expected, 'gesendeter Tabellentext (Formular sendet CRLF)');
            assert.equal(response.file, false, 'keine Datei gesendet');
            assert.equal(response.action, null, 'klassischer Import ohne KI-Aktion');

            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
            assert.ok(overflow <= 0, `kein waagrechter Überlauf (${overflow}px)`);
            assert.deepEqual(errors, []);
            checks.push(`${width}px`);
            await page.close();
        }
    } finally {
        await browser.close();
        server.kill();
        fs.rmSync(work, {recursive: true, force: true});
    }
    console.log(`OK: Excel-Import auf der Frachtseite (${checks.join(', ')}): Einlesen, Blattauswahl, Rückfrage, Fehler, CSV-Weg, Senden ohne Datei`);
})().catch(e => { console.error('FEHLER', e); process.exit(1); });
