"""HTTP checks against the dedicated synthetic fixture, never a production URL."""
import http.cookiejar,json,re,socket,subprocess,time,urllib.request,urllib.parse,urllib.error
from pathlib import Path
root=Path(__file__).resolve().parents[1]
with socket.socket() as s:
 s.bind(('127.0.0.1',0));port=s.getsockname()[1]
base=f'http://127.0.0.1:{port}'
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','tests/support/customer_portal_router.php'],cwd=root,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
try:
 client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
 def request(path,form=None):
  data=urllib.parse.urlencode(form).encode() if form is not None else None
  try:r=client.open(base+path,data,timeout=5)
  except urllib.error.HTTPError as e:r=e
  return r.status,r.headers,r.read()
 for attempt in range(50):
  try:status,headers,body=request('/portal');break
  except urllib.error.URLError:time.sleep(.05)
 assert status==200 and b'/asset/portal-logo' in body and b'<footer' in body
 assert 'no-store' in headers['Cache-Control'] and headers['Referrer-Policy']=='no-referrer'
 status,headers,body=request('/portal/tender?link=1')
 csrf=re.search(rb'data-csrf="([^"]+)"',body).group(1).decode()
 assert request('/portal/tender/access',{'link':1,'token':'a'*64})[0]==419
 form={'link':1,'token':'','_csrf':csrf}
 assert request('/portal/tender/access',form)[0]==404
 form['token']='a'*64
 status,_,body=request('/tender/package-access',form);data=json.loads(body)
 assert status==200 and data['ok'] and data['download_url']=='/portal/tender/download?link=1'
 form['token']=''
 assert json.loads(request('/portal/tender/access',form)[2])['ok']
 for path in ['/tender/package-download?link=1','/portal/tender/download?link=1']:
  status,headers,body=request(path);assert status==200 and headers['Content-Type']=='application/zip' and body==b'PK synthetic customer portal fixture'
 for link in [2,3,999]:
  assert request('/portal/tender/access',{'link':link,'token':'a'*64,'_csrf':csrf})[0]==404
  status,_,body=request('/portal/tender/download?link='+str(link))
  assert status==404 and b'/asset/portal-logo' in body and b'<footer' in body and not body.startswith(b'PK')
 for path in ['/tender/package?link=1','/portal/tender?link=1','/portal/tender?link=bad']:
  status,_,body=request(path);assert b'/asset/portal-logo' in body and b'<footer' in body and b'a'*64 not in body
 print('Portal HTTP: entry, shared branding, headers, CSRF rejection, old/new URLs, session reload, exact download, expiration, revocation and unknown resources passed.')
finally:
 server.terminate();server.wait(timeout=5)
