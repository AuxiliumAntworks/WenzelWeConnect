"""Compare PDF output produced by daily_cover_title_pdf_test.php and native test."""
import subprocess,sys,xml.etree.ElementTree as ET
from pathlib import Path
root=Path(sys.argv[1])
def pages(path):
 return ET.fromstring(subprocess.check_output(['pdftotext','-bbox',str(path),'-'])).findall('.//{*}page')
def words(page):return [(w.text,w.attrib) for w in page.findall('.//{*}word')]
for case in ['standard','long','empty','escaped','tenant-combined','tenant-separate','native-company']:
 before=pages(root/(case+'-before.pdf'));after=pages(root/(case+'-after.pdf'))
 assert len(before)==len(after),(case,'page count')
 assert all(words(b)==words(a) for b,a in zip(before[1:],after[1:])),(case,'following pages')
 if case in ['standard','tenant-combined','tenant-separate','native-company']:
  title=next(w for w in after[0].findall('.//{*}word') if w.text=='Logistik')
  heading=next(w for page in after[1:] for w in page.findall('.//{*}word') if w.text=='Leistungen')
  assert title.attrib['yMin']==heading.attrib['yMin'] and title.attrib['yMax']==heading.attrib['yMax'],(case,'font/position')
 print('PASS',case,'matching title position/font and unchanged following pages')
