"""Check each generated daily PDF page for exactly one 20/12 pt heading."""
import subprocess
import sys
from pathlib import Path
from xml.etree import ElementTree as ET

root=Path(sys.argv[1])
for filename in ('daily-legacy.pdf','daily-tenant.pdf','daily-native.pdf'):
    xml=subprocess.check_output(['pdftohtml','-xml','-i','-zoom','1','-stdout',str(root/filename)])
    pages=ET.fromstring(xml).findall('page')
    assert len(pages)>=2,(filename,'not multipage')
    sizes={f.attrib['id']:float(f.attrib['size']) for page in pages for f in page.findall('fontspec')}
    for page in pages:
        for value,size in (('ANGEBOT',20),('WEL26-00682',12)):
            matches=[t for t in page.findall('text') if ''.join(t.itertext())==value]
            assert len(matches)==1,(filename,page.attrib['number'],value,len(matches))
            assert sizes[matches[0].attrib['font']]==size,(filename,page.attrib['number'],value,sizes[matches[0].attrib['font']])
        title=next(t for t in page.findall('text') if ''.join(t.itertext())=='ANGEBOT')
        number=next(t for t in page.findall('text') if ''.join(t.itertext())=='WEL26-00682')
        assert int(number.attrib['top'])>int(title.attrib['top']),(filename,page.attrib['number'],'order')
        body=[t for t in page.findall('text') if any(marker in ''.join(t.itertext()) for marker in ('Test Vorlagen','Langer synthetischer Tagespreistext','1 Leistungen'))]
        if body:
            assert min(int(t.attrib['top']) for t in body)>int(number.attrib['top'])+int(number.attrib['height']),(filename,page.attrib['number'],'header overlaps body')
    print('PASS:',filename,len(pages),'pages with one 20/12 pt heading')
