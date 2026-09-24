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

from html.parser import HTMLParser
class Form(HTMLParser):
    def __init__(self):
        super().__init__();self.values={};self.textarea=None;self.select=None;self.form=False
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='form':self.form='tenant-company-contact' in a.get('action','')
        if not self.form:return
        name=a.get('name')
        if tag=='input' and name:self.values[name]=a.get('value','')
        if tag=='textarea' and name:self.textarea=name;self.values[name]=''
        if tag=='select' and name:self.select=name;self.values[name]=''
        if tag=='option' and self.select and 'selected' in a:self.values[self.select]=a.get('value','')
    def handle_endtag(self,tag):
        if tag=='form':self.form=False
        if tag=='textarea':self.textarea=None
        if tag=='select':self.select=None
    def handle_data(self,data):
        if self.textarea:self.values[self.textarea]+=data

def form(tenant):
    status,headers,page,_=get('/system/settings/tenant-company-contact?tenant='+str(tenant))
    assert status==200,(status,page[:160])
    parser=Form();parser.feed(page)
    assert parser.values.get('context') and parser.values.get('signature')
    return parser.values,page
path='/system/settings/tenant-company-contact?tenant=1'
original,page=form(1)
assert 'Mandantenpflege' in page and 'data-country-select="1"' in page
assert get(path,dict(original,_csrf='bad'))[0]==419
assert get(path,dict(original,signature='bad'))[0]==403
assert get('/system/settings/tenant-company-contact?tenant=2',original)[0]==403
assert get(path,dict(original,**{'company_signature[999999][uid]':'foreign'}))[0]==403
assert get('/system/settings/company-contact',original)[0]==409
assert get('/system/settings/company-contact')[3].endswith('/system/settings/tenant-company-contact')
assert get(path,original)[0]==200
fresh,_=form(1)
assert {k:v for k,v in fresh.items() if k not in ['context','signature','_csrf']}=={k:v for k,v in original.items() if k not in ['context','signature','_csrf']},'Round trip changed company values'
assert get(path,original)[0]==409
assert '/system/settings/tenant-company-contact?tenant=1' in get('/system/settings/tenants?id=1')[2]
assert 'href="/system/settings/company-contact"' not in get('/system/settings/offers')[2]
print('Local tenant company HTTP: navigation, signed tenant, CSRF, foreign company, old route, unchanged save and conflict passed.')
