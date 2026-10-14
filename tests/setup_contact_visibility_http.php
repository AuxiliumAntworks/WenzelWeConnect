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

$db='test_pdf_template_layout_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
function check(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function rejects(callable $f,string $message):void{try{$f();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict $e){return;}throw new RuntimeException($message);}
try{
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(30));CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(60),name VARCHAR(60));CREATE TABLE user_roles(user_id INT,role_id INT);CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(60));CREATE TABLE role_permissions(role_id INT,permission_id INT);
 CREATE TABLE app_tenants(id INT PRIMARY KEY,name VARCHAR(100),access_enabled INT);CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(30));
 CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(30),resource_id INT,owner_tenant_id INT,PRIMARY KEY(resource_kind,resource_id));
 CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(100),group_code VARCHAR(100),block_type VARCHAR(100));INSERT INTO offer_blocks VALUES(1,'cover.customer','cover','cover'),(2,'intro.signature','intro','intro_text');
 CREATE TABLE offer_templates(id INT PRIMARY KEY,name VARCHAR(100),is_active INT,is_default INT,pdf_layout_key VARCHAR(20),updated_at DATETIME);
 CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(190),entity_type VARCHAR(190),entity_id VARCHAR(190),new_data LONGTEXT,created_at DATETIME);
 INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'blocked'),(4,'active');INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor');INSERT INTO user_roles VALUES(1,1),(2,2),(3,1);INSERT INTO permissions VALUES(1,'offers.blocks');INSERT INTO role_permissions VALUES(2,1);
 INSERT INTO app_tenants VALUES(1,'Eigen',1),(2,'Fremd',1);INSERT INTO user_tenant_memberships VALUES(2,1,'active');
 INSERT INTO offer_templates VALUES(11,'Jahresofferte',1,0,'annual',NOW()),(12,'Tagespreisofferte',1,0,'daily',NOW()),(13,'Standardangebot',1,1,NULL,NOW()),(14,'Fremde Vorlage',1,0,NULL,NOW());
 INSERT INTO tenant_offer_resources VALUES('template',11,1),('template',12,1),('template',13,1),('template',14,2)");

 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/417_offer_pdf_template_layout.sql'));
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/419_offer_cover_position_layout.sql'));
 $pdo->exec("ALTER TABLE app_tenants ADD code VARCHAR(20);UPDATE app_tenants SET code='wenzel' WHERE id=1");
 $pdo->exec("INSERT INTO offer_blocks VALUES(3,'wenzel.contact_group','contact_group','contact_group'); ALTER TABLE offer_templates ADD pdf_contact_blocks_mode VARCHAR(10) NULL");
 $pdo->exec("UPDATE offer_templates SET pdf_layout_key='daily' WHERE id=14; INSERT INTO offer_templates(id,name,is_active,is_default,pdf_layout_key,updated_at,pdf_contact_blocks_mode) VALUES(15,'Eigene Entscheidung',1,0,'daily',NOW(),'show'),(16,'Ohne Eigentümer',1,0,'daily',NOW(),NULL); INSERT INTO tenant_offer_resources VALUES('template',15,1)");
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/428_daily_offer_company_section.sql'));
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/429_offer_pdf_contact_visibility.sql'));
 echo $db;
} catch(Throwable $e){$pdo->exec('DROP DATABASE `'.$db.'`');throw $e;}
