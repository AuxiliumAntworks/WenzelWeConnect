#!/usr/bin/env python3
"""Real-auth HTTP integration on an owned, socket-only synthetic MariaDB. No production bootstrap."""
import base64, hashlib, html, http.cookiejar, json, os, re, secrets, shutil, socket, subprocess, tempfile, time
from pathlib import Path
import urllib.request, urllib.error, urllib.parse
ROOT=Path(__file__).resolve().parents[1]
FIXTURE=ROOT/'tests/support/tenant_document_rights_fixture.php'
ROUTER=ROOT/'tests/support/tenant_document_rights_router.php'
PATH='/system/tenant-actions'
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
def forms(body):
    result={}
    for block in re.findall(r'<form\b.*?</form>',body,re.S):
        values={html.unescape(k):html.unescape(v) for k,v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"',block)}
        for key,options in re.findall(r'<select[^>]*name="([^"]+)"[^>]*>(.*?)</select>',block,re.S):
            selected=re.search(r'<option value="([^"]+)" selected',options)
            if selected: values[html.unescape(key)]=html.unescape(selected.group(1))
        if 'context' in values: result['documents' if 'document_rights' in values else 'offers']=values
    return result
def run():
    checks=[]
    evidence=ROOT/"evidence/http";evidence.mkdir(parents=True,exist_ok=True)
    def export(name,body): (evidence/(name+".html")).write_text(body)
    with tempfile.TemporaryDirectory(prefix='weconnect-doc-rights-',dir='/private/tmp') as temp:
        env=os.environ.copy();env.update(APP_ENV='local',TENANT_WORKSPACE_UI='0',TENANT_PERMISSION_UI='1',
            WECONNECT_DOCUMENT_RIGHTS_TEST_DB='weconnect_doc_rights_ui_'+secrets.token_hex(6),WECONNECT_DOCUMENT_RIGHTS_TEST_SESSIONS=temp)
        def db(action,sql=None):
            r=subprocess.run(['php',str(FIXTURE),action],cwd=ROOT,env=env,input=json.dumps({'sql':sql}),text=True,capture_output=True)
            if r.returncode: raise RuntimeError(r.stderr)
            return json.loads(r.stdout) if r.stdout else None
        def state(): return hashlib.sha256(json.dumps(db('snapshot'),sort_keys=True).encode()).hexdigest()
        db('create'); server=None
        try:
            with socket.socket() as sock: sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
            with open(Path(temp)/'http.log','w+') as log:
                server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROUTER)],cwd=ROOT,env=env,stdout=log,stderr=log)
                opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
                def request(path,post=None):
                    req=urllib.request.Request(f'http://127.0.0.1:{port}'+path,None if post is None else urllib.parse.urlencode(post,doseq=True).encode())
                    try: response=opener.open(req,timeout=20)
                    except urllib.error.HTTPError as error: response=error
                    with response: return response.status,response.headers,response.read().decode()
                def check(value,name):
                    if not value:
                        log.flush();raise AssertionError(name+'\n'+(Path(temp)/'http.log').read_text()[-2500:])
                    checks.append(name)
                for _ in range(100):
                    try: request('/fixture/session?actor=1');break
                    except urllib.error.URLError: time.sleep(.05)
                def page(kind='role',subject=1,tenant=1): return request(PATH+f'?tenant={tenant}&type={kind}&subject={subject}')
                def getforms(kind='role',subject=1,tenant=1):
                    status,headers,body=page(kind,subject,tenant);check(status==200,'page '+kind+' '+str(subject));return forms(body),body
                def denied(post,status,name):
                    before=state();code,_,_=request(PATH,post);check(code==status and state()==before,name)
                before=state();f,body=getforms()
                check(state()==before,'GET has no permission or audit mutations')
                check(len([k for k in f['offers'] if k.startswith('decisions[')])==39 and len([k for k in f['documents'] if k.startswith('decisions[')])==11,'separate 39 and 11 decision forms')
                check('no-store' in page()[1].get('Cache-Control',''),'private no-store response')
                check('action="/system/tenant-actions#document-rights"' in body,'POST retains document anchor for conflict feedback')
                header=re.search(r'<header class="w-page-hero.*?</header>',body,re.S).group()
                check(header.count('Mandanten &amp; Rechte')==1 and body.count('href="/system/settings/tenant-rights?tenant=1"')==1,'single unchanged return link in shared header')
                export('rights-role',body)
                doc=f['documents'];old=f['offers']
                denied(dict(doc,_csrf='bad'),419,'CSRF denial')
                denied(dict(doc,signature='bad'),403,'signature denial')
                denied(dict(doc,document_rights='2'),422,'invalid form selector')
                denied(dict(old,document_rights='1'),403,'legacy form cannot submit document grants')
                bad=dict(doc);del bad['document_rights'];denied(bad,403,'document form cannot submit legacy grants')
                for key in ['context','signature','decisions[documents.edit]']:
                    bad=dict(doc);del bad[key];denied(bad,403 if key!='decisions[documents.edit]' else 422,'missing '+key)
                denied(dict(doc,**{'decisions[view]':'allow'}),422,'foreign action rejected')
                denied(dict(doc,**{'decisions[documents.edit]':'open'}),422,'invalid choice rejected')
                bad=dict(doc);del bad['context'];bad['context[]']='x';denied(bad,403,'array context rejected')
                changed=dict(doc,**{'decisions[documents.edit]':'allow','tenant':'2','subject':'3','type':'role'})
                code,headers,_=request(PATH,changed);check(code==303 and headers['Location'].endswith('document_saved=1#document-rights'),'document save redirects to section and signed target')
                check('Dokumentrechte wurden gespeichert.' in request(headers['Location'].split('#')[0])[2],'shared success feedback after redirect')
                current,body=getforms();check(current['documents']['decisions[documents.edit]']=='allow' and 'Nicht festgelegt → Erlauben' in body,'saved document grant and audit visible')
                denied(doc,409,'stale document form rejected')
                code,_,conflict=request(PATH,doc);check(code==409 and 'Dokumentrechte nicht gespeichert' in conflict and len(forms(conflict))==2,'conflict keeps both editors available')
                export('rights-conflict',conflict)
                legacy=dict(old,**{'decisions[view]':'allow'});check(request(PATH,legacy)[0]==303,'old 39-action form remains usable after document change')
                check(request(PATH,dict(current['documents'],**{'decisions[documents.edit]':'deny'}))[0]==303,'document form remains usable after legacy change')
                current,body=getforms();check(current['offers']['decisions[view]']=='allow' and current['documents']['decisions[documents.edit]']=='deny','independent values preserved')
                personal,body=getforms('user',2);check('Berechtigungsergebnis' in body and 'Rollenstandard verwenden' in body,'personal overrides and result shown')
                check(request(PATH,dict(personal['documents'],**{'decisions[documents.edit]':'allow'}))[0]==303,'personal allow saved')
                personal,body=getforms('user',2);check('Erlaubt, sofern Objekt und Fachregeln passen' in body,'personal effective result refreshed')
                export('rights-user',body)
                check(request(PATH,dict(personal['documents'],**{'decisions[documents.edit]':'inherit'}))[0]==303,'personal inheritance restored')
                for kind,subject in [('user',1),('role',2)]:
                    own,body=getforms(kind,subject);check('Dokumentrechte speichern' not in body and 'Eigene Rechte geschützt' in body,'own '+kind+' readonly')
                    export('rights-own-'+kind,body)
                    forged=dict(own['documents']);forged.update({k:v for k,v in doc.items() if k.startswith('decisions[')})
                    denied(forged,403,'own '+kind+' write denied')
                for kind,subject,tenant in [('role',3,1),('role',3,2),('user',999,1)]:check(page(kind,subject,tenant)[0]==403,'foreign or invalid target denied '+kind+str(subject)+str(tenant))
                pending,_=getforms();db('sql','UPDATE tenant_permission_administrators SET max_access_level=2')
                denied(pending['documents'],403,'delegation revoked after form opening');db('sql','UPDATE tenant_permission_administrators SET max_access_level=3')
                pending,_=getforms();db('sql','RENAME TABLE tenant_document_action_permission_audit TO synthetic_held_document_audit')
                absent,body=getforms();check('documents' not in absent and len([k for k in absent['offers'] if k.startswith('decisions[')])==39,'missing migration retains original editor')
                check(request(PATH,absent['offers'])[0]==303,'original editor saves without document migration')
                denied(pending['documents'],503,'document save fails closed without migration')
                db('sql','RENAME TABLE synthetic_held_document_audit TO tenant_document_action_permission_audit')
                pending,_=getforms();db('sql',"CREATE TRIGGER reject_ui_audit BEFORE INSERT ON tenant_document_action_permission_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic failure'")
                denied(dict(pending['documents'],**{'decisions[documents.upload]':'allow'}),500,'HTTP audit failure rolls grants back');db('sql','DROP TRIGGER reject_ui_audit')
                request('/fixture/session?actor=3');sysforms,_=getforms('role',3,2)
                check(request(PATH,dict(sysforms['documents'],**{'decisions[documents.edit]':'allow'}))[0]==303,'global Sysadmin without membership administers disabled tenant')
                check(db('sql','SELECT COUNT(*) n FROM user_tenant_memberships WHERE user_id=3')[0]['n']==0,'no synthetic Sysadmin membership created')
                check(db('sql','SELECT access_enabled FROM app_tenants WHERE id=2')[0]['access_enabled']==0,'administration does not enable tenant')
                request('/fixture/session?actor=3&view=1');check(page()[0]==403,'role view denied')
                request('/fixture/session?actor=1&impersonate=1');check(page()[0]==403,'impersonation denied')
                request('/fixture/session?actor=3');pending,_=getforms();db('sql','DELETE FROM user_roles WHERE user_id=3')
                denied(pending['documents'],403,'live Sysadmin role revocation');db('sql','INSERT INTO user_roles VALUES(3,1)')
                for actor in [2,4]:
                    request('/fixture/session?actor='+str(actor));check(page()[0]==403,'ordinary/non-Sysadmin denied '+str(actor))
                for suffix in ['actor=0','actor=5','actor=1&mfa=0']:
                    request('/fixture/session?'+suffix);check(page()[0]==302,'real login gate '+suffix)
                request('/fixture/session?actor=3');db('sql','UPDATE user_webauthn_credentials SET revoked_at=NOW() WHERE id=13')
                check(page()[0]==302,'real Sysadmin device revocation');db('sql','UPDATE user_webauthn_credentials SET revoked_at=NULL WHERE id=13')
                request('/fixture/session?actor=1');pending,_=getforms();(Path(temp)/'ui-off').touch()
                check(page()[0]==404,'rollout disabled GET');denied(pending['documents'],404,'rollout disabled POST')
                (Path(temp)/'ui-off').unlink()
                # Failed-login/denied tests are deliberately not replaced by synthetic Auth doubles.
                print(json.dumps({'passed':checks,'count':len(checks),'real_auth_router_csrf_database':True,'outer_navigation_synthetic':True},indent=2))
        finally:
            if server: server.terminate();server.wait(timeout=5)
            db('drop')
if __name__=='__main__': run()
