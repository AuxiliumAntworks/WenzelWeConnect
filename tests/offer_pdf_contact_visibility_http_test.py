import urllib.request,urllib.parse,http.cookiejar,re,json,os
base=os.environ.get('WECONNECT_CONTACT_HTTP','http://127.0.0.1:8836')
cookies=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))
def req(path,data=None):
 r=urllib.request.Request(base+path,urllib.parse.urlencode(data).encode() if data is not None else None,headers={'Accept':'application/json'} if data is not None else {})
 try:
  response=opener.open(r);return response.status,response.read().decode()
 except urllib.error.HTTPError as error:return error.code,error.read().decode()
def fields(html,template=12):
 panel=re.search(r'<section id="block-pdf-panel-'+str(template)+'".*?</section>',html,re.S).group()
 return dict(re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',panel))
page='/system/offers/blocks/?edit=3&pdf_template=12';path='/system/settings/blocks/pdf-layout'
assert req(page)[0]==401
req('/fixture-login?actor=1');status,html=req(page);assert status==200
form=fields(html);form['contact_blocks_mode']='show'
assert req(path,dict(form,_csrf='bad'))[0]==419
assert req(path,dict(form,signature='bad'))[0]==422
bad=dict(form);bad.pop('contact_blocks_mode');bad['contact_blocks_mode[]']='hide';assert req(path,bad)[0]==422
assert req(path,dict(form,contact_blocks_mode='invalid'))[0]==422
status,saved=req(path,form);assert status==200,(status,saved);saved=json.loads(saved)
assert 'value="show" selected' in re.search(r'<section id="block-pdf-panel-12".*?</section>',req(page)[1],re.S).group()
assert req(path,dict(form,contact_blocks_mode='hide'))[0]==409
form.update(saved['form']);form['contact_blocks_mode']='hide';assert req(path,form)[0]==200
req('/fixture-login?actor=2');status,html=req(page);assert status==200 and 'Fremde Vorlage' not in html
assert req(path,form)[0]==422
normal=fields(html);normal['contact_blocks_mode']='hide';assert req(path,normal)[0]==200
req('/fixture-login?actor=3');assert req(path,form)[0]==422
req('/fixture-login?actor=1&view=1');assert req(path,form)[0]==403
print('PASS: real controller login, CSRF, signed actor/tenant/template context, save/reload, stale forms, invalid values and role-view restriction.')
