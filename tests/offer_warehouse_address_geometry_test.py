"""Check the actual mPDF label/value layout in both offer templates with Poppler."""
from pathlib import Path
import subprocess, sys, xml.etree.ElementTree as ET
root=Path(sys.argv[1]); ns={'x':'http://www.w3.org/1999/xhtml'}
for kind in ('annual','daily'):
 for case in ('address','long'):
  path=root/f'{kind}-{case}.pdf'
  doc=ET.fromstring(subprocess.check_output(['pdftotext','-bbox',str(path),'-']))
  pages=doc.findall('.//x:page',ns)
  assert len(pages)==2,(path,'unexpected page count')
  words=pages[1].findall('x:word',ns)
  for page in pages:
   for w in page.findall('x:word',ns):
    assert 0<=float(w.attrib['xMin'])<float(w.attrib['xMax'])<=float(page.attrib['width']), (path,'horizontal clipping',w.text)
    assert 0<=float(w.attrib['yMin'])<float(w.attrib['yMax'])<=float(page.attrib['height']), (path,'vertical clipping',w.text)
  at=lambda text:next(w for w in words if w.text==text)
  values=[]
  for label in ('Lagerung:','Lademittel:','Lagerbereich:','Basis:'):
   w=at(label); same=[x for x in words if abs(float(x.attrib['yMin'])-float(w.attrib['yMin']))<0.1 and float(x.attrib['xMin'])>float(w.attrib['xMax'])]
   assert same,(path,'label without value',label)
   value=min(same,key=lambda x:float(x.attrib['xMin'])); values.append(float(value.attrib['xMin']))
   assert float(value.attrib['xMin'])-float(w.attrib['xMax'])>=8,(path,'label/value gap',label)
  assert max(values)-min(values)<0.2,(path,'values not aligned')
  title=at('Lagerkosten'); first=at('Synthetischer') if case=='long' else at('Lagerung:')
  gap=float(first.attrib['yMin'])-float(title.attrib['yMax'])
  assert 5<=gap<=10,(path,'title/info gap',gap)
  assert abs(float(at('Preis').attrib['xMax'])-float(at('12,50').attrib['xMax']))<0.2,(path,'price alignment')
  assert float(at('Teststraße').attrib['yMin'] if case=='address' else at('Lange').attrib['yMin'])<float(at('Auftragsmail:').attrib['yMin']),(path,'address order')
  assert len([w for w in words if w.text=='Österreich'])==2,(path,'country names')
  print('PASS',path.name,'aligned facts; title gap',round(gap,2),'pt; address order, right price edge, no clipping')
