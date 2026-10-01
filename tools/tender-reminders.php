<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=dirname(__DIR__);
require $root.'/app/bootstrap.php';
App\Core\Env::load($root.'/.env');
try{
    if(in_array('--preview',$argv,true)&&in_array('--send',$argv,true))throw new InvalidArgumentException('Vorschau und Versand dürfen nicht kombiniert werden.');
    $kind='portal';$tenant=null;$send=false;
    foreach(array_slice($argv,1) as $arg){
        if($arg==='--send')$send=true;
        elseif($arg==='--preview'||$arg==='--json')continue;
        elseif(str_starts_with($arg,'--kind='))$kind=substr($arg,7);
        elseif(preg_match('/^--tenant=([1-9][0-9]*)$/D',$arg,$m))$tenant=(int)$m[1];
        else throw new InvalidArgumentException('Verwendung: php tools/tender-reminders.php --kind=portal|deadline [--tenant=ID] [--preview|--send]');
    }
    if(!App\Tenancy\TenantTenderMode::enabled())throw new RuntimeException('Mandantenfähige Ausschreibungen sind nicht aktiviert.');
    $result=(new App\Tenancy\TenantTenderReminderWorker(App\Core\Database::pdo()))->run($kind,preview:!$send,tenant:$tenant);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
    exit($result['failed']?1:0);
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
