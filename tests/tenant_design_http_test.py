#!/usr/bin/env python3
import runpy,re,html
from pathlib import Path
s=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get=s['get'];root=s['root'];path='/system/settings/tenant-design'
def inputs(markup):
    values={html.unescape(k):html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',markup) if k not in ['own[]','groups[]','remove_logo']}
    for name,options in re.findall(r'<select[^>]*name="([^"]+)"[^>]*>(.*?)</select>',markup,re.S):
        values[html.unescape(name)]=html.unescape(re.search(r'<option value="([^"]+)" selected',options).group(1))
    return values

def form(scope):
    status,_,page,_=get(path+f'?scope={scope}');assert status==200,(status,page[:200])
    markup=re.search(r'<form[^>]*data-design-dirty[^>]*>(.*?)</form>',page,re.S).group(1)
    return inputs(markup),page

def preview(data):
    status,_,page,url=get(path,data);assert status==200,(status,page[:200]);assert 'Änderungen prüfen' in page
    form=re.search(r'<form[^>]*>[^<]*(?:(?!</form>).)*?name="operation" value="save".*?</form>',page,re.S).group(0)
    return inputs(form),url,page

f,page=form(2)
assert all(x in page for x in ['Grundwert','Wenzel','GlobalMind','WeCombi','Design übernehmen','Eigene Werte'])
assert 'name="groups[]" value="logo" checked' not in page
assert get(path,dict(f,_csrf='bad'))[0]==419
assert get(path,dict(f,signature='bad'))[0]==403
assert get(path+'?scope=99999')[0]==403
original=dict(f)
original_own=re.findall(r'<input[^>]*name="own\[\]"[^>]*value="([^"]+)"[^>]*checked',page)
try:
    changed=dict(f);changed['values[color_primary]']='#113355';changed['own[]']='color_primary'
    save,url,page=preview(changed)
    assert '#113355' in page
    assert form(2)[0]['values[color_primary]']==f['values[color_primary]'],'Preview saved prematurely'
    query=url.split('?',1)[1]
    status,_,patterns,_=get(path+'?'+query+'&mode=patterns');assert status==200 and '#113355' in patterns
    assert get(path+'?'+query+'&mode=pdf')[0]==200
    assert get(path+'?'+query+'&mode=css')[0]==200
    assert get(path+'?'+query.replace('scope=2','scope=1'))[0]==403
    assert get(path,save)[0]==200
    assert get(path,save)[0] in [403,409]
    assert form(2)[0]['values[color_primary]']=='#113355'
    fresh,page=form(2)
    copy={k:fresh[k] for k in ['_csrf','context','signature']};copy.update(operation='copy',source='1',**{'groups[]':'colors'})
    save,url,page=preview(copy);assert 'Kopie von Designprofil #1' in page
    assert get(path,save)[0]==200
    current,page=form(2)
    restore_forms=[m for m in re.findall(r'<form.*?</form>',page,re.S) if 'value="restore"' in m]
    restore=inputs(restore_forms[0]);_,_,restored=preview(restore);assert 'Wiederhergestellt aus Stand' in restored
finally:
    fresh,page=form(2)
    restore=dict(fresh)
    for key,value in original.items():
        if key.startswith('values['):restore[key]=value
    for index,key in enumerate(original_own):restore[f'own[{index}]']=key
    save,_,_=preview(restore);assert get(path,save)[0]==200
assert form(2)[0]['values[color_primary]']==original['values[color_primary]']
status,headers,patterns,_=get('/system/settings/design-patterns')
assert status==200 and 'no-store' in headers.get('Cache-Control','')
assert 'Wenzel' in patterns
assert get('/system/settings/design-patterns?scope=2')[0]==200
assert get('/system/settings/design-patterns?scope=99999')[0]==403
assert get('/system/settings/design-patterns?scope[]=2')[0]==422
assert get('/system/settings/design-patterns?scope=-1')[0]==422
assert '/system/settings/tenant-design' not in get('/system/settings/design')[3], 'Full legacy settings must stay reachable'
original_env=(root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(original_env.replace(b'TENANT_DESIGN_UI=1',b'TENANT_DESIGN_UI=0'))
    assert get(path)[0]==404
finally:(root/'site/.env').write_bytes(original_env)
print('Tenant design HTTP: preview/save separation, copy, restore, scoped patterns/PDF, CSRF, context, replay and gate passed.')
