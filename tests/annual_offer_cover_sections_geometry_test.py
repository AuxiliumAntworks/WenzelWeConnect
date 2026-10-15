"""Validate rendered PDF typography/order without depending on implementation markup."""
import pathlib, subprocess, sys, xml.etree.ElementTree as ET
root=pathlib.Path(sys.argv[1])
def page(name):
    data=subprocess.check_output(['pdftohtml','-f','1','-l','1','-xml','-hidden','-stdout',str(root/name)])
    p=ET.fromstring(data).find('page');fonts={x.attrib['id']:float(x.attrib['size'])/1.5 for x in p.findall('fontspec')}
    return [(''.join(x.itertext()),float(x.attrib['top']),float(x.attrib['left']),fonts[x.attrib['font']]) for x in p.findall('text')]
def find(rows,prefix):return next(r for r in rows if r[0].startswith(prefix))
rows=page('tenant-logo.pdf')
labels=[find(rows,x) for x in ['Angebotstitel','Logistik & Transport','Projekttitel:','Kunde','Müller & Söhne','Österreich','MUSTER']]
assert all(a[1]<b[1] for a,b in zip(labels,labels[1:])),labels
assert labels[0][3]==labels[3][3]==8
assert labels[2][3]==10<labels[1][3]
assert len({x[2] for x in labels[:-1]})==1
without=page('no-project.pdf');assert not any('Projekttitel:' in x[0] for x in without)
assert find(without,'Kunde')[1]<find(rows,'Kunde')[1]
long=page('long.pdf');assert find(long,'Kunde')[1]>find(rows,'Kunde')[1]
for filename in ['tenant-logo.pdf','no-project.pdf','long.pdf','native-stacked.pdf']:
    info=subprocess.check_output(['pdfinfo',str(root/filename)],text=True)
    assert 'Pages:           3' in info,info
native=page('native-stacked.pdf')
assert find(native,'Angebotstitel')[1]<find(native,'Projekttitel:')[1]<find(native,'Kunde')[1]
print('PASS: actual PDF caption/title/project sizes, text/logo order, optional project closure, longer content, native order and page counts')
