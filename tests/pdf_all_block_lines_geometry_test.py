"""Raster-level verification of unlined main headings, retained subheading strokes and historical output."""
from pathlib import Path
import subprocess,sys,tempfile
p=Path(sys.argv[1])
def strokes(name,rgb):
    with tempfile.TemporaryDirectory() as tmp:
        subprocess.run(['pdftoppm','-r','254',str(p/name),tmp+'/page'],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
        widths=[]
        for page in sorted(Path(tmp).glob('*.ppm')):
            magic,dim,maximum,data=page.read_bytes().split(b'\n',3)
            assert magic==b'P6' and maximum==b'255'
            w,h=map(int,dim.split()); groups=[]
            for y in range(h):
                c=data[3*(y*w+w//2):3*(y*w+w//2)+3]
                if all(abs(a-b)<6 for a,b in zip(c,rgb)):
                    if groups and groups[-1][-1]+1==y: groups[-1].append(y)
                    else: groups.append([y])
            widths.extend(map(len,groups))
        return widths
for kind in ('daily','annual'):
    lines=strokes(kind+'-after.pdf',(130,188,33));assert len(lines)==2 and all(3<=v<=4 for v in lines), (kind,lines)
    lines=strokes(kind+'-custom.pdf',(170,34,0));assert len(lines)==2 and all(6<=v<=8 for v in lines),(kind,lines)
    lines=strokes(kind+'-native-blocks.pdf',(170,34,0));assert len(lines)==0,(kind,'native',lines)
    lines=strokes(kind+'-historical.pdf',(130,188,33));assert len(lines)==4,(kind,'historical',lines)
    text=lambda case:subprocess.check_output(['pdftotext',str(p/(kind+'-'+case+'.pdf')),'-'])
    assert text('before')==text('historical')==text('after')==text('custom'),kind+' content changed'
print('PASS: two 0.35-mm HTML subheading strokes and independent 0.7-mm custom strokes in both templates; no native main heading strokes, preserved historical strokes and unchanged content.')
