#!/usr/bin/env python3
"""Real offer contact HTTP workflow on guarded, socket-only synthetic MariaDB.
Start tools/local-test/numbering-mariadb.sh first; no .env or production bootstrap.
"""
import concurrent.futures
import hashlib
import html
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
FIXTURE = ROOT / 'tests/support/tenant_offer_contacts_fixture.php'
ROUTER = ROOT / 'tests/support/tenant_offer_contacts_router.php'
ALIAS = '/system/offers/contacts'
CANONICAL = '/system/settings/contacts'
BOUNDARY = 'Dieser Angebotsablauf ist für den Mandantenbetrieb noch nicht freigegeben.'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def normalized(body):
    # Form signatures contain an expiry timestamp; compare all other markup exactly.
    return re.sub(r'(name="(?:context|signature)" value=")[^"]*', r'\1TIMED_FORM_FIELD', body)


def form(body):
    start = body.index('<form ')
    content = body[start:body.index('</form>', start)]
    return {name: html.unescape(value) for name, value in re.findall(r'name="([^"]+)" value="([^"]*)"', content)}


def run(mode, baseline=False):
    with tempfile.TemporaryDirectory(prefix='weconnect-offer-contacts-', dir='/private/tmp') as temp:
        env = os.environ.copy()
        env.update(APP_ENV='production' if mode == 'production' else 'local',
                   TENANT_OFFER_READS='0' if mode == 'local-off' else '1',
                   WECONNECT_OFFER_CONTACTS_TEST_DB='weconnect_offer_contacts_test_' + secrets.token_hex(6),
                   WECONNECT_OFFER_CONTACTS_TEST_SESSIONS=temp)

        def database(action, sql=None, params=None):
            result = subprocess.run([shutil.which('php'), str(FIXTURE), action], cwd=ROOT, env=env,
                                    input=json.dumps({'sql': sql, 'params': params or []}),
                                    text=True, capture_output=True)
            if result.returncode:
                raise RuntimeError(result.stderr)
            return json.loads(result.stdout) if result.stdout.strip() else None

        def query(sql, params=None):
            return database('sql', sql, params)

        ids = database('create')
        def snapshot():
            return hashlib.sha256(json.dumps(database('snapshot'), sort_keys=True).encode()).hexdigest()

        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        log = open(Path(temp) / 'http.log', 'w+')
        server = subprocess.Popen([shutil.which('php'), '-S', f'127.0.0.1:{port}', '-t', str(ROOT / 'public'), str(ROUTER)],
                                  cwd=ROOT, env=env, stdout=log, stderr=log)
        opener = urllib.request.build_opener(NoRedirect(), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        count = 0

        def request(path, post=None, method=None):
            nonlocal count
            req = urllib.request.Request(f'http://127.0.0.1:{port}' + path,
                None if post is None else urllib.parse.urlencode(post, doseq=True).encode(), method=method)
            try:
                response = opener.open(req, timeout=40)
            except urllib.error.HTTPError as error:
                response = error
            with response:
                result = response.status, response.headers, response.read().decode()
            count += 1
            return result

        def expect(path, code, post=None, method=None, unchanged=False):
            before = snapshot() if unchanged else None
            status, headers, body = request(path, post, method)
            assert status == code, (mode, path, code, status, body[:1500])
            if unchanged:
                assert snapshot() == before, 'Rejected/read request changed contact records or audit'
            return headers, body

        def login(actor=1, extra=''):
            return json.loads(expect('/fixture/session?actor=' + str(actor) + extra, 200)[1])['csrf']

        def edit(tenant, contact=0):
            path = ALIAS + f'?tenant={tenant}&edit=contact&id={contact}'
            return form(expect(path, 200)[1])

        def post_contact(fields, tenant, code=303, **values):
            payload = dict(fields, action='save_contact', first_name='Saved', last_name='Fixture',
                           email='saved@example.test', phone='+43 3136 6060-12', is_active='1',
                           contact_departments_present='1')
            payload.update(values)
            return expect(ALIAS + f'?tenant={tenant}', code, payload, unchanged=code != 303)

        try:
            for _ in range(100):
                if server.poll() is not None:
                    raise RuntimeError('Local PHP server exited')
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=.1):
                        break
                except OSError:
                    time.sleep(.05)
            else:
                raise RuntimeError('Local PHP server unavailable')

            token = login()
            if baseline:
                expect(CANONICAL + '?tenant=2', 200)
                for method, post in [('GET', None), ('HEAD', None), ('POST', {'_csrf': token, 'action': 'save_contact'})]:
                    _, body = expect(ALIAS + '?tenant=2', 403, post, method, unchanged=True)
                    assert body == ('' if method == 'HEAD' else BOUNDARY)
                print('PASS: before change, canonical contact page works; offer GET/HEAD/POST blocked despite contact rollout.')
                return

            # Exact existing view/form/navigation for both tenants and editor/list states.
            for tenant, foreign in [(1, 'globalmind@example.test'), (2, 'wenzel@example.test')]:
                for suffix in ['', '&new=contact', '&edit=contact&id=' + str(ids['wenzel' if tenant == 1 else 'globalmind'])]:
                    path = f'?tenant={tenant}' + suffix
                    _, reference = expect(CANONICAL + path, 200)
                    headers, body = expect(ALIAS + path, 200, unchanged=True)
                    assert normalized(body) == normalized(reference), 'Alias changed existing markup'
                    assert foreign not in body, 'Other tenant contact exposed'
                    assert headers['Cache-Control'] == 'no-store'
                    assert 'action="/system/settings/contacts?tenant=' + str(tenant) + '"' in body
                    assert 'href="/system/settings"' in body  # Existing back target, no UI redesign.
            expect(ALIAS + '?tenant=2', 200, method='HEAD', unchanged=True)

            # Sysadmin without memberships: create, reload, update with current revision and delete.
            assert query('SELECT * FROM user_tenant_memberships WHERE user_id=1') == []
            fields = edit(2)
            headers, _ = expect(CANONICAL + '?tenant=2', 303, dict(fields, action='save_contact', first_name='Created', last_name='Fixture', email='created@example.test', is_active='1'))
            assert headers['Location'] == CANONICAL + '?tenant=2&saved=1'
            new_id = int(query("SELECT id FROM wenzel_contacts WHERE email='created@example.test'")[0]['id'])
            fields = edit(2, new_id)
            assert fields['first_name'] == 'Created' and fields['revision'] == '1'
            post_contact(fields, 2, first_name='Updated', email='created@example.test')
            current = edit(2, new_id)
            assert current['first_name'] == 'Updated' and current['revision'] == '2'
            # A stale tab preserves submitted data and cannot overwrite the latest save.
            _, error_body = post_contact(fields, 2, code=409, first_name='Stale input')
            assert 'Stale input' in error_body and 'Kontaktdaten konnten nicht verarbeitet werden' in error_body
            fields = current
            post_contact(dict(fields, signature='invalid'), 2, code=403)
            post_contact(fields, 1, code=403)  # signed form belongs to tenant 2
            post_contact(dict(fields, id=ids['wenzel']), 2, code=403)
            expect(ALIAS + '?tenant=2', 419, dict(fields, _csrf='invalid'), unchanged=True)

            # A failed audit must roll back the business write atomically.
            query("CREATE TRIGGER contact_audit_failure BEFORE INSERT ON tenant_contact_settings_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'")
            post_contact(fields, 2, code=422)
            query('DROP TRIGGER contact_audit_failure')
            expect(ALIAS + '?tenant=2', 303, dict(fields, action='delete_contact'))
            assert query('SELECT deleted_at FROM wenzel_contacts WHERE id=?', [new_id])[0]['deleted_at'] is not None
            assert query('SELECT COUNT(*) AS n FROM tenant_contact_settings_audit WHERE record_id=?', [new_id])[0]['n'] == 3

            # Existing editor membership, direct reads, write and subsequent reload.
            token = login(2)
            fields = edit(1, ids['wenzel'])
            post_contact(fields, 1, first_name='Member', email='wenzel@example.test')
            assert edit(1, ids['wenzel'])['first_name'] == 'Member'
            expect(ALIAS + '?tenant=2', 403, unchanged=True)
            post_contact(fields, 2, code=403)
            expect(ALIAS + '?tenant=1', 403, dict(edit(1, ids['wenzel']), action='delete_contact'), unchanged=True)
            # Membership revoked after opening a valid form.
            fields = edit(1, ids['wenzel'])
            query("UPDATE user_tenant_memberships SET status='revoked' WHERE user_id=2")
            post_contact(fields, 1, code=403)
            query("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2")

            # Old, unsigned Wenzel forms opened before rollout still work once and conflict thereafter.
            token = login()
            old = {'_csrf': token, 'id': ids['legacy'], 'action': 'save_contact',
                   'first_name': 'Legacy preserved', 'last_name': 'Fixture', 'is_active': '1',
                   'email': 'legacy@example.test', 'phone': '+43 3136 6060-12', 'contact_departments_present': '1'}
            expect(ALIAS, 303, old)
            assert edit(1, ids['legacy'])['first_name'] == 'Legacy preserved'
            expect(ALIAS, 409, old, unchanged=True)
            expect(ALIAS + '?tenant=2', 403, old, unchanged=True)
            expect(ALIAS + '?tenant=1', 403, dict(old, signature=''), unchanged=True)

            # Live Auth, role view, device and MFA stay effective.
            for actor, code in [(0, 302), (3, 302), (5, 403)]:
                token = login(actor)
                expect(ALIAS + '?tenant=1', code, unchanged=True)
                expect(ALIAS + '?tenant=1', code, {'_csrf': token}, unchanged=True)
            login(4)  # Superadmin retains only existing tenant membership, no new global grant.
            expect(ALIAS + '?tenant=1', 200)
            expect(ALIAS + '?tenant=2', 403, unchanged=True)
            login(1, '&view=1')
            expect(ALIAS + '?tenant=1', 403, unchanged=True)
            login(1, '&mfa=0')
            expect(ALIAS, 302, unchanged=True)
            login()
            fields = edit(2, ids['globalmind'])
            query('DELETE FROM user_roles WHERE user_id=1')
            post_contact(fields, 2, code=403)
            query('INSERT INTO user_roles VALUES(1,1)')
            query("UPDATE users SET status='locked' WHERE id=1")
            expect(ALIAS, 302, unchanged=True)
            query("UPDATE users SET status='active' WHERE id=1")
            login()
            query("UPDATE user_webauthn_credentials SET revoked_at=NOW() WHERE user_id=1")
            expect(ALIAS, 302, unchanged=True)
            query('UPDATE user_webauthn_credentials SET revoked_at=NULL WHERE user_id=1')
            token = login()

            # The rollout changes while a real save request is waiting for the same lock.
            if mode == 'tenant':
                fields = edit(2, ids['globalmind'])
                before = snapshot()
                switch = subprocess.Popen([shutil.which('php'), str(FIXTURE), 'switch-off'],
                                          cwd=ROOT, env=env, stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                                          stderr=subprocess.PIPE, text=True)
                try:
                    assert switch.stdout.readline().strip() == 'locked'
                    with concurrent.futures.ThreadPoolExecutor(max_workers=1) as pool:
                        pending = pool.submit(request, ALIAS + '?tenant=2', dict(fields, action='save_contact'))
                        waiting = False
                        try:
                            for _ in range(30):
                                if query("SELECT COUNT(*) n FROM information_schema.PROCESSLIST WHERE DB=? AND INFO LIKE 'SELECT GET_LOCK%'",
                                         [env['WECONNECT_OFFER_CONTACTS_TEST_DB']])[0]['n']:
                                    waiting = True
                                    break
                                time.sleep(.05)
                        finally:
                            switch.stdin.write('release\n'); switch.stdin.flush()
                            switch.communicate(timeout=5)
                        assert waiting and switch.returncode == 0, 'Request did not wait for rollout lock'
                        status, headers, body = pending.result(timeout=5)
                        assert status == 403 and body == BOUNDARY and headers['Cache-Control'] == 'no-store'
                finally:
                    if switch.poll() is None:
                        switch.terminate(); switch.wait(timeout=5)
                assert snapshot() == before, 'Waiting save fell back to global writes'

            # Disabled/missing contact rollout never reaches global handlers in offer tenant mode.
            query('UPDATE tenant_contact_rollout SET enabled=0 WHERE id=1')
            if mode == 'tenant':
                for method, post in [('GET', None), ('HEAD', None), ('POST', old)]:
                    headers, body = expect(ALIAS, 403, post, method, unchanged=True)
                    assert headers['Cache-Control'] == 'no-store'
                    assert body == ('' if method == 'HEAD' else BOUNDARY)
                query('RENAME TABLE tenant_contact_rollout TO absent_contact_rollout')
                expect(ALIAS, 403, unchanged=True)
                query('RENAME TABLE absent_contact_rollout TO tenant_contact_rollout')
                expect('/system/offers/load-block', 403, unchanged=True)
            else:
                # Original global dispatch survives: its existing edit alias redirects before schema work.
                for path in [CANONICAL, ALIAS]:
                    headers, _ = expect(path + '?edit=area&id=20', 303, unchanged=True)
                    assert headers['Location'] == '/system/settings/responsibilities?edit=area&id=20'
            query('UPDATE tenant_contact_rollout SET enabled=1 WHERE id=1')
            assert query("SELECT IS_FREE_LOCK('weconnect_contact_rollout') AS free")[0]['free'] == 1
            print(f'PASS: {mode}, {count} HTTP requests; view parity, create/update/reload/delete, tenant and form binding, '
                  'old forms, concurrency revisions, audit rollback, real auth/device/MFA, revoked rights, rollout gate.')
        except BaseException:
            log.flush(); log.seek(0)
            print(log.read()[-5500:])
            raise
        finally:
            server.terminate(); server.wait(timeout=10); log.close()
            database('drop')


if __name__ == '__main__':
    if '--expect-blocked' in sys.argv:
        run('tenant', baseline=True)
    else:
        for selected in ['tenant', 'local-off', 'production']:
            run(selected)
