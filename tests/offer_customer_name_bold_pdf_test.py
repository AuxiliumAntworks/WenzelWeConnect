"""Check actual annual and daily PDF typography; pass the PDF output directory."""
import subprocess
import sys
from pathlib import Path
from xml.etree import ElementTree as ET

root = Path(sys.argv[1])
for name in ('annual-legacy', 'annual-tenant', 'native-annual'):
    pdf = root / (name + '.pdf')
    xml = subprocess.check_output(['pdftohtml', '-xml', '-i', '-zoom', '1', '-stdout', str(pdf)])
    page = ET.fromstring(xml).find('page')
    assert page is not None
    by_text = {''.join(item.itertext()): item for item in page.findall('text')}
    for text, should_bold in (('Müller & Söhne', True), ('Niederlassung Süd', False), ('Musterstraße 1', False)):
        assert text in by_text, (name, text)
        assert (by_text[text].find('b') is not None) is should_bold, (name, text, should_bold)
    print('PASS:', name, 'only customer company name bold in recipient block')
for name in ('daily-legacy', 'daily-tenant', 'native-daily'):
    pdf = root / (name + '.pdf')
    xml = subprocess.check_output(['pdftohtml', '-xml', '-i', '-zoom', '1', '-stdout', str(pdf)])
    page = ET.fromstring(xml).find('page')
    assert page is not None
    names = [item for item in page.findall('text') if ''.join(item.itertext()) == 'Müller & Söhne']
    assert len(names) == 1 and names[0].find('b') is None, name
    print('PASS:', name, 'daily cover unchanged')
