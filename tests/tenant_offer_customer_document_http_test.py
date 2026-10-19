import os,json,subprocess,tempfile,socket,time,urllib.request,urllib.parse,urllib.error,http.cookiejar
from pathlib import Path
from html.parser import HTMLParser
root=Path(__file__).resolve().parent.parent
w=int(os.environ['WECONNECT_DOCUMENT_HTTP_W']);g=int(os.environ['WECONNECT_DOCUMENT_HTTP_G']);checks=[]
def check(ok,label):
 assert ok,label
 checks.append(label)
def sql(query,params=[]):
 r=subprocess.run(['php',str(root/'tests/support/tenant_offer_customer_document_http_sql.php')],input=json.dumps({'sql':query,'params':params}),capture_output=True,text=True,check=True)
 return json.loads(r.stdout)
def snapshot():
 return [sql('SELECT * FROM '+t+' ORDER BY id') for t in ['customer_documents','customer_document_approvals','customer_document_events','tenant_document_review_notifications','audit_logs']]
class Forms(HTMLParser):
 def __init__(self,html):
  super().__init__();self.forms=[];self.current=None;self.feed(html)
 def handle_starttag(self,tag,attrs):
  a=dict(attrs)
  if tag=='form':self.current={'fields':{},'actions':[]};self.forms.append(self.current)
  if self.current is not None and tag in ['input','button'] and a.get('name'):
   if tag=='input':self.current['fields'][a['name']]=a.get('value','')
   if a['name']=='document_action':self.current['actions'].append(a.get('value',''))
 def handle_endtag(self,tag):
  if tag=='form':self.current=None
 def action(self,name):
  f=next(f for f in self.forms if name in f['actions']);return dict(f['fields'],document_action=name)
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
with tempfile.TemporaryDirectory(prefix='weconnect-document-http-',dir='/private/tmp') as tmp:
 with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
 env=os.environ.copy();env['WECONNECT_DOCUMENT_HTTP_SESSIONS']=tmp
 log=open(Path(tmp)/'server.log','w+')
 server=subprocess.Popen(['php','-d','display_errors=0','-S',f'127.0.0.1:{port}','-t',str(root/'public'),str(root/'tests/support/tenant_offer_customer_document_http_router.php')],cwd=root,env=env,stdout=log,stderr=log)
 opener=urllib.request.build_opener(NoRedirect,urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
 def request(path,data=None):
  body=urllib.parse.urlencode(data,doseq=True).encode() if data is not None else None
  req=urllib.request.Request(f'http://127.0.0.1:{port}'+path,body,headers={'Host':'127.0.0.1:8088'})
  try:r=opener.open(req,timeout=20)
  except urllib.error.HTTPError as e:r=e
  return r.status,r.read().decode(),dict(r.headers)
 def login(actor=1,**more):return request('/fixture/session?'+urllib.parse.urlencode(dict(actor=actor,tenant=w,**more)))
 def page(doc=21,offer=1,tenant=w):return request('/system/documents/show?'+urllib.parse.urlencode(dict(id=doc,offer_id=offer,tenant=tenant)))
 def form(action):
  code,html,_=page();assert code==200,(code,html);return Forms(html).action(action)
 def post(data):return request('/system/documents/action',data)
 def deny(data,status,label):
  before=snapshot();result=post(data);check(result[0]==status,label+f' HTTP {status}, got {result[0]} {result[1][:120]}');check(snapshot()==before,label+' no mutation')
 try:
  for _ in range(100):
   try:request('/fixture/session?actor=0');break
   except urllib.error.URLError:time.sleep(.05)
  login();sql('UPDATE customer_documents SET status="draft",public_enabled=0 WHERE id=21')
  f=form('request_review');f.update({'approver_user_ids[]':[1,2],'approval_mode':'all'})
  check('context' in f and 'signature' in f,'actual request form contains signed fields')
  for field,value,status in [('_csrf','bad',419),('signature','bad',403),('id','23',403),('document_action','release',403),('approval_mode','bad',422)]:
   deny(dict(f,**{field:value}),status,'tampered '+field)
  for action in ['restore_version','send_contact','send_internal','release_and_send']:
   deny(dict(f,document_action=action),422,'unfinished action '+action)
  result=post(f);check(result[0]==303,'review starts with 303 redirect');check('tenant='+str(w) in result[2]['Location'] and 'offer_id=1' in result[2]['Location'],'redirect retains tenant offer document')
  check(sql('SELECT status FROM customer_documents WHERE id=21')[0]['status']=='internal_review','review saved')
  check(all(r['status']=='pending' for r in sql('SELECT status FROM tenant_document_review_notifications WHERE review_event_id=(SELECT MAX(id) FROM customer_document_events WHERE document_id=21 AND event_type="review_requested")')),'local HTTP never sends real mail')
  code,html,headers=page();check(code==200 and 'Prüferbenachrichtigung prüfen' in html and '2 ausstehend' in html,'durable pending feedback after real reload');check('no-store' in headers.get('Cache-Control',''),'no cache for page')
  before=snapshot();check(post(f)[0]==303 and snapshot()==before,'HTTP replay does not duplicate review or plan')
  decision=form('approve');check('decision_forms[approve][context]' in decision and 'decision_forms[reject][context]' in decision,'shared comment form contains distinct signed decisions')
  swapped=dict(decision);swapped['decision_forms[approve][signature]']=decision['decision_forms[reject][signature]'];deny(swapped,403,'decision signature swap')
  deny(dict(decision,context=f['context'],signature=f['signature']),403,'ambiguous flat and button signatures')
  decision['comment']=json.dumps({'blocks':[{'type':'paragraph','data':{'text':'Geprüft &amp; bestätigt<br>zweite Zeile'}}]})
  check(post(decision)[0]==303,'normal reviewer approves via actual form');check(sql('SELECT status,comment FROM customer_document_approvals WHERE document_id=21 AND approver_user_id=1')[0]=={'status':'approved','comment':'Geprüft & bestätigt\nzweite Zeile'},'editor stores existing plain text');check(sql('SELECT status FROM customer_documents WHERE id=21')[0]['status']=='internal_review','all mode waits for second reviewer')
  login(3);code,html,_=page();check(code==200 and 'value="approve"' in html and 'value="reject"' in html,'global Sysadmin sees decisions without assignment');check(post(form('approve'))[0]==303,'global Sysadmin immediate approval')
  check(sql('SELECT status FROM customer_documents WHERE id=21')[0]['status']=='approved','Sysadmin ends all mode');check(sql('SELECT status FROM customer_document_approvals WHERE document_id=21 AND approver_user_id=2')[0]['status']=='not_required','no invented reviewer approval')
  release=form('release');check(post(release)[0]==303,'public release actual form');token=sql('SELECT public_token FROM customer_documents WHERE id=21')[0]['public_token'];check(len(token)==64,'public token created')
  revoke=form('revoke');check(post(revoke)[0]==303,'public revoke actual form');check(sql('SELECT status,public_enabled,public_token FROM customer_documents WHERE id=21')[0]=={'status':'revoked','public_enabled':0,'public_token':token},'revoke preserves token and disables access')
  before=snapshot();check(post(release)[0]==303 and snapshot()==before,'old release replay never reopens revoked link')
  # Normal rejection with any mode leaves another pending reviewer; global rejection ends it.
  login();sql('UPDATE customer_documents SET status="draft" WHERE id=21');f=form('request_review');f.update({'approver_user_ids[]':[1,2],'approval_mode':'any'});check(post(f)[0]==303,'any review start');reject=form('reject');reject['comment']='Ablehnung';check(post(reject)[0]==303,'normal rejection');check(sql('SELECT status FROM customer_documents WHERE id=21')[0]['status']=='internal_review','any mode preserves remaining reviewer');login(3);check(post(form('reject'))[0]==303 and sql('SELECT status FROM customer_documents WHERE id=21')[0]['status']=='rejected','global rejection without assignment')
  # Current authorization and account/session checks, including after a signed page was loaded.
  login();f=form('request_review');f.update({'approver_user_ids[]':[1],'approval_mode':'all'})
  sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.approval.request",0)',[w]);deny(f,403,'write right revoked after page');code,html,_=page();check(code==200 and 'value="request_review"' not in html,'revoked write action absent from page');sql('DELETE FROM tenant_user_action_overrides')
  sql('UPDATE customer_documents SET title="Concurrent change" WHERE id=21');deny(f,409,'stale document version')
  f=form('request_review');f.update({'approver_user_ids[]':[1],'approval_mode':'all'});request('/fixture/workspace?tenant='+str(g));request('/fixture/workspace?tenant='+str(w));deny(f,409,'workspace switched away and back')
  for doc,offer,tenant in [(23,1,w),(21,4,w),(24,1,w),(25,1,w),(21,1,g)]:
   code,html,_=page(doc,offer,tenant);check(code in [403,409] and 'FOREIGN' not in html,f'scoped GET {doc}/{offer}/{tenant}')
  for more,label in [({'mfa':'0'},'missing MFA'),({},'revoked device')]:
   login(**more)
   if label=='revoked device':sql('UPDATE user_webauthn_credentials SET revoked_at=NOW() WHERE id=11')
   before=snapshot();check(page()[0]==302 and snapshot()==before,label+' login blocked')
   if label=='revoked device':sql('UPDATE user_webauthn_credentials SET revoked_at=NULL WHERE id=11')
  login(3,view=1);check(page()[0]==403,'own role view required');login(1,impersonate=1);check(page()[0]==403,'impersonation denied')
  login(3);sql('UPDATE users SET status="locked" WHERE id=3');check(page()[0]==302,'locked global account denied');sql('UPDATE users SET status="active" WHERE id=3');login(3);sql('DELETE FROM user_roles WHERE user_id=3');check(page()[0] in [302,403],'revoked global role denied by login or document guard');sql('INSERT INTO user_roles VALUES(3,90)')
  login();
  for key,value in [('APP_ENV','production'),('TENANT_OFFER_READS','0'),('TENANT_WORKSPACE_UI','0')]:
   login();request('/fixture/mode?'+urllib.parse.urlencode({key:value}));before=snapshot();check(page()[0] in [302,404] and post(f)[0] in [302,404] and snapshot()==before,'operational gate '+key)
  request('/fixture/mode');login();
  # Failures before commit expose no internal data and leave no half review.
  sql('UPDATE customer_documents SET status="draft" WHERE id=21');f=form('request_review');f.update({'approver_user_ids[]':[1],'approval_mode':'all'})
  sql("CREATE TRIGGER fail_http_plan BEFORE INSERT ON tenant_document_review_notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='SECRET synthetic database failure'")
  before=snapshot();code,html,_=post(f);check(code==500 and 'SECRET' not in html and snapshot()==before,'atomic plan failure safe HTTP response');sql('DROP TRIGGER fail_http_plan')
  # Separate action rights control both displayed buttons and direct signed writes.
  sql('UPDATE customer_documents SET status="internal_review" WHERE id=21');sql('UPDATE customer_document_approvals SET status="pending" WHERE document_id=21 AND approver_user_id=1')
  decision=form('approve');sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.approval.approve",0)',[w]);code,html,_=page();check(code==200 and 'value="approve"' not in html and 'value="reject"' in html,'only independently granted decision is shown');deny(decision,403,'approve right revoked');sql('DELETE FROM tenant_user_action_overrides')
  bad=form('approve');bad['comment[]']='invalid';deny(bad,422,'array comment');bad=form('approve');bad['comment']=json.dumps({'blocks':[{'type':'unsupported','data':{}}]});deny(bad,422,'unsupported editor block')
  sql('UPDATE customer_documents SET status="approved" WHERE id=21');release=form('release');sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.release",0)',[w]);code,html,_=page();check(code==200 and 'value="release"' not in html and 'Extern freigeben' not in html,'release action and primary shortcut require release right');deny(release,403,'release right revoked');sql('DELETE FROM tenant_user_action_overrides')
  # Export complete, real-controller HTML for independent desktop/mobile comparison.
  out=os.environ.get('DOCUMENT_HTTP_OUT')
  if out:
   d=Path(out);d.mkdir(parents=True,exist_ok=True)
   sql('UPDATE customer_document_approvals SET status="pending" WHERE document_id=21 AND approver_user_id=1');login()
   for status in ['draft','internal_review','approved','released','rejected','revoked']:
    sql('UPDATE customer_documents SET status=? WHERE id=21',[status]);code,html,_=page();assert code==200;(d/(status+'.html')).write_text(html)
    code,old,_=request('/system/documents/show?'+urllib.parse.urlencode(dict(id=21,offer_id=1,tenant=w,baseline=1)));assert code==200;(d/('before-'+status+'.html')).write_text(old)
   login(3);sql('UPDATE customer_documents SET status="internal_review" WHERE id=21');code,html,_=page();assert code==200;(d/'sysadmin.html').write_text(html)
  print(json.dumps({'count':len(checks),'passed':checks,'prior_notification_checks':128,'real_auth_router_csrf':True,'production_route_connected':False,'real_mail_sent':False},ensure_ascii=False,indent=2))
 except Exception:
  log.flush();log.seek(0);print('\n'.join(line for line in log.read().splitlines() if 'Accepted' not in line and 'Closing' not in line)[-4000:],file=__import__('sys').stderr);raise
 finally:
  server.terminate();server.wait(timeout=5);log.close()
