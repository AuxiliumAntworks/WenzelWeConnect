"""Rendered glyph clearance and unchanged PDF content/positions; synthetic data only."""
import subprocess, sys, json
from pathlib import Path
from xml.etree import ElementTree as ET
from PIL import Image
root=Path(sys.argv[1])
for prefix in ('gap-', 'native-gap-'):
 def words(bottom):
  xml=ET.fromstring(subprocess.check_output(['pdftotext','-bbox',str(root/(prefix+str(bottom)+'.pdf')),'-']))
  pages=xml.findall('.//{*}page'); assert len(pages)==1
  return [(w.text,{k:float(v) for k,v in w.attrib.items()}) for w in pages[0].findall('.//{*}word')]
 old,new=words(18),words(18.5); assert len(old)==len(new)
 moved=0
 for (text,a),(actual,b) in zip(old,new):
  assert text==actual and a['xMin']==b['xMin'] and a['xMax']==b['xMax']
  delta=a['yMin']-b['yMin']
  assert abs(delta)<0.001 or abs(delta-0.5*72/25.4)<0.01,(text,delta)
  moved+=delta>0.001
 assert moved>20
 print('PASS',prefix,'content retained; company up 0.5 mm; footer/body unchanged')
checks={}
for label,bottom in [('before','18'),('after','18.5')]:
 stem=root/('gap-'+label)
 subprocess.run(['pdftoppm','-f','1','-singlefile','-scale-to','2400','-png',str(root/('gap-'+bottom+'.pdf')),str(stem)],check=True)
 im=Image.open(str(stem)+'.png').convert('RGB');w,h=im.size
 green=[];dark=[]
 for y in range(2200,2310):
  pixels=[im.getpixel((x,y)) for x in range(125,w-125)]
  if sum(c[1]>c[0]*1.2 and c[1]>c[2]*1.2 for c in pixels)>100:green.append(y)
  if sum(max(c)<125 for c in pixels[:1075])>3:dark.append(y)
 above=min(green)-max(y for y in dark if y<min(green))-1
 below=min(y for y in dark if y>max(green))-max(green)-1
 checks[label]={'above_px':above,'below_px':below,'raster_height_px':h}
 im.crop((110,2140,w-110,2340)).save(str(stem)+'-detail.png')
assert checks['after']['above_px']==checks['after']['below_px'],checks
assert checks['before']['above_px']<checks['before']['below_px'],checks
(root/'geometry.json').write_text(json.dumps(checks,indent=2)+'\n')
print('PASS equal visible mPDF gaps:',checks)
