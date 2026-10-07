<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {
 public static int $actor=1;
 public static function user():array{return ['id'=>self::$actor,'name'=>'Test User','email'=>'fixture@example.test','phone'=>'','mobile'=>'+43 664 123-45'];}
 public static function requireLogin():void{} public static function requirePermission(string $permission):void{}
}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void{}}}
namespace App\Tenancy {final class TenantM365SenderAdministration {public static function available(...$args):bool{return false;}}}
namespace {
ob_start();require dirname(__DIR__).'/mail_signature_logo_width_test.php';ob_end_clean();
function csrf_check():void{if(($_POST['_csrf']??'')!=='fixture')throw new DomainException('CSRF');}
$_SESSION['tenant_permission_form_key']='synthetic-preview-key';
foreach([
 "CREATE TABLE tenant_mail_configuration_binding(id INTEGER,legacy_tenant_id INTEGER,is_active INTEGER)",
 "INSERT INTO tenant_mail_configuration_binding VALUES(1,11,1)",
 "CREATE TABLE tenant_mail_configuration(tenant_id INTEGER,values_json TEXT,revision INTEGER)",
 "CREATE TABLE users(id INTEGER,status TEXT,name TEXT,email TEXT,signature_text TEXT)",
 "INSERT INTO users(id,status) VALUES(1,'active'),(2,'active'),(3,'locked')",
 "CREATE TABLE roles(id INTEGER,code TEXT,name TEXT)",
 "INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor')",
 "CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER)",
 "INSERT INTO user_roles VALUES(1,1),(2,2),(3,1)",
 "CREATE TABLE permissions(id INTEGER,code TEXT)",
 "INSERT INTO permissions VALUES(1,'settings.mail')",
 "CREATE TABLE role_permissions(role_id INTEGER,permission_id INTEGER)",
 "INSERT INTO role_permissions VALUES(2,1)",
 "CREATE TABLE user_tenant_memberships(user_id INTEGER,tenant_id INTEGER,status TEXT)",
 "INSERT INTO user_tenant_memberships VALUES(2,22,'active')",
 "ALTER TABLE app_tenants ADD COLUMN access_enabled INTEGER DEFAULT 1"
] as $sql)$pdo->exec($sql);
$baseValues=App\Services\TenantMailConfiguration::DEFAULTS;
$baseValues['offer_mail_signature_text']='Grundwert {company.name}';
$pdo->prepare('INSERT INTO tenant_mail_configuration VALUES(0,?,1)')->execute([json_encode($baseValues)]);
}
