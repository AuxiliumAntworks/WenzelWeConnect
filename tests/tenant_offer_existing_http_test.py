#!/usr/bin/env python3
"""Exercise legacy mode, then both existing read routes in local tenant mode; restore configuration."""
import os, runpy, re
from pathlib import Path
root=Path('/private/tmp')/f'weconnect-web-{os.getuid()}'
assert not root.is_symlink() and root.stat().st_uid==os.getuid()
assert (root/'instance-marker').read_text().strip()=='weconnect-local-web-synthetic-only-v1'
env=root/'site/.env';original=env.read_bytes()
def config(enabled):
    lines=[l for l in original.splitlines() if not l.startswith(b'TENANT_OFFER_READS=')]
    env.write_bytes(b'\n'.join(lines)+b'\nTENANT_OFFER_READS='+str(int(enabled)).encode()+b'\n')
try:
    config(False)
    state=runpy.run_path(str(Path(__file__).with_name('tenant_offer_scope_http_test.py')))
    get=state['get']
    # Seed legacy remembered filters before activation; they must not choose a tenant or redirect.
    assert get('/system/offers?q=OLD-FILTER-SHOULD-NOT-RETURN')[0]==200
    config(True)
    for path,expected in [('/system/offers',403),('/system/offers?scope=all',403),('/system/offers?tenant=2',403),('/system/offers?tenant=1&q[]=bad',422),('/system/offers?tenant=1&scope=approvals',200),('/system/offers/show?tenant=1',404),('/system/offers/show?id=1',403),('/system/offers/show?tenant=2&id=1',403),('/system/offers/show?tenant=1&id=999999',404)]:
        status,_,page,_=get(path);assert status==expected,(path,status,page[:200])
    for suffix in ['', '&scope=mine', '&scope=all', '&_filter_reset=1']:
        status,headers,page,url=get('/system/offers?tenant=1'+suffix)
        assert status==200 and 'Lokaler Mandantenmodus' in page,(status,page[:300])
        assert 'no-store' in headers['Cache-Control'] and 'OLD-FILTER-SHOULD-NOT-RETURN' not in url
        assert 'name="tenant" value="1"' in page
        assert '/system/offers/show?id=1&tenant=1' in page
        assert '/system/offers/pdf?id=1' not in page and '/system/offers/edit?id=1' not in page
        assert '/system/offers/assign-default-sales' not in page
    status,_,page,_=get('/system/offers?tenant=1&q=UNMATCHED-SYNTHETIC-987');assert status==200 and 'id="offer-1"' not in page
    status,_,page,_=get('/system/offers/show?tenant=1&id=1&confirm_sent_block_edit=1');assert status==200 and 'Angebotsgrunddaten' in page
    assert '/system/offers?tenant=1' in page and '/system/offers/pdf?id=' not in page
    assert all(label in page for label in ['Angebotspositionen','Währung','Angebotsbausteine','Frachtpositionen','Kommentare'])
    # The contextual help URL may retain request parameters; no unlock input/form may be rendered.
    assert 'name="confirm_sent_block_edit"' not in page
    assert all(action in ['/system/offers/status-update', '/system/offers/comment-create', '/system/offers/hide'] for action in re.findall(r'action="(/system/offers/[^"]*)"', page))
    config(False)
    status,_,page,_=get('/system/offers?scope=all&_filter_reset=1');assert status==200 and 'Lokaler Mandantenmodus' not in page
    print('PASS: existing list/search/filters/detail routes, tenant retention, stale filter memory, invalid/foreign context, no legacy action links and legacy-mode regression')
finally:env.write_bytes(original)
