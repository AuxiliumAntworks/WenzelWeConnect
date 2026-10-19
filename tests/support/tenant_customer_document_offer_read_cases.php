<?php
declare(strict_types=1);
use App\Tenancy\{TenantOfferAccess,TenantCustomerDocumentPages,TenantCustomerDocumentDelivery,TenantCustomerDocumentState,TenantCustomerDocumentReconciliation,TenantOfferCustomerDocumentActionCatalog};
foreach (App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/455_customer_document_completion.sql')) as $sql) $pdo->exec($sql);
foreach (['download','send.external','send.internal','delivery.reconcile'] as $right) $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.$right',1)");
$pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='all_read' WHERE tenant_id=$w AND role_id=1;DELETE FROM tenant_offer_creators WHERE user_id=1;DELETE FROM tenant_offer_assignments WHERE user_id=1;INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'offers',2)");
$offerAccess=new TenantOfferAccess($pdo);$pages=new TenantCustomerDocumentPages($pdo);$ctx=['actor'=>1,'tenant'=>$w,'workspace'=>'workspace'];$secret=str_repeat('a',64);
$rights=array_keys(TenantOfferCustomerDocumentActionCatalog::LABELS);
$offerBefore=$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll();
$check((int)$offerAccess->offer(1,$w,1,'view')['id']===1,'all_read without assignment reads concrete offer');
$deny('offer edit remains denied',fn()=>$offerAccess->offer(1,$w,1,'edit'));
foreach ($rights as $right) $check((int)$access->document(1,$w,21,$right)['id']===21,'document own write with offer read: '.$right);
$pages->newAction(1,$w,'documents.edit');$pages->newAction(1,$w,'documents.upload');
$check(true,'new document and upload available with own document write');
$form=$pages->edit($ctx,21,[],$secret);$check($form['documentCanEdit']&&is_array($form['documentEditForm'])&&is_array($form['documentRestoreForm']),'edit and restore forms with offer read');
foreach ($rights as $right) {
 $pdo->prepare("INSERT INTO tenant_user_action_overrides VALUES(1,?,'offers',?,0)")->execute([$w,'action.offers.'.$right]);
 $deny('personal document denial '.$right,fn()=>$access->document(1,$w,21,$right));
 $pdo->exec('DELETE FROM tenant_user_action_overrides');
}
foreach ([['documents',2],['documents',0],['offers',0],['customers',0]] as [$scope,$level]) {
 $pdo->prepare('INSERT INTO tenant_user_permission_overrides VALUES(1,?,?,?) ON DUPLICATE KEY UPDATE access_level=VALUES(access_level)')->execute([$w,$scope,$level]);
 $deny('document write data '.$scope.'/'.$level,fn()=>$access->document(1,$w,21,'documents.edit'));
 if ($scope==='documents') {
  $deny('new form data '.$level,fn()=>$pages->newAction(1,$w,'documents.edit'));
  $deny('upload form data '.$level,fn()=>$pages->newAction(1,$w,'documents.upload'));
 }
 $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE scope_code='$scope'");
 if ($scope==='offers') $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'offers',2)");
}
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=3 WHERE user_id=1 AND tenant_id=$w AND scope_code='offers';INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'documents',2)");
$deny('offer write cannot substitute for document write on new form',fn()=>$pages->newAction(1,$w,'documents.edit'));
$deny('offer write cannot substitute for document write on upload form',fn()=>$pages->newAction(1,$w,'documents.upload'));
$pdo->exec("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=1 AND tenant_id=$w AND scope_code='offers';DELETE FROM tenant_user_permission_overrides WHERE scope_code='documents'");
foreach ([['offers','is_enabled','tenant_permission_scopes'],['documents','is_enabled','tenant_permission_scopes'],['customers','is_enabled','tenant_permission_scopes'],['offers','is_enabled','tenant_action_policies']] as [$scope,$column,$table]) {
 $pdo->exec("UPDATE $table SET $column=0 WHERE tenant_id=$w AND scope_code='$scope'");
 $deny('technical gate '.$table.'/'.$scope,fn()=>$access->document(1,$w,21,'documents.edit'));
 $deny('Sysadmin technical gate '.$table.'/'.$scope,fn()=>$access->document(3,$w,21,'documents.edit'));
 $pdo->exec("UPDATE $table SET $column=1 WHERE tenant_id=$w AND scope_code='$scope'");
}
$pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='own' WHERE tenant_id=$w AND role_id=1");$deny('no concrete offer read',fn()=>$access->document(1,$w,21,'documents.edit'));$pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='all_read' WHERE tenant_id=$w AND role_id=1");
$pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=1");$deny('hidden offer remains unavailable',fn()=>$access->document(1,$w,21,'documents.edit'));$pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=1');
$deny('foreign offer relation',fn()=>$access->context(1,$w,1,4,'documents.edit'));
$deny('wrong customer relation',fn()=>$access->context(3,$w,2,1,'documents.edit'));
$deny('foreign document',fn()=>$access->document(1,$w,23,'documents.edit'));
foreach (['locked','disabled'] as $status) {
 $pdo->exec("UPDATE users SET status='$status' WHERE id=1");$deny('inactive actor '.$status,fn()=>$access->document(1,$w,21,'documents.edit'));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
}
$pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=1");$deny('withdrawn document role',fn()=>$access->document(1,$w,21,'documents.edit'));$pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1)");
$check((int)$access->document(3,$w,21,'documents.edit')['id']===21,'Sysadmin bound write without membership');
$pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked Sysadmin',fn()=>$access->document(3,$w,21,'documents.edit'));$pdo->exec("UPDATE users SET status='active' WHERE id=3;DELETE FROM user_roles WHERE user_id=3");$deny('revoked Sysadmin',fn()=>$access->document(3,$w,21,'documents.edit'));$pdo->exec('INSERT INTO user_roles VALUES(3,90)');
// Real services on synthetic data, including transactional rechecks and persisted versions.
$input=['customer_id'=>'1','customer_contact_id'=>'','offer_id'=>'1','title'=>'Leserecht genügt','subject'=>'Synthetischer Brief','body_html'=>'<p>Synthetischer Inhalt</p>','document_date'=>'2026-10-19','attachment_ids'=>['31']];
$v=$mutation->state(1,$w,21);$mutation->save(1,$w,21,$v,bin2hex(random_bytes(16)),$input);
$check($access->document(1,$w,21)['title']==='Leserecht genügt','actual save with offer read');
$versions=App\Services\CustomerDocumentService::versionRows($pdo,21);$v=$mutation->state(1,$w,21,'restore_version');$mutation->restore(1,$w,21,$v,bin2hex(random_bytes(16)),(int)$versions[0]['id']);
$check(count(App\Services\CustomerDocumentService::versionRows($pdo,21))===3,'actual restore with offer read');
$v=$mutation->state(1,$w,21);$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'documents',2)");$deny('write rechecks document level after form',fn()=>$mutation->save(1,$w,21,$v,bin2hex(random_bytes(16)),$input));$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE scope_code='documents'");
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$deny('write rechecks offer read after form',fn()=>$mutation->save(1,$w,21,$v,bin2hex(random_bytes(16)),$input));$pdo->exec('DELETE FROM tenant_user_action_overrides');
$page=(new App\Tenancy\TenantOfferCustomerDocumentPage($pdo))->data(1,$w,1,21,'workspace',$secret);
$check(isset($page['documentActionForms']['request_review'],$page['documentActionForms']['restore_version'],$page['documentActionForms']['send_internal']),'signed detail actions match own document write');
$v=$actions->state(1,$w,1,21,'request_review')['expected'];$review=$actions->requestReview(1,$w,1,21,$v,bin2hex(random_bytes(16)),[1],'any');
$transport->messages=[];$service->dispatchReview(1,$w,1,21,$review['review_event_id']);$check(count($transport->messages)===1,'review notification through recording transport with offer read');
$v=$actions->state(1,$w,1,21,'reject')['expected'];$actions->apply(1,$w,1,21,'reject',$v,bin2hex(random_bytes(16)),comment:'Synthetische Ablehnung');
$v=$actions->state(1,$w,1,21,'request_review')['expected'];$actions->requestReview(1,$w,1,21,$v,bin2hex(random_bytes(16)),[1],'any');
$v=$actions->state(1,$w,1,21,'approve')['expected'];$actions->apply(1,$w,1,21,'approve',$v,bin2hex(random_bytes(16)));
$page=(new App\Tenancy\TenantOfferCustomerDocumentPage($pdo))->data(1,$w,1,21,'workspace',$secret);$check(isset($page['documentActionForms']['release_and_send']),'combined release/send form with offer read');
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.send.external',0)");$deny('combined release needs send right',fn()=>$actions->state(1,$w,1,21,'release_and_send'));$pdo->exec('DELETE FROM tenant_user_action_overrides');
$v=$actions->state(1,$w,1,21,'release_and_send')['expected'];$actions->apply(1,$w,1,21,'release_and_send',$v,bin2hex(random_bytes(16)));
$delivery=new TenantCustomerDocumentDelivery($pdo,$transport);
foreach (['send_internal'=>['internal_user_ids'=>[2]],'send_contact'=>['recipient_email'=>'synthetic@example.invalid']] as $action=>$extra) {
 $v=$actions->state(1,$w,1,21,$action)['expected'];$op=$delivery->plan(1,$w,21,$action,$v,bin2hex(random_bytes(16)),$extra+['mail_subject'=>'Test','mail_message'=>'Test']);$transport->messages=[];$delivery->dispatch(1,$w,21,$op);$check(count($transport->messages)===1,'actual recording transport '.$action.' with offer read');
}
$v=$actions->state(1,$w,1,21,'send_internal')['expected'];$op=$delivery->plan(1,$w,21,'send_internal',$v,bin2hex(random_bytes(16)),['internal_user_ids'=>[2],'mail_message'=>'Test']);$transport->result='false';$transport->messages=[];$delivery->dispatch(1,$w,21,$op);
$id=(int)$pdo->query('SELECT id FROM tenant_document_deliveries WHERE operation_id='.$op)->fetchColumn();(new TenantCustomerDocumentReconciliation($pdo))->resolve(1,$w,21,'delivery',$id,bin2hex(random_bytes(16)),'confirmed_sent','Synthetischer Beleg','Synthetische Prüfung');$check(count($transport->messages)===1,'reconcile with offer read without resend');
$v=$actions->state(1,$w,1,21,'revoke')['expected'];$actions->apply(1,$w,1,21,'revoke',$v,bin2hex(random_bytes(16)));$check($access->document(1,$w,21)['status']==='revoked','actual revoke with offer read');
$check($offerBefore===$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll(),'offer records unchanged by document actions');
$deny('offer edit still denied after document workflow',fn()=>$offerAccess->offer(1,$w,1,'edit'));
$check(!$pdo->inTransaction(),'no open transaction');
echo json_encode(['count'=>count($checks),'passed'=>$checks,'native_mariadb'=>true,'real_mail_sent'=>false,'offer_object_scope'=>'all_read','offer_data_level'=>2,'document_data_level'=>3],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
