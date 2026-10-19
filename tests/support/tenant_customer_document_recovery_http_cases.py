# Executed within the guarded HTTP fixture; no external transport or operational data.
def unsigned(fields):
 return {k:v for k,v in fields.items() if k not in ['context','signature'] and not k.startswith('decision_forms[')}
def edit_fields(html):
 return next(f['fields'] for f in Forms(html).forms if f['action']=='/system/documents/edit')
def expired(fields):
 code,body,_=request('/fixture/expire',fields);assert code==200,(code,body)
 return json.loads(body)

f,_=edit();old=unsigned(f);old.update(values,responsible_user_original='',title='Erhaltene alte Eingabe',subject='Alter Betreff',body_html='<p>Eigener Text &amp; Vergleich</p>',document_date='',offer_id='',responsible_user_id='')
old.pop('attachment_ids[]',None);sql('UPDATE customer_documents SET title="Parallel neuer Titel" WHERE id=21')
before=snapshot();code,html,_=request('/system/documents/edit',old)
check(code==409 and snapshot()==before and 'Eingaben vor Übernahme vergleichen' in html,'unsigned edit recovery is strictly read-only with durable notice')
recovered=edit_fields(html)
check(recovered['title']==old['title'] and recovered['body_html']==old['body_html'] and recovered['document_date']=='','unsigned edit keeps title HTML and empty date')
check('attachment_ids[]' not in recovered and recovered['offer_id']=='','unsigned edit preserves unchecked attachments and removed offer')
(out/'recovery-edit.html').write_text(html)
recovered['document_date']='2026-10-16';recovered['save_action']='save'
check(request('/system/documents/edit',recovered)[0]==303,'explicit recovered edit saves using current signature')
before=snapshot();check(request('/system/documents/edit',recovered)[0]==303 and snapshot()==before,'recovered edit replay remains idempotent')
f,_=edit();badchoice=unsigned(f);badchoice.update(customer_id='99999',customer_contact_id='99998',offer_id='99997',responsible_user_id='99996',**{'attachment_ids[]':['99995']})
before=snapshot();code,html,_=request('/system/documents/edit',badchoice)
check(code==409 and snapshot()==before and all(str(n) in html for n in [99999,99998,99997,99996,99995]),'recovery retains unavailable supplied selections without reading forbidden metadata')
check(request('/system/documents/edit',edit_fields(html))[0] in [403,422] and snapshot()==before,'unavailable recovered destination never bypasses access checks')
f,_=edit();f.update(subject='Lange Bearbeitung',body_html='<p>Nach Ablauf erhalten</p>',document_date='2026-10-16');f=expired(f)
before=snapshot();code,html,_=request('/system/documents/edit',f)
check(code==409 and snapshot()==before and 'Nach Ablauf erhalten' in html,'authentic expired edit retains input without executing')
fresh=edit_fields(html);fresh['save_action']='save';check(request('/system/documents/edit',fresh)[0]==303,'expired edit requires fresh explicit confirmation')
bad=dict(f,signature='0'*64);before=snapshot();check(request('/system/documents/edit',bad)[0]==403 and snapshot()==before,'forged expired edit cannot use recovery')

# Restore retains the exact originally selected immutable version, including without edit grant.
f,html=edit();restore=unsigned(Forms(html).action('restore_version'));version=restore['version_id']
sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.edit",0)',[w])
before=snapshot();code,html,_=post(restore)
check(code==409 and snapshot()==before and 'Gewählt: Version' in html,'legacy restore recovery needs restore right independently of edit right')
choices=[x['fields'] for x in Forms(html).forms if 'restore_version' in x['actions'] and x['fields'].get('version_id')==version]
check(bool(choices) and 'signature' in choices[0],'restore keeps exact version and signs current document')
check(post(choices[0])[0]==303,'explicit recovered restore executes exact requested version')
sql('DELETE FROM tenant_user_action_overrides');login()

