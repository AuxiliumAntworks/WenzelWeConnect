"""Synthetic Excel input for the local browser test; no business data."""
import sys
import zipfile
from pathlib import Path
from xml.sax.saxutils import escape
out = Path(sys.argv[1]); out.mkdir(parents=True, exist_ok=True)
for name, changed in [('alt', False), ('neu', True), ('lang', True)]:
    with zipfile.ZipFile(out / (name + '.xlsx'), 'w', zipfile.ZIP_DEFLATED) as z:
        z.writestr('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>')
        z.writestr('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Preise &amp; Konditionen" sheetId="1" r:id="r1"/></sheets></workbook>')
        z.writestr('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/vergleich.xml"/></Relationships>')
        cells = ''
        for i in range(1, 252):
            value = ('Neuer' if changed else 'Alter') + ' Wert ' + str(i)
            if name == 'lang':
                value = '<script>alert(1)</script> =SUM(A1) ' + 'SehrLangerFirmenname' * 20 + '\nAdresse\nDetails'
            cells += f'<row r="{i}"><c r="A{i}" t="inlineStr"><is><t>{escape(value)}</t></is></c></row>'
        z.writestr('xl/worksheets/vergleich.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' + cells + '</sheetData></worksheet>')
