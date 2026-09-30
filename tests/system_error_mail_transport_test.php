<?php
declare(strict_types=1);
// Deliberately no front-controller globals or mail test bootstrap.
require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/support/mail_log_isolation.php';
use App\Services\SystemErrorMailService;
use App\Services\M365SystemConnectionService;
use App\Services\PhpMailTransport;

function errorMailCheck(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$pdo=new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER)');
$insert=$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)');
foreach (['offer_mail_transport'=>'microsoft_graph_system','offer_mail_m365_connected_email'=>'system@example.test','offer_mail_m365_access_token'=>'test-only-access','offer_mail_m365_token_expires_at'=>(string)(time()+3600),'offer_mail_m365_client_secret'=>'test-only-secret','offer_mail_m365_tenant_hint'=>'tenant-example'] as $key=>$value) $insert->execute([$key,$value]);
errorMailCheck(!function_exists('offer_setting_value'),'Worker must operate without front globals');
errorMailCheck(M365SystemConnectionService::clientSecret($pdo)==='test-only-secret','Client secret uses explicit PDO');
errorMailCheck(M365SystemConnectionService::tenant($pdo)==='tenant-example','Tenant uses explicit PDO');
$requests=[];
$ok=SystemErrorMailService::send($pdo,['admin@example.test'],'Error reference','Body','system@example.test',null,static function(...$args)use(&$requests){$requests[]=$args;});
errorMailCheck($ok && count($requests)===1,'Graph delivery through configured system identity');
errorMailCheck($requests[0][2]==='test-only-access','System token reused');
errorMailCheck($requests[0][3]['message']['body']['contentType']==='Text','Diagnostics use plain text');
errorMailCheck(!isset($requests[0][3]['message']['from']),'Connected identity retained');
$calls=[];$native=new PhpMailTransport(static function(...$args)use(&$calls):bool{$calls[]=$args;return true;});
errorMailCheck(SystemErrorMailService::send(null,['admin@example.test'],'Fehler · Referenz','Body','system@example.test',$native),'Emergency transport without PDO');
errorMailCheck(count($calls)===1 && str_contains($calls[0][3],'system@example.test'),'Native MIME/header generation works without globals');
echo "system error mail transport tests passed\n";
