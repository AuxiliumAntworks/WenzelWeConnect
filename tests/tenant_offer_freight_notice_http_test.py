#!/usr/bin/env python3
"""Static offer notice aliases: real auth/router/CSRF and read-only synthetic DB."""
import hashlib
import http.cookiejar
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
ALIASES = ['/system/offers/tariff-matrix', '/system/offers/matrix-admin']
CANONICAL = '/system/settings/tariff-matrix'
FIXTURE = ROOT / 'tests/support/tenant_offer_freight_notice_router.php'


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def run_mode(mode):
    with tempfile.TemporaryDirectory(prefix='weconnect-freight-notice-', dir='/private/tmp') as temp:
        db = Path(temp) / 'auth.sqlite'
        connection = sqlite3.connect(db)
        connection.executescript('''
            CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT,device_authentication_required INTEGER);
            INSERT INTO users VALUES(1,'active',1),(2,'active',1),(3,'active',1),(4,'locked',1),(5,'active',1);
            CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT);
            INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'tariffs','Tariffs'),(3,'unprivileged','Unprivileged'),(4,'superadmin','Superadmin');
            CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER);
            INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(4,1),(5,4);
            CREATE TABLE permissions(id INTEGER PRIMARY KEY,code TEXT);
            INSERT INTO permissions VALUES(1,'offers.tariffs');
            CREATE TABLE role_permissions(role_id INTEGER,permission_id INTEGER);
            INSERT INTO role_permissions VALUES(2,1);
            CREATE TABLE user_webauthn_credentials(id INTEGER PRIMARY KEY,user_id INTEGER,revoked_at TEXT);
            INSERT INTO user_webauthn_credentials VALUES(11,1,NULL),(12,2,NULL),(13,3,NULL),(14,4,NULL),(15,5,NULL);
            CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INTEGER);
            INSERT INTO offer_settings VALUES('auth_sysadmin_device_required','1',1);
        ''')
        # No offer, tariff, catalogue or membership tables exist. Accidental data access fails.
        connection.commit()
        env = os.environ.copy()
        env.update(APP_ENV='production' if mode == 'production' else 'local',
                   TENANT_OFFER_READS='0' if mode == 'local-off' else '1',
                   WECONNECT_FREIGHT_NOTICE_TEST_DB=str(db))
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        log = open(Path(temp) / 'server.log', 'w+')
        server = subprocess.Popen([shutil.which('php'), '-S', f'127.0.0.1:{port}', '-t', str(ROOT / 'public'), str(FIXTURE)],
                                  cwd=ROOT, env=env, stdout=log, stderr=log)
        opener = urllib.request.build_opener(NoRedirect(), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        count = 0

        def request(path, post=None, method=None):
            nonlocal count
            before = hashlib.sha256(db.read_bytes()).hexdigest()
            req = urllib.request.Request(f'http://127.0.0.1:{port}' + path,
                                         None if post is None else urllib.parse.urlencode(post).encode(), method=method)
            try:
                response = opener.open(req, timeout=10)
            except urllib.error.HTTPError as error:
                response = error
            with response:
                result = response.status, response.headers, response.read().decode()
            assert hashlib.sha256(db.read_bytes()).hexdigest() == before, 'Request changed database'
            count += 1
            return result

        def login(actor=1, extra=''):
            status, _, body = request('/fixture/session?actor=' + str(actor) + extra)
            assert status == 200, body
            return json.loads(body)['csrf']

        def expect(path, code, post=None, method=None):
            status, headers, body = request(path, post, method)
            assert status == code, (mode, path, status, code, body)
            return headers, body

        def change(sql):
            connection.execute(sql)
            connection.commit()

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
            _, reference = expect(CANONICAL, 200)
            assert 'Frachtkosten-Matrizen sind angebotsgebunden' in reference
            for target in ['/system/offers', '/system/settings/zone-models', '/system/settings/package-sizes']:
                assert 'href="' + target + '"' in reference
            for actor in [1, 2, 5]:  # real sysadmin, permitted user, existing global superadmin behavior
                token = login(actor)
                for path in ALIASES:
                    assert expect(path, 200)[1] == reference, 'Changed notice output'
                    assert expect(path + '?tenant=999&set_id=123', 200)[1] == reference
                    assert expect(path, 200, {'_csrf': token, 'action': 'save', 'price': '999', 'set_id': '123'})[1] == reference
                    assert expect(path, 200, method='HEAD')[1] == ''
                    expect(path, 419, {'_csrf': 'invalid'})
                    expect(path, 419, {})
            token = login(3)
            for path in ALIASES:
                expect(path, 403)
                expect(path, 403, {'_csrf': token})
            for actor in [0, 4]:
                token = login(actor)
                for path in ALIASES:
                    headers, _ = expect(path, 302)
                    assert headers['Location'].startswith('/system/login')
                    expect(path, 302, {'_csrf': token})
            token = login(1, '&view=1')
            expect(ALIASES[0], 403)
            expect(ALIASES[1], 403, {'_csrf': token})
            login(1, '&mfa=0')
            expect(ALIASES[0], 302)

            token = login(1)
            change('DELETE FROM user_roles WHERE user_id=1')
            for path in ALIASES:
                expect(path, 403)
                expect(path, 403, {'_csrf': token})
            change('INSERT INTO user_roles VALUES(1,1)')
            expect(ALIASES[0], 200)
            change("UPDATE users SET status='locked' WHERE id=1")
            expect(ALIASES[0], 302)
            change("UPDATE users SET status='active' WHERE id=1")
            token = login(1)
            change("UPDATE user_webauthn_credentials SET revoked_at='2026-10-15' WHERE user_id=1")
            expect(ALIASES[0], 302)
            change('UPDATE user_webauthn_credentials SET revoked_at=NULL WHERE user_id=1')
            login(1)
            if mode == 'tenant':
                # Neighboring unconverted write routes must remain behind the boundary.
                expect('/system/offers/load-block', 403)
            print(f'PASS: {mode}, {count} HTTP requests; all four aliases, unchanged output/links, '
                  'real login/MFA/device checks, CSRF, grants, role/account/device revocation, no database writes.')
        except BaseException:
            log.flush()
            log.seek(0)
            print(log.read()[-5000:])
            raise
        finally:
            server.terminate()
            server.wait(timeout=10)
            log.close()
            connection.close()


if __name__ == '__main__':
    for mode in ['tenant', 'local-off', 'production']:
        run_mode(mode)
