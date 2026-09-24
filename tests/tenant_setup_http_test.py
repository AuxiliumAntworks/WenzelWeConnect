#!/usr/bin/env python3
"""Local-only authenticated smoke and boundary checks; never reads production .env."""
import http.cookiejar, json, os, re, urllib.error, urllib.parse, urllib.request
from pathlib import Path
root = Path('/private/tmp') / f'weconnect-web-{os.getuid()}'
assert root.is_dir() and not root.is_symlink() and root.stat().st_uid == os.getuid()
assert (root/'instance-marker').read_text().strip() == 'weconnect-local-web-synthetic-only-v1'
base = 'http://127.0.0.1:8088'
class LocalRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        assert urllib.parse.urlsplit(newurl).netloc == '127.0.0.1:8088', 'External redirect'
        return super().redirect_request(req, fp, code, msg, headers, newurl)
jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(LocalRedirect(),urllib.request.HTTPCookieProcessor(jar))
def get(path, data=None, headers=None):
    req = urllib.request.Request(base+path, data=urllib.parse.urlencode(data).encode() if data is not None else None,headers=headers or {})
    try:
        with opener.open(req,timeout=30) as r: return r.status, dict(r.headers), r.read().decode('utf-8','replace'),r.url
    except urllib.error.HTTPError as r: return r.code,dict(r.headers),r.read().decode('utf-8','replace'),r.url
status, headers, page, _ = get('/system/login/')
assert headers.get('Referrer-Policy')=='same-origin'
assert status==200 and headers.get('X-WeConnect-Environment')=='local-synthetic'
assert "connect-src 'self'" in headers['Content-Security-Policy'] and "form-action 'self'" in headers['Content-Security-Policy']
csrf=re.search(r'name="_csrf"[^>]*value="([^"]+)"',page).group(1)
password=re.search(r'^Passwort: (.+)$',(root/'ACCESS.txt').read_text(),re.M).group(1)
status,_,page,url=get('/system/login/',{'_csrf':csrf,'login':'local-admin','password':password})
assert status==200 and '/system/login' not in url, f'Login failed ({status})'

import html

def form(path):
    status,headers,page,_=get(path)
    assert status==200 and headers.get('Cache-Control')=='no-store',(path,status)
    markup=re.search(r'<form[^>]*method="post"[^>]*>(.*?)</form>',page,re.S).group(1)
    values={html.unescape(k):html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',markup)}
    return values,page

base_fields,base_page=form('/system/settings/customer-defaults?tenant=0')
assert 'Grundwert' in base_page and 'name="value_source"' not in base_page
own_fields,own_page=form('/system/settings/customer-defaults?tenant=1')
assert 'Grundwert verwenden' in own_page and 'Eigene Werte' in own_page
assert get('/system/settings/customer-defaults?tenant=0',dict(base_fields,_csrf='bad'))[0]==419
assert get('/system/settings/customer-defaults?tenant=0',dict(base_fields,signature='bad'))[0]==403
assert get('/system/settings/customer-defaults?tenant=1',base_fields)[0]==409
new_fields,new_page=form('/system/settings/tenants')
assert 'Wenzel – Grundkonfiguration' in new_page and 'Basiswerte verwenden' in new_page
new_fields.update(name='Must not be created',code='invalid-template-test',entry_domain='',template='999999')
assert get('/system/settings/tenants',new_fields)[0]==403
_,existing_page=form('/system/settings/tenants?id=1')
assert 'name="template"' not in existing_page
print('Local setup HTTP: base and tenant pages, template choice, CSRF, signature, cross-tenant form and invalid template passed.')
