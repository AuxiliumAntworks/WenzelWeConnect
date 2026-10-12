import urllib.request,urllib.error,urllib.parse,re
BASE='http://127.0.0.1:8958/system/settings/logging'
def get(query='',data=None):
 req=urllib.request.Request(BASE+query,data=data)
 try:
  with urllib.request.urlopen(req,timeout=10) as res:return res.status,res.read().decode()
 except urllib.error.HTTPError as res:return res.code,res.read().decode()
status,body=get()
assert status==200 and '25 Einträge geladen' in body and 'PRIVATE_' not in body
assert 'Wiederherstellen</button>' not in body and 'name="action" value="revert"' not in body
assert 'Interne Notiz' in body and 'Beschreibung' in body
older=re.search(r'href="([^"]*before_id=[^"]*)"',body).group(1)
status,older_body=get('?'+older.split('?',1)[1].replace('&amp;','&'))
assert status==200 and '7 Einträge geladen' in older_body
for query,expected in [('?q=Familiennamen','25 Einträge geladen'),('?entity=customer','1 Einträge geladen'),('?action=db.insert','1 Einträge geladen'),('?q=no_such_record','Noch keine Protokolle vorhanden.'),('?per_page=100','32 Einträge geladen'),('?date_from=2099-01-01','Noch keine Protokolle vorhanden.')]:
 status,body=get(query);assert status==200 and expected in body and 'konnte nicht geladen' not in body,(query,status)
for actor in ['sysadmin','reader']:
 status,body=get('?actor='+actor);assert status==200 and '25 Einträge geladen' in body
for actor in ['locked','revoked','without_grant']:
 status,body=get('?actor='+actor);assert status==403 and 'Änderungsdetails' not in body
status,body=get('',b'action=revert&log_id=1');assert status==409 and 'keine Wiederherstellung' in body
status,body=get('?actor=reader',b'action=revert&log_id=1');assert status==403
print('Logging controller HTTP: filters, pagination, empty state, compact/historical fields, no values, existing permission calls and old restore form rejection passed (permission adapter stubbed).')
