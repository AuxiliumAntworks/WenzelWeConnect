<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Http\Controller\AuthenticityController;
use App\Security\Csrf;
use App\Core\Database;
function checkResponse(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$temp=realpath(sys_get_temp_dir()).'/authenticity-controller-'.bin2hex(random_bytes(8));
$_ENV['AUTHENTICITY_DIRECTORY']=$temp;
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER)');
(new ReflectionProperty(Database::class,'pdo'))->setValue(null,$pdo);
$_SESSION=[];$_FILES=[];$_POST=[];$_SERVER=['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/check/verify','HTTP_HOST'=>'wenzel.example.test','REMOTE_ADDR'=>'192.0.2.11'];
$controller=new AuthenticityController();
$csrf=Csrf::token($_SESSION);
$data=json_decode($controller->verify(),true);checkResponse(http_response_code()===419&&isset($data['error']),'CSRF required without login');
$_POST=['_csrf'=>$csrf,'kind'=>'file','value'=>str_repeat('a',64)];
$_ENV['AUTHENTICITY_CHECK_ENABLED']='0';$data=json_decode($controller->verify(),true);checkResponse(http_response_code()===503&&isset($data['error']),'Disabled check does not claim missing proof');
$_ENV['AUTHENTICITY_CHECK_ENABLED']='1';$_POST['value']=[];$data=json_decode($controller->verify(),true);checkResponse(http_response_code()===422,'Array input rejected');
$_POST['value']=str_repeat('a',64);$_FILES=['file'=>['tmp_name'=>'synthetic']];$data=json_decode($controller->verify(),true);checkResponse(http_response_code()===413,'Uploads rejected');$_FILES=[];
http_response_code(200);$data=json_decode($controller->verify(),true);checkResponse($data===['matches'=>[]],'Only minimal result, no tenant enumeration');
$_SERVER['CONTENT_LENGTH']=4096;$controller->verify();checkResponse(http_response_code()===413,'Oversized input rejected');unset($_SERVER['CONTENT_LENGTH']);
$router=require __DIR__.'/../app/Http/routes.php';$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach(['GET'=>'/check','POST'=>'/check/verify'] as $method=>$path)checkResponse($routes[$method][$path]['access']===\App\Http\Router::PUBLIC&&$routes[$method][$path]['handler'][0]===AuthenticityController::class,'Declarative public route registered before return');
$_SERVER['REQUEST_METHOD']='GET';$html=$controller->show();
checkResponse(substr_count($html,'<h1>')===1&&str_contains($html,'data-worker="/assets/public/authenticity-hash.js?v='),'View, unique heading, content-versioned worker');
checkResponse(!str_contains($html,'<textarea')&&!str_contains($html,'style='),'Shared components without inline UI styles');
if(is_dir($temp)){foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST)as $file){$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($temp);}
echo "Authenticity HTTP contract: public declarative routes, CSRF, disabled/input/upload states, privacy and versioned assets passed.\n";
