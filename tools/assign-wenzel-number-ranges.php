<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantNumberRangeBootstrap;
use App\Tenancy\TenantOfferRolloutCheck;

require dirname(__DIR__).'/app/bootstrap.php';
Env::load(dirname(__DIR__).'/.env');

$json=in_array('--json',$argv,true);$apply=in_array('--apply',$argv,true);$confirmation=null;
foreach($argv as $argument)if(str_starts_with($argument,'--confirm='))$confirmation=substr($argument,10);
try {
    $pdo=Database::pdo();
    $schema=(new TenantOfferRolloutCheck($pdo,dirname(__DIR__).'/_database/staged/tenant-offer-foundations/schema-signatures.json'))->run();
    if(!$schema['schema_compatible'])throw new RuntimeException('Schemastruktur ist nicht freigegeben; Nummernkreisübernahme abgebrochen.');
    if($apply&&$confirmation!=='ASSIGN_WENZEL_NUMBER_RANGES')throw new RuntimeException('Schreibmodus benötigt --confirm=ASSIGN_WENZEL_NUMBER_RANGES.');
    $bootstrap=new TenantNumberRangeBootstrap($pdo);$result=$apply?$bootstrap->apply():$bootstrap->inspect();
    if($json)echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    elseif($apply)echo 'Primärmandant neu gesetzt: '.$result['inserted']['primary'].PHP_EOL.'Nummernkreise neu angelegt: '.$result['inserted']['number_ranges'].PHP_EOL.'Arbeitsbereiche aktiviert: '.$result['after']['ready_workspaces'].PHP_EOL;
    else echo 'Zielmandant: '.$result['tenant']['code'].' (#'.$result['tenant']['id'].')'.PHP_EOL.'Fehlende Nummernkreise: '.$result['summary']['missing'].PHP_EOL.'Konflikte: '.$result['summary']['conflicts'].PHP_EOL.'Arbeitsbereiche aktiviert: '.$result['ready_workspaces'].PHP_EOL.'Übernahme möglich: '.($result['can_apply']?'ja':'nein').PHP_EOL;
    exit(($apply?$result['after']['can_apply']:$result['can_apply'])?0:2);
}catch(Throwable $error){fwrite(STDERR,'Wenzel-Nummernkreisübernahme fehlgeschlagen: '.$error->getMessage().PHP_EOL);exit(1);}
