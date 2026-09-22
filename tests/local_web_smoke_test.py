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
tenant_reads=b'TENANT_OFFER_READS=1' in (root/'site/.env').read_bytes().splitlines()
results=[]
for path in ['/system/','/system/customers','/system/offers','/system/leads','/system/tenders']:
    if path=='/system/offers' and tenant_reads:path+='?tenant=1'
    status,headers,page,url=get(path)
    (root/'logs'/('smoke-'+path.strip('/').replace('/','-')+'.html')).write_text(page)
    assert status==200 and '/system/login' not in url, (path,status)
    assert 'LOKALER TEST' in page, path
    assert not re.search(r'(Fatal error|Uncaught PDOException|Technischer Fehler)',page),path
    results.append({'path':path,'status':status,'final_path':urllib.parse.urlsplit(url).path,'title':re.search(r'<title>(.*?)</title>',page,re.S).group(1)})
for path,headers,expected in [('/.env',{},404),('/storage/../../site/.env',{},404),('/cron/newsletters/process',{},503),('/system/login/microsoft/start',{},503),('/system/',{'Host':'foreign.invalid'},403),('/system/',{'Origin':'https://foreign.invalid'},403),('/system/',{'Origin':'null'},403),('/system/',{'Sec-Fetch-Site':'cross-site','Sec-Fetch-Mode':'no-cors'},403)]:
    status,_,_,_=get(path,headers=headers)
    assert status==expected,(path,status,expected)
results.append({'boundaries':'private files, jobs, OAuth, foreign Host and Origin denied'})
if tenant_reads:
    status,_,page,_=get('/system/offers/show?tenant=1&id=1')
    assert status==200 and 'Angebotsgrunddaten' in page
    results.append({'read':'Scoped offer detail; legacy write regression runs with TENANT_OFFER_READS=0'})
else:
    status,_,page,_=get('/system/offers/show?id=1')
    assert status==200
    csrf=re.search(r'name="_csrf"[^>]*value="([^"]+)"',page).group(1)
    multiple_orders = 'name="order_action"' in page
    order_fields = {'order_action':'add','order_system':'shippingnet','order_number':'LOCAL-SMOKE-001'} if multiple_orders else {'shippingnet_order_number':'LOCAL-SMOKE-001'}
    status,_,page,url=get('/system/offers/operational-data',dict(order_fields, _csrf=csrf, offer_id=1))
    assert status==200 and 'LOCAL-SMOKE-001' in page, 'Operational form round trip failed'
    results.append({'write':'Synthetic offer Shipping.net number saved through real HTTP controller'})
    invalid_fields = dict(order_fields)
    invalid_fields['order_number' if multiple_orders else 'shippingnet_order_number'] = 'LOCAL-CSRF-MUST-NOT-SAVE'
    get('/system/offers/operational-data',dict(invalid_fields, _csrf='invalid-token', offer_id=1))
    status,_,page,_=get('/system/offers/show?id=1')
    assert status==200 and 'LOCAL-SMOKE-001' in page and 'LOCAL-CSRF-MUST-NOT-SAVE' not in page
    results.append({'csrf':'Invalid token did not change the synthetic offer'})
print(json.dumps({'status':'passed','checks':results},ensure_ascii=False,indent=2))
