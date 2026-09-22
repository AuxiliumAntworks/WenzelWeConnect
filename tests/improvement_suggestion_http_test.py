"""Real multipart upload and HTTP responses; isolated SQLite/files and no mail transport."""
import base64
import os
from pathlib import Path
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None

with tempfile.TemporaryDirectory(prefix='weconnect-improvement-http-') as tmp:
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    origin = f'http://127.0.0.1:{port}'
    fixture = Path(__file__).parent / 'support/improvement_creation_http.php'
    with open(Path(tmp) / 'server.log', 'wb') as log:
        process = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', str(fixture.resolve())], env={**os.environ, 'WE_CONNECT_TEST_ROOT': tmp}, stdout=log, stderr=log)
        opener = urllib.request.build_opener(NoRedirect)
        def request(path, body=None, headers=None):
            req = urllib.request.Request(origin + path, data=body, headers=headers or {})
            try:
                response = opener.open(req, timeout=10)
            except urllib.error.HTTPError as error:
                response = error
            with response:
                return response.status, response.headers, response.read()
        try:
            for attempt in range(60):
                try:
                    if request('/health')[0] == 200:
                        break
                except (OSError, urllib.error.URLError):
                    time.sleep(.05)
            else:
                raise AssertionError('Local PHP server did not start')
            create = '/system/improvement-suggestions/create'
            png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
            fields = {'_token': 'test-csrf', 'subject': 'Überblick & Änderung', 'suggestion_description': 'Grüße <script>Test</script>', 'page_url': origin + '/system/offers?id=4', 'return_path': '/system/offers?id=4#details'}
            def submit(changes=None, query='', file_bytes=None):
                values = {**fields, **(changes or {})}
                if file_bytes is None:
                    return request(create + query, urllib.parse.urlencode(values).encode())
                boundary = 'weconnect-test-boundary'
                body = b''
                for key, value in values.items():
                    body += f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
                body += f'--{boundary}\r\nContent-Disposition: form-data; name="screenshot"; filename="untrusted.svg"\r\nContent-Type: text/plain\r\n\r\n'.encode() + file_bytes + f'\r\n--{boundary}--\r\n'.encode()
                return request(create + query, body, {'Content-Type': 'multipart/form-data; boundary=' + boundary})
            assert request(create)[0] == 405
            assert submit(query='?role=anonymous')[0] == 401
            assert submit({'_token': 'wrong'})[0] == 403
            status, headers, body = submit(file_bytes=png)
            assert status == 302 and headers['Location'] == '/system/offers?id=4&improvement_saved=1#details', (status, headers, body)
            database = sqlite3.connect(Path(tmp) / 'test.sqlite')
            row = database.execute('SELECT id,description,screenshot_path FROM improvement_suggestions').fetchone()
            assert row[1] == 'Grüße <script>Test</script>'
            screenshot = '/system/settings/improvement-suggestions/screenshot?id=' + str(row[0])
            assert request(screenshot)[0] == 403
            status, headers, body = request(screenshot + '&role=sysadmin')
            assert status == 200 and body == png and headers['Content-Type'] == 'image/png'
            assert headers['X-Content-Type-Options'] == 'nosniff' and 'no-store' in headers['Cache-Control']
            assert request('/system/settings/improvement-suggestions/screenshot?id=999&role=sysadmin')[0] == 404
            status, headers, body = submit(query='?mode=mailfail', file_bytes=b'<svg>invalid image</svg>')
            assert status == 302 and all(flag in headers['Location'] for flag in ['improvement_saved=1', 'improvement_mail_failed=1', 'improvement_confirmation_failed=1', 'improvement_screenshot_failed=1'])
            assert database.execute('SELECT COUNT(*) FROM improvement_suggestions').fetchone()[0] == 2
            status, headers, body = submit({'subject': '', 'return_path': '/system?test="<script>"'})
            assert status == 200 and b'Fehlerreferenz' in body and b'<script>' not in body
            assert database.execute('SELECT COUNT(*) FROM improvement_suggestions').fetchone()[0] == 2
            database.close()
            print('improvement suggestion HTTP tests passed')
        finally:
            process.terminate()
            try:
                process.wait(timeout=5)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait()
