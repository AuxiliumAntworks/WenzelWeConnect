#!/usr/bin/env python3
"""Exercises the guarded synthetic local web instance; restores edited master data."""
import runpy, re, html
from pathlib import Path
state=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get=state['get']; root=state['root']
path='/admin/settings/tenants'
def form(url):
    status,headers,page,_=get(url)
    assert status==200 and headers.get('Cache-Control')=='no-store',(status,page[:100])
    markup=re.search(r'<form[^>]*action="/admin/settings/tenants"[^>]*>(.*?)</form>',page,re.S).group(1)
    values={html.unescape(k):html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',markup)}
    return values,page
f,page=form(path+'?id=1')
assert all(x in page for x in ['Mandantenpflege','globalmind','wecombi','Deaktiviert','Mandantenname','Änderungshistorie'])
assert get(path,dict(f,_csrf='bad'))[0]==419
assert get(path,dict(f,signature='bad'))[0]==403
assert get(path,dict(f,access_enabled='1'))[0]==422
assert get(path,dict(f,code='changed'))[0]==422
assert get(path,dict(f,name=''))[0]==422
assert get(path+'?id=999999')[0]==403
assert get(path+'?id=-1')[0]==422
try:
    assert get(path,dict(f,name='Wenzel <script>alert(1)</script>'))[0]==200
    assert get(path,f)[0]==409
    fresh,page=form(path+'?id=1')
    assert '&lt;script&gt;alert(1)&lt;/script&gt;' in page
    assert '<script>alert(1)</script>' not in page
    assert fresh['name']=='Wenzel <script>alert(1)</script>'
finally:
    fresh,_=form(path+'?id=1')
    assert get(path,dict(fresh,name=f['name']))[0]==200
new,page=form(path)
assert new['name']=='' and new['code']==''
assert get(path,dict(new,name='Duplicate',code='wenzel'))[0]==422
assert 'Mandantenpflege' in get('/admin/settings/tenant-rights')[2]
original=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(original.replace(b'TENANT_PERMISSION_UI=1',b'TENANT_PERMISSION_UI=0'))
    assert get(path)[0]==404
    assert get(path,f)[0]==404
finally:
    (root/'site/.env').write_bytes(original)
print('Tenant registry HTTP: display, edit/restore, CSRF, signed context, immutable code, conflict, escaping, duplicate and feature gate passed.')
