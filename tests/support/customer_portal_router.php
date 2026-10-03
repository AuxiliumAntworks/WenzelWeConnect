<?php
declare(strict_types=1);
// Standalone synthetic UI/HTTP fixture: no application bootstrap, .env or production DB.
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(403);exit;}
$root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/storage/fonts/')){
 $file=realpath($root.'/'.(str_starts_with($path,'/assets/')?'public':'').$path);
 if(!$file||!str_starts_with($file,$root.'/')||!is_file($file)){http_response_code(404);exit;}
 $type=match(pathinfo($file,PATHINFO_EXTENSION)){'css'=>'text/css','js'=>'application/javascript','woff2'=>'font/woff2',default=>'application/octet-stream'};
 header('Content-Type: '.$type);readfile($file);exit;
}
if($path==='/asset/portal-logo'){
 header('Content-Type: image/svg+xml');
 $file=$root.'/qa/portal-logo.svg';
 if(is_file($file)){readfile($file);exit;}
 $svg=file_get_contents($root.'/storage/branding/logos/wenzel-logo.svg');
 echo preg_replace('/viewBox="[^"]*"/','viewBox="450 556 300 78"',$svg,1);exit;
}
spl_autoload_register(static function(string $class)use($root):void{if(str_starts_with($class,'App\\'))require_once $root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require $root.'/app/Helpers/helpers.php';
session_name('customer_portal_synthetic');session_start();
$_ENV['TENANT_TENDER_WORKFLOWS']='1';$_ENV['APP_ENV']='test';
// Domain supplied to the actual authorization code is a synthetic registry domain.
$_SERVER['HTTP_HOST']='portal.example.invalid';
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE app_tenants(id INT,code TEXT,name TEXT,entry_domain TEXT,access_enabled INT);
 INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel Logistics','portal.example.invalid',1);
 CREATE TABLE tenant_workspace_releases(tenant_id INT,is_ready INT);INSERT INTO tenant_workspace_releases VALUES(1,1);
 CREATE TABLE tenders(id INT,tenant_id INT,title TEXT);
 CREATE TABLE tenant_tender_approvals(id INT,tenant_id INT,tender_id INT,status TEXT);
 CREATE TABLE tenant_tender_public_links(id INT,tenant_id INT,token_hash TEXT,storage_path TEXT,file_name TEXT,size_bytes INT,package_sha256 TEXT,expires_at TEXT,revoked_at TEXT,tender_id INT,approval_id INT);
 CREATE TABLE tenant_tender_public_link_accesses(id INTEGER PRIMARY KEY,link_id INT,event_code TEXT,client_fingerprint TEXT);
 CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INT);
 INSERT INTO offer_settings VALUES('customer_portal_footer_imprint_url','https://example.invalid/impressum',1);
");
$bytes="PK synthetic customer portal fixture";$relative='2026/10/987654/'.str_repeat('b',48).'.zip';$file=$root.'/storage/tender_public_packages/'.$relative;
if(!is_dir(dirname($file)))mkdir(dirname($file),0700,true);if(!is_file($file))file_put_contents($file,$bytes);
foreach([1=>'Transportausschreibung 2026',2=>'Abgelaufene Unterlagen',3=>'Widerrufene Unterlagen',4=>str_repeat('SehrLangerAusschreibungsname',12)] as $id=>$title){
 $pdo->prepare('INSERT INTO tenders VALUES(?,1,?)')->execute([$id,$title]);$pdo->prepare("INSERT INTO tenant_tender_approvals VALUES(?,1,?,'approved')")->execute([$id,$id]);
 $pdo->prepare('INSERT INTO tenant_tender_public_links VALUES(?,1,?,?,?,?,?,?,?, ?,?)')->execute([$id,hash('sha256',str_repeat('a',64)),$relative,'Unterlagen.zip',strlen($bytes),hash('sha256',$bytes),$id===2?'2000-01-01 00:00:00':'2099-12-31 12:00:00',$id===3?'2026-01-01 00:00:00':null,$id,$id]);
}
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
verify_csrf();
$router=new App\Http\Router();require $root.'/app/Http/routes.php';
if(!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);echo 'Not found';}
