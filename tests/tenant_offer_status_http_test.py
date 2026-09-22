#!/usr/bin/env python3
import runpy,re,html
from pathlib import Path
s=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get,root=s['get'],s['root'];path='/system/offers/status-update';detail='/system/offers/show?tenant=1&id=1'
def form():
    status,_,page,_=get(detail);assert status==200
    match=re.search(r'<form method="post" action="/system/offers/status-update".*?</form>',page,re.S)
    assert match,'Preparatory status form missing'
    markup=match.group(0)
    data={k:html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',markup)}
    data['status']=re.search(r'<option value="([^"]+)" selected',markup).group(1)
    return data
original=form()
assert get(path,dict(original,_csrf='bad'))[0]==419
assert get(path,dict(original,signature='bad'))[0]==403
assert get(path,dict(original,offer_id='999'))[0]==422
assert get(path,dict(original,status='sent'))[0]==422
try:
    changed=dict(original,status='review' if original['status']!='review' else 'draft')
    status,_,page,url=get(path,changed);assert status==200 and 'tenant=1' in url,(status,page[:200])
    assert form()['status']==changed['status']
    assert get(path,original)[0]==409
finally:
    restore=form();restore['status']=original['status'];assert get(path,restore)[0]==200
assert form()['status']==original['status']
env=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(env.replace(b'TENANT_OFFER_STATUS_WRITES=1',b'TENANT_OFFER_STATUS_WRITES=0'))
    assert 'action="/system/offers/status-update"' not in get(detail)[2]
    assert get(path,original)[0]==403
finally:(root/'site/.env').write_bytes(env)
print('Tenant status HTTP: signed form, save/restore, stale revision, CSRF, tampering, workflow restriction and disabled-mode fail-closed passed.')
