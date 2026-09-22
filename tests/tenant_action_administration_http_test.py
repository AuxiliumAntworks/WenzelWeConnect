#!/usr/bin/env python3
import runpy,re,html,base64,json
from pathlib import Path
state=runpy.run_path(str(Path(__file__).with_name('tenant_offer_existing_http_test.py')))
get=state['get'];root=state['root']
status,_,page,_=get('/system/settings/tenant-rights?tenant=1');assert status==200 and 'Mandanten &amp; Rechte' in page
role_url=html.unescape(re.search(r'Disponent</td>.*?href="([^"]*/system/tenant-actions\?[^"]+)"',page,re.S).group(1))
def form(url):
    status,_,page,_=get(url);assert status==200,(status,page[:100])
    values={html.unescape(k):html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',page)}
    for name,options in re.findall(r'<select[^>]*name="([^"]+)"[^>]*>(.*?)</select>',page,re.S):
        if name.startswith('decisions['):values[html.unescape(name)]=html.unescape(re.search(r'<option value="([^"]+)" selected',options).group(1))
    return values,page
for url in [role_url,'/system/tenant-actions?tenant=1&type=user&subject=2']:
    f,page=form(url);assert len([k for k in f if k.startswith('decisions[')])==39
    assert 'Wirksame Aktionsrechte' in page
    changed=dict(f);changed['decisions[edit]']='deny' if f['decisions[edit]']!='deny' else 'allow'
    assert get('/system/tenant-actions',dict(changed,_csrf='bad'))[0]==419
    assert get('/system/tenant-actions',dict(changed,signature='bad'))[0]==403
    bad=dict(changed);del bad['decisions[view]'];assert get('/system/tenant-actions',bad)[0]==422
    try:
        assert get('/system/tenant-actions',changed)[0]==200
        assert get('/system/tenant-actions',f)[0]==409
        newer,page=form(url);assert newer['decisions[edit]']==changed['decisions[edit]'] and 'Änderungshistorie' in page
    finally:
        restore,_=form(url)
        for k,v in f.items():
            if k.startswith('decisions['):restore[k]=v
        assert get('/system/tenant-actions',restore)[0]==200
own,page=form('/system/tenant-actions?tenant=1&type=user&subject=1');assert 'Eigene Rechte geschützt' in page
own.update({k:v for k,v in f.items() if k.startswith('decisions[')})
assert get('/system/tenant-actions',own)[0]==403
assert get('/system/settings/tenant-rights?tenant=2')[0]==403
assert get('/system/settings/tenant-rights?tenant=1&user=999999')[0]==403
assert get('/system/tenant-actions?tenant=1&type=role&subject=999999')[0]==403
assert 'Mandantenrechte verwalten' in get('/system/users/edit?id=2')[2]
assert 'Mandanten &amp; Rechte' in get('/system/settings/tenant-rights?user=2')[2]
original=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(original.replace(b'TENANT_PERMISSION_UI=1',b'TENANT_PERMISSION_UI=0'))
    assert get('/system/settings/tenant-rights')[0]==404 and get(role_url)[0]==404
finally:(root/'site/.env').write_bytes(original)
print('PASS: central administration, user entry, 39 effective role/user actions, save/restore, CSRF/signature, invalid matrix, stale version, self-protection, foreign targets and feature-off')
