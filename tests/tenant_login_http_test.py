#!/usr/bin/env python3
"""Local synthetic membership revocation; restore even after failed assertions."""
import html, json, re, runpy, subprocess
from pathlib import Path
repo=Path(__file__).resolve().parents[1]
s=runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get=s['get']
def membership(disable):
    # Guards include local-only socket, datadir, ownership and fixture markers.
    code='ob_start();require '+json.dumps(str(repo/'tools/local-test/prepare-tenant-foundation.php'))+';ob_end_clean();'
    if disable:
        code+='if($pdo->query("SELECT status FROM user_tenant_memberships WHERE user_id=1 AND tenant_id=1")->fetchColumn()!=="active")throw new RuntimeException("Expected active synthetic membership");'
    code+='$pdo->exec("UPDATE user_tenant_memberships SET status=\''+('disabled' if disable else 'active')+'\' WHERE user_id=1 AND tenant_id=1");'
    subprocess.run(['php','-r',code],check=True,capture_output=True,text=True)
try:
    membership(True)
    status,_,page,url=get('/system/tenant-home')
    assert '/system/login' in url and 'Aktiver Arbeitsmandant' not in page,(status,url)
    csrf=html.unescape(re.search(r'name="_csrf"[^>]*value="([^"]+)"',page).group(1))
    status,_,page,url=get('/system/login/',{'_csrf':csrf,'login':'local-admin','password':s['password']})
    assert status==403 and 'kein Arbeitsmandant freigegeben' in page and 'Technischer Fehler' not in page,(status,'Admission denial must be explicit')
    assert '/system/login' in url,'Password granted session without membership'
    assert '/system/login' in get('/system/settings/tenants')[3],'Denied login retained authenticated session'
finally:
    membership(False)
status,_,page,_=get('/system/login/')
csrf=html.unescape(re.search(r'name="_csrf"[^>]*value="([^"]+)"',page).group(1))
status,_,page,url=get('/system/login/',{'_csrf':csrf,'login':'local-admin','password':s['password']})
assert status==200 and '/system/login' not in url,'Restored membership cannot sign in'
assert get('/system/tenant-home')[0]==200
print('Tenant login HTTP: running session revoked, correct password denied without membership, membership restored and fresh login passed.')
