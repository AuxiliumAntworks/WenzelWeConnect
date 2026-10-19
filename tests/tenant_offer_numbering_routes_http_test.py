#!/usr/bin/env python3
"""Real router/controller/service HTTP flow, synthetic login and socket-only database.

Prerequisite: bash tools/local-test/numbering-mariadb.sh start
No production bootstrap, .env, login or business data is used.
"""
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
from html.parser import HTMLParser

ROOT = Path(__file__).resolve().parents[1]
FIXTURE = ROOT / 'tests/support/tenant_offer_numbering_route_router.php'
PHP = shutil.which('php')
ALIAS = '/system/offers/settings'
CANONICAL = '/system/settings/offer-numbering'


class Fields(HTMLParser):
    def __init__(self):
        super().__init__()
        self.values, self.select, self.action = {}, None, None

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'form':
            self.action = a.get('action')
        if tag == 'input' and a.get('name'):
            self.values[a['name']] = a.get('value', '')
        if tag == 'select':
            self.select = a.get('name')
        if tag == 'option' and self.select and ('selected' in a or self.select not in self.values):
            self.values[self.select] = a.get('value', '')

    def handle_endtag(self, tag):
        if tag == 'select':
            self.select = None


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def run_mode(mode):
    with tempfile.TemporaryDirectory(prefix='weconnect-numbering-route-') as temp:
        env = os.environ.copy()
        env.update(APP_ENV='local' if mode == 'tenant' else 'production', TENANT_OFFER_READS='1',
                   WECONNECT_NUMBERING_ROUTE_TEST_DB='weconnect_numbering_route_' + secrets.token_hex(6),
                   WECONNECT_NUMBERING_ROUTE_TEST_SESSIONS=temp)

        def control(action):
            result = subprocess.run([PHP, str(FIXTURE), action], env=env, cwd=ROOT,
                                    check=True, capture_output=True, text=True)
            return result.stdout

        control('create')
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        log = open(Path(temp) / 'server.log', 'w+')
        server = subprocess.Popen([PHP, '-S', f'127.0.0.1:{port}', '-t', str(ROOT / 'public'), str(FIXTURE)],
                                  cwd=ROOT, env=env, stdout=log, stderr=log)
        opener = urllib.request.build_opener(NoRedirect(), urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

        def request(path=ALIAS, tenant=1, values=None, actor=1, headers=None, method=None):
            url = f'http://127.0.0.1:{port}' + path + '?tenant=' + str(tenant)
            req = urllib.request.Request(url, None if values is None else urllib.parse.urlencode(values).encode(),
                                         {'X-Test-Actor': str(actor), **(headers or {})}, method=method)
            try:
                response = opener.open(req, timeout=10)
            except urllib.error.HTTPError as error:
                response = error
            with response:
                return response.status, response.headers, response.read().decode()

        def get(tenant=1, actor=1, path=ALIAS):
            status, headers, body = request(path, tenant, actor=actor)
            assert status == 200, (mode, status, body)
            assert 'no-store' in headers.get('Cache-Control', ''), headers
            fields = Fields()
            fields.feed(body)
            assert fields.action == CANONICAL + '?tenant=' + str(tenant), fields.action
            assert fields.values.get('context') and fields.values.get('signature'), body
            return fields.values, body

        def rejected(values, code, **kwargs):
            before = control('state')
            status, _, body = request(values=values, **kwargs)
            assert status == code, (mode, status, code, body)
            assert control('state') == before, 'Denied request changed data/audit'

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
                raise RuntimeError('Local PHP server did not start')

            a, alias_html = get()
            b, canonical_html = get(path=CANONICAL)
            # Both paths render the identical existing view; only short-lived signatures may differ.
            normalize = lambda html: re.sub(r'(name="(?:context|signature)" value=")[^"]*', r'\1<signed>', html)
            assert normalize(alias_html) == normalize(canonical_html), 'Alias changes view output'
            assert a['offer_number_next'] == ('585' if mode == 'tenant' else '607'), a
            assert request(method='HEAD')[0] == 200

            a['default_validity_days'] = '21'
            status, headers, body = request(values=a)
            assert status == 303 and headers['Location'] == CANONICAL + '?tenant=1&saved=1', (status, headers, body)
            c, _ = get()
            assert c['default_validity_days'] == '21'
            assert json.loads(control('state'))['audit'][-1] == {'tenant_id': 1, 'area': 'numbering', 'actor_id': 1}
            rejected(b, 409)
            rejected(c, 409, tenant=2)
            rejected({**c, '_csrf': 'invalid'}, 419)
            rejected({k: v for k, v in c.items() if k != 'context'}, 409)
            rejected({**c, 'signature': 'invalid'}, 403)
            rejected({**c, 'default_currency': 'EU1'}, 422)
            rejected({**c, 'settings_action': 'save_companies'}, 409)
            rejected({**c, 'offer_number_next': '1'}, 409)
            rejected({**c, 'default_wenzel_contact_id': '2'}, 403)
            rejected(c, 403, headers={'X-Test-Global-Permission': 'deny'})
            rejected(c, 403, headers={'X-Test-View-As': '1'})
            rejected(c, 401, actor=0)

            # Browser form action remains canonical, and stores the same state.
            c['default_validity_days'] = '22'
            assert request(CANONICAL, values=c)[0] == 303
            assert get()[0]['default_validity_days'] == '22'
            assert get(2)[0]['default_validity_days'] == '14'

            for actor in [3, 4]:  # locked sysadmin, superadmin without grant
                assert request(actor=actor)[0] == 403
            assert request(tenant=2, actor=5)[0] == 200  # delegated read-only
            read_only, _ = get(2, actor=5)
            rejected(read_only, 403, tenant=2, actor=5)
            assert request(tenant=1, actor=2)[0] == 403
            delegated, _ = get(2, actor=2)
            delegated['default_currency'] = 'USD'
            assert request(tenant=2, values=delegated, actor=2)[0] == 303
            assert get(2, actor=2)[0]['default_currency'] == 'USD'
            assert get()[0]['default_currency'] == 'EUR'
            delegated, _ = get(2, actor=2)
            control('revoke-delegate')
            rejected(delegated, 403, tenant=2, actor=2)

            current, _ = get()
            control('lock')
            assert request()[0] == 403
            rejected(current, 403)
            control('unlock')
            control('revoke')
            assert request()[0] == 403
            rejected(current, 403)
            control('restore')
            assert request()[0] == 200
            # The explicit release must not open unrelated legacy offer endpoints.
            if mode == 'tenant':
                assert request('/system/offers/documents')[0] == 403
            print('PASS:', mode, 'GET/HEAD/POST alias, canonical form, same HTML, save/reload, scoped counters, '
                  'CSRF/signatures/conflicts, tenant separation, read-only/delegated/sysadmin access, '
                  'account and role revocation, no writes on denial, neighboring boundary retained.')
        except BaseException:
            log.flush()
            log.seek(0)
            print(log.read()[-6000:])
            raise
        finally:
            server.terminate()
            server.wait(timeout=10)
            log.close()
            control('drop')


if __name__ == '__main__':
    run_mode('tenant')
    run_mode('production')
