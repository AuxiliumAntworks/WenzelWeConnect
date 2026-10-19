"""Against the loopback-only synthetic login_branding_router.php on port 8906."""
import urllib.request, urllib.error

def get(path):
    try:
        r=urllib.request.urlopen('http://127.0.0.1:8906'+path,timeout=5)
    except urllib.error.HTTPError as error:
        r=error
    return r.status, dict(r.headers), r.read().decode()

status,headers,html=get('/system/login?tenant=9&scope=9&oauth_error=%3Cscript%3Ealert(1)%3C/script%3E')
assert status==200 and 'private, no-store' in headers['Cache-Control']
assert 'alt="Global Mind"' in html and 'Global Mind WeMail' in html
assert 'Wenzel Angebots-' not in html and '&lt;script&gt;alert(1)&lt;/script&gt;' in html
assert '/asset/login-logo?v=login-' in html and '/asset/login-background?v=login-' in html
assert '/asset/favicon?v=login-' in html and 'href="/system/login/microsoft/start"' in html
status,headers,html=get('/system/login/password/')
assert status==200 and 'Global Mind WeMail' in html and 'name="_csrf"' in html
assert 'autocomplete="current-password"' in html and 'autocomplete="username"' in html
status,headers,body=get('/asset/login-logo?tenant=9&scope=9&v=other')
assert status==200 and 'Global Mind' in body and 'viewBox="0 0 300 78"' in body
assert headers['Cache-Control']=='private, no-store' and headers['X-Content-Type-Options']=='nosniff'
assert get('/asset/login-background')[0]==404
print('Login HTTP: real Microsoft/password markup, escaping, CSRF, host-bound media and content-versioned assets passed.')
