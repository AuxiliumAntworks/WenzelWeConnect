#!/usr/bin/env python3
import runpy,re,html
from pathlib import Path
s=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get,root=s['get'],s['root'];path='/system/settings/tenant-memberships'
def form(user=2,tenant=1):
    status,_,page,_=get(f'{path}?tenant={tenant}&user={user}')
    assert status==200,(status,page[:200])
    markup=re.search(r'<form method="post" action="/system/settings/tenant-memberships".*?</form>',page,re.S).group(0)
    values={k:html.unescape(v) for k,v in re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"',markup)}
    values['status']=re.search(r'name="status" value="([^"]+)" checked',markup).group(1)
    for i,role in enumerate(re.findall(r'name="roles\[\]" value="(\d+)" checked',markup)):values[f'roles[{i}]']=role
    return values,page
original,page=form()
assert 'Persönliche Rechteausnahmen' in page
assert get(path,dict(original,_csrf='bad'))[0]==419
assert get(path,dict(original,signature='bad'))[0]==403
assert get(path,dict(original,access_enabled='1'))[0]==422
own,_=form(1);assert get(path,own)[0]==403
try:
    changed=dict(original,status='disabled' if original['status']=='active' else 'active')
    assert get(path,changed)[0]==200
    assert get(path,original)[0]==409
    fresh,_=form();assert fresh['status']==changed['status']
finally:
    fresh,_=form();restored={k:v for k,v in original.items() if k not in ['context','signature','_csrf']};restored.update({k:fresh[k] for k in ['context','signature','_csrf']})
    assert get(path,restored)[0]==200
assert get(path+'?tenant=99999&user=2')[0]==403
assert get(path+'?tenant=1&user=99999')[0]==403
assert get(path+'?tenant=invalid')[0]==422
assert 'Benutzerzuordnung' in get('/system/settings/tenants')[2]
assert 'Mandantenzuordnung' in get('/system/users/edit?id=2')[2]
env=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(env.replace(b'TENANT_PERMISSION_UI=1',b'TENANT_PERMISSION_UI=0'))
    assert get(path)[0]==404
finally:(root/'site/.env').write_bytes(env)
print('Membership HTTP: save/restore, CSRF, signature, injection, self-protection, stale form, links and feature gate passed.')
