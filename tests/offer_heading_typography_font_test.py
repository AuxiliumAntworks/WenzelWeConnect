"""Usage: python3 tests/offer_heading_typography_font_test.py PDF_OUTPUT_DIRECTORY"""
import subprocess
import sys
from pathlib import Path
from xml.etree import ElementTree as ET

root = Path(sys.argv[1])
for name in ('annual-legacy', 'annual-tenant', 'long-legacy', 'long-tenant', 'custom-position-tenant', 'native-annual'):
    xml = subprocess.check_output(['pdftohtml', '-xml', '-i', '-zoom', '1', '-stdout', str(root / (name + '.pdf'))])
    pages = ET.fromstring(xml).findall('page')
    assert len(pages) == (5 if name.startswith('long-') else 3), (name, 'page count')
    fonts = {}
    for page in pages:
        fonts.update({f.attrib['id']: float(f.attrib['size']) for f in page.findall('fontspec')})
        for value, size in (('ANGEBOT', 20), ('W-2026-ABC', 12)):
            matches = [t for t in page.findall('text') if ''.join(t.itertext()) == value]
            assert len(matches) == 1, (name, page.attrib['number'], value)
            assert fonts[matches[0].attrib['font']] == size, (name, value, size)
        heading = next(t for t in page.findall('text') if ''.join(t.itertext()) == 'ANGEBOT')
        number = next(t for t in page.findall('text') if ''.join(t.itertext()) == 'W-2026-ABC')
        assert int(number.attrib['top']) > int(heading.attrib['top']), (name, 'heading order')
        if name.startswith('long-') and int(page.attrib['number']) in (3, 4):
            body = [t for t in page.findall('text') if 'Einleitungstext' in ''.join(t.itertext())]
            assert body and min(int(t.attrib['top']) for t in body) > int(number.attrib['top']) + int(number.attrib['height']), (name, 'header overlaps text')
    print('PASS:', name, 'every page has one heading and number with cover typography and clear body spacing')
for name in ('daily-legacy', 'daily-tenant', 'native-daily'):
    xml = subprocess.check_output(['pdftohtml', '-xml', '-i', '-zoom', '1', '-stdout', str(root / (name + '.pdf'))])
    pages = ET.fromstring(xml).findall('page')
    assert not any(''.join(t.itertext()) == 'ANGEBOT' for p in pages for t in p.findall('text')), name
    print('PASS:', name, 'daily template has no repeated annual heading')
