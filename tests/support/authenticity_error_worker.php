<?php
declare(strict_types=1);
// Isolated diagnostics integration: no project .env, production database or notifier.
$mode=$argv[1];$root=$argv[2];
require dirname(__DIR__,2).'/app/Core/ServerErrorMonitor.php';
$_ENV['SYSTEM_ERROR_REPORT_DIR']=$root.'/reports';
$_ENV['AUTHENTICITY_DIRECTORY']=$root.'/proofs';
$_ENV['AUTHENTICITY_CHECK_ENABLED']=$mode==='disabled'?'0':'1';
\App\Core\ServerErrorMonitor::register(dirname(__DIR__,2));
require dirname(__DIR__,2).'/app/bootstrap.php';
\App\Core\ServerErrorMonitor::setNotifier(static function():void {});
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if($mode!=='database') $pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER)');
(new ReflectionProperty(\App\Core\Database::class,'pdo'))->setValue(null,$pdo);
if($mode==='registry') file_put_contents($root.'/proofs','not a directory');
$_SESSION=[];$_FILES=[];
$_SERVER=['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/check/verify','HTTP_HOST'=>'wenzel.example.test','REMOTE_ADDR'=>'192.0.2.11'];
$_POST=['_csrf'=>\App\Security\Csrf::token($_SESSION),'kind'=>'file','value'=>str_repeat('a',64)];
http_response_code(200);
$router=require dirname(__DIR__,2).'/app/Http/routes.php';
ob_start();$handled=$router->dispatch('POST','/check/verify');$body=ob_get_clean();
echo json_encode(['handled'=>$handled,'status'=>http_response_code(),'body'=>json_decode($body,true)],JSON_THROW_ON_ERROR);
