<?php
declare(strict_types=1);
require __DIR__.'/support/transport_order_fixture.php';
use App\Services\{TransportOrderAccessManagement as Management,TransportOrderAccess,CustomerAccessService,CustomerAccessSchemaService,CustomerDocumentOrderFormSettings as FormSettings,CustomerTimeSlotBookingLinks,TransportOrderDraft,TransportOrderSubmission};
$p=transportPdo();$db='wc_transport_access_'.bin2hex(random_bytes(5));$p->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
function rejected(callable $f,string $message): void {try{$f();}catch(DomainException|InvalidArgumentException){return;}throw new RuntimeException($message);}
try {
    $p->exec('USE `'.$db.'`');transportSchema($p);
    $p->exec("ALTER TABLE customer_request_access_tokens MODIFY id BIGINT UNSIGNED AUTO_INCREMENT, ADD token_cipher TEXT NOT NULL DEFAULT '', ADD token_prefix VARCHAR(20) NOT NULL DEFAULT '', ADD last_used_at DATETIME NULL, ADD use_count INT UNSIGNED NOT NULL DEFAULT 0, ADD created_by INT UNSIGNED NULL, ADD updated_by INT UNSIGNED NULL, ADD created_at DATETIME, ADD updated_at DATETIME;
    ALTER TABLE customers ADD legal_name VARCHAR(255), ADD default_delivery_equipment VARCHAR(20), ADD default_loading_time_from VARCHAR(20), ADD default_loading_time_to VARCHAR(20), ADD default_loading_schedule_json TEXT;
    CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(80),name VARCHAR(80));INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'reader','Reader');
    CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id));INSERT INTO user_roles VALUES(1,1),(2,2),(3,3);
    INSERT INTO users VALUES(2,'active'),(3,'active');
    CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80));INSERT INTO permissions VALUES(1,'customers.edit');
    CREATE TABLE role_permissions(role_id INT,permission_id INT,PRIMARY KEY(role_id,permission_id));INSERT INTO role_permissions VALUES(2,1);
    CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(40),entity_id VARCHAR(40),ip_address VARCHAR(45),user_agent VARCHAR(255),message TEXT,new_data TEXT,created_at DATETIME);");
    CustomerAccessSchemaService::ensure($p);
    transportCheck(!FormSettings::ready($p),'Settings available before migration');
    foreach([465,466] as $migration){$file=glob(__DIR__.'/../_database/migrations/'.$migration.'_*.sql')[0];$sql=file_get_contents($file);$p->exec($sql);$p->exec($sql);}
    transportCheck(FormSettings::ready($p),'Settings migration failed');
    $links=CustomerTimeSlotBookingLinks::normalize([['label'=>'Lager Graz','url'=>'https://example.test/book']]);
    $p->prepare('UPDATE customers SET time_slot_booking_links_json=? WHERE id=1')->execute([json_encode($links)]);
    $_SESSION=['user_id'=>1];$_ENV['APP_ENV']='production';
    $before=$p->query("SELECT * FROM customer_request_access_tokens WHERE access_type='order' ORDER BY id")->fetchAll();
    $start=microtime(true);Management::change($p,1,'create');$elapsed=(microtime(true)-$start)*1000;
    $row=Management::find($p,1);transportCheck($row && $row['code'] && $row['is_active'],'Global sysadmin without individual grant could not create');
    $code=$row['code'];$access=TransportOrderAccess::resolve($p,$code);transportCheck($access && $access['access_type']==='document_order','New public code failed');
    $customer=$p->query('SELECT document_order_internal_to,document_order_booking_link_id FROM customers WHERE id=1')->fetch();
    Management::configureForm($p,1,FormSettings::version($customer),' docs@example.test, dispatch@example.test ',$links[0]['id']);
    transportCheck(FormSettings::recipient($p,1)==='docs@example.test, dispatch@example.test','Customer-specific recipients not used');
    transportCheck(FormSettings::bookingLink($p,1)===$links[0],'Customer booking link not selected');
    rejected(fn()=>Management::configureForm($p,1,FormSettings::version($customer),'stale@example.test',''),'Stale settings version accepted');
    $customer=$p->query('SELECT document_order_internal_to,document_order_booking_link_id FROM customers WHERE id=1')->fetch();
    rejected(fn()=>Management::configureForm($p,1,FormSettings::version($customer),'invalid',''),'Invalid recipients accepted');
    rejected(fn()=>Management::configureForm($p,1,FormSettings::version($customer),'',str_repeat('f',64)),'Foreign booking link accepted');
    transportCheck(FormSettings::recipient($p,2)!=='docs@example.test, dispatch@example.test','Customer recipients leaked to another customer');
    transportCheck(CustomerAccessService::resolve($p,$code)===null,'Document code accepted in legacy public form');
    $state=[];$draftId=TransportOrderDraft::create($state,$access);$draft=&TransportOrderDraft::get($state,$draftId);TransportOrderDraft::assertAccess($draft,$access);
    $submission=new TransportOrderSubmission($draftId,$draft,$access,['parts'=>[],'notes'=>'']);$p->beginTransaction();$submission->authorize($p);$p->rollBack();
    Management::change($p,1,'create');transportCheck(Management::find($p,1)['code']===$code,'Repeated creation rotated existing access');
    Management::change($p,1,'deactivate',$row['version']);transportCheck(TransportOrderAccess::resolve($p,$code)===null,'Deactivated access accepted');
    Management::change($p,1,'create');transportCheck(!Management::find($p,1)['is_active'],'Creation reactivated access');
    rejected(fn()=>Management::change($p,1,'activate',$row['version']),'Stale version accepted');
    $row=Management::find($p,1);Management::change($p,1,'rotate',$row['version']);$row=Management::find($p,1);transportCheck(!$row['is_active'] && $row['code']!==$code,'Rotation reactivated access or did not change code');
    Management::change($p,1,'activate',$row['version']);$row=Management::find($p,1);transportCheck(TransportOrderAccess::resolve($p,$row['code'])!==null,'Reactivation failed');transportCheck(TransportOrderAccess::resolve($p,$code)===null,'Rotated old code accepted');
    transportCheck($p->query("SELECT * FROM customer_request_access_tokens WHERE access_type='order' ORDER BY id")->fetchAll()===$before,'Legacy codes changed');
    $_SESSION=['user_id'=>2];Management::change($p,2,'create');transportCheck(Management::find($p,2)!==null,'Normal editor denied');
    $other=$p->query('SELECT document_order_internal_to,document_order_booking_link_id FROM customers WHERE id=2')->fetch();Management::configureForm($p,2,FormSettings::version($other),'editor@example.test','');transportCheck(FormSettings::recipient($p,2)==='editor@example.test','Normal editor settings save failed');
    $_SESSION=['user_id'=>3];rejected(fn()=>Management::change($p,1,'create'),'Reader accepted');rejected(fn()=>Management::configureForm($p,1,FormSettings::version($customer),'reader@example.test',''),'Reader settings write accepted');
    $_SESSION=['user_id'=>1,'superadmin_view_role_id'=>3];rejected(fn()=>Management::change($p,1,'deactivate',$row['version']),'Restricted role view bypassed');
    $_SESSION=['user_id'=>1];$p->exec("UPDATE users SET status='blocked' WHERE id=1");rejected(fn()=>Management::change($p,1,'create'),'Blocked user accepted');rejected(fn()=>Management::configureForm($p,1,FormSettings::version($customer),'blocked@example.test',''),'Blocked user changed settings');$p->exec("UPDATE users SET status='active' WHERE id=1");
    $p->exec('DELETE FROM user_roles WHERE user_id=1');rejected(fn()=>Management::change($p,1,'create'),'Revoked sysadmin accepted');rejected(fn()=>Management::configureForm($p,1,FormSettings::version($customer),'revoked@example.test',''),'Revoked sysadmin changed settings');$p->exec('INSERT INTO user_roles VALUES(1,1)');
    $p->exec("UPDATE customers SET status='blocked' WHERE id=1");rejected(fn()=>Management::change($p,1,'rotate',$row['version']),'Blocked customer accepted');Management::change($p,1,'deactivate',$row['version']);$p->exec("UPDATE customers SET status='active' WHERE id=1");
    $row=Management::find($p,1);$p->exec("CREATE TRIGGER reject_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    try{Management::configureForm($p,1,FormSettings::version($customer),'rollback@example.test','');throw new LogicException('Settings audit failure ignored');}catch(PDOException){}
    transportCheck(FormSettings::recipient($p,1)==='docs@example.test, dispatch@example.test','Settings audit rollback lost recipients');
    try{Management::change($p,1,'rotate',$row['version']);throw new LogicException('Audit failure ignored');}catch(PDOException){}
    transportCheck(Management::find($p,1)===$row,'Audit rollback lost original code');$p->exec('DROP TRIGGER reject_audit');
    $_ENV['TRANSPORT_DOCUMENT_ORDERS_ENABLED']='0';rejected(fn()=>Management::change($p,1,'create'),'Disabled feature accepted');$_ENV['TRANSPORT_DOCUMENT_ORDERS_ENABLED']='1';
    $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';rejected(fn()=>Management::change($p,1,'create'),'Unbound tenant write accepted');
    $audit=implode('',array_column($p->query('SELECT new_data FROM audit_logs')->fetchAll(),'new_data'));transportCheck(!str_contains($audit,'WZL') && !str_contains($audit,'token'),'Audit contains credentials');
    echo 'Document access: create without addresses, reload, idempotency, rotate/revoke, legacy isolation, active sysadmin/editor, role view/revocation, blocked accounts, atomic audit rollback passed; '.round($elapsed,1).' ms synthetic create.'.PHP_EOL;
} finally {$p->exec('DROP DATABASE `'.$db.'`');}
