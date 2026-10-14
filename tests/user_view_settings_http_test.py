"""Run only against tests/support/user_view_settings_router.php on loopback."""
import http.cookiejar, json, re, urllib.parse, urllib.request, urllib.error
base='http://127.0.0.1:8876'
def client(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def request(opener,path,data=None):
    payload=urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response=opener.open(base+path,payload)
        return response.status,response.read().decode()
    except urllib.error.HTTPError as error: return error.code,error.read().decode()
def token(html): return re.search(r'name="csrf" value="([a-f0-9]+)"',html).group(1)
a=client();b=client()
status,html=request(a,'/system/view-settings?actor=1');assert status==200
csrf=token(html)
assert 'Angebotsart bei neuen Angeboten' in html and 'Jahresofferte' in html and 'Tagespreisofferte' in html
assert request(a,'/system/view-settings',{'csrf':'invalid','list_length':'25','customer_list_length':'100'})[0]==403
assert request(a,'/system/view-settings',{'csrf':csrf,'list_length':'999','customer_list_length':'500'})[0]==422
status,html=request(a,'/system/view-settings',{'csrf':csrf,'list_length':'50','customer_list_length':'250','offer_pdf_template':'daily','user_id':'3'});assert status==200 and 'Ansichtseinstellungen gespeichert.' in html
status,html=request(a,'/system/view-settings');assert 'value="50" selected' in html and 'value="250" selected' in html and 'value="daily" selected' in html
status,html=request(b,'/system/view-settings?actor=2');assert status==200 and 'value="0" selected' in html
for path,expected in [('/system/leads',50),('/system/customers',250),('/system/leads?per_page=25',25),('/system/revenue/bookings',50)]:
    status,body=request(a,path);data=json.loads(body);assert data['query']['per_page']==str(expected),(path,data)
request(a,'/system/leads?q=synthetic&page=7&per_page=25')
request(a,'/system/view-settings',{'csrf':csrf,'list_length':'100','customer_list_length':'500'})
status,body=request(a,'/system/leads');data=json.loads(body)
assert data['query']['q']=='synthetic' and data['query']['per_page']=='100' and data['pagination']['page']==1
assert 'value="daily" selected' in request(a,'/system/view-settings')[1], 'Older form erased offer default'
assert request(a,'/system/view-settings',{'csrf':csrf,'list_length':'25','customer_list_length':'100','offer_pdf_template':'invalid'})[0]==422
assert 'value="daily" selected' in request(a,'/system/view-settings')[1]
request(a,'/system/view-settings',{'csrf':csrf,'list_length':'100','customer_list_length':'500','offer_pdf_template':'annual'})
assert 'value="annual" selected' in request(a,'/system/view-settings')[1]
c=client();status,body=request(c,'/system/view-settings?actor=1');assert 'value="100" selected' in body
assert request(a,'/system/view-settings?actor=3')[0]==403
assert request(a,'/system/view-settings',{'csrf':csrf,'list_length':'25','customer_list_length':'100'})[0]==403
print('HTTP controller: save/reload, second session, user isolation, account activity, CSRF, invalid input and filter defaults passed.')
