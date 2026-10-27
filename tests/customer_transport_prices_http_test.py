"""Only the explicitly started loopback synthetic fixture; never a production URL."""
import http.cookiejar, urllib.request, urllib.parse, json, re, os
from html import unescape
BASE='http://127.0.0.1:'+os.environ.get('WC_PRICE_TEST_PORT','8798')
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def get(path):
    return opener.open(BASE+path).read().decode()
def form(html, ident):
    match=re.search(r'<form id="transport-price-'+str(ident)+r'".*?</form>',html,re.S)
    assert match, 'Missing editable row'
    return {k:unescape(v) for k,v in re.findall(r'name="([^"]+)" value="([^"]*)"',match[0])}
def post(values):
    req=urllib.request.Request(BASE+'/system/customers/transport-price',data=urllib.parse.urlencode(values).encode(),headers={'Accept':'application/json'})
    try: response=opener.open(req)
    except urllib.error.HTTPError as error: response=error
    return response.status,json.loads(response.read())
profile=get('/?id=1&editor=1')
assert '/system/customers/transport-prices?id=1' in profile and 'data-transport-form' not in profile
html=get('/system/customers/transport-prices?id=1&editor=1'); payload=form(html,50)
assert '#customer-tab-leads' in html and 'Zurück zum Kunden' in html
assert 'Auftragsdatum: 21.10.2026' in html and 'Auftragsdatum: 23.10.2026' in html and 'Auftragsdatum: 22.10.2026' not in html and 'CMR · Teilauftrag 1' in html and 'Lieferschein · Teilauftrag 2' in html
assert 'document_id=10' in html and 'document_id=21' in html
assert '8010<br>Graz' in html.replace('\n','')
assert 'title="Speichern"' in html and 'uk-icon="search"' in html and '>Details</a>' not in html
assert 'action="/system/customers/transport-prices"' in html
assert 'transport_page=2' in get('/system/customers/transport-prices?id=1&transport_page=2')
try: get('/system/customers/transport-prices?id=999'); raise AssertionError('Unknown customer accepted')
except urllib.error.HTTPError as error: assert error.code==404
status,result=post(dict(payload,internal_order_number='HTTP-TEST-50',price_eur='74,25'))
assert status==200 and result['ok'] and result['price_eur']=='74.25'
assert 'HTTP-TEST-50' in get('/system/customers/transport-prices?id=1'), 'Reload did not retain number'
lead=get('/system/leads/show?id=50')
assert 'data-transport-price-summary' in lead and '74,25 €' in lead and 'HTTP-TEST-50' in lead and 'Transportpreis gespeichert' in lead and 'ORD-TEST-50' in lead, 'Lead summary/history missing after HTTP save'
assert 'Fatal error' not in lead and '<b>Warning</b>' not in lead
assert post(dict(payload,price_eur='99'))[0]==409, 'Stale form overwrote data'
fresh=form(get('/system/customers/transport-prices?id=1'),50)
assert post(dict(fresh,_csrf='forged',price_eur='1'))[0]==419
assert post(dict(fresh,signature='forged',price_eur='1'))[0]==422
status,result=post(dict(fresh,price_eur='-1'))
assert status==422 and 'price_eur' in result['errors']
assert 'Keine Transportaufträge' in get('/system/customers/transport-prices?id=3')
reader=get('/system/customers/transport-prices?id=1&reader=1')
assert 'data-transport-form' not in reader and 'HTTP-TEST-50' in reader
# A reader cannot use a captured editor form even with the same test session CSRF.
request=urllib.request.Request(BASE+'/system/customers/transport-price',data=urllib.parse.urlencode(dict(fresh,price_eur='1')).encode())
try: opener.open(request); raise AssertionError('Reader POST accepted')
except urllib.error.HTTPError as error: assert error.code==403
get('/system/customers/transport-prices?id=1&editor=1')
print('PASS: actual controller save/reload, stale form, CSRF, signature tamper, field errors, empty/read-only UI, forbidden POST')
