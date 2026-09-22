#!/usr/bin/env python3
import runpy,re,html
from pathlib import Path
s=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get,root=s['get'],s['root'];path='/system/offers/comment-create';detail='/system/offers/show?tenant=1&id=1'
status,_,page,_=get(detail);assert status==200
markup=re.search(r'<form method="post" action="/system/offers/comment-create".*?</form>',page,re.S).group(0)
data={k:html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',markup)}
data['comment_text']='Synthetischer Testkommentar: Größe & <b>Text</b> bleibt Klartext.'
assert get(path,dict(data,_csrf='bad'))[0]==419
assert get(path,dict(data,signature='bad'))[0]==403
assert get(path,dict(data,created_by='999'))[0]==422
assert get(path,dict(data,offer_id='999'))[0]==422
assert get(path,dict(data,comment_text='  '))[0]==422
assert get(path,dict(data,comment_text='x'*10001))[0]==422
assert get(path,dict(data,comment_text='bad\x00'))[0]==422
status,_,page,url=get(path,data);assert status==200 and 'tenant=1' in url,(status,page[:300],url)
escaped=html.escape(data['comment_text'],quote=True);assert escaped in page and '<b>Text</b>' not in page
count=page.count(escaped)
status,_,page,_=get(path,data);assert status==200 and page.count(escaped)==count,'Duplicate submit created comment'
assert get(path,dict(data,comment_text='Changed replay'))[0]==409
env=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(env.replace(b'TENANT_OFFER_COMMENTS=1',b'TENANT_OFFER_COMMENTS=0'))
    assert 'action="/system/offers/comment-create"' not in get(detail)[2]
    assert get(path,data)[0]==403
finally:(root/'site/.env').write_bytes(env)
print('Tenant comments HTTP: create/read, escaped plaintext, replay protection, CSRF, signature, actor/object injection, validation and disabled mode passed.')
