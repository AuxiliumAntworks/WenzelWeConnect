<?php
declare(strict_types=1);

use App\Core\{Database,Env};
use App\Tenancy\TenantPrimaryMailImport;

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Dieses Script ist nur per CLI verfügbar.\n"); }
$root=dirname(__DIR__);require $root.'/app/bootstrap.php';Env::load($root.'/.env');
$apply=in_array('--apply',$argv,true);$json=in_array('--json',$argv,true);$actor=0;$confirmation='';
foreach($argv as $argument){if(str_starts_with($argument,'--actor='))$actor=(int)substr($argument,8);elseif(str_starts_with($argument,'--confirm='))$confirmation=substr($argument,10);}
try{
    if($apply&&$confirmation!=='IMPORT_WENZEL_PRIMARY_MAIL_V1')throw new RuntimeException('Schreibmodus benötigt --confirm=IMPORT_WENZEL_PRIMARY_MAIL_V1.');
    if($apply&&$actor<1)throw new RuntimeException('Schreibmodus benötigt --actor=<aktive Sysadmin-ID>.');
    $service=new TenantPrimaryMailImport(Database::pdo());$result=$apply?$service->apply($actor):$service->inspect();
    echo $json?json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL:'Mailimport: '.$result['state'].PHP_EOL;
    exit(($result['can_apply']??false)?0:2);
}catch(Throwable $exception){fwrite(STDERR,'Mandanten-Mailimport fehlgeschlagen: '.$exception->getMessage().PHP_EOL);exit(1);}
