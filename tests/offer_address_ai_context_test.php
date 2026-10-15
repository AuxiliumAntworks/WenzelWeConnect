<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\OfferAddressAiContext;
$pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'inactive');
CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'user','User');
CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER); INSERT INTO user_roles VALUES(1,1),(2,2),(3,1);
CREATE TABLE permissions(id INTEGER PRIMARY KEY,code TEXT); INSERT INTO permissions VALUES(1,'offers.edit');
CREATE TABLE role_permissions(role_id INTEGER,permission_id INTEGER); INSERT INTO role_permissions VALUES(2,1);
CREATE TABLE offers(id INTEGER PRIMARY KEY,status TEXT); INSERT INTO offers VALUES(10,'draft'),(11,'draft'),(12,'archived');
CREATE TABLE offer_blocks(id INTEGER PRIMARY KEY,code TEXT,name TEXT,block_type TEXT,config_json TEXT); INSERT INTO offer_blocks VALUES(1,'freight.spot','Tagespreis','table','{}'),(2,'text','Text','text','{}');
CREATE TABLE offer_block_instances(id INTEGER PRIMARY KEY,offer_id INTEGER,block_id INTEGER,is_enabled INTEGER); INSERT INTO offer_block_instances VALUES(20,10,1,1),(21,12,1,1),(22,10,1,0),(23,10,2,1);");
$context=new OfferAddressAiContext();
function denied(callable $f):void {try{$f();}catch(DomainException|RuntimeException){return;}throw new Exception('Access unexpectedly granted');}
$_SESSION=['user_id'=>1];$context->requireEditable($pdo,10,20); // Sysadmin has no permission grant or tenant membership.
$_SESSION=['user_id'=>2];$context->requireEditable($pdo,10,20);
foreach ([[11,20],[10,22],[10,23],[12,21],[999,20]] as [$o,$b]) denied(fn()=>$context->requireEditable($pdo,$o,$b));
$_SESSION=['user_id'=>3];denied(fn()=>$context->requireEditable($pdo,10,20));
$_SESSION=['user_id'=>1];$pdo->exec('DELETE FROM user_roles WHERE user_id=1');denied(fn()=>$context->requireEditable($pdo,10,20));
$_SESSION=['user_id'=>2];$pdo->exec('DELETE FROM role_permissions');denied(fn()=>$context->requireEditable($pdo,10,20));
$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';denied(fn()=>$context->requireEditable($pdo,10,20));
echo "Address AI context: actor status, sysadmin, role removal, object binding, block type, lock and tenant boundary passed.\n";
