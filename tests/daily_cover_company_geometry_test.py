"""Validate the three requested lines, unchanged original positions and following pages."""
import subprocess, sys, unicodedata
from pathlib import Path
from xml.etree import ElementTree as ET
root=Path(sys.argv[1])
def pages(path):
 return ET.fromstring(subprocess.check_output(['pdftotext','-bbox',str(path),'-'])).findall('.//{*}page')
def words(page):return [(w.text,w.attrib) for w in page.findall('.//{*}word')]
for case in ['standard','long','empty','escaped','tenant-combined','tenant-separate','native-company']:
 before=pages(root/(case+'-before.pdf'));after=pages(root/(case+'-after.pdf'))
 assert len(before)==len(after),(case,'page count')
 for b,a in zip(before[1:],after[1:]):assert words(b)==words(a),(case,'following page changed')
 old=words(before[0]);new=words(after[0]);remaining=new.copy()
 for w in old:remaining.remove(w)
 for ot,oa in old:
  for nt,na in remaining:
   assert not (float(oa['xMin'])<float(na['xMax']) and float(na['xMin'])<float(oa['xMax']) and float(oa['yMin'])<float(na['yMax']) and float(na['yMin'])<float(oa['yMax'])),(case,'overlap',ot,nt)
 # All existing cover words retain exact coordinates; only company words are new.
 ys=sorted({round(float(a['yMin']),2) for text,a in remaining})
 assert len(ys)==3,(case,'not exactly three lines',ys)
 assert all(0<float(a['xMin'])<float(a['xMax'])<float(after[0].attrib['width']) for text,a in remaining),(case,'clipping')
 assert min(ys)>750 and max(ys)<800,(case,'company outside footer region',ys)
 text=unicodedata.normalize('NFKC',' '.join(t for t,a in remaining))
 for required in ['Wenzel Logistics GmbH','Am Terminal 5A, 8402 Werndorf, Österreich','+43 3136 60 60 - 0','office@wenzel-logistics.com','wenzel-logistics.com','Umsatzsteuernummer: ATU 46153102 | Firmenbuch: FN 169060v | Gericht: LG für ZRS Graz']:
  assert required in text,(case,required,text)
 print('PASS',case,'three complete lines, unchanged cover text/positions, page count and following pages')
# Other templates produce the same PDF text and exact geometry as the pre-change renderer.
baseline=root.parent/'before'
for case in ['standard','long','empty','escaped']:
 for version in ['annual','before']:
  reference=baseline/(case+'-'+('annual' if version=='annual' else 'after')+'.pdf')
  for b,a in zip(pages(reference),pages(root/(case+'-'+version+'.pdf'))):assert words(b)==words(a),(case,version,'baseline regression')
print('PASS annual template and disabled company output unchanged')