# Old literal text, including JSON-looking text and variables, survives the EditorJS round trip.
internal=unsigned(form('send_internal'));literal='{"blocks":[]}\n{customer.name} bleibt wörtlich'
internal.pop('document_text_format',None)
internal.update({'internal_user_ids[]':['2'],'mail_subject':'Alter interner Betreff','mail_message':literal})
before=snapshot();code,html,_=post(internal)
check(code==409 and snapshot()==before,'old internal send does not enqueue before confirmation')
restored=Forms(html).action('send_internal')
check(restored['internal_user_ids[]']==['2'] and restored['mail_subject']==internal['mail_subject'] and restored['document_text_format']=='editorjs-literal-text-v1','internal recovery preserves recipients subject and literal text mode')
(out/'recovery-internal.html').write_text(html)
check(post(restored)[0]==303,'confirmed old internal send uses normal durable delivery')
delivery=sql('SELECT body,status FROM tenant_document_deliveries WHERE document_id=21 ORDER BY id DESC LIMIT 1')[0]
check(delivery['status']=='pending' and '{customer.name}' in delivery['body'] and 'blocks' in delivery['body'],'literal variables and JSON retained without real mail')

# Unavailable recipients are retained by supplied ID without exposing a newly forbidden person record.
revoked=dict(internal);revoked['internal_user_ids[]']=['99999'];before=snapshot();code,html,_=post(revoked)
check(code==409 and snapshot()==before and 'Benutzer #99999' in html,'unavailable selected recipient remains visible as submitted ID')
restored=Forms(html).action('send_internal');before=snapshot();check(post(restored)[0] in [403,422] and snapshot()==before,'recovered invalid recipient does not bypass live eligibility')
sql('INSERT INTO tenant_user_action_overrides VALUES(1,?,"offers","action.offers.documents.send.internal",0)',[w])
before=snapshot();code,html,_=post(internal);check(code==409 and snapshot()==before and 'die Aktion ist gesperrt' in html,'revoked action displays entered values but gives no write signature')
check('signature' not in Forms(html).action('send_internal'),'revoked action recovery does not create a grant')
sql('DELETE FROM tenant_user_action_overrides')

sql('UPDATE customer_documents SET status="approved" WHERE id=21')
external=unsigned(form('release_and_send'));external.update(recipient_email='synthetic@example.invalid',mail_subject='Alter externer Betreff',mail_message='Freigabe prüfen')
before=snapshot();code,html,_=post(external);check(code==409 and snapshot()==before,'old combined release/send waits for explicit confirmation')
restored=Forms(html).action('release_and_send');check(restored['recipient_email']==external['recipient_email'] and restored['mail_subject']==external['mail_subject'],'external recovery retains exact recipient and subject')
(out/'recovery-external.html').write_text(html)
check(post(restored)[0]==303,'confirmed combined release/send uses both existing action rights')
# A changed status must not silently turn an old combined action into a different command.
before=snapshot();code,html,_=post(external)
check(code==409 and snapshot()==before and 'signature' not in Forms(html).action('release_and_send'),'unavailable old combined action is retained disabled without remapping')

review={'id':'21','document_action':'request_review','approval_mode':'any','approver_user_ids[]':['2'],'csrf_token':internal.get('csrf_token',''),'_csrf':internal.get('_csrf','')}
sql('UPDATE customer_documents SET status="draft",public_enabled=0 WHERE id=21')
before=snapshot();code,html,_=post(review);check(code==409 and snapshot()==before,'old review request remains read-only until confirmed')
restored=Forms(html).action('request_review');check(restored['approval_mode']=='any' and restored['approver_user_ids[]']==['2'],'review recovery retains approval mode and selected reviewers')
check(post(restored)[0]==303,'confirmed legacy review starts one normal review round')
login(3);decision=unsigned(form('approve'));decision['comment']='Alte Begründung {customer.name}'
before=snapshot();code,html,_=post(decision);check(code==409 and snapshot()==before and 'Alte Begründung' in html,'Sysadmin legacy decision retains comment without immediate approval')
check(post(Forms(html).action('approve'))[0]==303,'Sysadmin explicitly confirms recovered decision without reviewer assignment')
login();action=expired(form('release'));before=snapshot();code,html,_=post(action)
check(code==409 and snapshot()==before and 'Eingaben vor Ausführung vergleichen' in html,'authentic expired action renews display only')
check(post(Forms(html).action('release'))[0]==303,'expired action requires explicit new submission')
