<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/DatabaseSchema.php';
require dirname(__DIR__).'/app/Tenancy/TenantDomain.php';
use App\Tenancy\TenantDomain;
$pdo=new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO app_tenants(id,code,name,entry_domain,access_enabled) VALUES(1,'wenzel','Wenzel Logistics GmbH','weconnect.wenzel-logistics.com',1),(2,'globalmind','GlobalMind','weconnect.global-mind.at',0)");
function check(bool $ok):void {if(!$ok)throw new RuntimeException('Domain isolation assertion failed');}
foreach(['weconnect.global-mind.at','WECONNECT.GLOBAL-MIND.AT:443','weconnect.global-mind.at.'] as $host)check(TenantDomain::tenant($host,false,$pdo)==='globalmind');
check(TenantDomain::tenant('weconnect.wenzel-logistics.com',false,$pdo)==='wenzel');
foreach(['evil.test','weconnect.global-mind.at.evil.test','evil@weconnect.global-mind.at',"weconnect.global-mind.at\n",'https://weconnect.global-mind.at','127.0.0.1:8088','weconnect.global-mind.at:8088'] as $host)check(TenantDomain::tenant($host,false,$pdo)===null);
check(TenantDomain::tenant('127.0.0.1:8088',true)==='wenzel');
check(TenantDomain::baseUrl('globalmind',$pdo)==='https://weconnect.global-mind.at');
check(TenantDomain::baseUrl('wenzel',$pdo)==='https://weconnect.wenzel-logistics.com');
try{TenantDomain::baseUrl('unknown',$pdo);throw new RuntimeException('Unknown tenant accepted');}catch(DomainException){}
$pdo->exec("INSERT INTO app_tenants(id,code,name,entry_domain) VALUES(3,'wecombi','WeCombi','weconnect.wenzel-logistics.com')");
check(TenantDomain::tenant('weconnect.wenzel-logistics.com',false,$pdo)===null);
check(TenantDomain::tenants('WECONNECT.WENZEL-LOGISTICS.COM:443',false,$pdo)===['wecombi','wenzel']);
check(TenantDomain::baseUrl('wecombi',$pdo)===TenantDomain::baseUrl('wenzel',$pdo));
$root=dirname(__DIR__);
$apache=file_get_contents($root.'/public/.htaccess');
check(preg_match('~^ErrorDocument 503 (/[^\s]+)$~m',$apache,$errorDocument)===1);
$errorPage=$root.'/public'.$errorDocument[1];
check(is_file($errorPage)&&is_readable($errorPage));
$errorHtml=file_get_contents($errorPage);
check(str_contains($errorHtml,'<html lang="de">')&&!str_contains($errorHtml,'<?'));
// GlobalMind domain released 16.11.2026: no fixed host lock in Apache or bootstrap; tenant domains are
// locked data-driven by TenantDomain::enforceWorkspaceLock() (tests/tenant_workspace_mariadb_test.php).
check(!str_contains($apache,'global-mind'));
check(!method_exists(TenantDomain::class,'enforceSetupLock'));
check(!str_contains((string)file_get_contents($root.'/app/bootstrap.php'),'enforceSetupLock'));
foreach(['/','/system/login/','/angebot?token=invalid'] as $path){
    $code='$_SERVER["HTTP_HOST"]="weconnect.global-mind.at";$_SERVER["REQUEST_URI"]='.var_export($path,true).';$_SERVER["SCRIPT_NAME"]="/index.php";require '.var_export($root.'/app/bootstrap.php',true).';echo "REACHED";';
    check(str_contains((string)shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code)),'REACHED'));
}
echo "Tenant domains: exact host mapping, canonical URLs, hostile hosts and released GlobalMind host passed.\n";
