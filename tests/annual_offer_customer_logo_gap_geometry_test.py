"""Measure actual artwork movement and preserve surrounding PDF content."""
import io,json,pathlib,subprocess,sys,xml.etree.ElementTree as ET
from PIL import Image,ImageChops
root=pathlib.Path(sys.argv[1]);results=[]
def raster(name,page=1):
 return Image.open(io.BytesIO(subprocess.check_output(['pdftoppm','-r','150','-f',str(page),'-l',str(page),'-singlefile','-png',str(root/name)]))).convert('RGB')
def logo_box(img):
 pix=img.load();xs=[];ys=[]
 for y in range(img.height):
  for x in range(img.width):
   r,g,b=pix[x,y]
   if 15<=r<=28 and 45<=g<=60 and 78<=b<=95: xs.append(x);ys.append(y)
 return (min(xs),min(ys),max(xs)+1,max(ys)+1) if xs else None
def words(name):
 xml=subprocess.check_output(['pdftohtml','-f','1','-l','1','-xml','-hidden','-stdout',str(root/name)])
 return [(''.join(t.itertext()),t.attrib) for t in ET.fromstring(xml).find('page').findall('text') if ''.join(t.itertext())!='MUSTER']
for prefix in ['', 'legacy-']:
 zero=raster(prefix+'gap-0.pdf');base=logo_box(zero);assert base
 for case,gap in [('gap-15',15),('gap-custom',7.5)]:
  current=raster(prefix+case+'.pdf');box=logo_box(current);assert box
  offset=(box[1]-base[1])*25.4/150
  assert abs(offset-gap)<0.2,(case,offset)
  assert box[0]==base[0] and box[2]==base[2] and abs((box[3]-box[1])-(base[3]-base[1]))<=1
  assert words(prefix+case+'.pdf')==words(prefix+'gap-0.pdf'),'Customer/title/footer moved'
  for page in [2,3]:assert ImageChops.difference(raster(prefix+case+'.pdf',page),raster(prefix+'gap-0.pdf',page)).getbbox() is None,'Following pages changed'
  results.append({'renderer':prefix or 'tenant','gap_mm':gap,'measured_movement_mm':round(offset,2)})
 assert logo_box(raster(prefix+'no-logo.pdf')) is None
 long_box=logo_box(raster(prefix+'long-logo.pdf'));assert long_box and long_box[1]>logo_box(raster(prefix+'gap-15.pdf'))[1] and long_box[3]<150*277/25.4
 for case in ['gap-15','long-logo','no-logo']:
  assert 'Pages:           3' in subprocess.check_output(['pdfinfo',str(root/(prefix+case+'.pdf'))],text=True)
assert ImageChops.difference(raster('../before/tenant-logo.pdf'),raster('gap-0.pdf')).getbbox() is None,'Old captured output changed'
print(json.dumps(results,indent=2))
