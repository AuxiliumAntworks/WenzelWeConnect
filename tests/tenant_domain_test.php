<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Tenancy/TenantDomain.php';
use App\Tenancy\TenantDomain;
$pdo=new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE app_tenants(code TEXT,entry_domain TEXT UNIQUE)');
$pdo->exec("INSERT INTO app_tenants VALUES('wenzel','weconnect.wenzel-logistics.com'),('globalmind','weconnect.global-mind.at')");
function check(bool $ok):void {if(!$ok)throw new RuntimeException('Domain isolation assertion failed');}
foreach(['weconnect.global-mind.at','WECONNECT.GLOBAL-MIND.AT:443','weconnect.global-mind.at.'] as $host)check(TenantDomain::tenant($host,false,$pdo)==='globalmind');
check(TenantDomain::tenant('weconnect.wenzel-logistics.com',false,$pdo)==='wenzel');
foreach(['evil.test','weconnect.global-mind.at.evil.test','evil@weconnect.global-mind.at',"weconnect.global-mind.at\n",'https://weconnect.global-mind.at','127.0.0.1:8088','weconnect.global-mind.at:8088'] as $host)check(TenantDomain::tenant($host,false,$pdo)===null);
check(TenantDomain::tenant('127.0.0.1:8088',true)==='wenzel');
check(TenantDomain::baseUrl('globalmind',$pdo)==='https://weconnect.global-mind.at');
check(TenantDomain::baseUrl('wenzel',$pdo)==='https://weconnect.wenzel-logistics.com');
try{TenantDomain::baseUrl('unknown',$pdo);throw new RuntimeException('Unknown tenant accepted');}catch(DomainException){}
$root=dirname(__DIR__);
foreach(['/','/system/login/','/angebot?token=invalid'] as $path){
    $code='$_SERVER["HTTP_HOST"]="weconnect.global-mind.at";$_SERVER["REQUEST_URI"]='.var_export($path,true).';register_shutdown_function(function(){echo " STATUS=".http_response_code();});require '.var_export($root.'/app/bootstrap.php',true).';echo "UNREACHABLE";';
    $output=shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code));
    check(str_contains($output,'STATUS=503')&&!str_contains($output,'UNREACHABLE'));
}
$code='$_SERVER["HTTP_HOST"]="weconnect.global-mind.at:8088";require '.var_export($root.'/app/bootstrap.php',true).';echo "UNREACHABLE";';
check(!str_contains((string)shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code)),'UNREACHABLE'));
echo "Tenant domains: exact host mapping, canonical URLs, hostile hosts and early setup lock passed.\n";
