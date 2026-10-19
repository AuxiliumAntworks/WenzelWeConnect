<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/tenant_document_rights_database.php';
use App\Database\MigrationRunner;
$db=(string)getenv('WECONNECT_DOCUMENT_RIGHTS_TEST_DB');$action=$argv[1]??'';
$pdo=documentRightsTestDatabase(!in_array($action,['create','drop'],true));
if($action==='drop'){$pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');exit;}
if($action==='sql'){$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$s=$pdo->prepare($input['sql']);$s->execute($input['params']??[]);echo json_encode($s->columnCount()?$s->fetchAll():[]);exit;}
if($action==='snapshot'){$state=[];foreach(['tenant_role_action_permissions','tenant_user_action_overrides','tenant_action_permission_audit','tenant_document_action_permission_audit','tenant_permission_scopes','tenant_action_policies','user_tenant_memberships'] as $t){if(App\Core\DatabaseSchema::tableExists($pdo,$t)){$rows=$pdo->query('SELECT * FROM '.$t)->fetchAll();sort($rows);$state[$t]=$rows;}}echo json_encode($state);exit;}
if(in_array($action,['preview','preview-change'],true)){
 $documents=new App\Tenancy\TenantOfferCustomerDocumentAdministration($pdo);
 $values=[];foreach(array_keys(App\Tenancy\TenantOfferCustomerDocumentActionCatalog::LABELS) as $i=>$key)$values[$key]=['inherit','allow','deny'][$i%3];
 if($action==='preview-change')$values['documents.upload']='deny';
 foreach([['role',1],['user',2]] as [$type,$id]){$panel=$documents->load(1,1,$type,$id);$documents->save(1,1,$type,$id,$panel['version'],$values);}
 $legacy=new App\Tenancy\OfferActionAdministration($pdo);$panel=$legacy->load(1,1,'role',1);$values=$panel['decisions'];$values['view']='allow';$legacy->save(1,1,'role',1,$panel['version'],$values);exit;
}
if($action!=='create')throw new RuntimeException('Invalid fixture action');
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {$pdo->exec('USE `'.$db.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    require __DIR__.'/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES(1,'active','Delegate','delegate'),(2,'active','Target','target'),(3,'active','Sysadmin','sys'),(4,'active','Superadmin','super'),(5,'locked','Locked','locked')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','System'),(2,'superadmin','Superadmin'); INSERT INTO user_roles VALUES(3,1),(4,2),(5,1)");
    foreach(['340_tenant_administration.sql','343_tenant_sysadmin_administration.sql','453_tenant_document_action_permission_audit.sql'] as $file) {
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/'.$file)) as $sql)$pdo->exec($sql);
    }
    $ids=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);$w=(int)$ids['wenzel'];$g=(int)$ids['globalmind'];
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$w");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$w,'active'),(2,$w,'active'),(2,$g,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'offers',1),($g,'offers',0)");
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES(1,$w,'offers',3)");
    $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,$w,'target','Target'),(2,$w,'own','Own'),(3,$g,'foreign','Foreign')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(2,$w,1),(1,$w,2)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'offers',3)");
    $pdo->exec("INSERT INTO tenant_action_policies VALUES($w,'offers',1)");

$pdo->exec('ALTER TABLE users ADD device_authentication_required TINYINT NOT NULL DEFAULT 1');
$pdo->exec('CREATE TABLE user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME NULL)');
$pdo->exec('INSERT INTO user_webauthn_credentials VALUES(11,1,NULL),(12,2,NULL),(13,3,NULL),(14,4,NULL),(15,5,NULL)');
$pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(100)); CREATE TABLE role_permissions(role_id INT,permission_id INT)');
$pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT,is_active TINYINT)');
$pdo->exec("INSERT INTO offer_settings VALUES('auth_sysadmin_device_required','1',1)");
$pdo->exec("UPDATE users SET name='Erika Beispieldoppelname mit besonders langem Benutzernamen für die Rechteprüfung' WHERE id=2");
$pdo->exec("UPDATE tenant_roles SET name='Disposition und Dokumentenkoordination mit besonders langem Rollennamen' WHERE id=1");
echo json_encode(['tenant'=>$w,'foreign'=>$g,'role'=>1,'user'=>2]);
} catch(Throwable $error){$pdo->exec('DROP DATABASE `'.$db.'`');throw $error;}
