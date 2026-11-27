/*
 * Frachttabelle erzeugen (Nutzerauftrag 25.11.2026, Design freigegeben 25.11.2026) im echten Browser (Chromium,
 * isolierte Testseiten ohne Datenbank, siehe tests/support/freight_table_generator_browser_router.php).
 * Geprüft, Desktop 1280 px und Mobil 390 px:
 * 1. Seite: Felder je Preisart, „je weitere 100 kg“ nur bei GW, Zeilen Zonenangaben nur mit Zonenangaben,
 *    Live-Vorschau, fluchtende Feldpaare, kein waagrechtes Scrollen, Vorlage geladen, ohne Bearbeitungsrecht.
 * 2. Pflichtfeldfehler: rote Markierung (aria-invalid), Meldung am Feld, Fokus auf erstem Fehler, Entfernen nach Korrektur.
 * 3. „Excel erzeugen“ lädt die Datei; Zellen wie in Excel ausgefüllt; Einlesen im Frachtmatrix-Import (echte View):
 *    Vorbelegung Preisart/Lademittel/Gewicht/Höhe; Tabellentext durch den echten Importweg (Block entfernen,
 *    Parser) mit 5 Zonen, Zonenangaben aus 2 Zeilen, Zusatzgewicht und Hinweis.
 *
 * Aufruf: node tests/freight_table_generator_browser_test.cjs [nachweis-ordner]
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
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'wc-ft-ui-'));
const freePort = () => new Promise(resolve => { const s = net.createServer(); s.listen(0, '127.0.0.1', () => { const {port} = s.address(); s.close(() => resolve(port)); }); });
const shot = async (page, name) => { if (!evidence) return; await page.waitForFunction(() => !document.querySelector('#ft-note') || document.querySelector('[data-editorjs-initialized] + .w-editorjs-holder .codex-editor')); await page.waitForTimeout(800); await page.screenshot({path: path.join(evidence, name), fullPage: true}); };

// Füllt die freien Zellen der heruntergeladenen Datei wie ein Frachtführer in Excel (Zonenangaben als Text, Preise als Zahl).
function fillLikeExcel(source, target) {
    execFileSync('python3', ['-I', '-c', `import re,sys,zipfile
src,dst=sys.argv[1],sys.argv[2]
zi=zipfile.ZipFile(src);zo=zipfile.ZipFile(dst,'w',zipfile.ZIP_DEFLATED)
count={'p':0}
def zone(m):
    ref=m.group(1); col=ord(ref[0])-65; row=int(ref[1:])
    return '<c r="%s" s="6" t="inlineStr"><is><t>%d-%d</t></is></c>' % (ref, 1000+col*100+row, 1050+col*100+row)
def price(m):
    count['p']+=1
    return '<c r="%s" s="5"><v>%s</v></c>' % (m.group(1), 40+count['p']*1.25)
for n in zi.namelist():
    d=zi.read(n)
    if n=='xl/worksheets/sheet1.xml':
        x=d.decode()
        x=re.sub(r'<c r="([B-F](?:9|10))" s="6"/>',zone,x)
        x=re.sub(r'<c r="([B-F]\\d+)" s="5"/>',price,x)
        x=x.replace('<c r="G11" s="6"/>','<c r="G11" s="6" t="inlineStr"><is><t>zzgl. Maut</t></is></c>',1)
        d=x.encode()
    zo.writestr(n,d)
zo.close()`, source, target]);
}

(async () => {
    const port = await freePort();
    const server = spawn('php', ['-S', `127.0.0.1:${port}`, path.join(root, 'tests/support/freight_table_generator_browser_router.php')], {cwd: root, stdio: 'ignore'});
    await new Promise(r => setTimeout(r, 700));
    const browser = await chromium.launch(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? {executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE} : {});
    const checks = [];
    let downloaded = '';
    let downloadedFp = '';
    try {
        for (const width of [1280, 390]) {
            const label = width === 1280 ? 'desktop' : 'mobil';
            const context = await browser.newContext({viewport: {width, height: 900}, acceptDownloads: true});
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', e => errors.push(e.message));
            page.on('console', m => { if (m.type() === 'error') errors.push(m.text()); });

            // 1. Grundzustand GW
            await page.goto(`http://127.0.0.1:${port}/generator`);
            assert.equal(await page.locator('h1').textContent().then(t => t.trim()), 'Frachttabelle erzeugen');
            const visible = sel => page.locator(sel).isVisible();
            assert.equal(await visible('[data-ft-group="weight"]'), true, 'GW: Gewichtsstufen sichtbar');
            assert.equal(await visible('[data-ft-group="quantity"]'), false, 'GW: Mengenstufen ausgeblendet');
            assert.equal(await visible('#ft-additional-weight'), true, 'GW: „je weitere 100 kg“ sichtbar');
            await page.waitForFunction(() => /Vorschau nicht möglich/.test(document.querySelector('[data-ft-preview-status]').textContent));
            await page.selectOption('#ft-load-unit-code', 'IBC');
            await page.waitForFunction(() => document.querySelectorAll('[data-ft-preview] thead th').length === 6);
            assert.equal(await page.locator('[data-ft-preview] tbody tr').count(), 11, 'Vorschau: 1 PLZ-Zeile + 10 Gewichtsstufen');
            assert.equal(await page.locator('[data-ft-preview] tbody tr').nth(1).locator('th').textContent(), 'bis 100 kg');
            // Feldpaar Gewicht von/bis: Desktop nebeneinander fluchtend, Mobil untereinander
            const from = await page.locator('#ft-weight-from').boundingBox();
            const to = await page.locator('#ft-weight-to').boundingBox();
            if (width === 1280) { assert.ok(Math.abs(from.y - to.y) < 1 && to.x > from.x, 'Gewicht von/bis fluchten nebeneinander'); }
            else { assert.ok(to.y > from.y + from.height, 'Mobil: Gewicht bis unter Gewicht von'); }
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
            assert.ok(overflow <= 1, `kein waagrechtes Scrollen (${overflow}px)`);
            await shot(page, `${label}-gw.png`);

            // Preisart FP: Mengenstufen, kein Zusatzgewicht; Zonenangaben „keine“ blendet Zeilen Zonenangaben aus
            await page.selectOption('#ft-price-basis', 'FP');
            assert.equal(await visible('[data-ft-group="quantity"]'), true, 'FP: Mengenstufen sichtbar');
            assert.equal(await visible('[data-ft-group="weight"]'), false, 'FP: Gewichtsstufen ausgeblendet');
            assert.equal(await visible('#ft-additional-weight'), false, 'FP: „je weitere 100 kg“ ausgeblendet');
            await page.waitForFunction(() => document.querySelector('[data-ft-preview] tbody tr:nth-child(2) th')?.textContent === '1 IBC');
            await page.selectOption('#ft-zone-kind', 'none');
            assert.equal(await visible('#ft-zone-rows'), false, 'keine Zonenangaben: Zeilen Zonenangaben ausgeblendet');
            await page.waitForFunction(() => document.querySelector('[data-ft-preview] tbody tr th')?.textContent === '1 IBC');
            await page.selectOption('#ft-zone-kind', 'postal');
            await page.fill('#ft-zone-rows', '11');
            await page.waitForFunction(() => /Zeilen Zonenangaben muss zwischen 1 und 10/.test(document.querySelector('[data-ft-preview-status]').textContent));
            await shot(page, `${label}-fp.png`);

            // 2. Pflichtfeldfehler (Serverzustand)
            await page.goto(`http://127.0.0.1:${port}/generator?state=error`);
            assert.equal(await page.evaluate(() => document.activeElement?.id), 'ft-load-unit-code', 'Fokus auf erstem fehlerhaften Feld');
            for (const id of ['ft-load-unit-code', 'ft-zones', 'ft-weight-step']) {
                assert.equal(await page.locator('#' + id).getAttribute('aria-invalid'), 'true', id + ' markiert');
                assert.equal(await page.locator(`#${id}-error`).isVisible(), true, id + ' Meldung am Feld');
            }
            const border = await page.locator('#ft-zones').evaluate(el => getComputedStyle(el).borderTopColor);
            assert.notEqual(border, 'rgb(0, 0, 0)', 'rote Fehlerfarbe aktiv');
            await page.fill('#ft-zones', '8');
            assert.equal(await page.locator('#ft-zones').getAttribute('aria-invalid'), null, 'Markierung nach Korrektur entfernt');
            assert.equal(await page.locator('#ft-zones-error').isVisible(), false);
            await shot(page, `${label}-fehler.png`);

            // Vorlage geladen (lange Namen) und ohne Bearbeitungsrecht
            await page.goto(`http://127.0.0.1:${port}/generator?state=template`);
            assert.equal(await page.locator('#ft-template').inputValue(), '9');
            assert.match(await page.locator('#ft-template-name').inputValue(), /^DE Paletten/);
            assert.equal(await page.locator('[data-ft-confirm] button').count(), 1, 'Löschen der geladenen Vorlage');
            await page.waitForFunction(() => document.querySelectorAll('[data-ft-preview] thead th').length === 14);
            assert.equal(await page.locator('[data-ft-preview] tbody tr').count(), 3 + 6, '3 Zeilen Zonenangaben, 6 Zeilen der Liste');
            assert.deepEqual(await page.locator('[data-ft-preview] tbody tr th').allTextContents(), ['Region', 'Region', 'Region', '1 EUP', 'ab 2 EUP je EUP', 'bis 10 EUP', 'ab 11 EUP', '15 EUP', 'ab 20 EUP je EUP'], 'Vorschau der Zeilenliste');
            assert.equal(await page.locator('#ft-quantity-rows-1-per-unit').isVisible(), true, '„je“ bei ab-Zeile sichtbar');
            assert.equal(await page.locator('#ft-quantity-rows-2-per-unit').isVisible(), false, '„je“ bei bis-Zeile ausgeblendet');
            assert.match(await page.locator('[data-ft-row]').nth(1).locator('.wc-check__text').textContent(), /je EUP/);
            // Zeile hinzufügen: Menge = größte + 1, fortlaufend nummeriert
            await page.locator('[data-ft-row-add]').click();
            assert.equal(await page.locator('[data-ft-row]').count(), 7);
            assert.equal(await page.locator('#ft-quantity-rows-6-quantity').inputValue(), '21');
            assert.equal(await page.locator('[name="quantity_rows[6][form]"]').count(), 1, 'Name der neuen Zeile');
            // Form auf „ab“: Haken erscheint; Entfernen einer mittleren Zeile nummeriert neu
            await page.selectOption('#ft-quantity-rows-6-form', 'from');
            assert.equal(await page.locator('#ft-quantity-rows-6-per-unit').isVisible(), true, 'Haken nach Wechsel auf ab');
            await page.locator('[data-ft-row]').nth(2).locator('[data-ft-row-remove]').click();
            assert.equal(await page.locator('[data-ft-row]').count(), 6);
            assert.equal(await page.locator('#ft-quantity-rows-2-quantity').inputValue(), '11', 'Nachfolgende Zeile rückt nach');
            assert.equal(await page.locator('[data-ft-row]').nth(2).locator('[data-ft-row-no]').textContent(), '3');
            await page.waitForFunction(() => /6 Preiszeilen/.test(document.querySelector('[data-ft-preview-status]').textContent));
            // Nicht aufsteigende Menge: Vorschau meldet die Regel
            await page.fill('#ft-quantity-rows-2-quantity', '1');
            await page.waitForFunction(() => /aufsteigen/.test(document.querySelector('[data-ft-preview-status]').textContent));
            await page.fill('#ft-quantity-rows-2-quantity', '11');
            // Lademittel wechseln: Hakentext folgt
            await page.selectOption('#ft-load-unit-code', 'IBC');
            assert.match(await page.locator('[data-ft-row]').nth(1).locator('.wc-check__text').textContent(), /je IBC/);
            // Liste neu erzeugen: Rückfrage, Abbrechen behält die Liste, OK ersetzt
            page.once('dialog', d => d.dismiss());
            await page.locator('[data-ft-rows-rebuild]').click();
            assert.equal(await page.locator('[data-ft-row]').count(), 6, 'Abbrechen behält die Liste');
            page.once('dialog', d => d.accept());
            await page.locator('[data-ft-rows-rebuild]').click();
            assert.equal(await page.locator('[data-ft-row]').count(), 10, 'Neu erzeugt aus Anzahl 10');
            assert.equal(await page.locator('#ft-quantity-rows-9-quantity').inputValue(), '10');
            await page.goto(`http://127.0.0.1:${port}/generator?state=template`);
            await page.waitForFunction(() => document.querySelectorAll('[data-ft-preview] thead th').length === 14);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth) <= 1, 'Vorlage: kein waagrechtes Scrollen');
            await shot(page, `${label}-vorlage.png`);
            await page.goto(`http://127.0.0.1:${port}/generator?state=readonly`);
            assert.equal(await page.locator('#ft-template-name').count(), 0, 'ohne offers.edit kein Vorlagenname');
            assert.equal(await page.locator('[data-ft-save]').count(), 0, 'ohne offers.edit kein Speichern');

            // 3. Excel erzeugen (nur einmal nötig, Desktop)
            if (width === 1280) {
                await page.goto(`http://127.0.0.1:${port}/generator`);
                await page.selectOption('#ft-load-unit-code', 'IBC');
                await page.fill('#ft-weight-from', '0');
                await page.fill('#ft-weight-to', '1000');
                await page.fill('#ft-height-cm', '180');
                await page.fill('#ft-zone-rows', '2');
                await page.fill('#ft-row-count', '4');
                await page.check('#ft-additional-weight');
                await page.check('#ft-hint-column');
                const [download] = await Promise.all([page.waitForEvent('download'), page.locator('#ft-form button[type="submit"]:not([formaction])').click()]);
                downloaded = path.join(work, 'Frachttabelle.xlsx');
                await download.saveAs(downloaded);
                assert.ok(fs.statSync(downloaded).size > 1000, 'Excel-Datei erzeugt');
                // FP mit Zeilenliste: ab mittendrin, „je“ an einer ab-Zeile
                await page.goto(`http://127.0.0.1:${port}/generator`);
                await page.selectOption('#ft-price-basis', 'FP');
                await page.selectOption('#ft-load-unit-code', 'IBC');
                await page.selectOption('#ft-zone-kind', 'text');
                await page.fill('#ft-zone-rows', '1');
                await page.fill('#ft-zones', '3');
                page.once('dialog', d => d.accept());
                await page.fill('#ft-row-count', '4');
                await page.locator('[data-ft-rows-rebuild]').click();
                await page.selectOption('#ft-quantity-rows-1-form', 'from');
                await page.check('#ft-quantity-rows-1-per-unit');
                await page.selectOption('#ft-quantity-rows-2-form', 'upto');
                await page.selectOption('#ft-quantity-rows-3-form', 'from');
                await page.waitForFunction(() => document.querySelector('[data-ft-preview] tbody tr:nth-child(3) th')?.textContent === 'ab 2 IBC je IBC');
                const [fpDownload] = await Promise.all([page.waitForEvent('download'), page.locator('#ft-form button[type="submit"]:not([formaction])').click()]);
                downloadedFp = path.join(work, 'Frachttabelle-FP.xlsx');
                await fpDownload.saveAs(downloadedFp);
            }
            assert.deepEqual(errors, [], 'keine Skriptfehler');
            checks.push(`${label}: Seite, Fehlerzustand, Vorlage, Leserecht`);
            await context.close();
        }

        const filled = path.join(work, 'Frachttabelle-ausgefuellt.xlsx');
        fillLikeExcel(downloaded, filled);
        for (const width of [1280, 390]) {
            const label = width === 1280 ? 'desktop' : 'mobil';
            const page = await browser.newPage({viewport: {width, height: 900}});
            const errors = [];
            page.on('pageerror', e => errors.push(e.message));
            await page.goto(`http://127.0.0.1:${port}/import`);
            await page.evaluate(() => { document.querySelector('[data-freight-ai-import]').closest('details').open = true; });
            const form = page.locator('[data-freight-ai-import]');
            await form.locator('[name="excel_matrix_data"]').fill('');
            await page.locator('#freight-ai-file').setInputFiles(filled);
            await page.waitForFunction(() => /eingelesen/.test(document.querySelector('[data-freight-ai-message]').textContent));
            assert.match(await page.locator('[data-freight-ai-message]').textContent(), /Angaben aus der Frachttabelle übernommen/);
            assert.equal(await form.locator('[name="matrix_import_price_basis"]').inputValue(), 'GW', 'Preisart vorbelegt');
            assert.equal(await form.locator('[name="freight_load_unit_code"]').inputValue(), 'IBC', 'Lademittel vorbelegt');
            assert.equal(await form.locator('[name="freight_weight_from"]').inputValue(), '0', 'Gewicht von vorbelegt');
            assert.equal(await form.locator('[name="freight_weight_to"]').inputValue(), '1000', 'Gewicht bis vorbelegt');
            assert.equal(await form.locator('[name="freight_height_cm"]').inputValue(), '180', 'Höhe vorbelegt');
            const text = await form.locator('[name="excel_matrix_data"]').inputValue();
            assert.ok(text.startsWith('WeConnect-Frachttabelle'), 'Angabenblock im Tabellentext sichtbar');
            const result = JSON.parse(execFileSync('php', [path.join(root, 'tests/support/freight_table_generator_pipeline_check.php'), 'GW', 'postal', 'IBC'], {cwd: root, input: text}).toString());
            assert.equal(result.ok, true, 'Importweg nimmt die ausgefüllte Datei an: ' + JSON.stringify(result.errors));
            assert.equal(result.way, 'parser', 'bestehender Gewichtsparser (nicht Rückfall)');
            assert.equal(result.zones, 5);
            assert.deepEqual(result.rows, ['bis 100 kg', 'bis 200 kg', 'bis 300 kg', 'bis 400 kg', 'je weitere 100 kg']);
            assert.deepEqual(result.hints, ['zzgl. Maut']);
            assert.equal(result.additional.length, 1, 'Zusatzgewicht erkannt');
            assert.ok(Math.abs(result.first_price - 41.25) < 0.001, 'erster Preis aus Excel-Zahl');
            assert.match(result.zone_text, /1109-1159/, 'erste Zeile Zonenangaben übernommen');
            assert.match(result.zone_text, /1110-1160/, 'zweite Zeile Zonenangaben übernommen');
            await page.locator('[data-freight-ai-import]').screenshot({path: evidence ? path.join(evidence, `${label}-import-vorbelegt.png`) : path.join(work, 'x.png')});
            assert.deepEqual(errors, [], 'keine Skriptfehler im Import');
            checks.push(`${label}: Import-Vorbelegung und Importweg`);
            await page.close();
        }
        // FP-Datei: Spalte A bearbeitbar, Zonen als Freitext, „ab“ mittendrin mit „je“ über den Importweg
        const fpSheet = execFileSync('python3', ['-I', '-c', 'import zipfile,sys;print(zipfile.ZipFile(sys.argv[1]).read("xl/worksheets/sheet1.xml").decode())', downloadedFp]).toString();
        assert.match(fpSheet, /<c r="A11" s="6" t="inlineStr"><is><t xml:space="preserve">ab 2 IBC je IBC<\/t>/, 'FP: Spalte A bearbeitbar (Stil 6) mit „je“');
        const fpFilled = path.join(work, 'Frachttabelle-FP-ausgefuellt.xlsx');
        execFileSync('python3', ['-I', '-c', `import re,sys,zipfile
src,dst=sys.argv[1],sys.argv[2]
zi=zipfile.ZipFile(src);zo=zipfile.ZipFile(dst,'w',zipfile.ZIP_DEFLATED)
n=[0]
def price(m):
    n[0]+=1
    return '<c r="%s" s="5"><v>%s</v></c>' % (m.group(1), 20+n[0])
for name in zi.namelist():
    d=zi.read(name)
    if name=='xl/worksheets/sheet1.xml':
        x=d.decode()
        x=re.sub(r'<c r="([B-D]9)" s="6"/>',lambda m:'<c r="%s" s="6" t="inlineStr"><is><t>Region %s</t></is></c>'%(m.group(1),m.group(1)),x)
        x=re.sub(r'<c r="([B-D]\\d+)" s="5"/>',price,x)
        d=x.encode()
    zo.writestr(name,d)
zo.close()`, downloadedFp, fpFilled]);
        {
            const page = await browser.newPage({viewport: {width: 1280, height: 900}});
            await page.goto(`http://127.0.0.1:${port}/import`);
            await page.evaluate(() => { document.querySelector('[data-freight-ai-import]').closest('details').open = true; });
            await page.locator('[data-freight-ai-import] [name="excel_matrix_data"]').fill('');
            await page.locator('#freight-ai-file').setInputFiles(fpFilled);
            await page.waitForFunction(() => /eingelesen/.test(document.querySelector('[data-freight-ai-message]').textContent));
            assert.equal(await page.locator('[data-freight-ai-import] [name="matrix_import_price_basis"]').inputValue(), 'FP', 'FP vorbelegt');
            const text = await page.locator('[data-freight-ai-import] [name="excel_matrix_data"]').inputValue();
            const result = JSON.parse(execFileSync('php', [path.join(root, 'tests/support/freight_table_generator_pipeline_check.php'), 'FP', 'text', 'IBC'], {cwd: root, input: text}).toString());
            assert.equal(result.ok, true, 'FP-Liste: Importweg nimmt die Datei an: ' + JSON.stringify(result.errors));
            assert.deepEqual(result.rows, ['1 IBC', 'ab 2 IBC je IBC', 'bis 3 IBC', 'ab 4 IBC'], 'FP-Liste: Bezeichnungen mit ab mittendrin und je');
            await page.close();
            checks.push('FP-Zeilenliste: Excel Spalte A, Import mit ab/je');
        }
        if (evidence) fs.copyFileSync(filled, path.join(evidence, 'Frachttabelle-ausgefuellt.xlsx'));
        if (evidence) fs.copyFileSync(fpFilled, path.join(evidence, 'Frachttabelle-FP-ausgefuellt.xlsx'));
        if (evidence) fs.copyFileSync(downloaded, path.join(evidence, 'Frachttabelle-leer.xlsx'));
        console.log('OK: ' + checks.join('; '));
    } finally {
        await browser.close();
        server.kill();
    }
})().catch(error => { console.error(error); process.exit(1); });
