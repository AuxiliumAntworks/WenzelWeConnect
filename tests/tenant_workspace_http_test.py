#!/usr/bin/env python3
import runpy, re, html
from pathlib import Path
s = runpy.run_path(str(Path(__file__).with_name('local_web_smoke_test.py')))
get, root = s['get'], s['root']
status, _, page, _ = get('/system/tenant-home')
assert status == 200
assert 'data-tenant-workspace="1"' in page
assert 'Aktiver Arbeitsmandant: Wenzel' in page
assert 'data-tenant-switch-form' not in page
assert re.search(r'class="wc-tenant-label"[^>]*>WZ</span>', page)
user_button = re.search(r'<summary class="w-user-pill w-user-pill--initials"[^>]*>(.*?)</summary>', page, re.S).group(1)
assert '>LT</span>' in user_button and 'w-user-name' not in user_button
assert 'aria-label="Benutzermenü öffnen: Lokaler Testadministrator"' in page
assert re.search(r'href="/system/offers\?[^" ]*tenant=1', page)
assert get('/system/tenant-home?tenant=2')[2].count('data-tenant-workspace="1"') == 1
assert 'data-tenant-workspace="1"' in get('/system/settings/tenant-operations?tenant=2&area=mail')[2]
assert get('/system/tenant-switch?tenant=2')[0] == 404
assert get('/system/tenant-switch', {'_csrf':'bad','context':'bad','signature':'bad'})[0] == 419
csrf = html.unescape(re.search(r'name="_csrf"[^>]*value="([^"]+)"', page).group(1))
assert get('/system/tenant-switch', {'_csrf':csrf,'context':'bad','signature':'bad'})[0] == 403
original = (root/'site/.env').read_bytes()
try:
    (root/'site/.env').write_bytes(original.replace(b'TENANT_WORKSPACE_UI=1', b'TENANT_WORKSPACE_UI=0'))
    assert get('/system/tenant-home')[0] == 404
    assert 'data-tenant-workspace=' not in get('/system/settings/tenant-operations?tenant=1&area=mail')[2]
finally:
    (root/'site/.env').write_bytes(original)
print('Tenant workspace HTTP: header, sole tenant, explicit offer links, admin separation, CSRF, signature and feature gate passed.')
