import os,json,subprocess,tempfile,socket,time,urllib.request,urllib.parse,urllib.error,http.cookiejar
from pathlib import Path
from html.parser import HTMLParser
root=Path(__file__).resolve().parent.parent
w=int(os.environ['WECONNECT_DOCUMENT_HTTP_W']);g=int(os.environ['WECONNECT_DOCUMENT_HTTP_G']);checks=[]
out=Path(os.environ.get('DOCUMENT_COMPLETION_HTTP_OUT',str(root/'evidence/http')));out.mkdir(parents=True,exist_ok=True)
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
  super().__init__();self.forms=[];self.current=None;self.select=None;self.textarea=None;self.feed(html)
 def handle_starttag(self,tag,attrs):
  a=dict(attrs)
  if tag=='form':self.current={'fields':{},'actions':[],'action':a.get('action','')};self.forms.append(self.current)
  if self.current is not None and tag in ['input','button'] and a.get('name'):
   if tag=='input' and (a.get('type') not in ['checkbox','radio'] or 'checked' in a):
    if a['name'].endswith('[]'):self.current['fields'].setdefault(a['name'],[]).append(a.get('value',''))
    else:self.current['fields'][a['name']]=a.get('value','')
   if a['name']=='document_action':self.current['actions'].append(a.get('value',''))
  if self.current is not None and tag=='textarea' and a.get('name'):
   self.textarea=a['name'];self.current['fields'][self.textarea]=''
  if self.current is not None and tag=='select' and a.get('name'):
   self.select=(a['name'],'multiple' in a);self.current['fields'][a['name']]=[] if 'multiple' in a else ''
  if self.current is not None and tag=='option' and self.select and 'selected' in a:
   key,multiple=self.select
   if multiple:self.current['fields'][key].append(a.get('value',''))
   else:self.current['fields'][key]=a.get('value','')
 def handle_data(self,data):
  if self.current is not None and self.textarea:self.current['fields'][self.textarea]+=data
 def handle_endtag(self,tag):
  if tag=='textarea':self.textarea=None
  if tag=='select':self.select=None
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
 def request(path,data=None,files=None,host='127.0.0.1:8088'):
  headers={'Host':host};body=urllib.parse.urlencode(data,doseq=True).encode() if data is not None else None
  if files is not None:
   boundary='SyntheticDocumentBoundary';chunks=[]
   for k,v in (data or {}).items():chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
   for filename,binary in files:chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="documents[]"; filename="{filename}"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode()+binary+b'\r\n')
   chunks.append(f'--{boundary}--\r\n'.encode());body=b''.join(chunks);headers['Content-Type']='multipart/form-data; boundary='+boundary
  req=urllib.request.Request(f'http://127.0.0.1:{port}'+path,body,headers=headers)
  try:r=opener.open(req,timeout=25)
  except urllib.error.HTTPError as e:r=e
  return r.status,r.read().decode('utf-8'),dict(r.headers)
 def login(actor=1,**more):return request('/fixture/session?'+urllib.parse.urlencode(dict(actor=actor,tenant=w,**more)))
 def page(doc=21):return request('/system/documents/show?id='+str(doc))
 def form(action,doc=21):
  code,html,_=page(doc);assert code==200,(code,html);return Forms(html).action(action)
 def edit(doc=21):
  code,html,headers=request('/system/documents/edit?id='+str(doc));assert code==200,(code,headers,html)
  return next(f['fields'] for f in Forms(html).forms if f['action']=='/system/documents/edit'),html
 def post(data):return request('/system/documents/action',data)
 # Nutzerauftrag 26.11.2026: im Mandantenweg ersetzt ein Button das Seitenformular; bereits offene alte Formulare bleiben gültig.
 def old_internal(doc=21):
  code,html,_=page(doc);assert code==200,(code,html)
  token=next(f['fields']['_csrf'] for f in Forms(html).forms if '_csrf' in f['fields'])
  return {'_csrf':token,'id':str(doc),'document_action':'send_internal'}
 def mail_page(doc=21):return request('/system/documents/send-internal?'+urllib.parse.urlencode(dict(id=doc,tenant=w)))
 def mail_form(html):return dict(next(f for f in Forms(html).forms if f['action'].startswith('/system/documents/send-internal'))['fields'])
 try:
  for _ in range(40):
   try:request('/fixture/session?actor=0');break
   except OSError:time.sleep(.05)
  code,_,_=login();check(code==200,'synthetic login with real device/MFA checks')
  code,body,_=request('/fixture/import-form');mailform=json.loads(body);check(code==200 and 'signature' in mailform,'customer mail import binds source and workspace')
  csrf=json.loads(login()[1])['csrf'];code,body,_=request('/fixture/import-form');mailform=json.loads(body);mailform['_csrf']=csrf;mailform['csrf_token']=csrf
  check(request('/fixture/import-context',mailform)[0]==200,'signed mail import context accepted without Graph or file write')
  check(request('/fixture/import-context?message=changed-message',mailform)[0]==403,'signed mail source cannot be replaced')
  request('/fixture/workspace?tenant='+str(g));request('/fixture/workspace?tenant='+str(w));check(request('/fixture/import-context',mailform)[0]==409,'mail import detects workspace round trip');login()
  code,body,_=request('/fixture/transition');transition=json.loads(body);check(code==200 and 'documentEditForm' in transition,'preparation signs actual rendered legacy edit state')
  check(json.loads(request('/fixture/transition?stale=1')[1])==[],'preparation never signs a newer row than rendered content')
  check(json.loads(request('/fixture/transition?stale_attachment=1')[1])==[],'preparation never signs unseen replacement attachment metadata')
  # Exercise actual legacy GET routes before the DB boundary switches, then the tenant POST routes.
  binding=sql('SELECT activated_at,is_enabled FROM tenant_document_legacy_binding WHERE id=1')[0]
  sql('UPDATE tenant_document_legacy_binding SET activated_at=NULL,is_enabled=0 WHERE id=1')
  request('/fixture/mode?APP_ENV=local&TENANT_OFFER_READS=0')
  transition_edit,transition_html=edit()
  transition_action=form('send_internal')
  code,legacy_index,_=request('/system/documents')
  transition_upload=next(f['fields'] for f in Forms(legacy_index).forms if f['action']=='/system/documents/upload')
  check('signature' in transition_edit and 'signature' in transition_action and 'signature' in transition_upload,'actual preactivation edit action and upload forms carry invisible bindings')
  sql('UPDATE tenant_document_legacy_binding SET activated_at=?,is_enabled=? WHERE id=1',[binding['activated_at'],binding['is_enabled']])
  # Keep the pilot off: selection must now come from the database release itself.
  request('/fixture/mode?APP_ENV=local&TENANT_OFFER_READS=0')
  transition_edit.update(customer_id='1',customer_contact_id='',offer_id='',title='Übergangseingabe',subject='Übergang',body_html='<p>Vor Umschaltung erfasst</p>',document_date='2026-10-16',responsible_user_id='1',responsible_user_original='1',save_action='save')
  code,_,_=request('/system/documents/edit',transition_edit)
  check(code==303 and sql('SELECT title FROM customer_documents WHERE id=21')[0]['title']=='Übergangseingabe','preactivation edit submits once after real route switch')
  before=snapshot();transition_action.update({'internal_user_ids[]':[2],'mail_message':'Alter Stand','mail_subject':'Nicht versenden'})
  check(post(transition_action)[0]==409 and snapshot()==before,'preactivation action rejects content changed after original display')
  transition_upload.update(customer_id='1',offer_id='',customer_contact_id='')
  code,_,_=request('/system/documents/upload',transition_upload,[('Übergang.txt',b'Preactivation upload')])
  check(code==303,'preactivation upload submits after route switch')
  request('/fixture/mode?APP_ENV=local&TENANT_OFFER_READS=1')
  unsigned=dict(transition_edit);unsigned.pop('context');unsigned.pop('signature');before=snapshot()
  check(request('/system/documents/edit',unsigned)[0]==409 and snapshot()==before,'unsigned historical edit never adopts a deployment baseline as browser version')
  unsigned=dict(transition_action);unsigned.pop('context');unsigned.pop('signature');before=snapshot()
  check(post(unsigned)[0]==409 and snapshot()==before,'unsigned historical action never sends or changes current content')
  code,html,_=page();check(code==200,'id-only existing email link resolves owner tenant')
  check(request('/system/documents/show?id=21&tenant='+str(g))[0]==403,'conflicting URL tenant rejected')
  check(request('/system/documents/show?id=21&offer_id=4')[0]==403,'conflicting offer rejected')
  f,html=edit();check('Anschreiben bearbeiten' in html and 'data-document-tenant' in html,'existing edit form and tenant search context rendered')
  # Preserve the existing action bar, rich HTML field and document date through real HTTP.
  values=dict(customer_id='1',customer_contact_id='',offer_id='1',title='HTTP Brief',subject='HTTP Betreff',body_html='<p>HTTP Brieftext</p>',document_date='2026-10-16',responsible_user_id='',responsible_user_original='1',save_action='save')
  f.update(values);code,_,headers=request('/system/documents/edit',f);check(code==303,'edit saves through production route')
  row=sql('SELECT * FROM customer_documents WHERE id=21')[0];check(row['title']=='HTTP Brief' and row['status']=='draft' and row['public_enabled']==0,'saved data and status persisted')
  versions=len(sql('SELECT * FROM customer_document_versions WHERE document_id=21'));check(request('/system/documents/edit',f)[0]==303 and len(sql('SELECT * FROM customer_document_versions WHERE document_id=21'))==versions,'HTTP save retry adds no version')
  stale,_=edit();stale.update(values,responsible_user_original='',body_html='<p>Ungespeicherter eigener Text</p>')
  sql('UPDATE customer_documents SET title="Parallel gespeichert" WHERE id=21')
  code,recovered,_=request('/system/documents/edit',stale);check(code==409 and 'Ungespeicherter eigener Text' in recovered,'stale form retains submitted rich text')
  check(sql('SELECT title FROM customer_documents WHERE id=21')[0]['title']=='Parallel gespeichert','stale form does not overwrite parallel save')
  f,_=edit();f.update(values,responsible_user_original='',offer_id='');check(request('/system/documents/edit',f)[0]==303,'offer reference can be removed')
  check(sql('SELECT offer_id FROM customer_documents WHERE id=21')[0]['offer_id'] is None and page()[0]==200,'unbound page and existing id link remain usable')
  # Nutzerauftrag 26.11.2026: „Intern senden“ auf der Bearbeitungsseite speichert und öffnet das vorhandene Formular.
  f,html=edit();check('name="save_action" value="save_internal"' in html or ('value="save_internal"' in html and 'Intern senden' in html),'edit page offers internal send in existing action bar')
  f.update(values,responsible_user_original='',offer_id='',title='Intern senden HTTP',save_action='save_internal');code,_,headers=request('/system/documents/edit',f);location=headers.get('Location','')
  check(code==303 and '/system/documents/send-internal?' in location and 'saved=1' in location and sql('SELECT title FROM customer_documents WHERE id=21')[0]['title']=='Intern senden HTTP','internal send button saves draft before opening the internal mail page')
  code,html,_=request(location);check(code==200 and 'Dokument intern senden' in html and 'name="to_user_ids[]"' in html,'internal mail page opens after saving')
  code,html,_=page();check(code==200 and 'id="document-send-internal"' in html and '/system/documents/send-internal?' in html and 'value="send_internal"' not in html,'show page offers internal mail page instead of side form')
  # Nutzerauftrag 26.11.2026: Vorschau unter Dokumentdaten; rechts Freigabe & Versand, Interne Freigabe, Downloads, Verlauf.
  main,aside=html.split('<aside',1)
  check('id="document-preview"' in main and 'w-document-preview__frame' in main and '/system/documents/pdf?id=21&amp;disposition=inline' in main,'letter preview embedded below document data')
  check(all(x in aside for x in ['id="document-release"','id="document-approval"','>Downloads</h3>','>Verlauf</h3>']) and aside.index('id="document-release"')<aside.index('id="document-approval"')<aside.index('>Downloads</h3>')<aside.index('>Verlauf</h3>') and 'id="document-approval"' not in main,'right column order release, approval, downloads, history')
  sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.send.internal",0)',[w]);code,html,_=request('/system/documents/edit?id=21')
  check(code==200 and 'value="save_internal"' not in html,'internal send button hidden without internal send right');sql('DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=? AND action_code="action.offers.documents.send.internal"',[w])
  code,html,_=request('/system/documents/edit?id=0');check(code==200 and 'value="save_internal"' not in html,'internal send button absent while creating a new letter')
  code,html,_=request('/system/documents/edit?id=21');undo=Forms(html).action('restore_version');check(post(undo)[0]==303,'restore uses existing undo/version form')
  f,_=edit(0);f.update(values,offer_id='',offer_company_id='1',responsible_user_original='');code,_,headers=request('/system/documents/edit',f);check(code==303,'new letter through same edit route')
  created=int(urllib.parse.parse_qs(urllib.parse.urlparse(headers['Location']).query)['id'][0]);check(created>0 and sql('SELECT tenant_id FROM customer_documents WHERE id=?',[created])[0]['tenant_id']==w,'new letter belongs to selected tenant')
  code,html,_=request('/system/documents');check(code==200 and 'Kundendokumente' in html,'full existing document overview')
  upload=next(f['fields'] for f in Forms(html).forms if f['action']=='/system/documents/upload');upload.update(customer_id='1',customer_contact_id='',offer_id='')
  code,_,headers=request('/system/documents/upload',upload,[('HTTP-Test.txt',b'Synthetic uploaded content')]);check(code==303,'real PHP multipart upload')
  uploaded=int(urllib.parse.parse_qs(urllib.parse.urlparse(headers['Location']).query)['id'][0]);code,body,_=request('/system/documents/download?id='+str(uploaded));check(code==200 and body=='Synthetic uploaded content','real stored upload downloads exact bytes')
  before=len(sql('SELECT id FROM customer_documents'));check(request('/system/documents/upload',upload,[('HTTP-Test.txt',b'Synthetic uploaded content')])[0]==303 and len(sql('SELECT id FROM customer_documents'))==before,'multipart replay creates no duplicate file record')
  def upload_form():
   code,html,_=request('/system/documents');assert code==200
   fields=next(f['fields'] for f in Forms(html).forms if f['action']=='/system/documents/upload');fields.update(customer_id='1',customer_contact_id='',offer_id='');return fields
  before=len(sql('SELECT id FROM customer_documents'));code,_,headers=request('/system/documents/upload',upload_form(),[('Erste.txt',b'Partial batch success'),('Zweite.bin',bytes(range(256)))]);
  check(code==303 and 'upload_error=' in headers['Location'] and len(sql('SELECT id FROM customer_documents'))==before+1,'multipart batch preserves first success and reports second failure')
  oldfiles=set((root/'storage/customer_documents').rglob('*'));before=snapshot()
  sql("CREATE TRIGGER fail_http_upload BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic private audit failure'")
  code,_,headers=request('/system/documents/upload',upload_form(),[('Rollback.txt',b'Never kept after failed audit')]);sql('DROP TRIGGER fail_http_upload')
  check(code==303 and snapshot()==before and set((root/'storage/customer_documents').rglob('*'))==oldfiles,'upload audit failure rolls back record and removes moved file')
  check('private' not in headers['Location'] and 'SQLSTATE' not in headers['Location'],'upload database failure does not disclose diagnostics')
  uploaddenied=upload_form();sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.upload",0)',[w]);before=snapshot();code,_,_=request('/system/documents/upload',uploaddenied,[('Denied.txt',b'No write')]);check(code==303 and snapshot()==before,'open upload form rechecks revoked right');sql('DELETE FROM tenant_user_action_overrides')
  sql('UPDATE customer_documents SET status="released",public_enabled=1,public_token=REPEAT("c",64) WHERE id=?',[uploaded]);check(request('/dokument?token='+'c'*64)[0]==200,'existing public portal route')
  code,body,_=request('/dokument/download?token='+'c'*64);check(code==200 and body=='Synthetic uploaded content','existing public download route')
  check(request('/dokument/download?token='+'c'*64,host='weconnect.global-mind.at')[0]==404,'public route refuses foreign tenant host')
  sql('UPDATE customer_documents SET public_enabled=0 WHERE id=?',[uploaded]);check(request('/dokument/download?token='+'c'*64)[0]==404,'revocation immediately invalidates existing public URL')
  code,body,_=request('/system/documents/customer-search?q=Wenzel&tenant='+str(w));check(code==200 and json.loads(body)['items'],'document-specific customer livesearch')
  code,body,_=request('/system/documents/offer-search?customer_id=1&tenant='+str(w));check(code==200 and all(item['id']!=4 for item in json.loads(body)['items']),'offer livesearch preserves tenant boundary')
  sql('UPDATE customer_documents SET status="draft",public_enabled=0 WHERE id=21')
  f=old_internal();f.update({'internal_user_ids[]':['2'],'mail_message':'Interne Information','mail_subject':'HTTP intern'});code,html,_=post(f);check(code==409,'already open old internal form asks for confirmation')
  f=Forms(html).action('send_internal');check(post(f)[0]==303,'confirmed old internal form still creates durable plan')
  code,html,_=mail_page();check(code==200 and all(n in html for n in ['name="to_user_ids[]"','name="cc_user_ids[]"','name="bcc_user_ids[]"','name="reply_to_email"','Archiv-BCC','Interner Versandverlauf']),'internal mail page renders recipients, envelope and history')
  (out/'send-internal.html').write_text(html)
  mf=mail_form(html);mf.update({'to_user_ids[]':[''],'subject':'HTTP intern','mail_message':'Bitte prüfen'});before=snapshot();code,errorhtml,_=request('/system/documents/send-internal?'+urllib.parse.urlencode(dict(id=21,tenant=w)),mf)
  check(code==422 and 'mindestens einen Empfänger' in errorhtml and 'document-mail-to_user_ids-error' in errorhtml and snapshot()==before,'missing recipient marked at field without write')
  (out/'send-internal-error.html').write_text(errorhtml)
  mf=mail_form(errorhtml);mf.update({'to_user_ids[]':['1'],'subject':'HTTP intern','mail_message':'Bitte prüfen'});before=snapshot();code,errorhtml,_=request('/system/documents/send-internal?'+urllib.parse.urlencode(dict(id=21,tenant=w)),mf)
  check(code==422 and 'lokalen Testinstallation gesperrt' in errorhtml and 'HTTP intern' in errorhtml and snapshot()==before,'local installation never sends and keeps entered values')
  bad=dict(mf,signature='bad');before=snapshot();check(request('/system/documents/send-internal?'+urllib.parse.urlencode(dict(id=21,tenant=w)),bad)[0]==403 and snapshot()==before,'tampered internal mail form rejected')
  sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.download",0)',[w]);check(mail_page()[0]==403,'internal mail page needs download right')
  code,html,_=page();check('id="document-send-internal"' not in html and 'id="document-preview"' not in html,'show page hides internal mail and preview without download right');sql('DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=? AND action_code="action.offers.documents.download"',[w])
  sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.send.internal",0)',[w]);check(mail_page()[0]==403,'internal mail page needs internal send right');sql('DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=? AND action_code="action.offers.documents.send.internal"',[w])
  queued=sql('SELECT * FROM tenant_document_deliveries WHERE document_id=21 ORDER BY id DESC LIMIT 1')[0];check(queued['status']=='pending','local HTTP cannot invoke real transport')
  sql('UPDATE tenant_document_deliveries SET status="uncertain",started_at=NOW(6) WHERE id=?',[queued['id']])
  code,html,_=page();check(code==200 and 'Versandklärung' in html and 'data-editor-type="mail"' in html,'approved reconciliation area uses existing mail editor')
  (out/'reconciliation.html').write_text(html)
  f=form('reconcile');invalid=dict(f,resolution='confirmed_not_sent',proof='Erhaltener Beleg',comment='');code,errorhtml,_=post(invalid);check(code==422 and 'Erhaltener Beleg' in errorhtml and 'Versandbeleg und Begründung' in errorhtml,'reconciliation validation keeps entered evidence')
  f=form('reconcile');f.update(resolution='confirmed_not_sent',proof='Synthetic transport trace',comment='Nachweis geprüft');before=len(sql('SELECT * FROM tenant_document_deliveries'));check(post(f)[0]==303,'signed administrative reconciliation route')
  check(len(sql('SELECT * FROM tenant_document_deliveries'))==before,'reconciliation creates no new delivery')
  f=form('request_review');f.update({'approver_user_ids[]':[2],'approval_mode':'all'});check(post(f)[0]==303,'review request remains connected')
  login(3);f=form('approve');check(post(f)[0]==303 and sql('SELECT status FROM customer_documents WHERE id=21')[0]['status']=='approved','global Sysadmin immediate approval via actual route')
  login();f=form('release_and_send');f.update(recipient_email='synthetic@example.invalid',mail_subject='Freigabe HTTP',mail_message='Das Dokument steht bereit.');check(post(f)[0]==303,'combined release and send via actual form')
  check(sql('SELECT status FROM customer_documents WHERE id=21')[0]['status']=='released','combined release persisted')
  f=form('revoke');bad=dict(f,signature='bad');before=snapshot();check(post(bad)[0]==403 and snapshot()==before,'tampered new form never falls back to legacy')
  bad=dict(f);bad.pop('csrf_token',None);bad.pop('_csrf',None);before=snapshot();check(post(bad)[0] in [400,403,419] and snapshot()==before,'CSRF remains enforced')
  request('/fixture/workspace?tenant='+str(g));request('/fixture/workspace?tenant='+str(w));check(post(f)[0]==409,'open signed action detects workspace round trip')
  login();sql('UPDATE users SET status="locked" WHERE id=1');check(page()[0] in [302,403],'locked account cannot use document routes');sql('UPDATE users SET status="active" WHERE id=1');login()
  exec(compile((root/'tests/support/tenant_customer_document_recovery_http_cases.py').read_text(), 'recovery_http_cases', 'exec'),globals())
  # Own document write with concrete offer read must work through the deployed routes.
  login()
  sql("UPDATE tenant_role_offer_scopes SET scope_mode='all_read' WHERE tenant_id=? AND role_id=1",[w])
  sql('DELETE FROM tenant_offer_creators WHERE user_id=1');sql('DELETE FROM tenant_offer_assignments WHERE user_id=1')
  sql("INSERT INTO tenant_user_permission_overrides VALUES(1,?,'offers',2) ON DUPLICATE KEY UPDATE access_level=2",[w])
  sql('UPDATE customer_documents SET offer_id=1,status="draft",public_enabled=0 WHERE id=21')
  f,_=edit();f.update(values,offer_id='1',responsible_user_original='')
  check(request('/system/documents/edit',f)[0]==303,'offer-read HTTP edit persists bound document')
  check(sql('SELECT offer_id,title FROM customer_documents WHERE id=21')[0]=={'offer_id':1,'title':'HTTP Brief'},'offer-read HTTP edit reloads persisted data')
  f=upload_form();f['offer_id']='1'
  code,_,headers=request('/system/documents/upload',f,[('OfferRead.txt',b'Bound upload with offer read')])
  check(code==303 and 'upload_error=' not in headers['Location'],'offer-read bound multipart upload')
  bound=int(urllib.parse.parse_qs(urllib.parse.urlparse(headers['Location']).query)['id'][0])
  check(sql('SELECT offer_id FROM customer_documents WHERE id=?',[bound])[0]['offer_id']==1,'offer-read uploaded record remains bound')
  check(request('/system/documents/download?id='+str(bound))[1]=='Bound upload with offer read','offer-read bound upload downloads exact bytes')
  code,html,_=page();check(code==200 and Forms(html).action('request_review'),'offer-read HTTP detail exposes authorized action')
  f,_=edit();f.update(values,offer_id='1',responsible_user_original='')
  sql("INSERT INTO tenant_user_permission_overrides VALUES(1,?,'documents',2) ON DUPLICATE KEY UPDATE access_level=2",[w])
  before=snapshot();check(request('/system/documents/edit',f)[0]==403 and snapshot()==before,'offer-read HTTP write rejects withdrawn document write')
  code,html,_=request('/system/documents');check(code==200 and not any(x['action']=='/system/documents/upload' for x in Forms(html).forms),'no upload form with document read only')
  sql("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code IN ('offers','documents')")
  out=Path(os.environ.get('DOCUMENT_COMPLETION_HTTP_OUT',str(root/'evidence/http')));out.mkdir(parents=True,exist_ok=True)
  for name,path in [('mail-customer','/fixture/mail-assign'),('before-mail-customer','/fixture/mail-assign?before=1'),('mail-lead','/fixture/mail-assign?target=lead'),('before-mail-lead','/fixture/mail-assign?target=lead&before=1'),('show','/system/documents/show?id=21'),('edit','/system/documents/edit?id=21'),('create','/system/documents/edit'),('index','/system/documents'),('before-edit','/system/documents/edit?id=21&baseline=edit'),('before-create','/system/documents/edit?baseline=edit'),('before-index','/system/documents?baseline=index'),('customer-panel','/fixture/panels?kind=customer'),('before-customer-panel','/fixture/panels?kind=customer&before=1'),('offer-panel','/fixture/panels?kind=offer'),('before-offer-panel','/fixture/panels?kind=offer&before=1')]:
   code,html,_=request(path);check(code==200,'browser fixture '+name);(out/(name+'.html')).write_text(html)
  print(json.dumps({'count':len(checks),'passed':checks,'production_routes':True,'real_mail_sent':False},ensure_ascii=False,indent=2))
 except BaseException:
  log.seek(0);print(log.read(),file=__import__('sys').stderr);raise
 finally:
  server.terminate();server.wait(timeout=5);log.close()
