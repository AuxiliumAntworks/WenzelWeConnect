<?php
declare(strict_types=1);
use App\Tenancy\{TenantCustomerDocumentCutover,TenantCustomerDocumentMode,TenantCustomerDocumentRollout,TenantCustomerDocumentPanels};
$panel=(new TenantCustomerDocumentPanels($pdo))->data(['actor'=>1,'tenant'=>$w,'workspace'=>'synthetic-workspace'],1,null,str_repeat('s',64));
$check($panel['create']&&$panel['upload']&&$panel['form']!==null,'customer panel uses own document actions and signed upload');
$check(!in_array(25,array_column($panel['rows'],'id'))&&!in_array(23,array_column($panel['rows'],'id')),'customer panel excludes foreign tenant rows');
$offerPanel=(new TenantCustomerDocumentPanels($pdo))->data(['actor'=>1,'tenant'=>$w,'workspace'=>'synthetic-workspace'],1,1,str_repeat('s',64));
$check(count(array_filter($offerPanel['rows'],fn($row)=>(int)$row['offer_id']!==1))===0,'offer panel preserves exact offer relation');
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.upload',0)");
$panel=(new TenantCustomerDocumentPanels($pdo))->data(['actor'=>1,'tenant'=>$w,'workspace'=>'synthetic-workspace'],1,null,str_repeat('s',64));$check(!$panel['upload']&&$panel['form']===null,'embedded upload control follows revoked action');$pdo->exec('DELETE FROM tenant_user_action_overrides');
$_ENV['APP_ENV']='production';$_ENV['TENANT_OFFER_READS']='0';
try {
    $check(!TenantCustomerDocumentMode::enabled()&&!TenantCustomerDocumentMode::selected(),'new migration does not activate document or offer routes');
    $rollout=new TenantCustomerDocumentRollout($pdo);$deny('normal user cannot prepare rollout',fn()=>$rollout->prepare(1,$w));
    $pdo->exec('UPDATE customer_documents SET tenant_id=NULL WHERE id=24');$deny('unknown ownership cannot be inferred during rollout',fn()=>$rollout->prepare(3,$w));$pdo->exec('UPDATE customer_documents SET tenant_id='.$w.' WHERE id=24');
    $prepared=$rollout->prepare(3,$w);$check($prepared['new_baselines']>0&&!TenantCustomerDocumentMode::enabled(),'baseline preparation is additive and inactive');
    $check($rollout->prepare(3,$w)['new_baselines']===0,'repeated preparation preserves original baselines');
    $before=$state();$inspection=$rollout->inspect();
    $check(!$inspection['relations_valid']&&$inspection['violations']['invalid_offer']===1&&$before===$state(),'read-only rollout status detects contradictory tenant and offer');
    $deny('invalid cross-tenant relations prevent activation',fn()=>$rollout->activate(3,$w));
    // Repair only deliberately invalid synthetic fixtures; production inspection never repairs records.
    $pdo->exec('UPDATE customer_documents SET customer_id=2,offer_id=4,offer_company_id=2 WHERE id=25;UPDATE customer_documents SET offer_company_id=2 WHERE id=23');
    $pdo->exec("INSERT INTO tenant_offer_resource_grants VALUES('company',2,$g,3,NOW())");
    $check($rollout->inspect()['relations_valid'],'rollout accepts valid bound and unbound documents: '.json_encode($rollout->inspect()['violations']));
    $pdo->exec('INSERT INTO customer_document_attachments VALUES(24,33,1,NOW())');
    $deny('foreign attachment prevents activation',fn()=>$rollout->activate(3,$w));$pdo->exec('DELETE FROM customer_document_attachments WHERE document_id=24 AND attachment_document_id=33');
    $pdo2=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $running=new TenantCustomerDocumentCutover($pdo2);$check(!$running->enter(),'pre-release request retains original route');
    $deny('in-flight legacy request prevents cutover',fn()=>$rollout->activate(3,$w),App\Tenancy\PermissionConflict::class);
    $check(!TenantCustomerDocumentMode::selected(),'busy cutover leaves legacy operation running');$running->leave();
    $pdo->exec("INSERT INTO tenant_document_request_leases(request_key) VALUES(REPEAT('a',32))");
    $rollout->activate(3,$w);$check(TenantCustomerDocumentMode::selected()&&TenantCustomerDocumentMode::enabled(),'idle atomic activation selects tenant routes');
    $check(!(int)$pdo->query('SELECT COUNT(*) FROM tenant_document_request_leases')->fetchColumn(),'dead worker lease safely removed');
    $bridge=new TenantCustomerDocumentCutover($pdo2);$check($bridge->enter(),'request registered before release rechecks mode at dispatch');$bridge->leave();
    $deny('normal user cannot suspend document boundary',fn()=>$rollout->suspend(1));
    $pdo->exec("CREATE TRIGGER fail_rollout_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $deny('suspension audit failure leaves release enabled',fn()=>$rollout->suspend(3),PDOException::class);$pdo->exec('DROP TRIGGER fail_rollout_audit');
    $rollout->suspend(3);
    $check(TenantCustomerDocumentMode::selected()&&!TenantCustomerDocumentMode::enabled(),'disabled activated release never falls back to unscoped routes');
    $rollout->activate(3,$w);
    $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked Sysadmin cannot activate',fn()=>$rollout->activate(3,$w));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
} finally {$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';}
