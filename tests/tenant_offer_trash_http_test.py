#!/usr/bin/env python3
import runpy,re,html,base64,json
from pathlib import Path
s=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get,root=s['get'],s['root'];detail='/system/offers/show?tenant=1&id=1';trash='/system/offers/trash?tenant=1'
def data(markup):return {k:html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',markup)}
def restore_form():
    code,_,page,_=get(trash);assert code==200
    for markup in re.findall(r'<form method="post" action="/system/offers/restore".*?</form>',page,re.S):
        row=data(markup);encoded=row['context'];payload=json.loads(base64.urlsafe_b64decode(encoded+'='*(-len(encoded)%4)))
        if payload.get('subject')==1:return row,page
    raise AssertionError('Restore form missing for offer 1')
status,_,page,_=get(detail);assert status==200
hide=data(re.search(r'<form method="post" action="/system/offers/hide".*?</form>',page,re.S).group(0));hide['reason']='Synthetischer Test <Papierkorb>'
assert get('/system/offers/hide',dict(hide,_csrf='bad'))[0]==419
assert get('/system/offers/hide',dict(hide,signature='bad'))[0]==403
assert get('/system/offers/hide',dict(hide,offer_id='999'))[0]==422
assert get('/system/offers/restore', {k:v for k,v in hide.items() if k!='reason'})[0]==403
long_reason=get('/system/offers/hide',dict(hide,reason='x'*251)); assert long_reason[0]==422, (long_reason[0], long_reason[2][:500])
hidden=False
try:
    status,_,page,url=get('/system/offers/hide',hide);assert status==200 and 'tenant=1' in url
    hidden=True
    assert get(detail)[0]==404
    restore,page=restore_form();assert 'Synthetischer Test &lt;Papierkorb&gt;' in page
    assert get('/system/offers/hide',hide)[0]==409
    assert get('/system/offers/trash?tenant=2')[0]==403
    assert get('/system/offers/trash')[0]==403
    assert get('/system/offers/restore',dict(restore,signature='bad'))[0]==403
finally:
    if hidden:
        restore,_=restore_form();assert get('/system/offers/restore',restore)[0]==200
assert get(detail)[0]==200
assert get('/system/offers/hide',hide)[0]==409
assert 'href="/system/offers/trash?tenant=1"' in get('/system/offers?tenant=1')[2]
env=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(env.replace(b'TENANT_OFFER_TRASH=1',b'TENANT_OFFER_TRASH=0'))
    assert get(trash)[0]==403 and get('/system/offers/hide',hide)[0]==403
    assert 'action="/system/offers/hide"' not in get(detail)[2]
finally:(root/'site/.env').write_bytes(env)
print('Tenant trash HTTP: hide/restore, scoped visibility/search, CSRF/signature/injection, action binding, stale replay, navigation and disabled-mode gate passed.')
