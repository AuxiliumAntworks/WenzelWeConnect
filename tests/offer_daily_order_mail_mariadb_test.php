<?php
declare(strict_types=1);
// Run only against the existing socket-only synthetic instance, never application data.
require dirname(__DIR__).'/vendor/autoload.php';

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-offerprice';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid
    || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required');
}
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1 || $server['events'] !== 'OFF') {
    throw new RuntimeException('Wrong local server');
}


use App\Services\{OfferDailyOrderMailService as Daily,OfferContactPdfService as Pdf};
$db='test_daily_mail_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
function assertDaily(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
try {
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT,template_id INT,contact_pdf_roles_json LONGTEXT);CREATE TABLE offer_templates(id INT PRIMARY KEY,pdf_layout_key VARCHAR(20),pdf_sales_order_mail_default INT);INSERT INTO offer_templates VALUES(12,'daily',1),(11,'annual',0);INSERT INTO offers VALUES(1,1,12,NULL),(2,2,12,NULL)");
 $pdo->exec("CREATE TABLE wenzel_contact_departments(id INT PRIMARY KEY,name VARCHAR(150),is_active INT,order_mail_contact_id INT);INSERT INTO wenzel_contact_departments VALUES(20,'Vertrieb',1,21),(30,'Intermodal',1,31)");
 $pdo->exec("CREATE TABLE wenzel_contact_roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),is_active INT);INSERT INTO wenzel_contact_roles VALUES(5,'mailbox','Auftragsmail',1)");
 $pdo->exec("CREATE TABLE wenzel_contacts(id INT PRIMARY KEY,name VARCHAR(100),email VARCHAR(254),phone VARCHAR(40),mobile VARCHAR(40),role_id INT,is_active INT,deleted_at DATETIME);INSERT INTO wenzel_contacts VALUES(21,'Sales','sales@example.test','','',5,1,NULL),(31,'Other tenant','sales-other@example.test','','',5,1,NULL)");
 $pdo->exec("CREATE TABLE tenant_contact_rollout(id INT PRIMARY KEY,enabled INT);INSERT INTO tenant_contact_rollout VALUES(1,1);CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(40));INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'other');CREATE TABLE tenant_contact_settings(tenant_id INT,contact_id INT);INSERT INTO tenant_contact_settings VALUES(1,21),(2,31);CREATE TABLE tenant_department_contact_settings(tenant_id INT,department_id INT,order_mail_contact_id INT);INSERT INTO tenant_department_contact_settings VALUES(1,20,21),(2,20,31)");
 $on=['offer_daily_order_mail_present'=>1,'offer_daily_order_mail'=>'1','offer_daily_order_mail_contact'=>'21','offer_daily_order_mail_email'=>'sales@example.test'];
 $pdo->beginTransaction();Pdf::save($pdo,1,$on);$pdo->commit();
 assertDaily(Daily::stored($pdo,1)===['enabled'=>true,'contact_id'=>21,'email'=>'sales@example.test'],'Real MariaDB persisted state');
 assertDaily(array_column(Daily::rows($pdo,1),'email')===['sales@example.test'],'Native source');
 $pdo->beginTransaction();Pdf::save($pdo,1,['offer_daily_order_mail_present'=>1]);$pdo->rollBack();assertDaily(Daily::stored($pdo,1)['enabled'],'Caller rollback');
 Pdf::save($pdo,1,['offer_contact_pdf_present'=>1]);assertDaily(Daily::stored($pdo,1)['enabled'],'Old form preserves switch');
 Pdf::save($pdo,1,['offer_daily_order_mail_present'=>1]);assertDaily(Daily::stored($pdo,1)===['enabled'=>false],'Off persisted');
 try{Pdf::save($pdo,2,$on);throw new RuntimeException('Foreign contact accepted');}catch(App\Services\OfferCreationTemplateException){}
 assertDaily(Daily::stored($pdo,2)===null,'Rejected write unchanged');
 $other=$on;$other['offer_daily_order_mail_contact']='31';$other['offer_daily_order_mail_email']='sales-other@example.test';Pdf::save($pdo,2,$other);
 assertDaily(array_column(Daily::rows($pdo,2),'email')===['sales-other@example.test'],'Other tenant own source');
 $pdo->exec("UPDATE tenant_department_contact_settings SET order_mail_contact_id=21 WHERE tenant_id=2");assertDaily(Daily::rows($pdo,2)===[],'Broken cross-tenant link rejected');
 $pdo->exec("UPDATE wenzel_contacts SET is_active=0 WHERE id=21");assertDaily(Daily::source($pdo,1)===null,'Inactive source');
 echo "PASS native MariaDB daily override: real writes/reload, old forms, rollback, off, two independent tenants, forged/stale cross-tenant sources, inactive mailbox.\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
