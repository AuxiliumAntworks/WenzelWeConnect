"""Run against the isolated cover_position_http_router.php fixture only."""
import os,re,json,html,urllib.request,urllib.parse,urllib.error,http.cookiejar
base=os.environ.get('WECONNECT_VALIDITY_HTTP','http://127.0.0.1:8827')
assert base.startswith('http://127.0.0.1:')
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def req(path,data=None):
 request=urllib.request.Request(base+path,urllib.parse.urlencode(data).encode() if data is not None else None,headers={'Accept':'application/json'} if data is not None else {})
 try:
  with opener.open(request) as r:return r.status,r.read().decode()
 except urllib.error.HTTPError as e:return e.code,e.read().decode()
def form(page,id):
 section=re.search(r'<section id="block-pdf-panel-'+str(id)+r'".*?</section>',page,re.S).group()
 f=re.search(r'<form[^>]*data-pdf-template-form.*?</form>',section,re.S).group()
 fields={k:html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',f)}
 for name,options in re.findall(r'<select[^>]*name="([^"]+)"[^>]*>(.*?)</select>',f,re.S):
  opts=re.findall(r'<option value="([^"]*)"([^>]*)>',options)
  fields[name]=next((v for v,attrs in opts if 'selected' in attrs),opts[0][0])
 return fields,section
page='/system/offers/blocks/?edit=1&cover=1&pdf_template=12';save='/system/settings/blocks/pdf-layout'
assert req(page)[0]==401
req('/fixture-login?actor=1');status,body=req(page);assert status==200
fields,section=form(body,12);assert fields['cover[validity_display]']=='range'
_,annual=form(body,11);assert 'cover[validity_display]' not in annual
assert req(save,dict(fields,_csrf='invalid'))[0]==419
assert req(save,dict(fields,signature='invalid'))[0]==422
assert req(save,dict(fields,**{'cover[validity_display]':'bogus'}))[0]==422
fields['cover[validity_display]']='legacy';status,result=req(save,fields);assert status==200,(status,result)
fresh,section=form(req(page)[1],12);assert fresh['cover[validity_display]']=='legacy'
assert req(save,dict(fields,**{'cover[validity_display]':'range'}))[0]==409
fresh['cover[validity_display]']='range';assert req(save,fresh)[0]==200
assert form(req(page)[1],12)[0]['cover[validity_display]']=='range'
req('/fixture-login?actor=2');normal,_=form(req(page)[1],12);assert req(save,normal)[0]==200
req('/fixture-login?actor=3');assert req(save,normal)[0]==422
req('/fixture-login?actor=1&view=1');assert req(save,fields)[0]==403
print('PASS: HTTP daily-only field, CSRF/signature, validation, saving both presentations, reload, conflict and role-view protection.')
