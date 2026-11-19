<?php
declare(strict_types=1);
// Nutzerauftrag 17.11.2026: tägliche Budget-Erinnerungen (Abgabetermin, Tage aus den Budget-Einstellungen).
// Vorschau (Standard): php tools/budget-reminders.php --preview
// Versand:            php tools/budget-reminders.php --send [--tenant=ID] [--date=YYYY-MM-DD]
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=dirname(__DIR__);
require $root.'/app/bootstrap.php';
App\Core\Env::load($root.'/.env');
try{
    if(in_array('--preview',$argv,true)&&in_array('--send',$argv,true))throw new InvalidArgumentException('Vorschau und Versand dürfen nicht kombiniert werden.');
    $send=false;$tenant=null;$date=new DateTimeImmutable('today',new DateTimeZone('Europe/Vienna'));
    foreach(array_slice($argv,1) as $arg){
        if($arg==='--send')$send=true;
        elseif($arg==='--preview'||$arg==='--json')continue;
        elseif(preg_match('/^--tenant=([1-9][0-9]*)$/D',$arg,$m))$tenant=(int)$m[1];
        elseif(preg_match('/^--date=(\d{4}-\d{2}-\d{2})$/D',$arg,$m)&&!$send)$date=new DateTimeImmutable($m[1],new DateTimeZone('Europe/Vienna'));
        else throw new InvalidArgumentException('Verwendung: php tools/budget-reminders.php [--tenant=ID] [--preview [--date=YYYY-MM-DD]|--send]');
    }
    $pdo=App\Core\Database::pdo();
    if(!App\Services\BudgetAccess::ready($pdo))throw new RuntimeException('Die Budgetplanung ist nicht installiert (Migration 506 fehlt).');
    if(!App\Core\DatabaseSchema::tableExists($pdo,'budget_reminder_deliveries'))throw new RuntimeException('Versandprotokoll der Budget-Erinnerungen fehlt (Migration 506).');
    $result=(new App\Services\BudgetReminderWorker($pdo,new App\Services\BudgetNotificationService($pdo)))->run($date,preview:!$send,tenant:$tenant);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),PHP_EOL;
    exit($result['failed']?1:0);
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
