"""Check rendered content, aligned hours and continuous detail strokes with system Poppler."""
from pathlib import Path
import re, subprocess, sys, tempfile, xml.etree.ElementTree as ET
root=Path(sys.argv[1])
ns={'x':'http://www.w3.org/1999/xhtml'}
for kind in ('annual','daily'):
 for case in ('multiple','long'):
  name=f'{kind}-{case}.pdf'
  before=subprocess.check_output(['pdftotext','-layout',str(root/'before'/name),'-']).decode()
  after=subprocess.check_output(['pdftotext','-layout',str(root/'after'/name),'-']).decode()
  clean=lambda text:re.sub(r'\s+','',re.sub(r'Seite \d+ von \d+','',text))
  assert clean(before)==clean(after),(name,'content changed')
  xml=subprocess.check_output(['pdftotext','-bbox',str(root/'after'/name),'-'])
  doc=ET.fromstring(xml)
  pages=doc.findall('.//x:page',ns)
  assert len(pages)==(2 if case=='multiple' else 5),(name,'unexpected page count')
  days=[]; windows=[]; names=[]; dates=[]
  for page in pages:
   words=page.findall('.//x:word',ns)
   for word in words:
    if word.text=='01.10.2026':dates.append(float(word.attrib['xMin']))
    if word.text in ('Lagerstandort:','Lagerort:'):
     following=[w for w in words if abs(float(w.attrib['yMin'])-float(word.attrib['yMin']))<0.2 and float(w.attrib['xMin'])>float(word.attrib['xMax'])]
     assert following,(name,'location name missing')
     names.append(min(float(w.attrib['xMin']) for w in following))
    if word.text in ('Montag:','Dienstag:','Mittwoch:','Donnerstag:','Freitag:'):
     days.append(float(word.attrib['xMin']))
     following=[w for w in words if abs(float(w.attrib['yMin'])-float(word.attrib['yMin']))<0.2 and float(w.attrib['xMin'])>float(word.attrib['xMax'])]
     assert following,(name,'weekday without windows')
     first=min(following,key=lambda w:float(w.attrib['xMin']))
     gap=float(first.attrib['xMin'])-float(word.attrib['xMax'])
     assert gap>=8,(name,'weekday gap',gap)
     windows.append(float(first.attrib['xMin']))
  assert len(dates)==1 and max(dates+names+days)-min(dates+names+days)<0.3,(name,'availability date is not aligned')
  assert names and max(names+days)-min(names+days)<0.3,(name,'location names and details are not aligned')
  assert max(days)-min(days)<0.3,(name,'weekday alignment')
  assert max(windows)-min(windows)<0.3,(name,'time alignment')
 # Four separate strokes in the normal four-location case, at the content left edge.
 with tempfile.TemporaryDirectory() as tmp:
  subprocess.run(['pdftoppm','-f','2','-l','2','-r','144',str(root/'after'/f'{kind}-multiple.pdf'),tmp+'/page'],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
  ppm=next(Path(tmp).glob('*.ppm')).read_bytes()
  magic,dim,maximum,data=ppm.split(b'\n',3);w,h=map(int,dim.split())
  assert magic==b'P6' and maximum==b'255'
  runs=[]
  # Default 15mm page margin, border centered just inside that edge.
  for y in range(h):
   match=any(all(abs(c-153)<12 for c in data[3*(y*w+x):3*(y*w+x)+3]) for x in range(84,88))
   if match:
    if runs and runs[-1][-1]+1==y:runs[-1].append(y)
    else:runs.append([y])
  strokes=[run for run in runs if len(run)>15]
  assert len(strokes)==4,(kind,'detail strokes',list(map(len,strokes)))
  assert max(map(len,strokes))>min(map(len,strokes))*1.5,(kind,'strokes do not adapt to content')
print('PASS: unchanged PDF content in both templates, availability date and location names aligned with details; aligned weekdays/windows with >=8pt gap, four separate content-height side lines, 2/5 pages without forced extra pages.')
