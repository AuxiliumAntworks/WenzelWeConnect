#!/usr/bin/env python3
"""Local synthetic HTTP tests; includes existing login/application smoke checks."""
import base64, html, json, runpy
from html.parser import HTMLParser
from pathlib import Path
state=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get=state['get']; root=state['root']
class Forms(HTMLParser):
    def __init__(self): super().__init__(); self.forms=[]; self.form=None
    def handle_starttag(self,tag,attrs):
        attrs=dict(attrs)
        if tag=='form': self.form={}
        elif tag=='input' and self.form is not None and attrs.get('name'): self.form[attrs['name']]=attrs.get('value','')
    def handle_endtag(self,tag):
        if tag=='form' and self.form is not None:
            if 'context' in self.form: self.forms.append(self.form)
            self.form=None
path='/system/tenant-permissions?tenant=1&scope=offers'
def form(kind):
    status,_,page,_=get(path); assert status==200,(status,page[:200])
    parser=Forms();parser.feed(page)
    for f in parser.forms:
        c=json.loads(base64.b64decode(f['context']))
        if c['type']==kind: return f,c,page
    raise AssertionError('Editable form missing: '+kind)
f,c,page=form('user_override')
assert 'Lokaler Rechte-Testbenutzer' in page and 'Rollenstandards' in page
assert 'Letzte 50 Änderungen' in page and c['subject']!=1
# Restore an earlier test's exception before exercising fresh forms.
status,_,_,_=get('/system/tenant-permissions',dict(f,level='inherit')); assert status==200
f,c,_=form('user_override')
assert c['expected'] is None
bad=dict(f,level='3',_csrf='bad-token')
assert get('/system/tenant-permissions',bad)[0]==419
forged=dict(c,subject=1)
bad=dict(f,context=base64.b64encode(json.dumps(forged).encode()).decode(),level='3')
assert get('/system/tenant-permissions',bad)[0]==403
# Unsigned actor/tenant fields cannot override the authenticated, signed context.
assert get('/system/tenant-permissions',dict(f,level='1',actor_id=999999,tenant_id=2))[0]==200
assert get('/system/tenant-permissions',dict(f,level='3'))[0]==409
f,c,page=form('user_override'); assert c['expected']==1 and 'Ausnahme: Nur Info' in page
assert get('/system/tenant-permissions',dict(f,level='9'))[0]==422
assert get('/system/tenant-permissions',dict(f,level='0'))[0]==200
f,c,page=form('user_override'); assert c['expected']==0 and 'Ausnahme: Kein Zugriff' in page
assert get('/system/tenant-permissions',dict(f,level='inherit'))[0]==200
f,c,page=form('user_override'); assert c['expected'] is None
role,context,_=form('role_default');old=context['expected']
assert get('/system/tenant-permissions',dict(role,level='3'))[0]==200
role,context,page=form('role_default'); assert context['expected']==3
assert get('/system/tenant-permissions',dict(role,level='inherit' if old is None else str(old)))[0]==200
assert get('/system/tenant-permissions?tenant=2&scope=offers')[0]==403
assert get('/system/tenant-permissions?tenant=1&scope=tenders')[0]==403
# Feature flag gates the whole UI before prototype-table reads.
env=root/'site/.env';original=env.read_bytes()
try:
    env.write_bytes(original.replace(b'TENANT_PERMISSION_UI=1',b'TENANT_PERMISSION_UI=0'))
    assert get(path)[0]==404
finally: env.write_bytes(original)
print('PASS: real HTTP forms, role and override save/restore, audit view, CSRF, signed context, authenticated actor, stale conflict, invalid levels, foreign scope/tenant and disabled feature')
