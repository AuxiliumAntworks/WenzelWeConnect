<?php
declare(strict_types=1);

use App\Core\DatabaseSchema;
use App\Services\CustomerDocumentService;
use App\Tenancy\TenantOfferCustomerDocumentDetail;

$root=dirname(__DIR__,2);$loader=require $root.'/vendor/autoload.php';$loader->setPsr4('App\\',$root.'/app');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$oldEnv=$_ENV;$oldGet=$_GET;$_ENV['APP_ENV']='production';$_ENV['TENANT_OFFER_READS']='0';
$reference=getenv('WECONNECT_DOCUMENT_DETAIL_REFERENCE');
if($reference){repairAssert(str_starts_with(realpath($reference)?:'', '/private/tmp/'),'Private reference required');require $reference;}
$controllerClass=$reference?'App\\Http\\Controller\\CustomerDocumentControllerReference':App\Http\Controller\CustomerDocumentController::class;
$pdo->exec('CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY,customer_id INT,salutation VARCHAR(20),title VARCHAR(50),first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(100)) ENGINE=InnoDB');
$pdo->exec('ALTER TABLE customers ADD name_addition VARCHAR(100),ADD street VARCHAR(100),ADD street_addition VARCHAR(100),ADD zip VARCHAR(20),ADD city VARCHAR(100),ADD country_code VARCHAR(2),ADD email VARCHAR(100)');
$pdo->exec('ALTER TABLE offer_companies ADD service_scope VARCHAR(30) DEFAULT "all",ADD letterhead_path VARCHAR(500),ADD sender_name VARCHAR(190),ADD sender_address VARCHAR(500),ADD is_default TINYINT DEFAULT 0,ADD is_active TINYINT DEFAULT 1,ADD sort_order INT DEFAULT 10');
$pdo->exec('UPDATE offer_companies SET is_default=1 WHERE id=1');
$pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(150) PRIMARY KEY,setting_value TEXT,is_active TINYINT,setting_type VARCHAR(30),label VARCHAR(255),description TEXT,created_at DATETIME,updated_at DATETIME)');
App\Services\OfferCompanyService::ensureSchema($pdo);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/242_customer_documents.sql')) as $sql)$pdo->exec($sql);
$pdo->exec('ALTER TABLE customer_documents ADD offer_company_id INT UNSIGNED,ADD responsible_user_id INT UNSIGNED');
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/456_customer_document_tenant_ownership.sql')) as $sql)$pdo->exec($sql);
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.view',1)");
$insert=$pdo->prepare("INSERT INTO customer_documents(id,customer_id,offer_id,tenant_id,offer_company_id,responsible_user_id,document_type,document_number,title,subject,body_html,document_date,original_name,created_by,created_at,updated_at) VALUES(?,?,?,?,1,1,?,?,?,'Begleitung','<p>Historischer Brieftext</p>','2026-10-16',?,3,'2026-10-16 08:00:00','2026-10-16 08:00:00')");
foreach([[21,1,1,$w,'letter'],[22,1,1,$w,'upload'],[23,2,4,$g,'letter'],[24,1,null,$w,'letter'],[25,1,1,$g,'letter'],[31,1,null,$w,'upload'],[32,2,null,$w,'upload'],[33,2,null,$g,'upload']] as [$id,$customer,$offer,$tenant,$type])$insert->execute([$id,$customer,$offer,$tenant,$type,'DOC-'.$id,'Dokument '.$id,'Datei-'.$id.'.txt']);
$pdo->exec("INSERT INTO customer_document_attachments VALUES(21,32,1,NOW()),(21,31,2,NOW())");
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");
$pdo->exec("INSERT INTO customer_document_approvals(document_id,approver_user_id,status,comment,decided_at,created_at,updated_at) VALUES(21,2,'approved','Historische Entscheidung',NOW(),NOW(),NOW()),(23,3,'rejected','Foreign',NOW(),NOW(),NOW())");
$pdo->exec("INSERT INTO customer_document_events(document_id,event_type,user_id,comment,created_at) VALUES(21,'saved',1,'Eigener Verlauf','2026-10-16 09:00:00'),(21,'released',9999,'Ehemaliger Benutzer','2026-10-16 09:00:00'),(23,'foreign',3,'Foreign','2026-10-16 09:00:00')");
$insert=$pdo->prepare("INSERT INTO customer_document_access_log(document_id,customer_id,client_ip,filename,created_at) VALUES(21,2,'192.0.2.1',?,'2026-10-16 09:00:00')");
foreach(range(1,105) as $i)$insert->execute(['Historical-'.$i.'.pdf']);
$pdo->exec("INSERT INTO customer_document_access_log(document_id,filename,created_at) VALUES(23,'Foreign.pdf','2026-10-16 10:00:00')");
$clearMetadata=static function():void{foreach(['columnCache','tableCache'] as $p)(new ReflectionProperty(DatabaseSchema::class,$p))->setValue(null,null);};
$state=static function()use($pdo):string {
    $rows=[];foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table){$data=array_map('serialize',$pdo->query('SELECT * FROM `'.$table.'`')->fetchAll());sort($data);$rows[$table]=$data;}
    return hash('sha256',serialize($rows));
};
$pdo->exec("INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES($w,'customers',1),($w,'documents',1),($g,'customers',1),($g,'documents',1)");
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'customers',2),($w,1,'documents',3)");
$checks=[];$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
$read=static function(int $actor=1,int $tenant=0,int $offer=1,int $doc=21)use($pdo,$w):array {
    $pdo->record=true;$pdo->statements=[];
    try{return (new TenantOfferCustomerDocumentDetail($pdo))->data($actor,$tenant?:$w,$offer,$doc);}
    finally{$pdo->record=false;foreach($pdo->statements as $sql)repairAssert((bool)preg_match('/\A\s*(SELECT|SHOW|SET TRANSACTION)\b/i',$sql),'Read path issued mutation: '.$sql);}
};
$baseline=static function(int $doc)use($pdo,$controllerClass):array {
    $_GET=['id'=>$doc];$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
    try {
        $views=new App\Views\ViewRenderer(__DIR__.'/document_detail_reference_views');
        (new $controllerClass($views))->show();
        repairAssert($pdo->inTransaction(),'Baseline ended read transaction');$pdo->commit();return $GLOBALS['document_detail_reference'];
    }finally{if($pdo->inTransaction())$pdo->rollBack();}
};
$deny=static function(string $name,callable $call)use($pdo,$state,&$checks):void {
    $before=$state();$denied=false;
    try{$call();}catch(DomainException $e){$denied=true;}
    repairAssert($denied,'Expected denial: '.$name);repairAssert(!$pdo->inTransaction(),'Open transaction: '.$name);repairAssert($state()===$before,'Mutation: '.$name);$checks[]=$name;
};
try {
    if (defined('TENANT_OFFER_CUSTOMER_DOCUMENT_NOTIFICATION_TEST') || defined('TENANT_OFFER_CUSTOMER_DOCUMENT_REVIEW_TEST')) {
        foreach(['454_customer_document_review_notifications.sql','373_tenant_mail_templates.sql','380_tenant_mail_configuration.sql'] as $file)foreach(App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/'.$file)) as $sql)$pdo->exec($sql);
        $pdo->exec("INSERT INTO mail_template_binding(id,legacy_tenant_id,is_active) VALUES(1,$w,1);INSERT INTO tenant_mail_configuration_binding(id,legacy_tenant_id,is_active) VALUES(1,$w,1)");
        $clearMetadata();
    }
    if (defined('TENANT_OFFER_CUSTOMER_DOCUMENT_NOTIFICATION_TEST')) {require __DIR__.'/tenant_offer_customer_document_notification_cases.php';return;}
    if (defined('TENANT_OFFER_CUSTOMER_DOCUMENT_REVIEW_TEST')) {require __DIR__.'/tenant_offer_customer_document_review_cases.php';return;}
    if (defined('CUSTOMER_DOCUMENT_EDITOR_TEST')) {require __DIR__.'/customer_document_editor_cases.php';return;}
    if (defined('TENANT_OFFER_CUSTOMER_DOCUMENT_PAGE_TEST')) {require __DIR__.'/tenant_offer_customer_document_page_cases.php';return;}
    if (defined('TENANT_OFFER_CUSTOMER_DOCUMENT_PUBLICATION_TEST')) {require __DIR__.'/tenant_offer_customer_document_publication_cases.php';return;}
    if (defined('TENANT_OFFER_CUSTOMER_DOCUMENT_ACTIONS_TEST')) {require __DIR__.'/tenant_offer_customer_document_action_cases.php';return;}
    foreach(['draft','internal_review','approved','released','rejected','revoked'] as $status)foreach(['all','any'] as $mode){
        $pdo->prepare('UPDATE customer_documents SET status=?,approval_mode=? WHERE id=21')->execute([$status,$mode]);
        $before=$state();$expected=$baseline(21);$actual=$read();
        repairAssert(array_intersect_key($actual,$expected)===$expected,'Detail parity failed: '.$status.'/'.$mode);
        repairAssert($state()===$before&&!$pdo->inTransaction(),'Detail changed data/transaction');$checks[]='letter '.$status.'/'.$mode;
    }
    $expected=$baseline(22);repairAssert(array_intersect_key($read(doc:22),$expected)===$expected,'Upload detail parity');$checks[]='upload parity';
    $data=$read();repairAssert(count($data['downloads'])===100&&$data['downloads'][0]['filename']==='Historical-105.pdf'&&$data['downloads'][99]['filename']==='Historical-6.pdf','Download ordering/limit');
    repairAssert(array_column($data['attachments'],'id')===[32,31],'Historical attachment customer/reordering');
    repairAssert(count($data['approvals'])===1&&(int)$data['approvals'][0]['approver_user_id']===2,'Historical locked approver disappeared');
    repairAssert(count($data['events'])===2&&$data['events'][0]['user_name']===null,'Former event actor or event ordering changed');$checks[]='history actors, attachment order and 100-download limit';
    foreach([[1,$g,1,21],[1,$w,3,21],[1,$w,1,23],[1,$w,1,24],[1,$w,1,25],[1,$w,1,9999],[0,$w,1,21],[1,$w,0,21],[1,$w,1,0]] as [$a,$t,$o,$d])$deny("scope $a/$t/$o/$d",fn()=>$read($a,$t,$o,$d));
    foreach(['view','documents.view'] as $action){$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$action',0)");$deny('revoked '.$action,fn()=>$read());$pdo->exec('DELETE FROM tenant_user_action_overrides');}
    // Merely viewing metadata must not require file download rights.
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.download',0)");$read();$checks[]='view without download permission';$pdo->exec('DELETE FROM tenant_user_action_overrides');
    foreach([["UPDATE users SET status='locked' WHERE id=1","UPDATE users SET status='active' WHERE id=1",'account'],["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w",'membership'],["UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w","UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w",'release'],['UPDATE offers SET hidden_at=NOW() WHERE id=1','UPDATE offers SET hidden_at=NULL WHERE id=1','hidden']] as [$change,$restore,$name]){$pdo->exec($change);$deny($name,fn()=>$read());$pdo->exec($restore);}
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");$read(actor:3);$checks[]='Sysadmin without membership/grants';$pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked Sysadmin',fn()=>$read(actor:3));$pdo->exec("UPDATE users SET status='active' WHERE id=3");$pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('Sysadmin revoked',fn()=>$read(actor:3));
    $pdo->exec("INSERT INTO roles VALUES(91,'superadmin','Superadmin');INSERT INTO user_roles VALUES(3,91)");$deny('Superadmin receives no tenant bypass',fn()=>$read(actor:3));$pdo->exec('DELETE FROM user_roles WHERE user_id=3');
    $pdo->exec('UPDATE customer_documents SET tenant_id=NULL WHERE id=25');$deny('unassigned document',fn()=>$read(doc:25));
    foreach([['tenant_id',$g],['tenant_id',null],['document_type','letter']] as [$column,$value]){
        $original=$pdo->query('SELECT '.$column.' FROM customer_documents WHERE id=31')->fetchColumn();$q=$pdo->prepare('UPDATE customer_documents SET '.$column.'=? WHERE id=31');$q->execute([$value]);$deny('attachment '.$column.'/'.($value??'NULL'),fn()=>$read());$q->execute([$original]);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0;INSERT INTO customer_document_attachments VALUES(21,999999,3,NOW());SET FOREIGN_KEY_CHECKS=1');$deny('missing attachment',fn()=>$read());$pdo->exec('DELETE FROM customer_document_attachments WHERE attachment_document_id=999999');
    $_ENV['TENANT_OFFER_READS']='0';$deny('mode off',fn()=>$read());$_ENV['TENANT_OFFER_READS']='1';$_ENV['APP_ENV']='production';$deny('production gate',fn()=>$read());$_ENV['APP_ENV']='local';
    $pdo->beginTransaction();$failed=false;try{$read();}catch(LogicException){$failed=true;}repairAssert($failed&&$pdo->inTransaction(),'Nested read changed caller transaction');$pdo->rollBack();$checks[]='caller transaction preserved';
    // Optional readiness warnings must stay identical and never create/backfill schema.
    $pdo->exec('ALTER TABLE customer_documents DROP COLUMN approval_mode;DROP TABLE customer_document_versions;DROP TABLE customer_document_pdf_password_history');$clearMetadata();
    $before=$state();$expected=$baseline(21);$actual=$read();repairAssert(array_intersect_key($actual,$expected)===$expected&&count($actual['documentFeatureWarnings'])===3,'Optional warnings changed');repairAssert($state()===$before,'Optional schema preparation');$checks[]='optional schema warnings unchanged';
    // Metadata reads work with no physical files and preserve an unfilled legacy company assignment.
    $pdo->exec('UPDATE customer_documents SET offer_company_id=NULL WHERE id=21');$before=$state();$data=$read();repairAssert($data['document']['offer_company_id']===null&&$state()===$before,'Read backfilled company');$checks[]='no company backfill or file access';
    // A failure must clean up its own transaction, without a partially returned detail array.
    $pdo->exec('RENAME TABLE customer_document_events TO detail_saved_events');$failed=false;try{$read();}catch(PDOException){$failed=true;}repairAssert($failed&&!$pdo->inTransaction(),'Failed child query left transaction');$pdo->exec('RENAME TABLE detail_saved_events TO customer_document_events');$checks[]='query failure rollback';
    $before=$read();
    $writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->beforeDocumentRead=static function()use($writer,$w):void {
        $writer->beginTransaction();
        $writer->exec("UPDATE customer_documents SET title='Concurrent title' WHERE id=21;UPDATE customer_documents SET original_name='Concurrent attachment' WHERE id=31;UPDATE customer_document_approvals SET comment='Concurrent approval' WHERE document_id=21;INSERT INTO customer_document_events(document_id,event_type,created_at) VALUES(21,'concurrent',NOW());INSERT INTO customer_document_access_log(document_id,filename,created_at) VALUES(21,'Concurrent.pdf',NOW());UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
        $writer->commit();
    };
    repairAssert($read()===$before,'Mixed detail snapshot during concurrent update');$checks[]='two-connection coherent detail snapshot';
    $deny('next request observes concurrent revocation',fn()=>$read());
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$after=$read();repairAssert($after['document']['title']==='Concurrent title'&&$after['attachments'][1]['original_name']==='Concurrent attachment'&&$after['approvals'][0]['comment']==='Concurrent approval'&&$after['downloads'][0]['filename']==='Concurrent.pdf','Next snapshot missed committed data');$checks[]='next snapshot observes committed changes';
    echo json_encode(['passed'=>$checks,'count'=>count($checks),'read_only_sql'=>true,'unchanged_history'=>true,'legacy_controller_parity'=>true,'two_connection_snapshot'=>true,'http_connected'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$_ENV=$oldEnv;$_GET=$oldGet;}
