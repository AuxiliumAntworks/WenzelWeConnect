<?php
declare(strict_types=1);
namespace App\Core {
 final class Database {public static function pdo():\PDO {static $pdo;return $pdo??=new \PDO('sqlite::memory:');}}
}
namespace App\Services {
 final class SettingsReader {public static function offer(\PDO $p,string $key,string $default):string{return ($_SERVER['argv'][1]??'')==='unconfigured'?'':'synthetic-test-key';}}
 final class CronStatusService {public static function record(\PDO $p,string $key,array $result):void{}}
 final class SystemCronService {public function europeanHolidays():array{return ['ok'=>true,'called'=>true];}}
}
namespace {
 if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
 spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
 $mode=$argv[1]??'';
 if($mode==='query')$_GET['key']='synthetic-test-key';
 if($mode==='header')$_SERVER['HTTP_X_CRON_KEY']='synthetic-test-key';
 if($mode==='bearer')$_SERVER['HTTP_AUTHORIZATION']='Bearer synthetic-test-key';
 if($mode==='wrong')$_GET['key']='wrong';
 ob_start();register_shutdown_function(static function():void{$body=ob_get_clean();echo json_encode(['http'=>http_response_code()?:200,'body'=>json_decode($body,true)]);});
 (new App\Http\Controller\SystemCronController())->europeanHolidays();
}
