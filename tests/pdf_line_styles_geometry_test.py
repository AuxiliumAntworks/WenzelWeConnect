"""Check rendered stroke geometry and annual isolation, using synthetic PDFs only."""
from pathlib import Path
import subprocess, sys
p=Path(sys.argv[1])
def pixels(name):
    raw=subprocess.check_output(['pdftoppm','-r','254','-singlefile',str(p/name)])
    magic,dimensions,maximum,data=raw.split(b'\n',3)
    assert magic==b'P6' and maximum==b'255'
    w,h=map(int,dimensions.split())
    return w,h,data
def strokes(name, rgb):
    w,h,data=pixels(name);x=w//2;groups=[]
    for y in range(h):
        color=data[3*(y*w+x):3*(y*w+x)+3]
        if all(abs(a-b)<6 for a,b in zip(color,rgb)):
            if groups and y==groups[-1][-1]+1:groups[-1].append(y)
            else:groups.append([y])
    return [len(g) for g in groups]
widths=strokes('daily-after.pdf',(130,188,33))
assert len(widths)==3 and all(3<=v<=4 for v in widths),widths
assert len(strokes('daily-custom.pdf',(18,52,86)))==2
assert len(strokes('daily-custom.pdf',(170,34,0)))==1
assert pixels('annual-before.pdf')==pixels('annual-after.pdf')==pixels('annual-custom.pdf')
for case in ['after','custom']:
    before=subprocess.check_output(['pdftotext',str(p/'daily-before.pdf'),'-'])
    after=subprocess.check_output(['pdftotext',str(p/f'daily-{case}.pdf'),'-'])
    assert before==after,'PDF content changed'
print('PASS: matching 0.35-mm green strokes, independently styled types, identical contents and annual pixels')
