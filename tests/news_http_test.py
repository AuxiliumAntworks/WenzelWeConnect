"""Run only against the isolated preview router on loopback; never production."""
import http.cookiejar, urllib.request, urllib.parse, urllib.error
from html.parser import HTMLParser
BASE='http://127.0.0.1:8146'
class Fields(HTMLParser):
    def __init__(self): super().__init__(); self.fields={}
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='input' and a.get('type')=='hidden': self.fields[a['name']]=a.get('value','')
def client(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def req(c,path,data=None):
    try:
        r=c.open(BASE+path,urllib.parse.urlencode(data).encode() if data is not None else None)
        return r.status,r.read().decode(),r.url
    except urllib.error.HTTPError as e: return e.code,e.read().decode(),e.url
c=client();code,html,_=req(c,'/system/news/edit?test_actor=1');assert code==200
f=Fields();f.feed(html)
data=f.fields|dict(title='HTTP-Test',body_html='<p>Prüfung {news.author}</p>',tenant_id='1',status='draft',news_date='2026-10-12',news_time='15:00')
assert req(c,'/system/news/save',data|{'_csrf':'invalid'})[0]==403
assert req(c,'/system/news/save',data|{'signature':'invalid'})[0]==403
code,html,_=req(c,'/system/news/save',data|{'body_html':''});assert code==422 and 'HTTP-Test' in html and 'Bitte News-Text' in html
code,html,url=req(c,'/system/news/save',data);assert code==200 and 'saved=1' in url and 'HTTP-Test' in html
news_id=urllib.parse.parse_qs(urllib.parse.urlsplit(url).query)['id'][0]
# Replay redirects to the same persisted record.
assert req(c,'/system/news/save',data)[2]==url
assert req(c,'/system/news/save',data|{'title':'Changed replay'})[0]==409
for actor in [2,4,5]:
    reader=client();assert req(reader,f'/system/news/manage?test_actor={actor}')[0]==403
    assert req(reader,'/system/news/edit')[0]==403
    assert req(reader,'/system/news/save',data)[0]==403
    assert req(reader,'/system/news/image-upload',data)[0]==403
    assert req(reader,f'/system/news/show?id={news_id}')[0]==403
print('PASS: HTTP controller CSRF, signed form, validation preserves input, save/reload/replay, role denial and draft isolation')
