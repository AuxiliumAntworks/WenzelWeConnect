/*
 * Frachtmatrix-Import mit Excel-Datei (Nutzerauftrag 10.11.2026): Erkennungsnachweis im echten Browser.
 *
 * 1. Alle Beispielmatrizen aus tests/fixtures werden mit tests/support/freight_matrix_xlsx_fixture.py
 *    in .xlsx-Arbeitsmappen umgewandelt (Zahlenformate, Formeln, Rich-Text, Deckblatt, ausgeblendetes Blatt).
 * 2. public/assets/admin/freight-matrix-xlsx.js liest jede Arbeitsmappe in Chromium.
 *    Geprüft: Blattliste ohne ausgeblendete Blätter, Zellinhalt identisch zur Beispielmatrix.
 * 3. tests/support/freight_matrix_xlsx_parser_check.php führt den eingelesenen Text durch
 *    FreightMatrixImportSelection::validate() für alle Preisbasen und vergleicht mit
 *    tests/fixtures/freight_matrix_import_reference.json (Ergebnis des eingefügten Originaltexts).
 * Zusätzlich: Fehlerfälle (kein ZIP, altes .xls/kennwortgeschützt, Größe, kein sichtbares Blatt).
 *
 * Aufruf: node tests/freight_matrix_xlsx_reader_browser_test.cjs
 * (Playwright 1.61.1; optional PLAYWRIGHT_CHROMIUM_EXECUTABLE)
 */
'use strict';
const {chromium} = require('playwright');
const {execFileSync} = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const root = path.resolve(__dirname, '..');
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'wc-xlsx-'));
const books = path.join(work, 'books');
const out = path.join(work, 'out');
fs.mkdirSync(out);

function parseTsv(text) {
    const rows = [];
    let row = [], cell = '', quoted = false;
    for (let i = 0; i < text.length; i++) {
        const c = text[i];
        if (quoted) {
            if (c === '"' && text[i + 1] === '"') { cell += '"'; i++; }
            else if (c === '"') quoted = false;
            else cell += c;
        } else if (c === '"' && cell === '') quoted = true;
        else if (c === '\t') { row.push(cell); cell = ''; }
        else if (c === '\n') { row.push(cell); rows.push(row); row = []; cell = ''; }
        else cell += c;
    }
    row.push(cell); rows.push(row);
    return rows;
}

