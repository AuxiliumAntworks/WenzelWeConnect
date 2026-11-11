#!/usr/bin/env python3
"""
Prüfdateien für den Frachtmatrix-Import mit Excel-Datei (Nutzerauftrag 10.11.2026).

Erzeugt aus jeder Beispielmatrix in tests/fixtures (TSV bzw. Markdown-Tabelle) eine .xlsx,
deren Zellen so gespeichert sind, wie Excel sie beim Eintippen bzw. in Frachtführer-Dateien
typischerweise ablegt: Preise als Zahl mit Zahlenformat (€-Präfix/-Suffix, Tausenderpunkt,
eingebaute Formate 2/4/7/44), PLZ mit führender Null als Zahl mit Format "00000", ganze Zahlen
als Zahl, Texte als gemeinsame Texte, Inline-Texte oder Rich-Text, einzelne Zellen als Formel mit
gespeichertem Ergebnis. Zusätzlich ein Deckblatt, ein ausgeblendetes Blatt und vertauschte
Blattdateinamen, damit Blattreihenfolge und Beziehungen geprüft werden.

Aufruf: python3 -I freight_matrix_xlsx_fixture.py <fixture-ordner> <ziel-ordner>
Schreibt je Beispiel <name>.xlsx und <name>.expected.json (erwartete Zellen des Matrixblatts).
"""
import csv
import io
import json
import re
import sys
import zipfile
from pathlib import Path
from xml.sax.saxutils import escape

PRICE = re.compile(r'^(?P<pre>€\s?|EUR\s)?(?P<num>-?(?:\d{1,3}(?:\.\d{3})+|\d+),\d+)(?P<post>\s?€|\s?EUR)?$')
INT = re.compile(r'^-?[1-9]\d{0,9}$')
ZERO_INT = re.compile(r'^0\d{1,7}$')


def read_grid(path: Path):
    text = path.read_text(encoding='utf-8')
    if path.suffix == '.md':
        rows = []
        for line in text.splitlines():
            line = line.strip()
            if not line.startswith('|') or re.fullmatch(r'\|(\s*:?-{3,}:?\s*\|)+', line):
                continue
            rows.append([c.strip() for c in line.strip('|').split('|')])
        return rows
    reader = csv.reader(io.StringIO(text.replace('\r\n', '\n')), delimiter='\t', quotechar='"')
    return [[c.strip() for c in row] for row in reader]


def col_name(index: int) -> str:
    name = ''
    while index > 0:
        index, rem = divmod(index - 1, 26)
        name = chr(65 + rem) + name
    return name


QUOT = {'"': '&quot;'}


class Book:
    def __init__(self):
        self.shared = []
        self.shared_index = {}
        self.formats = {}  # formatCode -> numFmtId (custom ab 164)
        self.xfs = [0]     # cellXfs: numFmtId je Stil, Stil 0 = Standard

    def string(self, text):
        if text not in self.shared_index:
            self.shared_index[text] = len(self.shared)
            self.shared.append(text)
        return self.shared_index[text]

    def style(self, fmt):
        if isinstance(fmt, int):
            num_id = fmt
        else:
            if fmt not in self.formats:
                self.formats[fmt] = 164 + len(self.formats)
            num_id = self.formats[fmt]
        if num_id not in self.xfs:
            self.xfs.append(num_id)
        return self.xfs.index(num_id)


def price_format(match, variant):
    num = match.group('num')
    decimals = len(num.split(',')[1])
    core = ('#,##0' if '.' in num else '0') + ('.' + '0' * decimals if decimals else '')
    pre, post = match.group('pre') or '', match.group('post') or ''
    if not pre and not post:
        if variant % 3 == 0 and decimals == 2:
            return 4 if '.' in num else 2  # eingebaute Formate
        return core
    if post.strip() == '€' and decimals == 2 and '.' in num and post.startswith(' ') and variant % 2 == 0:
        return 7  # eingebautes Währungsformat (deutsch: #,##0.00 "€")
    lit = lambda s: '"' + s + '"' if s else ''
    if pre.startswith('€') and variant % 2 == 1:
        return '[$€-407]' + (' ' if pre.endswith(' ') else '') + core
    return lit(pre) + core + lit(post)


def cell_xml(book, ref, text, variant):
    m = PRICE.match(text)
    if m:
        value = m.group('num').replace('.', '').replace(',', '.')
        style = book.style(price_format(m, variant))
        formula = f'<f>{escape(value)}*1</f>' if variant % 11 == 5 else ''
        return f'<c r="{ref}" s="{style}">{formula}<v>{value}</v></c>'
    if ZERO_INT.match(text):
        style = book.style('0' * len(text))
        return f'<c r="{ref}" s="{style}"><v>{int(text)}</v></c>'
    if INT.match(text):
        return f'<c r="{ref}"><v>{text}</v></c>'
    if variant % 7 == 3:
        return f'<c r="{ref}" t="inlineStr"><is><t xml:space="preserve">{escape(text)}</t></is></c>'
    if variant % 13 == 4 and len(text) > 3:
        cut = len(text) // 2
        rich = (f'<r><rPr><b/></rPr><t xml:space="preserve">{escape(text[:cut])}</t></r>'
                f'<r><t xml:space="preserve">{escape(text[cut:])}</t></r><rPh sb="0" eb="1"><t>ﾌﾘｶﾞﾅ</t></rPh>')
        book.shared.append(None)  # Platzhalter für Rich-Text
        index = len(book.shared) - 1
        book.shared[index] = ('rich', rich)
        return f'<c r="{ref}" t="s"><v>{index}</v></c>'
    return f'<c r="{ref}" t="s"><v>{book.string(text)}</v></c>'


