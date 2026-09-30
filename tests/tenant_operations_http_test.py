#!/usr/bin/env python3
import re,html,os,http.cookiejar,urllib.error,urllib.parse,urllib.request
from pathlib import Path
root=Path('/private/tmp')/f'weconnect-web-{os.getuid()}';assert root.is_dir() and not root.is_symlink() and root.stat().st_uid==os.getuid();assert (root/'instance-marker').read_text().strip()=='weconnect-local-web-synthetic-only-v1'
base='http://127.0.0.1:8088';jar=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
def get(path,data=None):
    req=urllib.request.Request(base+path,data=urllib.parse.urlencode(data).encode() if data is not None else None)
    try:
        with opener.open(req,timeout=30) as r:return r.status,dict(r.headers),r.read().decode('utf-8','replace'),r.url
    except urllib.error.HTTPError as r:return r.code,dict(r.headers),r.read().decode('utf-8','replace'),r.url
status,_,login,_=get('/system/login/');assert status==200
csrf=re.search(r'name="_csrf"[^>]*value="([^"]+)"',login).group(1);password=re.search(r'^Passwort: (.+)$',(root/'ACCESS.txt').read_text(),re.M).group(1)
status,_,_,url=get('/system/login/',{'_csrf':csrf,'login':'local-admin','password':password});assert status==200 and '/system/login' not in url
path='/system/settings/tenant-operations'
def inputs(markup):
    data={html.unescape(k):html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',markup) if k not in ['clear_password','clear_m365_client_secret']}
    for name,options in re.findall(r'<select[^>]*name="([^"]+)"[^>]*>(.*?)</select>',markup,re.S):data[html.unescape(name)]=html.unescape(re.search(r'<option value="([^"]+)" selected',options).group(1))
    return data
def form(tenant,area):
    status,_,page,_=get(path+f'?tenant={tenant}&area={area}');assert status==200,(status,page[:200])
    return inputs(re.search(r'<form[^>]*data-design-dirty[^>]*>(.*?)</form>',page,re.S).group(1)),page
def preview(data):
    status,_,page,url=get(path,data);assert status==200,(status,page[:200]);assert 'Änderungen prüfen' in page
    forms=re.findall(r'<form.*?</form>',page,re.S)
    return inputs(next(f for f in forms if 'value="save"' in f)),url,page
for area,key,new in [('mail','values[from_name]','Lokaler <Mandant>'),('numbering','values[offers][prefix]','HTTPTEST-AN')]:
    original,page=form(2,area)
    assert 'Primärer Mandant: Wenzel' in page
    assert get(path,dict(original,_csrf='bad'))[0]==419
    assert get(path,dict(original,signature='bad'))[0]==403
    try:
        changed=dict(original);changed[key]=new
        save,url,page=preview(changed)
        assert form(2,area)[0][key]==original[key],'Preview wrote settings'
        assert get(path+'?'+url.split('?',1)[1].replace('tenant=2','tenant=1'))[0]==403
        assert get(path,save)[0]==200
        assert get(path,save)[0] in [403,409]
        assert form(2,area)[0][key]==new
    finally:
        fresh,_=form(2,area);fresh[key]=original[key];save,_,_=preview(fresh);assert get(path,save)[0]==200
mail,page=form(2,'mail');copy={k:mail[k] for k in ['_csrf','context','signature']};copy['operation']='copy'
assert 'Microsoft 365 verbinden' in page and 'tenant-operations/oauth/callback' in page and 'Neues Microsoft Client Secret' in page
_,_,page=preview(copy);assert 'Zugangsdaten und OAuth-Verbindungen werden nicht übernommen' in page
assert 'wird entfernt' in page
numbers,_=form(2,'numbering');bad=dict(numbers);bad['values[offers][next_value]']='1';assert get(path,bad)[0]==422
assert get(path+'?tenant=99999&area=mail')[0]==403
assert get(path+'?tenant=1&area=unknown')[0]==422
original_env=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(original_env.replace(b'TENANT_OPERATION_UI=1',b'TENANT_OPERATION_UI=0'))
    assert get(path)[0]==404
finally:(root/'site/.env').write_bytes(original_env)
print('Tenant operations HTTP: fields, preview/save/restore, primary copy preview, cross-tenant context, counter injection, CSRF and feature gate passed.')
