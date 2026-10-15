"""Compare paired PDFs from the validity PDF/native tests with Poppler."""
import subprocess,sys,xml.etree.ElementTree as ET
from pathlib import Path
root=Path(sys.argv[1])
def pages(path):
 return ET.fromstring(subprocess.check_output(['pdftotext','-bbox',str(path),'-'])).findall('.//{*}page')
def words(page):return [(w.text,w.attrib) for w in page.findall('.//{*}word')]
for case in ['standard','leap','long','missing-start','missing-end','missing-both','tenant-combined','tenant-separate','native-standard','native-missing']:
 before=pages(root/(case+'-before.pdf'));after=pages(root/(case+'-after.pdf'))
 assert len(before)==len(after),(case,'page count changed')
 assert all(words(b)==words(a) for b,a in zip(before[1:],after[1:])),(case,'following pages changed')
 bw=before[0].findall('.//{*}word');aw=after[0].findall('.//{*}word')
 by=next(float(w.attrib['yMin']) for w in bw if w.text=='Gültig')
 if case=='missing-start':
  ay=next(float(w.attrib['yMin']) for w in aw if w.text=='Gültig')
 elif case in ['missing-both','native-missing']:
  assert not any(w.text in ['Gültigkeit:','Gültig'] and abs(float(w.attrib['yMin'])-by)<=2 for w in aw),(case,'empty validity row remains')
  continue
 else:ay=next(float(w.attrib['yMin']) for w in aw if w.text=='Gültigkeit:')
 assert by==ay,(case,'validity row moved')
 # Bold labels and regular values have slightly different glyph bounding boxes.
 retained=lambda ws,y:[(w.text,w.attrib) for w in ws if abs(float(w.attrib['yMin'])-y)>2]
 assert retained(bw,by)==retained(aw,ay),(case,'other cover content moved')
 values=[w.text for w in aw if abs(float(w.attrib['yMin'])-ay)<=2]
 expected=['Gültig','bis:','2026-10-28'] if case=='missing-start' else ['Gültigkeit:', '2028-02-29' if case=='leap' else '2026-10-14', 'bis', '2029-12-31' if case=='leap' else '-' if case=='missing-end' else '2026-10-28']
 assert values==expected,(case,'rendered date range',values)
 print('PASS',case,'date row, unchanged other geometry and following pages')