def sheet_xml(book, grid, offset_row=0, offset_col=0):
    rows = []
    variant = 0
    for r, row in enumerate(grid, start=1 + offset_row):
        cells = []
        for c, text in enumerate(row, start=1 + offset_col):
            if text == '':
                continue
            variant += 1
            cells.append(cell_xml(book, f'{col_name(c)}{r}', text, variant))
        if cells:
            rows.append(f'<row r="{r}">{"".join(cells)}</row>')
    return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            f'<sheetData>{"".join(rows)}</sheetData></worksheet>')


def shared_xml(book):
    items = []
    for item in book.shared:
        if isinstance(item, tuple):
            items.append(f'<si>{item[1]}</si>')
        else:
            items.append(f'<si><t xml:space="preserve">{escape(item)}</t></si>')
    return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
            f'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="{len(items)}" uniqueCount="{len(items)}">'
            + ''.join(items) + '</sst>')


def styles_xml(book):
    fmts = ''.join(f'<numFmt numFmtId="{i}" formatCode="{escape(code, QUOT)}"/>' for code, i in book.formats.items())
    apply = ' applyNumberFormat="1"'
    xfs = ''.join(f'<xf numFmtId="{i}" fontId="0" fillId="0" borderId="0" xfId="0"{apply if i else ""}/>' for i in book.xfs)
    return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
            '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            f'<numFmts count="{len(book.formats)}">{fmts}</numFmts>'
            '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            '<borders count="1"><border/></borders>'
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            f'<cellXfs count="{len(book.xfs)}">{xfs}</cellXfs></styleSheet>')


HIDDEN = ' state="hidden"'


def write_book(target: Path, grid, offset_row, offset_col):
    book = Book()
    cover = [['Frachttarif 2027'], ['Gültig ab', '01.01.2027'], ['Hinweis: Preise netto']]
    sheets = [  # (Name, Datei, Zustand, Raster, Versatz)
        ('Deckblatt', 'sheet3.xml', 'visible', cover, (0, 0)),
        ('Frachtmatrix', 'sheet1.xml', 'visible', grid, (offset_row, offset_col)),
        ('Intern', 'sheet2.xml', 'hidden', [['geheim', '1,00']], (0, 0)),
    ]
    files = {}
    for name, file, state, data, (orow, ocol) in sheets:
        files['xl/worksheets/' + file] = sheet_xml(book, data, orow, ocol)
    files['xl/sharedStrings.xml'] = shared_xml(book)
    files['xl/styles.xml'] = styles_xml(book)
    files['xl/workbook.xml'] = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><workbookPr/><sheets>'
        + ''.join(f'<sheet name="{escape(n)}" sheetId="{i + 1}"{HIDDEN if s != "visible" else ""} r:id="rId{i + 1}"/>'
                  for i, (n, _f, s, _d, _o) in enumerate(sheets))
        + '</sheets></workbook>')
    rels = ''.join(f'<Relationship Id="rId{i + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/{f}"/>'
                   for i, (_n, f, _s, _d, _o) in enumerate(sheets))
    rels += ('<Relationship Id="rId10" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
             '<Relationship Id="rId11" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>')
    files['xl/_rels/workbook.xml.rels'] = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
                                           '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' + rels + '</Relationships>')
    files['_rels/.rels'] = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
                            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>')
    overrides = ''.join(f'<Override PartName="/xl/worksheets/{f}" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' for _n, f, *_ in sheets)
    files['[Content_Types].xml'] = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        '<Default Extension="xml" ContentType="application/xml"/>'
        '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        + overrides + '</Types>')
    with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as z:
        for name in ['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels',
                     'xl/styles.xml', 'xl/sharedStrings.xml'] + [k for k in files if k.startswith('xl/worksheets/')]:
            # sharedStrings unkomprimiert, damit auch gespeicherte Einträge (Methode 0) geprüft werden.
            z.writestr(name, files[name], compress_type=zipfile.ZIP_STORED if name.endswith('sharedStrings.xml') else zipfile.ZIP_DEFLATED)


def main():
    source, target = Path(sys.argv[1]), Path(sys.argv[2])
    target.mkdir(parents=True, exist_ok=True)
    count = 0
    for path in sorted(list(source.glob('freight_matrix_*.tsv')) + list(source.glob('freight_matrix_*.md'))):
        grid = read_grid(path)
        # Erwartung: Zellen ohne führende/folgende Leerzeilen und -spalten (wie der Leser sie zuschneidet).
        width = max((len(r) for r in grid), default=0)
        rect = [r + [''] * (width - len(r)) for r in grid]
        while rect and all(c == '' for c in rect[-1]): rect.pop()
        while rect and all(c == '' for c in rect[0]): rect.pop(0)
        if not rect:
            continue
        used = [i for i in range(width) if any(r[i] != '' for r in rect)]
        rect = [r[used[0]:used[-1] + 1] for r in rect]
        offset = (count % 3, 1 if count % 4 == 1 else 0)  # einige Tabellen stehen nicht ab A1
        write_book(target / (path.name + '.xlsx'), rect, *offset)
        (target / (path.name + '.expected.json')).write_text(json.dumps(rect, ensure_ascii=False), encoding='utf-8')
        count += 1
    print(f'{count} Arbeitsmappen geschrieben')


if __name__ == '__main__':
    main()
