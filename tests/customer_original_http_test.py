"""HTTP regression against the explicitly local synthetic preview only."""
import http.cookiejar, urllib.request, urllib.parse, urllib.error, secrets
from html.parser import HTMLParser
BASE='http://127.0.0.1:18779'
class Forms(HTMLParser):
    def __init__(self, html):
        super().__init__(); self.forms=[]; self.current=None; self.feed(html)
    def handle_starttag(self, tag, attrs):
        a=dict(attrs)
        if tag=='form': self.current={'action':a.get('action',''),'fields':{},'checks':[]};self.forms.append(self.current)
        if tag=='input' and self.current is not None and 'name' in a:
            if a.get('type')=='checkbox': self.current['checks'].append((a['name'],a.get('value','')))
            elif a.get('type')!='file': self.current['fields'][a['name']]=a.get('value','')
    def handle_endtag(self, tag):
        if tag=='form': self.current=None
jar=http.cookiejar.CookieJar(); client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
def get(path):
    with client.open(BASE+path) as r:return r.read().decode()
def post(form, changes=None, file=None):
    fields=dict(form['fields']);fields.update(changes or {})
    if file:
        boundary='weconnect-synthetic-boundary';parts=[]
        for k,v in fields.items():parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
        name,content=file;parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="original_files[]"; filename="{name}"\r\nContent-Type: text/plain\r\n\r\n'.encode()+content+b'\r\n');parts.append(f'--{boundary}--\r\n'.encode());body=b''.join(parts);ctype='multipart/form-data; boundary='+boundary
    else:body=urllib.parse.urlencode(fields,doseq=True).encode();ctype='application/x-www-form-urlencoded'
    req=urllib.request.Request(BASE+form['action'],data=body,headers={'Content-Type':ctype})
    try:
        with client.open(req) as r:return r.status,r.read().decode()
    except urllib.error.HTTPError as e:return e.code,e.read().decode()
def find(html, action):return next(f for f in Forms(html).forms if action in f['action'])
year=4000+secrets.randbelow(5000)
customer='/system/customers/show?id=1&tenant=1'
html=get(customer);upload=find(html,'/upload')
status,html=post(upload,{'years':f'2027,{year}'},('HTTP_Original.txt',b'Synthetic HTTP original content'))
assert status==200 and 'Originaldokumente beim Kunden gespeichert.' in html and 'HTTP_Original.txt' in html
html=get(customer);forms=Forms(html).forms;year_form=next(f for f in forms if '/years' in f['action'] and f['fields'].get('years')==f'2027, {year}')
status,html=post(year_form,{'years':f'2027,{year},{year+1}'});assert status==200 and 'Verwendungsjahre gespeichert.' in html
assert f'2027, {year}, {year+1}' in get(customer)
status,html=post(year_form,{'years':'2028'});assert status==200 and ('inzwischen geändert' in html or 'bereits anders verwendet' in html) and 'value="2028"' in html
status,html=post(find(get(customer),'/years'),{'years':'2027-2028'});assert status==200 and 'vier Ziffern' in html and 'value="2027-2028"' in html
upload=find(get(customer),'/upload');status,html=post(upload,{'_csrf':'invalid','years':'2027'},('reject.txt',b'No CSRF'));assert status==403
status,html=post(upload,{'years':'2027'},('reject.html',b'<!doctype html><html><script>alert(1)</script></html>'));assert status==200 and 'Dateityp ist nicht zugelassen' in html
html=get('/system/tenders/show?id=1&tenant=1&step=2');assert 'Jahr wählen' in html and not any('/customer-originals?' in f['action'] for f in Forms(html).forms)
html=get(f'/system/tenders/show?id=1&tenant=1&step=2&usage_year={year+1}');select=find(html,'/customer-originals?');assert len(select['checks'])==1
status,html=post(select,{'originals[]':[v for _,v in select['checks']]});assert status==200 and 'Originaldokument(e) aus der Kundenakte übernommen' in html and 'HTTP_Original.txt' in html
status,html=post(select,{'originals[]':[v for _,v in select['checks']]});assert status==200
status,html=post(select,{'originals[]':[select['checks'][0][1]+'0']});assert status==403
# A signed form cannot survive a changed workspace, or a read-only actor view.
form=find(get(customer),'/years');get(customer+'&test_revision=2');status,html=post(form,{'years':'2033'});assert status==409
html=get(customer+'&test_readonly=1');assert '/tender-originals/upload?' not in html and '/tender-originals/years?' not in html
html=get('/system/customers/show?id=2&tenant=1&test_readonly=0');assert 'Noch keine Originaldokumente beim Kunden gespeichert' in html
html=get(customer+'&test_view_as=1');assert '/tender-originals/upload?' not in html
get(customer+'&test_view_as=0&test_revision=1')
print('PASS: actual HTTP upload, save/reload, late years, conflict recovery, invalid years/MIME/CSRF, explicit year/filter, selection/replay/tamper, workspace switch, read-only/empty/view-as')
