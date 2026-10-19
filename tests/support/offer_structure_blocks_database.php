<?php
// Isolated synthetic browser fixture; never reads application environment or production data.
require dirname(__DIR__,2).'/vendor/autoload.php';
$runtime='/private/tmp/weconnect-structure-blocks-20261019/mariadb';
if(trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic database required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_getuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$exists=(bool)$pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='structure_defaults_browser'")->fetchColumn();
$pdo->exec('CREATE DATABASE IF NOT EXISTS structure_defaults_browser CHARACTER SET utf8mb4');$pdo->exec('USE structure_defaults_browser');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
if(!$exists){
foreach([
'CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT)',
'CREATE TABLE app_tenants(id INT PRIMARY KEY)',
'INSERT INTO offers VALUES(21,1),(22,2)',
'INSERT INTO app_tenants VALUES(1),(2)',
'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))',
'CREATE TABLE user_roles(user_id INT,role_id INT)',
'CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))',
'CREATE TABLE role_permissions(role_id INT,permission_id INT)',
'CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(80),name VARCHAR(180),block_type VARCHAR(30),group_code VARCHAR(50),default_title VARCHAR(180),default_content TEXT,default_data_json LONGTEXT,config_json LONGTEXT,structure_area_key VARCHAR(80),is_active INT DEFAULT 1,deleted_at DATETIME NULL,updated_at DATETIME NULL,updated_by INT NULL)',
'CREATE TABLE offer_block_instances(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,block_id INT,block_code VARCHAR(80),title VARCHAR(180),content TEXT,data_json LONGTEXT,page_hint VARCHAR(80),sort_order INT,is_enabled INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,structure_area VARCHAR(80))',
'CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(30),entity_id VARCHAR(30),ip_address VARCHAR(80),user_agent VARCHAR(255),message TEXT,new_data LONGTEXT,created_at DATETIME)',
"INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'blocked')",
"INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'reader','Reader')",
'INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(4,1)',
"INSERT INTO permissions VALUES(1,'settings.edit'),(2,'offers.blocks')",
'INSERT INTO role_permissions VALUES(2,1),(2,2)',
"INSERT INTO offer_blocks(id,code,name,block_type,group_code,default_title,default_content,default_data_json,config_json,structure_area_key) VALUES(10,'test.text','Testbaustein','text','general','Test','Unverändert','{}','{}','general')",
"INSERT INTO offer_block_instances(offer_id,block_id,block_code,title,content,data_json,sort_order,is_enabled,structure_area) VALUES(21,10,'test.text','Alt','Historischer Text','{}',30,1,'general'),(22,10,'test.text','Alt fremder Mandant','Historischer Text 2','{}',50,1,'general')",
] as $sql)$pdo->exec($sql);
App\Services\OfferStructureService::rulesSchemaEnsure($pdo);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/457_offer_structure_block_insert_defaults.sql'))as$sql)$pdo->exec($sql);
$pdo->exec("INSERT INTO offer_blocks(id,code,name,block_type,group_code,default_title,default_content,default_data_json,config_json,structure_area_key,is_active) VALUES(11,'test.long','Internationale Transportvereinbarung mit sehr langem Bausteinnamen für Österreich, Deutschland und die Niederlande','text','general','','','{}','{}','general',1),(12,'test.inactive','Inaktiver Musterbaustein','text','general','','','{}','{}','general',0)");
}
