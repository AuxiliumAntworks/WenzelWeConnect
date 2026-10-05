<?php
declare(strict_types=1);

spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});

use App\Tenancy\TenantOfferLegacyApprovalTransition;
use App\Tenancy\TenantOfferContentSnapshot;

function legacyTransitionAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function legacyTransitionFails(callable $call): void {
    try { $call(); } catch (DomainException|App\Tenancy\PermissionConflict) { return; }
    throw new RuntimeException('Expected transition rejection');
}

$uid=posix_geteuid(); $runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
legacyTransitionAssert(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Invalid synthetic runtime path');
legacyTransitionAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid,'Unsafe local runtime');
legacyTransitionAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing local marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
legacyTransitionAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF','Not the isolated synthetic database');
$database='weconnect_legacy_transition_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'locked')");
    $pdo->exec("CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30)); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id)); INSERT INTO user_roles VALUES(1,1),(3,2),(4,1)');
    $pdo->exec("CREATE TABLE app_tenants(id INT PRIMARY KEY); INSERT INTO app_tenants VALUES(1),(2)");
    $pdo->exec("CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT,customer_id INT,title VARCHAR(100),status VARCHAR(30),hidden_at DATETIME NULL,approval_status VARCHAR(30),approval_mode VARCHAR(10),approval_note TEXT,approval_decided_at DATETIME,updated_at DATETIME,sent_at DATETIME,updated_by INT)");
    $pdo->exec("INSERT INTO offers VALUES(1,1,1,'Historical approved','approved',NULL,'approved','all','Original decision','2026-09-01 10:00:00',NULL,NULL,1),(2,2,1,'Other tenant','approved',NULL,'approved','any','Other decision','2026-09-01 10:00:00',NULL,NULL,1),(3,1,1,'Pending','approval_pending',NULL,'requested','all','Open round',NULL,NULL,NULL,1),(4,1,1,'Historic sent','sent',NULL,NULL,'all',NULL,NULL,NULL,'2026-08-01 10:00:00',1)");
    $pdo->exec("CREATE TABLE offer_approvals(id INT PRIMARY KEY,offer_id INT,status VARCHAR(20),comment TEXT,decided_by_user_id INT); INSERT INTO offer_approvals VALUES(1,1,'approved','Original reviewer',2),(2,3,'pending',NULL,NULL)");
    $pdo->exec("CREATE TABLE offer_documents(id INT PRIMARY KEY,offer_id INT,file_path TEXT,sha256 CHAR(64),archive_event VARCHAR(30)); INSERT INTO offer_documents VALUES(1,1,'untouched-approved.pdf',REPEAT('a',64),'approved')");
    $pdo->exec('CREATE TABLE tenant_offer_approval_documents(tenant_id INT,offer_id INT,document_id INT,business_hash CHAR(64),PRIMARY KEY(tenant_id,offer_id))');
    $pdo->exec('CREATE TABLE tenant_offer_workflow_audit(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT,offer_id INT,actor_id INT,action_code VARCHAR(80),request_key CHAR(32),before_values LONGTEXT NULL,after_values LONGTEXT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP,UNIQUE(tenant_id,request_key))');
    $state=static function() use($pdo): array {
        $out=[];
        foreach(['offers','offer_approvals','offer_documents','tenant_offer_approval_documents'] as $table) $out[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll();
        return $out;
    };
    $service=new TenantOfferLegacyApprovalTransition($pdo);
    $original=$state();
    $proposal=$service->preview(1,1,1);
    legacyTransitionAssert($proposal['mode']==='preview' && $proposal['baseline']['historical_pdf_content_verified']===false,'Preview fabricated historical PDF proof');
    legacyTransitionAssert($state()===$original && (int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_workflow_audit')->fetchColumn()===0 && !$pdo->inTransaction(),'Preview wrote state or left transaction open');
    foreach([2,3,4] as $actor) legacyTransitionFails(fn()=>$service->preview($actor,1,1));
    legacyTransitionFails(fn()=>$service->preview(1,2,1));
    legacyTransitionAssert(($service->preview(1,1,3)['baseline']['pending_round']??false)===true,'Pending round not explicitly identified');
    $pdo->exec("INSERT INTO offer_approvals VALUES(3,3,'rejected','Inconsistent all-mode decision',2)");
    legacyTransitionFails(fn()=>$service->preview(1,1,3));
    $pdo->exec('DELETE FROM offer_approvals WHERE id=3');
    $pdo->exec("UPDATE offers SET approval_mode='invalid' WHERE id=3");legacyTransitionFails(fn()=>$service->preview(1,1,3));
    $pdo->exec("UPDATE offers SET approval_mode='all',status='sent' WHERE id=3");legacyTransitionFails(fn()=>$service->preview(1,1,3));
    $pdo->exec("UPDATE offers SET status='approval_pending' WHERE id=3");
    $pdo->exec("UPDATE offers SET hidden_at=NOW() WHERE id=1");
    legacyTransitionFails(fn()=>$service->preview(1,1,1));
    $pdo->exec('UPDATE offers SET hidden_at=NULL WHERE id=1');
    $request=bin2hex(random_bytes(16));
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
    legacyTransitionFails(fn()=>$service->register(1,1,1,$proposal['expected'],$request));
    $pdo->exec('INSERT INTO user_roles VALUES(1,1)');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    legacyTransitionFails(fn()=>$service->register(1,1,1,$proposal['expected'],$request));
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("UPDATE offers SET title='Concurrent change' WHERE id=1");
    legacyTransitionFails(fn()=>$service->register(1,1,1,$proposal['expected'],$request));
    $pdo->exec("UPDATE offers SET title='Historical approved' WHERE id=1");
    $pdo->exec("UPDATE offer_approvals SET comment='Changed decision' WHERE id=1");
    legacyTransitionFails(fn()=>$service->register(1,1,1,$proposal['expected'],$request));
    $pdo->exec("UPDATE offer_approvals SET comment='Original reviewer' WHERE id=1");
    $pdo->exec("INSERT INTO tenant_offer_approval_documents VALUES(1,1,1,REPEAT('a',64))");
    legacyTransitionFails(fn()=>$service->register(1,1,1,$proposal['expected'],$request));
    $pdo->exec('DELETE FROM tenant_offer_approval_documents');
    $pdo->exec("INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,after_values) VALUES(1,1,1,'approval.request',REPEAT('b',32),'{}')");
    legacyTransitionFails(fn()=>$service->register(1,1,1,$proposal['expected'],$request));
    $pdo->exec('DELETE FROM tenant_offer_workflow_audit');
    $pdo->exec("CREATE TRIGGER deny_transition BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    try { $service->register(1,1,1,$proposal['expected'],$request); throw new LogicException('Audit failure ignored'); } catch(PDOException) {}
    legacyTransitionAssert(!$pdo->inTransaction() && $state()===$original,'Failed registration changed historical state');
    $pdo->exec('DROP TRIGGER deny_transition');
    $id=$service->register(1,1,1,$proposal['expected'],$request);
    legacyTransitionAssert($id>0 && $service->register(1,1,1,$proposal['expected'],$request)===$id,'Registration replay duplicated evidence');
    legacyTransitionAssert($service->register(1,1,1,$proposal['expected'],bin2hex(random_bytes(16)))===$id,'Second request duplicated transition');
    legacyTransitionAssert($state()===$original && (int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_workflow_audit')->fetchColumn()===1,'Registration changed approval, content or archive');
    $audit=$pdo->query('SELECT * FROM tenant_offer_workflow_audit')->fetch();
    legacyTransitionAssert((int)$audit['actor_id']===1 && $audit['action_code']==='legacy.approval.capture' && json_decode($audit['after_values'],true)===$proposal['baseline'],'Registration actor/provenance missing');
    $matches=static function(int $tenant,int $offer) use($pdo,$service): bool {
        $pdo->beginTransaction();
        try { return $service->matches($tenant,$offer,(new TenantOfferContentSnapshot($pdo))->capture($tenant,$offer)); }
        finally { $pdo->rollBack(); }
    };
    legacyTransitionAssert($matches(1,1) && !$matches(2,2),'Transition crossed tenant/offer boundary');
    $pdo->exec("UPDATE offers SET status='sent',sent_at=NOW(),updated_at=NOW(),updated_by=2 WHERE id=1");
    legacyTransitionAssert($matches(1,1),'Normal delivery metadata invalidated unchanged approval');
    $pdo->exec("UPDATE offers SET title='Different content' WHERE id=1");
    legacyTransitionAssert(!$matches(1,1),'Modified content reused historical authorization');
    $pdo->exec("UPDATE offers SET title='Historical approved',approval_note='Other approval' WHERE id=1");
    legacyTransitionAssert(!$matches(1,1),'Modified decision reused historical authorization');
    $pdo->exec("UPDATE offers SET approval_note='Original decision' WHERE id=1");
    $pdo->exec("INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,after_values) VALUES(1,1,1,'approval.request',REPEAT('c',32),'{}')");
    legacyTransitionAssert(!$matches(1,1),'New round without binding fell back to historical transition');
    $pdo->exec("DELETE FROM tenant_offer_workflow_audit WHERE action_code='approval.request'");
    $pdo->prepare('UPDATE tenant_offer_workflow_audit SET after_values=? WHERE id=?')->execute(['invalid-json',$id]);
    legacyTransitionFails(fn()=>$matches(1,1));
    $pdo->prepare('UPDATE tenant_offer_workflow_audit SET after_values=? WHERE id=?')->execute([$audit['after_values'],$id]);
    $sent=$service->preview(1,1,4);
    legacyTransitionFails(fn()=>$service->register(1,1,4,$sent['expected'],$request));
    $service->register(1,1,4,$sent['expected'],bin2hex(random_bytes(16)));
    legacyTransitionAssert($matches(1,4),'Historical sent status without approval fields denied');
    echo "Legacy approval transition: explicit live sysadmin, preview drift, replay, rollback, preserved decisions/archives, provenance and no missing-binding fallback passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
