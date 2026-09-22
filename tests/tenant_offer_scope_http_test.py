#!/usr/bin/env python3
"""Local read-pilot and scope-setting regression, including existing role UI tests."""
import base64,json,runpy
from pathlib import Path
state=runpy.run_path(str(Path(__file__).with_name('offer_role_draft_http_test.py')))
get=state['get'];root=state['root'];Forms=state['state']['Forms']
path='/system/tenant-offer-settings?tenant=1'
def form():
    status,_,page,_=get(path);assert status==200,(status,page[:100])
    parser=Forms();parser.feed(page);f=parser.forms[0]
    import re
    mode=re.search(r'<option value="([^"]+)" selected',page).group(1)
    return f,json.loads(base64.b64decode(f['context'])),mode
f,c,old=form();mode='own' if old!='own' else 'all_read'
assert get('/system/tenant-offer-settings',dict(f,mode=mode,_csrf='bad'))[0]==419
assert get('/system/tenant-offer-settings',dict(f,mode='invalid'))[0]==422
forged=dict(c,tenant=2)
assert get('/system/tenant-offer-settings',dict(f,mode=mode,context=base64.b64encode(json.dumps(forged).encode()).decode()))[0]==403
try:
    assert get('/system/tenant-offer-settings',dict(f,mode=mode))[0]==200
    assert get('/system/tenant-offer-settings',dict(f,mode=old))[0]==409
    nf,nc,current=form();assert current==mode and nc['expected']==c['expected']+1
finally:
    nf,_,_=form();assert get('/system/tenant-offer-settings',dict(nf,mode=old))[0]==200
for p,expected in [('/system/tenant-offers',403),('/system/tenant-offers?tenant=2',403),('/system/tenant-offer-settings?tenant=2',403),('/system/tenant-offers?tenant=1&after=-1',422),('/system/tenant-offers?tenant=1&id=999999',404)]:assert get(p)[0]==expected,p
status,headers,page,_=get('/system/tenant-offers?tenant=1');assert status==200 and 'Lokaler Lesepilot' in page and 'no-store' in headers['Cache-Control']
assert 'offer_company_id' not in page and 'confirm_sent' not in page
assert get('/system/tenant-offers?tenant=1&id=1')[0]==200
assert get('/system/tenant-offers?tenant=1&q=NOT-FOUND-SYNTHETIC-123')[0]==200
original=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(original.replace(b'TENANT_PERMISSION_UI=1',b'TENANT_PERMISSION_UI=0'))
    assert get(path)[0]==404 and get('/system/tenant-offers?tenant=1')[0]==404
finally:(root/'site/.env').write_bytes(original)
print('PASS: local scoped list/detail/search, missing/foreign tenant, settings save/restore, invalid mode, CSRF, tampering, conflict and feature-off; legacy UI smoke remains green')
