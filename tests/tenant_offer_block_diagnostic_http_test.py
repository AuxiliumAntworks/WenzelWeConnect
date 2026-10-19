#!/usr/bin/env python3
"""Read-only diagnostic route: genuine schema checks and live Auth on isolated MariaDB."""
import hashlib
import http.cookiejar
import json
import os
from pathlib import Path
import pwd
import re
import secrets
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT=Path(__file__).resolve().parents[1]
TARGET='/system/offers/load-block-check'
REFERENCE='/fixture/reference'
RUNTIME=Path('/private/tmp/weconnect-numbering-mariadb-'+str(os.getuid()))
CLIENT='/opt/homebrew/opt/mariadb@10.11/bin/mariadb'

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None


def run(mode,baseline=False):
    assert not RUNTIME.is_symlink() and RUNTIME.stat().st_uid==os.getuid()
    assert (RUNTIME/'instance-marker').read_text().strip()=='weconnect-local-synthetic-only-v1'
    name='weconnect_diagnostic_'+secrets.token_hex(6)
    client=[CLIENT,'--no-defaults','--protocol=socket','--socket='+str(RUNTIME/'mysql.sock'),
            '--user='+pwd.getpwuid(os.getuid()).pw_name,'--batch','--skip-column-names','--raw']
    def sql(statement,database=True):
        return subprocess.check_output(client+(['--database='+name] if database else []),input=statement,text=True)
    server=sql('SELECT @@datadir,@@skip_networking,@@event_scheduler;',False).strip().split('\t')
    assert Path(server[0]).resolve()==(RUNTIME/'data').resolve() and server[1:]==['1','OFF']
    sql('CREATE DATABASE `'+name+'`;',False)
    process=None
    try:
        sql('''
        CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20),device_authentication_required INT);
        INSERT INTO users VALUES(1,'active',1),(2,'active',1),(3,'active',1),(4,'locked',1),(5,'active',1);
        CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(80),name VARCHAR(80));
        INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'unprivileged','Unprivileged'),(4,'superadmin','Superadmin');
        CREATE TABLE user_roles(user_id INT,role_id INT);
        INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(4,1),(5,4);
        CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80));
        INSERT INTO permissions VALUES(1,'offers.edit');
        CREATE TABLE role_permissions(role_id INT,permission_id INT);
        INSERT INTO role_permissions VALUES(2,1);
        CREATE TABLE user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME NULL);
        INSERT INTO user_webauthn_credentials VALUES(11,1,NULL),(12,2,NULL),(13,3,NULL),(14,4,NULL),(15,5,NULL);
        CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT,is_active INT);
        INSERT INTO offer_settings VALUES('auth_sysadmin_device_required','1',1);
        ''')
        data_tables=['offer_templates','offers','offer_sections','offer_items','offer_documents',
                     'offer_block_categories','offer_blocks','offer_block_instances','offer_locations',
                     'offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments','offer_block_groups']
        for table in data_tables:
            sql(f"CREATE TABLE {table}(id INT PRIMARY KEY,tenant_id INT,sentinel VARCHAR(80)); INSERT INTO {table} VALUES(1,1,'TENANT_ONE_PRIVATE'),(2,2,'TENANT_TWO_PRIVATE');")
        sql('ALTER TABLE offer_blocks ADD group_code VARCHAR(40),ADD default_display_number INT;')
        sql('ALTER TABLE offer_block_instances ADD group_code VARCHAR(40),ADD display_number INT,ADD document_sort_order INT,ADD edit_status VARCHAR(30),ADD required_hint VARCHAR(30);')
        def snapshot():
            # Row checksums, including sentinel offers in two tenants.
            existing=sql('SHOW TABLES;').splitlines()
            return hashlib.sha256(sql('CHECKSUM TABLE '+','.join(existing)+';').encode()).hexdigest()
        with tempfile.TemporaryDirectory(prefix='weconnect-diagnostic-',dir='/private/tmp') as temp:
            env=os.environ.copy();env.update(APP_ENV='production' if mode=='production' else 'local',TENANT_OFFER_READS='0' if mode=='local-off' else '1',WECONNECT_DIAGNOSTIC_TEST_DB=name,WECONNECT_DIAGNOSTIC_TEST_DIR=temp)
            with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
            log=open(Path(temp)/'http.log','w+')
            process=subprocess.Popen(['php','-S',f'127.0.0.1:{port}','-t',str(ROOT/'public'),str(ROOT/'tests/support/tenant_offer_block_diagnostic_router.php')],cwd=ROOT,env=env,stdout=log,stderr=log)
            opener=urllib.request.build_opener(NoRedirect(),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
            count=0
            def request(path,code=200,method='GET'):
                nonlocal count
                before=snapshot()
                try:response=opener.open(urllib.request.Request(f'http://127.0.0.1:{port}'+path,method=method),timeout=10)
                except urllib.error.HTTPError as error:response=error
                with response:status,body=response.status,response.read().decode()
                assert status==code,(mode,path,code,status,body[:1500])
                assert snapshot()==before,'HTTP request changed database rows'
                assert 'TENANT_ONE_PRIVATE' not in body and 'TENANT_TWO_PRIVATE' not in body
                count+=1;return body
            def login(actor=1,extra=''):request('/fixture/session?actor='+str(actor)+extra)
            try:
                for _ in range(100):
                    if process.poll() is not None:raise RuntimeError('Local PHP server exited')
                    try:
                        with socket.create_connection(('127.0.0.1',port),timeout=.1):break
                    except OSError:time.sleep(.05)
                else:raise RuntimeError('Local PHP server unavailable')
                login()
                reference=request(REFERENCE)
                assert 'Baustein-Editor vollständig</th><td>OK' in reference
                if baseline:
                    assert 'noch nicht freigegeben' in request(TARGET,403)
                    request(TARGET,403,'HEAD')
                    print('PASS before: existing diagnostic works; tenant Router GET/HEAD blocks it.')
                    return
                capture_dir=Path(os.environ['WECONNECT_DIAGNOSTIC_CAPTURE']) if mode=='tenant' and os.environ.get('WECONNECT_DIAGNOSTIC_CAPTURE') else None
                def capture(state, alias, reference):
                    if capture_dir:
                        capture_dir.mkdir(parents=True,exist_ok=True)
                        (capture_dir/(state+'-alias.html')).write_text(alias)
                        (capture_dir/(state+'-reference.html')).write_text(reference)
                capture('ready',request(TARGET),reference)
                for actor in [1,2,5]:
                    login(actor)
                    assert request(TARGET)==reference
                    assert request(TARGET,method='HEAD')==''
                    query='?offer_id=2&tenant=2&x=%3Cscript%3E'
                    body=request(TARGET+query)
                    assert body==request(REFERENCE+query)
                    assert '<script>' not in body
                request(TARGET,404,'POST')
                for actor,code in [(0,302),(3,403),(4,302)]:
                    login(actor);request(TARGET,code)
                login(1,'&view=1');request(TARGET,403)
                login(1,'&mfa=0');request(TARGET,302)
                login();sql('DELETE FROM user_roles WHERE user_id=1;');request(TARGET,403)
                sql('INSERT INTO user_roles VALUES(1,1);');request(TARGET)
                sql("UPDATE users SET status='locked' WHERE id=1;");request(TARGET,302)
                sql("UPDATE users SET status='active' WHERE id=1;");login()
                sql('UPDATE user_webauthn_credentials SET revoked_at=NOW() WHERE user_id=1;');request(TARGET,302)
                sql('UPDATE user_webauthn_credentials SET revoked_at=NULL WHERE user_id=1;');login()
                # Every partial installation must retain its original diagnostic/error output.
                states=[('RENAME TABLE offer_block_groups TO missing_groups;','RENAME TABLE missing_groups TO offer_block_groups;','FEHLT / nicht vollständig'),
                        ('ALTER TABLE offer_blocks DROP COLUMN default_display_number;','ALTER TABLE offer_blocks ADD default_display_number INT;','FEHLT / nicht vollständig'),
                        ('RENAME TABLE offer_blocks TO missing_blocks;','RENAME TABLE missing_blocks TO offer_blocks;','Angebotsbausteine noch nicht installiert'),
                        ('RENAME TABLE offers TO missing_offers;','RENAME TABLE missing_offers TO offers;','Angebotstool noch nicht installiert')]
                for state_index,(change,restore,expected) in enumerate(states):
                    sql(change)
                    try:
                        body=request(TARGET);reference=request(REFERENCE);assert expected in body and body==reference
                        capture('missing-'+str(state_index),body,reference)
                    finally:sql(restore)
                if mode=='tenant':request('/system/offers/load-block',403)
                traces=[s for line in (Path(temp)/'sql.jsonl').read_text().splitlines() for s in json.loads(line)['sql']]
                assert traces and all(re.match(r'^\s*(SELECT|SHOW)\b',s,re.I) for s in traces),traces
                for statement in traces:
                    if not re.match(r'^\s*SELECT\b',statement,re.I):continue  # SHOW COLUMNS inspects schema only.
                    assert not re.search(r'\b(?:FROM|JOIN)\s+`?(?:'+ '|'.join(data_tables)+r')`?\b',statement,re.I),statement
                print(f'PASS {mode}: {count} HTTP requests; unchanged complete/missing-schema output, live Auth/MFA/device/revocation, no writes or offer/catalog row reads ({len(traces)} real SQL statements).')
            except BaseException:
                log.flush();log.seek(0);print(log.read()[-4000:]);raise
            finally:
                process.terminate();process.wait(timeout=10);process=None;log.close()
    finally:
        if process is not None:process.terminate();process.wait(timeout=10)
        sql('DROP DATABASE `'+name+'`;',False)

if __name__=='__main__':
    if '--expect-blocked' in sys.argv:run('tenant',True)
    else:
        for mode in ['tenant','local-off','production']:run(mode)
