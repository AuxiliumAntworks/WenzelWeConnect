"""Rendered PDF regression; receives only synthetic before/after fixture directories."""
from pathlib import Path
import subprocess, re, sys, xml.etree.ElementTree as ET, json
before, after = map(Path, sys.argv[1:3])
def page_count(path):
    return int(re.search(r'Pages:\s+(\d+)',subprocess.check_output(['pdfinfo',str(path)],text=True)).group(1))
def page(path, n):
    return subprocess.check_output(['pdftoppm','-f',str(n),'-l',str(n),'-r','72','-singlefile','-png',str(path)],stderr=subprocess.DEVNULL)
compared=0
for name in ['annual','empty','long','missing-date','daily','daily-missing-date','custom-position']:
    for engine in ['legacy','tenant']:
        a,b=before/f'{name}-{engine}.pdf',after/f'{name}-{engine}.pdf'
        assert page_count(a)==page_count(b),(name,engine,'page count')
        for n in range(1,page_count(a)+1):
            assert page(a,n)==page(b,n),(name,engine,n,'pixel difference')
            compared+=1
for n in range(1,page_count(after/'grouped-tenant.pdf')+1):
    assert page(after/'grouped-tenant.pdf',n)==page(after/'grouped-legacy.pdf',n),('live/capture mismatch',n)
for engine in ['legacy','tenant']:
    pdf=after/f'grouped-{engine}.pdf'
    xml=subprocess.check_output(['pdftotext','-f','2','-l','2','-bbox',str(pdf),'-'],stderr=subprocess.DEVNULL)
    words=ET.fromstring(xml).findall('.//{*}word')
    def word(text):return next(w for w in words if w.text==text)
    assert abs(float(word('12.10.2026').get('xMin'))-float(word('27.10.2026').get('xMin')))<.1
    left=float(word('Gültigkeit').get('xMin'))
    for text in ['Ihr','Max','Zuständige','Anna','Disposition','anna@example.test']:
        assert abs(float(word(text).get('xMin'))-left)<.1,(engine,text,'not left aligned')
    for name in ['grouped','grouped-missing-contacts','grouped-missing-date','grouped-long','grouped-escaped']:
        pdf=after/f'{name}-{engine}.pdf'
        xml=subprocess.check_output(['pdftotext','-bbox',str(pdf),'-'],stderr=subprocess.DEVNULL)
        for p in ET.fromstring(xml).findall('.//{*}page'):
            width,height=float(p.get('width')),float(p.get('height'))
            for w in p.findall('.//{*}word'):
                assert float(w.get('xMin'))>=0 and float(w.get('xMax'))<=width,(name,w.text,'horizontal clipping')
                assert float(w.get('yMin'))>=0 and float(w.get('yMax'))<=height,(name,w.text,'vertical clipping')
    text=subprocess.check_output(['pdftotext',str(after/f'grouped-long-{engine}.pdf'),'-'],text=True)
    assert 'ENDE EINLEITUNG' in text,'Long introduction truncated'
assert b'/F2 10 Tf' in (after/'grouped-native-full.pdf').read_bytes(),'Native bold headings missing'
print(json.dumps({'unchanged_pages_pixel_equal':compared,'live_capture_pages_equal':3,'aligned_dates_contacts':True,'long_content_complete':True}))
