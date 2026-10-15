"""Synthetic PDFs only: before, control, and new-payment output directories."""
from pathlib import Path
import subprocess, sys, xml.etree.ElementTree as ET, json
before, control, payment = map(Path, sys.argv[1:4])
def render(p, n=None):
    args=['pdftoppm','-r','72']
    if n:args+=['-f',str(n),'-l',str(n),'-singlefile','-png']
    return subprocess.check_output(args+[str(p)],stderr=subprocess.DEVNULL)
def words(p,n):
    xml=subprocess.check_output(['pdftotext','-f',str(n),'-l',str(n),'-bbox',str(p),'-'],stderr=subprocess.DEVNULL)
    return ET.fromstring(xml).findall('.//{*}word')
count=0
for f in before.glob('*.pdf'):
    target=control/f.name
    if target.exists():
        assert render(f)==render(target),f.name
        count+=1
for case in ['customer','standard','zero','skonto','skonto-only','long','daily-customer','daily-standard','daily-free']:
    for engine in ['legacy','tenant','native']:
        p=payment/f'{case}-{engine}.pdf'; w=words(p,1 if engine=='native' else 2)
        find=lambda text:next(x for x in w if x.text==text)
        find('Zahlungsziel:');find('Fakturenlauf:')
        a,b=find('Gültigkeit'),find('Zahlungsbedingungen:')
        assert abs(float(a.get('yMin'))-float(b.get('yMin')))<.2,(case,engine,'headings misaligned')
        assert float(b.get('xMin'))>float(a.get('xMin'))+150,(case,engine,'payment not right')
        x,y=find('01.01.2027'),find('31.12.2027')
        assert abs(float(x.get('xMin'))-float(y.get('xMin')))<.2
        assert 10<float(y.get('yMin'))-float(x.get('yMin'))<15,(case,engine,'dates spread by payment height')
        for word in w:
            assert 0<=float(word.get('xMin'))<float(word.get('xMax'))<=596,(case,engine,word.text,'horizontal bounds')
            assert 0<=float(word.get('yMin'))<float(word.get('yMax'))<=842,(case,engine,word.text,'vertical bounds')
    assert render(payment/f'{case}-legacy.pdf',2)==render(payment/f'{case}-tenant.pdf',2),(case,'live/capture mismatch')
print(json.dumps({'unchanged_pdf_controls':count,'payment_cases':9,'engines':3,'aligned_headings_and_dates':True,'tenant_parity':True}))
