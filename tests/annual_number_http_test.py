#!/usr/bin/env python3
"""Run only against tests/support/annual_number_preview.php on loopback."""
import http.cookiejar, urllib.request, urllib.parse, urllib.error
from html.parser import HTMLParser
BASE='http://127.0.0.1:8937/system/settings/offer-numbering'
class Fields(HTMLParser):
    def __init__(self): super().__init__(); self.values={}; self.select=None
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='input' and a.get('name'): self.values[a['name']]=a.get('value','')
        if tag=='select': self.select=a.get('name')
        if tag=='option' and self.select and ('selected' in a or self.select not in self.values): self.values[self.select]=a.get('value','')
    def handle_endtag(self,tag):
        if tag=='select': self.select=None
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def get(tenant=1):
    r=opener.open(BASE+'?tenant='+str(tenant)); s=r.read().decode(); p=Fields();p.feed(s);return p.values,s

def post(values,tenant=1):
    try:
        r=opener.open(BASE+'?tenant='+str(tenant),urllib.parse.urlencode(values).encode());return r.status,r.read().decode()
    except urllib.error.HTTPError as e:return e.code,e.read().decode()
a,_=get();b,_=get();a['default_validity_days']='21'
code,text=post(a);assert code==200 and 'Einstellungen gespeichert' in text,(code,text)
b['default_validity_days']='22';assert post(b)[0]==409
c,_=get();assert c['default_validity_days']=='21';assert post(c,2)[0]==409
bad=c.copy();bad['_csrf']='invalid';assert post(bad)[0]==419
bad=c.copy();bad.pop('context');assert post(bad)[0]==409
bad=c.copy();bad['default_currency']='EU1';assert post(bad)[0]==422
bad=c.copy();bad['settings_action']='save_companies';assert post(bad)[0]==409
c['default_validity_days']='14';assert post(c)[0]==200
_,text=get(2);assert 'WEL26-' not in text and 'Anbietende Unternehmen' not in text
print('PASS: real controller/view save+reload, stale forms, cross-tenant signature, CSRF, legacy company POST rejection and validation.')
