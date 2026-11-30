<?php
// Synthetic: GM context, user = disponent-like (no sysadmin). Navigation groups after TenantNavigationFilter.
$root=$argv[1];
require $root.'/app/bootstrap.php'; require_once $root.'/app/Helpers/admin.php';
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
foreach(['CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT,name TEXT,email TEXT,username TEXT)','CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT)','CREATE TABLE user_roles(user_id INT,role_id INT)','CREATE TABLE permissions(id INTEGER PRIMARY KEY,code TEXT)','CREATE TABLE role_permissions(role_id INT,permission_id INT)','CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INT)'] as $q)$pdo->exec($q);
$pdo->exec("INSERT INTO users VALUES(5,'active','D','d@x.test','d')");$pdo->exec("INSERT INTO roles VALUES(3,'disponent','Disponent')");$pdo->exec('INSERT INTO user_roles VALUES(5,3)');
$pdo->exec("INSERT INTO permissions VALUES(1,'customers.view')");$pdo->exec('INSERT INTO role_permissions VALUES(3,1)');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_SESSION=['user_id'=>5];
App\Tenancy\TenantRequestContext::reset(['tenant'=>2,'name'=>'GlobalMind','legacy_owner'=>false,'areas'=>['customers'=>true,'offers'=>true,'tenders'=>true,'leads'=>true,'revenue'=>false]],true);
$groups=App\Admin\NavigationCatalog::groups(['id'=>5,'name'=>'D']);
$out=[];
foreach($groups as $g=>$def){ $def=is_array($def)?$def:[]; $items=[]; foreach((array)($def['sections']??$def) as $label=>$sec){ if(!is_array($sec))continue; foreach($sec as $it){ if(is_array($it)&&isset($it[0])&&is_string($it[0])&&App\Tenancy\TenantNavigationFilter::allows($it[0]))$items[]=$it[0]; } } $out[$g]=$items; }
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
echo 'impressum: '.(App\Tenancy\TenantNavigationFilter::allows('/system/impressum')?'ja':'nein'),"\n";
