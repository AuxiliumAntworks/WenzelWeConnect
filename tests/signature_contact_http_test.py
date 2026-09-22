"""Exercise the real signature bootstrap with an isolated, in-memory database."""
import http.client
import pathlib
import socket
import subprocess
import tempfile
import time

root = pathlib.Path(__file__).resolve().parents[1]

def php_string(value):
    return "'" + str(value).replace('\\', '\\\\').replace("'", "\\'") + "'"

with tempfile.TemporaryDirectory(prefix='signature-http-') as tmp:
    router = pathlib.Path(tmp) / 'router.php'
    router.write_text("""<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$mount = ($path === '/signatur' || str_starts_with($path, '/signatur/')) ? '/signatur' : '';
// Emulate the SCRIPT_NAME supplied by Apache/Nginx after its internal rewrite.
$_SERVER['SCRIPT_NAME'] = $mount.'/index.php';
if ($path === $mount.'/logo.svg') {
    header('Content-Type: image/svg+xml');
    readfile(ROOT.'/public/signatur/logo.svg');
    return;
}
if ($path === $mount.'/contact.css') {
    header('Content-Type: text/css');
    readfile(ROOT.'/public/signatur/contact.css');
    return;
}
require ROOT.'/app/bootstrap.php';
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY, name TEXT, email TEXT, is_active INTEGER, deleted_at TEXT)');
$pdo->exec("INSERT INTO wenzel_contacts VALUES (1,'Jörg Test','j.test@example.test',1,NULL)");
$pdo->exec('ALTER TABLE wenzel_contacts ADD COLUMN email_secondary TEXT');
$pdo->exec("INSERT INTO wenzel_contacts VALUES (2,'Anja Test','sales@example.test',1,NULL,'anja@example.test'),(3,'Justyna Test','sales@example.test',1,NULL,'justyna@example.test')");
$reflection = new ReflectionClass(App\\Core\\Database::class);
$reflection->getProperty('pdo')->setValue(null, $pdo);
if (($_SERVER['HTTP_X_TEST_FRONT_CONTROLLER'] ?? '') === 'main') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $router = require ROOT.'/app/Http/routes.php';
    if (!$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'])) {
        http_response_code(405);
        header('Allow: GET, HEAD');
    }
    return;
}
require ROOT.'/public/signatur/index.php';
""".replace('ROOT', php_string(root)), encoding='utf-8')
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    with (pathlib.Path(tmp) / 'server.log').open('w+') as log:
        process = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', str(root / 'public/signatur'), str(router)], stdout=log, stderr=log)
        try:
            for attempt in range(50):
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=.1):
                        break
                except OSError:
                    time.sleep(.1)
            else:
                raise RuntimeError('Local PHP test server did not start')

            def request(path, method='GET'):
                conn = http.client.HTTPConnection('127.0.0.1', port, timeout=10)
                conn.request(method, mount + path, headers={'X-Test-Front-Controller': entry})
                response = conn.getresponse()
                body = response.read()
                result = response.status, dict((k.lower(), v) for k, v in response.getheaders()), body
                conn.close()
                return result

            for mount, entry in [('', 'dedicated'), ('/signatur', 'dedicated'), ('/signatur', 'main')]:
                status, headers, body = request('/')
                assert status == 200 and 'Der Pfad ist nicht vollständig.'.encode() in body
                assert headers['cache-control'] == 'no-store'
                assert 'noindex' in headers['x-robots-tag']
                assert headers['referrer-policy'] == 'no-referrer'
                assert 'set-cookie' not in headers
                assert f'href="{mount}/contact.css?v=20260917-stable-width"'.encode() in body
                assert f'src="{mount}/logo.svg"'.encode() in body
                if mount:
                    assert request('')[0] == 200
                assert request('/contact.css')[0] == 200
                status, headers, body = request('/logo.svg')
                assert status == 200 and 'image/svg+xml' in headers['content-type'] and b'<svg' in body
                assert request('/robots.txt')[2] == b'User-agent: *\nDisallow: /\n'
                status, headers, body = request('/j.test%40example.test')
                assert status == 200 and 'Jörg Test'.encode() in body and b'Kontakt speichern' in body
                assert f'href="{mount}/index.php?contact=j.test%40example.test&amp;download=1"'.encode() in body
                status, headers, body = request('/index.php?contact=j.test%40example.test&download=1')
                assert status == 200 and headers['content-type'] == 'text/vcard; charset=UTF-8'
                assert headers['content-disposition'] == "attachment; filename=\"TestJoerg.vcf\"; filename*=UTF-8''TestJ%C3%B6rg.vcf"
                assert headers['cache-control'] == 'no-store' and body.startswith(b'BEGIN:VCARD\r\n')
                assert body.endswith(b'END:VCARD\r\n') and b'<!doctype' not in body
                status, headers, body = request('/index.php?contact=j.test%40example.test&download=1', 'HEAD')
                assert status == 200 and body == b'' and 'text/vcard' in headers['content-type']
                for path in ['/missing@example.test', '/missing@example.test?download=1', '/system', '/system/login', '/.env', '/j.test%0D%0A@example.test']:
                    status, headers, body = request(path)
                    assert status == 404, (path, status)
                    assert 'content-disposition' not in headers
                status, headers, body = request('/anja@example.test')
                assert status == 200 and b'Anja Test' in body and b'Justyna Test' not in body
                assert b'contact=anja%40example.test&amp;download=1' in body and b'contact_id' not in body
                status, headers, body = request('/index.php?contact=justyna%40example.test&download=1')
                assert status == 200 and b'FN:Justyna Test' in body and b'anja@example.test' not in body
                assert b'EMAIL;TYPE=INTERNET,WORK:sales@example.test' in body
                assert b'EMAIL;TYPE=INTERNET,WORK:justyna@example.test' in body
                assert request('/sales@example.test')[0] == 404
                assert request('/index.php?contact=sales%40example.test&download=1')[0] == 404
                assert request('/sales@example.test/2')[0] == 404
                for method in ['POST', 'PUT', 'DELETE']:
                    status, headers, body = request('/j.test@example.test', method)
                    assert status == 405 and headers['allow'] == 'GET, HEAD'
            print('signature contact HTTP tests passed')
        finally:
            process.terminate()
            process.wait(timeout=10)
