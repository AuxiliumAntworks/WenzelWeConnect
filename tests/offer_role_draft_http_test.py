#!/usr/bin/env python3
"""Real local synthetic forms, no production data or endpoints."""
import base64, html, json, re, runpy
from pathlib import Path
state=runpy.run_path(str(Path(__file__).with_name('tenant_permission_ui_http_test.py')))
get=state['get'];root=state['root']
status,_,page,_=get('/system/tenant-role-actions?tenant=1');assert status==200
path=html.unescape(re.search(r'href="([^"]+)">Disponent</a>',page).group(1))
def form():
    status,_,page,_=get(path);assert status==200
    parser=state['Forms']();parser.feed(page);f=parser.forms[0]
    for name,options in re.findall(r'<select[^>]*name="([^"]+)"[^>]*>(.*?)</select>',page,re.S):
        if name.startswith('decisions['):f[html.unescape(name)]=html.unescape(re.search(r'<option value="([^"]+)" selected',options).group(1))
    assert len([k for k in f if k.startswith('decisions[')])==39
    return f,json.loads(base64.b64decode(f['context'])),page
f,c,page=form();old={k:v for k,v in f.items() if k.startswith('decisions[')}
assert 'Lokaler Rollenentwurf' in page
if c['expected']==0:
    assert {k for k,v in old.items() if v=='allow'}=={'decisions[view]','decisions[edit]','decisions[comments.view]','decisions[comment.create]','decisions[pdf.open]','decisions[internal.send]'}
assert get('/system/tenant-role-actions',dict(f,_csrf='bad'))[0]==419
bad=dict(f);bad['context']=base64.b64encode(json.dumps(dict(c,subject=999999)).encode()).decode()
assert get('/system/tenant-role-actions',bad)[0]==403
assert get('/system/tenant-role-actions',dict(f,**{'decisions[unknown]':'allow'}))[0]==422
bad=dict(f);del bad['decisions[edit]'];assert get('/system/tenant-role-actions',bad)[0]==422
try:
    assert get('/system/tenant-role-actions',dict(f,**{'decisions[edit]':'open'}))[0]==200
    assert get('/system/tenant-role-actions',f)[0]==409
    newer,nc,page=form();assert nc['expected']==c['expected']+1 and newer['decisions[edit]']=='open'
    assert 'Änderungshistorie' in page and 'Angebot bearbeiten' in page
finally:
    restore,_,_=form();restore.update(old);assert get('/system/tenant-role-actions',restore)[0]==200
assert get('/system/tenant-role-actions?tenant=2&role=6')[0]==403
assert get('/system/tenant-role-actions?tenant=1&role=999999')[0]==403
original=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(original.replace(b'TENANT_PERMISSION_UI=1',b'TENANT_PERMISSION_UI=0'))
    assert get(path)[0]==404
finally:(root/'site/.env').write_bytes(original)
print('PASS: 39 real action fields, Disponent defaults, signed context, CSRF, invalid/missing action, save/restore, stale form, foreign context, disabled feature; existing permissions UI regression passed')
