<?php
declare(strict_types=1);
namespace App\Tenancy { final class TenantCustomerDocumentMode {public static function selected():bool{return false;}} }
namespace {
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach(['/cron/european-holidays','/cron/european-holidays/','/cron/european-holidays/index.php','/public/cron/european-holidays/index.php'] as $path){
 $route=$routes['GET'][rtrim($path,'/')]??null;
 check($route!==null&&$route['handler']===[App\Http\Controller\SystemCronController::class,'europeanHolidays'],'Cron route must actually be registered: '.$path);
 check($route['access']===App\Http\Router::PUBLIC,'Cron uses existing key gate');
}
foreach(['query','header','bearer','missing','wrong','unconfigured'] as $mode){
 $pipes=[];$process=proc_open([PHP_BINARY,__DIR__.'/support/european_holiday_cron_probe.php',$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $raw=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
 check($code===0&&$errors==='','Probe failed: '.$errors);$result=json_decode($raw,true);
 if(in_array($mode,['query','header','bearer'],true)){check($result['http']===200&&($result['body']['called']??false),'Valid key must reach worker');}
 else{check($result['http']===403&&$result['body']['status']==='forbidden'&&!isset($result['body']['called']),'Invalid/missing key must never run worker');}
}
echo "PASS: registered aliases; real controller and shared key parser accept query/header/bearer; absent/wrong/unconfigured key denies worker\n";

}
