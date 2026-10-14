import urllib.request,urllib.parse,urllib.error,http.cookiejar,re,json
base='http://127.0.0.1:8846'
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def req(path,data=None):
 q=urllib.request.Request(base+path,urllib.parse.urlencode(data).encode() if data is not None else None,headers={'Accept':'application/json'} if data is not None else {})
 try:
  r=opener.open(q);return r.status,r.read().decode()
 except urllib.error.HTTPError as e:return e.code,e.read().decode()
def fields(html):
 panel=re.search(r'<section id="block-pdf-panel-12".*?</section>',html,re.S).group()
 return dict(re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',panel))
page='/system/offers/blocks/?edit=3&pdf_template=12';path='/system/settings/blocks/pdf-layout'
assert req(page)[0]==401
req('/fixture-login?actor=1');status,html=req(page);assert status==200
f=fields(html);f['company_section_enabled']='1'
assert req(path,dict(f,_csrf='wrong'))[0]==419
assert req(path,dict(f,signature='wrong'))[0]==422
assert req(path,dict(f,company_section_enabled='bad'))[0]==422
status,data=req(path,f);assert status==200,(status,data)
result=json.loads(data);f.update(result['form']);f['company_section_enabled']='0'
status,data=req(path,f);assert status==200,(status,data)
assert req(path,dict(f,company_section_enabled='1'))[0]==409
req('/fixture-login?actor=2');status,html=req(page);assert status==200 and 'Fremde Vorlage' not in html
assert req(path,f)[0]==422
normal=fields(html);normal['company_section_enabled']='0';assert req(path,normal)[0]==200
req('/fixture-login?actor=3');assert req(path,f)[0]==422
req('/fixture-login?actor=1&view=1');assert req(path,f)[0]==403
print('PASS: company HTTP login, CSRF, signatures, input validation, save/reload, stale revision, actor scope, blocked account and role-view guard.')