(async () => {
    execFileSync('python3', ['-I', path.join(root, 'tests/support/freight_matrix_xlsx_fixture.py'), path.join(root, 'tests/fixtures'), books], {stdio: 'inherit'});
    const browser = await chromium.launch(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? {executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE} : {});
    const page = await browser.newPage();
    await page.setContent('<!doctype html><meta charset="utf-8"><body></body>');
    await page.addScriptTag({content: fs.readFileSync(path.join(root, 'public/assets/admin/freight-matrix-xlsx.js'), 'utf8')});
    const read = (name, base64, sheet) => page.evaluate(async ({name, base64, sheet}) => {
        const bytes = Uint8Array.from(atob(base64), c => c.charCodeAt(0));
        try {
            const book = await window.WcFreightXlsx.read(new File([bytes], name));
            const index = sheet === null ? 0 : book.sheets.indexOf(sheet);
            const result = await book.sheetText(index);
            return {sheets: book.sheets, ...result};
        } catch (e) { return {error: e.message, known: e instanceof window.WcFreightXlsx.XlsxError}; }
    }, {name, base64, sheet});

    const failures = [];
    const files = fs.readdirSync(books).filter(f => f.endsWith('.xlsx')).sort();
    for (const file of files) {
        const fixture = file.replace(/\.xlsx$/, '');
        const result = await read(file, fs.readFileSync(path.join(books, file)).toString('base64'), 'Frachtmatrix');
        if (result.error) { failures.push(`${fixture}: ${result.error}`); continue; }
        if (JSON.stringify(result.sheets) !== JSON.stringify(['Deckblatt', 'Frachtmatrix'])) failures.push(`${fixture}: Blattliste ${JSON.stringify(result.sheets)}`);
        const expected = JSON.parse(fs.readFileSync(path.join(books, fixture + '.expected.json'), 'utf8'));
        const actual = parseTsv(result.text);
        const width = Math.max(...expected.map(r => r.length));
        for (let r = 0; r < Math.max(expected.length, actual.length); r++) {
            for (let c = 0; c < width; c++) {
                const e = expected[r]?.[c] ?? '', a = actual[r]?.[c] ?? '';
                if (e !== a) failures.push(`${fixture}: Zelle Z${r + 1}S${c + 1} erwartet ${JSON.stringify(e)}, gelesen ${JSON.stringify(a)}`);
            }
        }
        fs.writeFileSync(path.join(out, fixture), result.text);
    }

    // Fehlerfälle
    const errorCases = [
        ['kein-zip.xlsx', Buffer.from('Zone 1\tZone 2\n1 EUP\t72,00'), /keine gültige \.xlsx/],
        ['alt.xlsx', Buffer.concat([Buffer.from([0xd0, 0xcf, 0x11, 0xe0, 0xa1, 0xb1, 0x1a, 0xe1]), Buffer.alloc(600)]), /kennwortgeschützt oder im alten \.xls-Format/],
        ['gross.xlsx', Buffer.alloc(5 * 1024 * 1024 + 1), /höchstens 5 MB/],
        ['leer.xlsx', Buffer.alloc(0), /leer/],
        ['tabelle.csv', Buffer.from('a;b'), /Format \.xlsx/],
    ];
    for (const [name, bytes, pattern] of errorCases) {
        const result = await read(name, bytes.toString('base64'), null);
        if (!result.error || !result.known || !pattern.test(result.error)) failures.push(`Fehlerfall ${name}: ${JSON.stringify(result)}`);
    }
    // Nur ausgeblendete Blätter
    const hiddenOnly = path.join(work, 'hidden.py');
    fs.writeFileSync(hiddenOnly, `import zipfile,sys\nsrc,dst=sys.argv[1],sys.argv[2]\nzi=zipfile.ZipFile(src)\nzo=zipfile.ZipFile(dst,'w',zipfile.ZIP_DEFLATED)\nfor n in zi.namelist():\n    d=zi.read(n)\n    if n=='xl/workbook.xml': d=d.replace(b'<sheet name="Deckblatt" sheetId="1"',b'<sheet name="Deckblatt" sheetId="1" state="hidden"').replace(b'<sheet name="Frachtmatrix" sheetId="2"',b'<sheet name="Frachtmatrix" sheetId="2" state="veryHidden"')\n    zo.writestr(n,d)\nzo.close()\n`);
    const hiddenBook = path.join(work, 'nur-ausgeblendet.xlsx');
    execFileSync('python3', ['-I', hiddenOnly, path.join(books, files[0]), hiddenBook]);
    const hidden = await read('nur-ausgeblendet.xlsx', fs.readFileSync(hiddenBook).toString('base64'), null);
    if (!hidden.error || !/kein sichtbares Tabellenblatt/.test(hidden.error)) failures.push('Fehlerfall nur ausgeblendete Blätter: ' + JSON.stringify(hidden));
    // Deckblatt (erstes Blatt) liefert dessen Inhalt
    const cover = await read(files[0], fs.readFileSync(path.join(books, files[0])).toString('base64'), 'Deckblatt');
    if (cover.text !== 'Frachttarif 2027\t\nGültig ab\t01.01.2027\nHinweis: Preise netto\t') failures.push('Deckblatt: ' + JSON.stringify(cover.text));
    // Arbeitsmappe aus dem systemeigenen Export (FreightMatrixExportService: Inline-Texte, keine styles.xml)
    const ownBook = path.join(work, 'eigener-export.xlsx');
    execFileSync('php', ['-r', `require ${JSON.stringify(path.join(root, 'app/bootstrap.php'))};
        $rows=[['AT','Zone 1','Zone 2'],['PLZ','10','20'],['1 EUP','72,00','80,50'],['2 EUP','108,00','120,00']];
        $z=new ZipArchive();$z->open(${JSON.stringify(ownBook)},ZipArchive::CREATE|ZipArchive::OVERWRITE);
        $z->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        $z->addFromString('_rels/.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml','<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Zonenmodelle" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $z->addFromString('xl/worksheets/sheet1.xml',App\\Services\\FreightMatrixExportService::sheetXml($rows));$z->close();`]);
    const own = await read('eigener-export.xlsx', fs.readFileSync(ownBook).toString('base64'), null);
    if (own.text !== 'AT\tZone 1\tZone 2\nPLZ\t10\t20\n1 EUP\t72,00\t80,50\n2 EUP\t108,00\t120,00' || JSON.stringify(own.sheets) !== '["Zonenmodelle"]') failures.push('Eigener Export: ' + JSON.stringify(own));

    // Zahlenformate wie in der deutschen Excel-Anzeige
    const formats = [[72, 'General', '72'], [72.15000000000001, 'General', '72,15'], [0.1 + 0.2, 'General', '0,3'], [1234.5, '#,##0.00', '1.234,50'],
        [1.005, '0.00', '1,01'], [9.995, '0.00', '10,00'], [72, '#,##0.00 "€";-#,##0.00 "€"', '72,00 €'], [-5, '#,##0.00 "€";-#,##0.00 "€"', '-5,00 €'],
        [72, '[$€-407] #,##0.00', '€ 72,00'], [72.5, '€ #,##0.00', '€ 72,50'], [1067, '00000', '01067'], [100, '"bis "0" kg"', 'bis 100 kg'], [12, '0 "Pal."', '12 Pal.'],
        [0.25, '0%', '25%'], [46336, 'dd.mm.yyyy', '10.11.2026'], [46336, 'd. mmmm yyyy', '10. November 2026'], [-3, '0.00', '-3,00'], [-0.001, '0.00', '0,00'],
        [1500, '#,##0,"T"', '2T'], [1.5, 'General', '1,5'], [123456789012, 'General', '1,23457E+11'], [0, '0;-0;;@', ''], [3, '[>=10]0" X";0" Y"', '3 Y'],
        [0.5, '0.0 "LDM"', '0,5 LDM'], [2.4, '#,##0.0', '2,4']];
    const formatted = await page.evaluate(list => list.map(([v, f]) => window.WcFreightXlsx.formatNumber(v, f, false)), formats);
    formats.forEach(([v, f, e], i) => { if (formatted[i] !== e) failures.push(`Zahlenformat ${f} für ${v}: ${JSON.stringify(formatted[i])} statt ${JSON.stringify(e)}`); });
    await browser.close();

    // Parserergebnis gegen Referenz des eingefügten Originaltexts
    try {
        execFileSync('php', [path.join(root, 'tests/support/freight_matrix_xlsx_parser_check.php'), out], {stdio: 'inherit'});
    } catch (_) { failures.push('Parserergebnis weicht von der Referenz ab (siehe Ausgabe oben)'); }

    if (failures.length) { console.error('FEHLER\n' + failures.join('\n')); process.exit(1); }
    console.log(`OK: ${files.length} Arbeitsmappen zellgenau gelesen, ${errorCases.length + 1} Fehlerfälle, eigener Export, ${formats.length} Zahlenformate, Parserergebnisse wie Referenz`);
    fs.rmSync(work, {recursive: true, force: true});
})().catch(e => { console.error(e); process.exit(1); });
