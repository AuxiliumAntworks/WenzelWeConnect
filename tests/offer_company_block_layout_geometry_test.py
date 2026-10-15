"""Check actual PDF glyph sizes, bounds, content and link targets (Poppler required)."""
import json, subprocess, sys, unicodedata, re
from pathlib import Path
from xml.etree import ElementTree as ET
root=Path(sys.argv[1]);cases=json.loads((root/'cases.json').read_text());report={}
def norm(value):return re.sub(r'\s+','',unicodedata.normalize('NFKC',value).replace('\u200b',''))
for name,(central,branches,size,offset) in cases.items():
    pdf=root/(name+'.pdf')
    raw=subprocess.check_output(['pdftohtml','-xml','-stdout','-i','-zoom','1',str(pdf)],stderr=subprocess.DEVNULL)
    xml=ET.fromstring(raw[raw.index(b'<pdf2xml'):]);fonts={f.get('id'):float(f.get('size')) for f in xml.findall('.//fontspec')}
    labels=[]
    for page in xml.findall('page'):
        for item in page.findall('text'):
            text=''.join(item.itertext())
            if not text.strip() or 'Synthetische Layoutprüfung' in text:continue
            actual=fonts[item.get('font')]
            assert actual>=size,(name,text,'font shrunk',actual,size)
            x,y,w,h=[float(item.get(k)) for k in ('left','top','width','height')]
            assert x>=55 and x+w<=541 and y>=50 and y+h<=790,(name,text,'outside content area',(x,y,w,h))
            labels.append(text)
    plain=subprocess.check_output(['pdftotext','-raw',str(pdf),'-'],text=True)
    compact=norm(plain)
    for row in [central]+branches:
        for key,value in row.items():
            if key in ('country','legal_notes','certifications') or not value:continue
            assert norm(value) in compact,(name,key,'missing or changed value',value)
    assert norm('Nachfolgender Inhalt') in compact,(name,'following block lost')
    for needle in ['ISO 9001:2015','AEO-Bewilligung','GLA Golden Membership']:
        if needle in central.get('certifications',''):assert norm(needle) in compact,(name,needle)
    if name=='long-notes':
        assert compact.count('Hinweis')==60,(name,'legal notes lost')
        assert compact.count('Zertifikat')==35,(name,'certifications lost')
    links=[a.get('href') for a in xml.findall('.//a')]
    for field,prefix in [('email','mailto:'),('website','')]:
        if central.get(field):assert prefix+central[field] in links,(name,'link target changed',field,links)
    report[name]={'pages':len(xml.findall('page')),'expected_body_pt':size,'body_not_reduced':True,'content_and_bounds':True}
(root/'geometry.json').write_text(json.dumps(report,indent=2)+'\n')
print('PASS: all source values, link targets, page bounds, long notes and unchanged body font sizes.',json.dumps(report))
