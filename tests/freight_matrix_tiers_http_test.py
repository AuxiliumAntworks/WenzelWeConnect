#!/usr/bin/env python3
"""Run only against the loopback synthetic freight_matrix_tiers_preview.php router."""
import html.parser, http.cookiejar, urllib.request, urllib.parse, urllib.error
BASE = 'http://127.0.0.1:8794'
KEY = 'pdf_freight_matrix_row_spacing_tiers'
class Form(html.parser.HTMLParser):
    def __init__(self, markup):
        super().__init__(); self.values={}; self.active=False; self.textname=None; self.select=None; self.feed(markup)
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='form': self.active=a.get('action')=='/system/settings/design/'
        if not self.active: return
        if tag=='input' and a.get('name') and 'disabled' not in a:
            typ=a.get('type','text')
            if typ in ('file','button','submit') or (typ in ('checkbox','radio') and 'checked' not in a): return
            self.values[a['name']]=a.get('value','')
        if tag=='textarea' and a.get('name'): self.textname=a['name']; self.values[self.textname]=''
        if tag=='select': self.select=a.get('name')
        if tag=='option' and self.select and ('selected' in a or self.select not in self.values): self.values[self.select]=a.get('value','')
    def handle_endtag(self,tag):
        if tag=='form': self.active=False
        if tag=='textarea': self.textname=None
        if tag=='select': self.select=None
    def handle_data(self,data):
        if self.active and self.textname: self.values[self.textname]+=data
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def request(path, values=None):
    data=None if values is None else urllib.parse.urlencode(values).encode()
    try:
        with opener.open(BASE+path,data) as r:return r.status,r.read().decode()
    except urllib.error.HTTPError as r:return r.code,r.read().decode()
status,page=request('/system/settings/design?legacy=1#pdf');assert status==200
original=Form(page).values;assert KEY in original and 'csrf' in original
invalid=original | {KEY:'[{"from_rows":"8","padding_mm":""}]','admin_brand_subtitle':'Synthetischer Eingabeerhalt'}
status,page=request('/system/settings/design/',invalid)
assert status==422 and 'aria-invalid="true"' in page
assert Form(page).values['admin_brand_subtitle']=='Synthetischer Eingabeerhalt'
assert Form(page).values[KEY]==invalid[KEY]
status,page=request('/system/settings/design/');assert Form(page).values[KEY]==original[KEY]
assert Form(page).values['admin_brand_subtitle']==original['admin_brand_subtitle'], 'Invalid request wrote unrelated settings'
valid=Form(page).values | {KEY:'[{"from_rows":"25","padding_mm":"0,20"},{"from_rows":"8","padding_mm":"0,7"}]'}
status,page=request('/system/settings/design/',valid);assert status==200
status,page=request('/system/settings/design/');stored=Form(page).values
assert stored[KEY]=='[{"from_rows":8,"padding_mm":0.7},{"from_rows":25,"padding_mm":0.2}]',stored[KEY]
assert 'Speichern nicht vollständig erfolgreich' not in page
print('PASS: real legacy controller rejects invalid tiers before writes, preserves inputs, saves canonical tiers and reloads.')
