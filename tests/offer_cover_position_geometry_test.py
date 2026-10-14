"""Measure the generated PDFs; supply WECONNECT_COVER_OUTPUT from the PHP fixture."""
import os, pathlib, subprocess, xml.etree.ElementTree as ET, json
root=pathlib.Path(os.environ['WECONNECT_COVER_OUTPUT'])
ns={'x':'http://www.w3.org/1999/xhtml'}
def words(name):
    xml=subprocess.check_output(['pdftotext','-f','1','-l','1','-bbox',str(root/(name+'.pdf')),'-'])
    return [(e.text,{k:float(v)*25.4/72 for k,v in e.attrib.items()}) for e in ET.fromstring(xml).findall('.//x:word',ns)]
def one(rows,text):return next(v for k,v in rows if k==text)
r=words('standard');head=one(r,'Angebot');number=one(r,'W-2026-123');title=one(r,'Logistik');project=one(r,'Regressionsprüfung');customer=one(r,'Müller')
assert abs(head['xMin']-20)<0.1 and abs(head['yMin']-15)<0.5,head
for box in [number,title,project,customer]:assert abs(box['xMin']-20)<0.1
assert abs(title['yMin']-number['yMax']-50)<0.5
assert abs(customer['yMin']-project['yMax']-50)<0.5
without=words('no-project');assert not any(k=='Regressionsprüfung' for k,v in without)
assert one(without,'Müller')['yMin']<customer['yMin']-3
long=words('long');assert one(long,'Internationales')['yMin']>customer['yMin']+10
assert any(k=='MUSTER' for k,v in words('tenant-logo'))
assert abs(one(words('native'),'Angebot')['xMin']-20)<0.1
print(json.dumps({'heading_mm':head,'title_free_gap_mm':title['yMin']-number['yMax'],'recipient_free_gap_mm':customer['yMin']-project['yMax']},indent=2))
print('PASS: actual PDF geometry, optional project closes up, long text moves recipient, captured logo, native left coordinate.')
