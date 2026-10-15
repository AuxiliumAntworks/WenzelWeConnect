"""Compare visible whitespace around the two cover rules in a rendered PDF."""
import json,re,subprocess,sys
raw=subprocess.check_output(['pdftoppm','-r','150','-f','1','-singlefile',sys.argv[1]])
m=re.match(rb'P6\s+(\d+)\s+(\d+)\s+255\s',raw)
assert m,'Expected RGB PPM'
w,h=map(int,m.groups());pixels=memoryview(raw)[m.end():]
def pixel(x,y):
    i=3*(y*w+x);return pixels[i],pixels[i+1],pixels[i+2]
def green(y):
    r,g,b=pixel(w//2,y);return 70<r<180 and g>r+25 and b<90
runs=[]
for y in range(h):
    if green(y):
        if runs and y==runs[-1][-1]+1:runs[-1].append(y)
        else:runs.append([y])
assert len(runs)==3,'Expected two section rules and the existing footer rule'
def ink(y):return any(max(pixel(x,y))<120 for x in range(round(20/25.4*150),round(180/25.4*150)))
results=[]
for name,run in zip(['offer_title','customer_name'],runs[:2]):
    above=run[0]-next(y for y in range(run[0]-1,run[0]-80,-1) if ink(y))-1
    below=next(y for y in range(run[-1]+1,run[-1]+80) if ink(y))-run[-1]-1
    assert min(above,below)>=10,(name,'Collapsed spacing',above,below)
    assert abs(above-below)<=3,(name,'Unequal visible whitespace',above,below)
    results.append({'section':name,'above_pixels':above,'below_pixels':below,'dpi':150})
assert abs(results[0]['below_pixels']-results[1]['below_pixels'])<=3
print(json.dumps(results,indent=2))
