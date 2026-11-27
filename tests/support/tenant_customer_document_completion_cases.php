<?php
declare(strict_types=1);
use App\Tenancy\{TenantCustomerDocumentAccess,TenantCustomerDocumentMutation,TenantOfferCustomerDocumentDetail,TenantOfferCustomerDocumentPage,TenantOfferCustomerDocumentForm,PermissionConflict};
foreach (['upload','edit','version.restore','approval.approve','approval.reject','release','revoke'] as $right) $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.$right',1)");
if (defined('DOCUMENT_AUDITED_DATABASE_TEST')) {require __DIR__.'/tenant_customer_document_audited_cases.php';}
$access=new TenantCustomerDocumentAccess($pdo);$mutation=new TenantCustomerDocumentMutation($pdo);
if (defined('TENANT_CUSTOMER_DOCUMENT_OFFER_READ_TEST')) {require __DIR__.'/tenant_customer_document_offer_read_cases.php';return;}
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'offers',0)");
$check($access->document(1,$w,24,'documents.edit')['id']===24,'unbound document independent of offer data grant');
$deny('bound document still needs offer access',fn()=>$access->document(1,$w,21));
$data=(new TenantOfferCustomerDocumentDetail($pdo))->data(1,$w,0,24);$check($data['offerId']===0&&$data['document']['id']===24,'unbound historical detail');
$expected=$actions->state(1,$w,0,24,'request_review')['expected'];$request=bin2hex(random_bytes(16));
$result=$actions->requestReview(1,$w,0,24,$expected,$request,[2,3],'all');
$transport->messages=[];$service->dispatchReview(1,$w,0,24,$result['review_event_id']);
$check(count($transport->messages)===2&&str_contains($transport->messages[0]->body,'tenant='),'unbound review has tenant link and two eligible recipients');
$page=(new TenantOfferCustomerDocumentPage($pdo))->data(3,$w,0,24,'workspace',str_repeat('a',64));
$check(isset($page['documentActionForms']['approve'])&&$page['documentReviewReceipt']['state']==='sent','unbound Sysadmin page and receipt');
$f=$page['documentActionForms']['approve'];$form=TenantOfferCustomerDocumentForm::request(3,$w,0,24,'workspace',str_repeat('a',64),$f+['id'=>'24','document_action'=>'approve']);
$actions->apply(3,$w,0,24,'approve',$form['expected'],$form['request']);
$check($pdo->query('SELECT status FROM customer_documents WHERE id=24')->fetchColumn()==='approved','unbound Sysadmin can decide without reviewer assignment semantics');
foreach ([['customers',0],['documents',0]] as [$scope,$level]) {
 $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'$scope',$level)");$deny('unbound denied '.$scope,fn()=>$access->document(1,$w,24));$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE scope_code='$scope'");
}
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.edit',0)");$deny('unbound own action denial',fn()=>$access->document(1,$w,24,'documents.edit'));
$check($access->document(3,$w,24,'documents.edit')['id']===24,'unbound Sysadmin no membership');
$pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('unbound locked Sysadmin',fn()=>$access->document(3,$w,24));$pdo->exec("UPDATE users SET status='active' WHERE id=3;DELETE FROM user_roles WHERE user_id=3");$deny('unbound revoked Sysadmin',fn()=>$access->document(3,$w,24));$pdo->exec('INSERT INTO user_roles VALUES(3,90);DELETE FROM tenant_user_action_overrides;DELETE FROM tenant_user_permission_overrides');
$input=['customer_id'=>'1','customer_contact_id'=>'','offer_id'=>'1','title'=>'','subject'=>'Neuer Betreff','body_html'=>'<p>Neuer Text</p>','document_date'=>'2026-10-16','attachment_ids'=>['31']];
$v=$mutation->state(1,$w,21);$request=bin2hex(random_bytes(16));$result=$mutation->save(1,$w,21,$v,$request,$input);
$row=$access->document(1,$w,21);$check($row['title']==='Neuer Betreff'&&$row['status']==='draft'&&!(int)$row['public_enabled']&&(int)$row['responsible_user_id']===1,'save resets state and preserves old form responsible');
$versions=App\Services\CustomerDocumentService::versionRows($pdo,21);$check(count($versions)===2&&$versions[1]['change_type']==='baseline','save retains baseline and new version');
$before=$state();$check($mutation->save(1,$w,21,$v,$request,$input)['already_applied']&&$before===$state(),'save retry no duplicate history');
$deny('changed payload replay',fn()=>$mutation->save(1,$w,21,$v,$request,array_replace($input,['subject'=>'different'])),PermissionConflict::class);
$deny('stale save',fn()=>$mutation->save(1,$w,21,$v,bin2hex(random_bytes(16)),$input),PermissionConflict::class);
$v=$mutation->state(1,$w,21,'restore_version');$result=$mutation->restore(1,$w,21,$v,bin2hex(random_bytes(16)),(int)$versions[1]['id']);
$row=$access->document(1,$w,21);$check($row['title']==='Dokument 21'&&$row['body_html']==='<p>Historischer Brieftext</p>','restore exact historical content');
$check($result['version']===3,'restore adds version without replacing history');
$input['offer_id']='';$v=$mutation->state(1,$w,21);$mutation->save(1,$w,21,$v,bin2hex(random_bytes(16)),$input);$check($access->document(1,$w,21)['offer_id']===null,'removing offer preserves unbound workflow');
foreach ([['offer_id'=>'4','customer_id'=>'2'],['attachment_ids'=>['33'],'customer_id'=>'2'],['customer_contact_id'=>'999999'],['document_date'=>'2026-02-30'],['responsible_user_id'=>'2','responsible_user_original'=>'3']] as $bad) {
 $v=$mutation->state(1,$w,21);$deny('invalid destination '.json_encode($bad),fn()=>$mutation->save(1,$w,21,$v,bin2hex(random_bytes(16)),array_replace($input,$bad)),Throwable::class);
}
$v=$mutation->state(1,$w,21);$pdo->exec("CREATE TRIGGER fail_mutation BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
$deny('save audit rollback',fn()=>$mutation->save(1,$w,21,$v,bin2hex(random_bytes(16)),$input),PDOException::class);$pdo->exec('DROP TRIGGER fail_mutation');
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.edit',0)");$deny('save permission revoked',fn()=>$mutation->save(1,$w,21,$v,bin2hex(random_bytes(16)),$input));$pdo->exec('DELETE FROM tenant_user_action_overrides');
require __DIR__.'/tenant_customer_document_delivery_cases.php';
require __DIR__.'/tenant_customer_document_output_cases.php';
require __DIR__.'/tenant_customer_document_internal_mail_cases.php';
require __DIR__.'/tenant_customer_document_mail_import_cases.php';
require __DIR__.'/tenant_customer_document_rollout_cases.php';
if(getenv('DOCUMENT_COMPLETION_PDF')==='1') require __DIR__.'/tenant_customer_document_pdf_completion_cases.php';
if(getenv('DOCUMENT_COMPLETION_HTTP')==='1') require __DIR__.'/tenant_customer_document_completion_http_cases.php';
if(getenv('DOCUMENT_COMPLETION_LOAD')==='1') require __DIR__.'/tenant_customer_document_migration_load_cases.php';
if(defined('DOCUMENT_AUDITED_DATABASE_TEST'))require __DIR__.'/tenant_customer_document_audited_result_cases.php';
$check(!$pdo->inTransaction(),'transaction cleanup');
echo json_encode(['count'=>count($checks),'passed'=>$checks,'native_mariadb'=>true,'real_mail_sent'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
