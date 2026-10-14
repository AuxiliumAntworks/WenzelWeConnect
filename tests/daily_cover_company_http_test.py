import urllib.request,urllib.parse,http.cookiejar,re,json
import os
base=os.environ.get('WECONNECT_COVER_HTTP','http://127.0.0.1:8819')
cookies=http.cookiejar.CookieJar();opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))
def req(path,data=None):
 request=urllib.request.Request(base+path,urllib.parse.urlencode(data).encode() if data is not None else None,headers={'Accept':'application/json'} if data is not None else {})
 try:
  r=opener.open(request);return r.status,r.read().decode()
 except urllib.error.HTTPError as e:return e.code,e.read().decode()
def form(html,index=0):
 f=re.findall(r'<form[^>]*data-pdf-template-form.*?</form>',html,re.S)[index]
 return dict(re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',f))
page='/system/offers/blocks/?edit=1&cover=1';path='/system/settings/blocks/pdf-layout'
assert req(page)[0]==401
req('/fixture-login?actor=1');status,html=req(page);assert status==200,(status,html[:1000])
# The default template is ordered first; select the annual form by panel ID.
annual=re.search(r'<section id="block-pdf-panel-12".*?</section>',html,re.S).group()
fields=form(annual);chosen='separate' if 'value="combined" selected' in annual else 'combined';fields['cover_intro_mode']=chosen;fields['cover[layout]']='heading_top';fields['cover[left_mm]']='23';fields['cover[company_line_1]']='Geprüfte Firma & Partner';fields['cover[company_line_2]']='Adresse | Kontakt';fields['cover[company_line_3]']='Register';fields['cover[company_font_size_pt]']='8';fields['cover[company_bottom_mm]']='18'
wrong=dict(fields,_csrf='wrong');assert req(path,wrong)[0]==419
wrong=dict(fields,signature='wrong');assert req(path,wrong)[0]==422
status,after=req(path,fields);assert status==200,(status,after)
result=json.loads(after);assert result['ok'] and result['form']['signature']
status,reloaded=req(page);annual=re.search(r'<section id="block-pdf-panel-12".*?</section>',reloaded,re.S).group();assert ('value="'+chosen+'" selected') in annual;assert 'value="23"' in annual;assert 'Geprüfte Firma &amp; Partner' in annual
status,conflict=req(path,dict(fields,cover_intro_mode='separate'));assert status==409,(status,conflict)
# Save using the refreshed context, without reloading the unsaved base form.
fields.update(result['form']);status,after=req(path,dict(fields,cover_intro_mode='separate'));assert status==200,(status,after)
req('/fixture-login?actor=2');status,html=req(page);assert status==200 and 'Fremde Vorlage' not in html
assert req(path,fields)[0]==422
normal=form(re.search(r'<section id="block-pdf-panel-12".*?</section>',html,re.S).group());normal['cover_intro_mode']='inherit';normal['cover[layout]']='heading_top';assert req(path,normal)[0]==200
req('/fixture-login?actor=3');assert req(path,fields)[0]==422
req('/fixture-login?actor=1&view=1');assert req(path,fields)[0]==403
print('PASS: HTTP login, CSRF, signatures, save/reload and refreshed context, stale revision, actor/tenant scope, blocked account and role-view guard.')
