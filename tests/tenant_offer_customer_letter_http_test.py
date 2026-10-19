"""Real HTTP + MariaDB/mPDF regression. Run only in an isolated project copy."""
from pathlib import Path
import os,json,subprocess,tempfile,time,http.client,sys,re,shutil
root=Path(__file__).resolve().parents[1]
assert str(root).startswith('/private/tmp/'), 'Isolated project copy required'
out=Path(tempfile.mkdtemp(prefix='weconnect-letter-http-',dir='/private/tmp'))
env=os.environ.copy();env['WECONNECT_LETTER_HTTP_OUT']=str(out)
fixture=server=None
checks=[]
try:
    fixture=subprocess.Popen(['php',str(root/'tests/tenant_offer_customer_letter_http_fixture.php')],cwd=root,env=env,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=(out/'fixture-error.log').open('w'),text=True)
    info=json.loads(fixture.stdout.readline());env['WECONNECT_LETTER_HTTP_DB']=info['db']
    def command(action,**data):
        fixture.stdin.write(json.dumps({'action':action,**data})+'\n');fixture.stdin.flush();return json.loads(fixture.stdout.readline())
    def sql(text):return command('sql',sql=text)
    server=subprocess.Popen(['php','-d','display_errors=0','-S','127.0.0.1:8088',str(root/'tests/support/tenant_offer_customer_letter_http_router.php')],cwd=root,env=env,stdout=(out/'server.log').open('w'),stderr=subprocess.STDOUT)
    cookie='';host='127.0.0.1:8088'
    def request(path,method='GET'):
        global cookie
        c=http.client.HTTPConnection('127.0.0.1',8088,timeout=60)
        c.request(method,path,headers={'Host':host,**({'Cookie':cookie} if cookie else {})})
        r=c.getresponse();body=r.read();headers=dict((k.lower(),v) for k,v in r.getheaders());status=r.status;c.close()
        if 'set-cookie' in headers:cookie=headers['set-cookie'].split(';')[0]
        return status,headers,body
    for _ in range(60):
        if server.poll() is not None:raise RuntimeError('Server failed to start')
        try:
            if request('/fixture/session')[0]==200:break
        except OSError:time.sleep(.1)
    w,g=info['w'],info['g'];base=f'/system/offers/customer-letter-pdf?tenant={w}&offer_id=1&document_id=21'
    def session(query=''):
        s,h,b=request('/fixture/session?'+query);assert s==200,(s,b)
    def check(name,status=200,path=base,method='GET',pdf=False):
        before=command('snapshot');s,h,b=request(path,method)
        assert s==status,(name,s,status,b[:500]);assert command('snapshot')==before,name+' mutated database'
        if pdf:
            assert b.startswith(b'%PDF-') if method!='HEAD' else b==b'',name
            assert h['content-type']=='application/pdf' and int(h['content-length'])>1000,name
            assert 'no-store' in h['cache-control'] and h['x-content-type-options']=='nosniff',name
        else:assert not b.startswith(b'%PDF-'),name
        checks.append(name);return h,b
    session(f'actor=1&workspace={w}')
    h,b=check('own letter default download',pdf=True);assert h['content-disposition'].startswith('attachment;');assert 'filename*=UTF-8' in h['content-disposition'];from urllib.parse import quote;assert ('filename*=UTF-8\'\''+quote(info['filename'],safe='')) in h['content-disposition'];(out/'http.pdf').write_bytes(b)
    h,_=check('inline including attachments',path=base+'&disposition=inline',pdf=True);assert h['content-disposition'].startswith('inline;')
    check('HEAD headers without body',method='HEAD',pdf=True)
    for name,path in [('foreign offer',base.replace('offer_id=1','offer_id=4')),('unowned offer',base.replace('offer_id=1','offer_id=3')),('other tenant',base.replace(f'tenant={w}',f'tenant={g}')),('unknown document',base.replace('document_id=21','document_id=999')),('upload is not letter',base.replace('document_id=21','document_id=31')),('missing tenant',base.replace(f'tenant={w}&','')),('array input',base.replace('document_id=21','document_id[]=21'))]:
        check(name,409 if name=='other tenant' else 404,path)
    check('no write method',404,method='POST')
    check('complete document route remains closed',403,path=f'/system/offers/documents?id=1&tenant={w}')
    for right in ['view','documents.download']:
        sql(f"INSERT INTO tenant_user_action_overrides VALUES(1,{w},'offers','action.offers.{right}',0)");check('revoked '+right,404);sql('DELETE FROM tenant_user_action_overrides')
    sql('DELETE FROM role_permissions');check('global permission revoked',403);sql('INSERT INTO role_permissions VALUES(80,1)')
    sql('UPDATE offers SET hidden_at=NOW() WHERE id=1');check('hidden offer',404);sql('UPDATE offers SET hidden_at=NULL WHERE id=1')
    sql(f'UPDATE customer_documents SET tenant_id={g} WHERE id=31');check('foreign attachment',404);sql(f'UPDATE customer_documents SET tenant_id={w} WHERE id=31')
    command('corrupt',enabled=True);h,b=check('corrupt PDF generic failure',500);assert b==b'Das PDF konnte nicht erstellt werden.';command('corrupt',enabled=False)
    for query,name in [('actor=0','unauthenticated'),('actor=1&mfa=0','missing MFA'),('actor=1&device=999','missing own device')]:
        session(query);h,_=check(name,302);assert h['location'].startswith('/system/login')
    session('actor=1');sql("UPDATE users SET status='locked' WHERE id=1");check('account locked after login',302);sql("UPDATE users SET status='active' WHERE id=1")
    session('actor=1');sql('UPDATE user_webauthn_credentials SET revoked_at=NOW() WHERE id=11');check('device revoked after login',302);sql('UPDATE user_webauthn_credentials SET revoked_at=NULL WHERE id=11')
    session('actor=1');sql(f"UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id={w}");check('membership revoked',404);sql("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1")
    session(f'actor=1&workspace={g}');check('old tab after workspace switch',409)
    session('actor=3');check('global Sysadmin without membership or grants',pdf=True)
    session('actor=3&device=11');check('Sysadmin cannot use foreign device',302)
    session('actor=3&view=1');check('role view blocked',404)
    session('actor=1&impersonate=1');check('impersonation blocked',404)
    session('actor=3');sql('DELETE FROM user_roles WHERE user_id=3');check('Sysadmin role revoked',302);sql('INSERT INTO user_roles VALUES(3,90)')
    session('actor=1&mode=0');check('offer read mode off',404)
    # Auth accepts the real canonical host; OfferReadMode must still close the new endpoint.
    session('actor=1&env=production');host='weconnect.wenzel-logistics.com';check('production cannot activate pilot',404);host='127.0.0.1:8088'
    session('actor=1');sql('RENAME TABLE offer_documents TO fixture_offer_documents');check('incomplete module returns unavailable',503);sql('RENAME TABLE fixture_offer_documents TO offer_documents')
    check('recovery after failures',pdf=True)
    records=[json.loads(x) for x in (out/'requests.jsonl').read_text().splitlines()]
    for record in records:
        assert not record['transaction'],record
        if record['status']==200:assert record['session_closed'],record
        for statement in record['sql']:
            assert re.match(r'^\s*(SELECT|SHOW|SET TRANSACTION)\b',statement,re.I),statement
    # Compare real HTTP PDF against the freshly downloaded original service.
    for name in ['reference','http']:
        subprocess.run(['pdftoppm','-png','-r','110',str(out/(name+'.pdf')),str(out/name)],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.PIPE)
        subprocess.run(['pdftotext',str(out/(name+'.pdf')),str(out/(name+'.txt'))],check=True)
        target=out/(name+'-attachments');target.mkdir();subprocess.run(['pdfdetach','-saveall','-o',str(target),str(out/(name+'.pdf'))],check=True)
    from PIL import Image,ImageChops
    pages=sorted(out.glob('reference-*.png'));other=sorted(out.glob('http-*.png'));assert len(pages)==len(other)==2
    for a,b in zip(pages,other):assert ImageChops.difference(Image.open(a),Image.open(b)).getbbox() is None
    assert (out/'reference.txt').read_bytes()==(out/'http.txt').read_bytes()
    attached=list((out/'reference-attachments').iterdir());assert len(attached)==2
    for file in attached:assert file.read_bytes()==(out/'http-attachments'/file.name).read_bytes()
    result={'passed':checks,'count':len(checks),'database_unchanged_per_request':True,'read_only_sql':True,'no_open_transaction':True,'success_session_closed':True,'pdf_pixel_equal_pages':2,'embedded_originals_equal':2,'output':str(out)}
    (out/'result.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result,indent=2))
finally:
    if server is not None:server.terminate();server.wait(timeout=10)
    if fixture is not None and fixture.poll() is None:
        fixture.stdin.write('{"action":"stop"}\n');fixture.stdin.flush();fixture.wait(timeout=20)
    print('Evidence:',out,file=sys.stderr)
