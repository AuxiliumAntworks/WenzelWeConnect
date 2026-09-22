#!/usr/bin/env python3
"""Read-only URL migration checks against the local synthetic instance."""
import http.client, html, http.cookiejar, os, re, urllib.request, urllib.parse
from pathlib import Path
runtime=Path('/private/tmp')/f'weconnect-web-{os.getuid()}'
assert (runtime/'instance-marker').read_text().strip()=='weconnect-local-web-synthetic-only-v1'
base='http://127.0.0.1:8088'
for method in ['GET','HEAD','POST']:
    conn=http.client.HTTPConnection('127.0.0.1',8088,timeout=20)
    conn.request(method,'/admin/offers/?scope=mine&tenant=1&probe=a%2Bb',body='probe=keep%26body' if method=='POST' else None,headers={'Content-Type':'application/x-www-form-urlencoded'})
    response=conn.getresponse()
    assert response.status==307,(method,response.status)
    assert response.getheader('Location')=='/system/offers/?scope=mine&tenant=1&probe=a%2Bb'
    assert response.getheader('Cache-Control')=='no-store'
    response.read();conn.close()
jar=http.cookiejar.CookieJar()
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
with opener.open(base+'/admin/login/index.php') as response:
    page=response.read().decode()
    assert response.status==200 and response.url==base+'/system/login/'
    assert response.headers['X-WeConnect-Environment']=='local-synthetic'
csrf=html.unescape(re.search(r'name="_csrf"[^>]*value="([^"]+)"',page).group(1))
password=re.search(r'^Passwort: (.+)$',(runtime/'ACCESS.txt').read_text(),re.M).group(1)
with opener.open(base+'/system/login/',urllib.parse.urlencode({'_csrf':csrf,'login':'local-admin','password':password}).encode()) as response:
    response.read();assert response.status==200 and '/system/login' not in response.url
for path in ['/system/offers/?scope=mine&tenant=1','/admin/offers/?scope=mine&tenant=1','/system/customers','/system/leads','/system/tenders']:
    with opener.open(base+path) as response:
        page=response.read().decode()
        assert response.status==200 and '/system/' in response.url,(path,response.status,response.url)
        assert not re.search(r'(?:href|action)=["\']/admin(?:/|[?"\'])',page),path
        assert not re.search(r'Fatal error|Uncaught PDOException|Technischer Fehler',page),path
print('HTTP: GET/HEAD/POST legacy redirects, exact query preservation, login and five protected list requests passed.')
