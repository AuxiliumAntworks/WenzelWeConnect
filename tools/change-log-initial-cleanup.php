<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
/** One-off primary-key sweep; routine retention remains change-log-maintenance.php. */
function changeLogDeleteCursorBatch(PDO $pdo,string $cutoff,int $afterId,int $throughId,int $limit=500):array
{
    if($pdo->inTransaction()){throw new LogicException('Separate maintenance transaction required');}
    $limit=max(1,min(500,$limit));
    $pdo->beginTransaction();
    try {
        $select=$pdo->prepare('SELECT id FROM change_logs FORCE INDEX(PRIMARY) WHERE id>:after_id AND id<=:through_id AND created_at<:cutoff ORDER BY id LIMIT '.$limit);
        $select->execute([':after_id'=>$afterId,':through_id'=>$throughId,':cutoff'=>$cutoff]);
        $ids=$select->fetchAll(PDO::FETCH_COLUMN);
        $deleted=0;
        if($ids){
            $delete=$pdo->prepare('DELETE FROM change_logs WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).') AND created_at<?');
            $delete->execute([...$ids,$cutoff]);$deleted=$delete->rowCount();$afterId=(int)$ids[array_key_last($ids)];
        }
        $pdo->commit();return ['deleted'=>$deleted,'after_id'=>$afterId,'done'=>count($ids)<$limit];
    } catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
if(defined('WC_CHANGE_LOG_CURSOR_TEST_ONLY')){return;}
$root=dirname(__DIR__);
require_once $root.'/app/Core/Env.php';
$options=['apply'=>false,'after-id'=>0,'through-id'=>null];
foreach(array_slice($argv,1) as $argument){
 if($argument==='--apply'){$options['apply']=true;continue;}
 if(preg_match('/^--(after-id|through-id)=(\d{1,18})$/D',$argument,$match)){$options[$match[1]]=(int)$match[2];continue;}
 fwrite(STDERR,"Expected --apply [--after-id=N] [--through-id=N].\n");exit(2);
}
try {
 \App\Core\Env::load($root.'/.env');
 $pdo=new PDO('mysql:host='.\App\Core\Env::get('DB_HOST','localhost').';port='.\App\Core\Env::get('DB_PORT','3306').';dbname='.\App\Core\Env::get('DB_DATABASE','').';charset=utf8mb4',\App\Core\Env::get('DB_USERNAME',''),\App\Core\Env::get('DB_PASSWORD',''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $tz=new DateTimeZone(\App\Core\Env::get('APP_TIMEZONE','Europe/Vienna'));$pdo->exec('SET SESSION time_zone='.$pdo->quote((new DateTimeImmutable('now',$tz))->format('P')));
 $pdo->exec('SET SESSION max_statement_time=5');$pdo->exec('SET SESSION innodb_lock_wait_timeout=2');
 $lock=$pdo->prepare('SELECT GET_LOCK(:name,0)');$lock->execute([':name'=>'wc_change_logs_'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,32)]);
 if((int)$lock->fetchColumn()!==1){echo "Another change-log maintenance process is active.\n";exit(0);}
 $cutoff=(string)$pdo->query('SELECT DATE_SUB(NOW(),INTERVAL 30 DAY)')->fetchColumn();
 $through=$options['through-id']??(int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM change_logs')->fetchColumn();
 if($options['after-id']>$through){throw new InvalidArgumentException('Invalid cursor');}
 $state=['apply'=>$options['apply'],'cutoff'=>$cutoff,'through_id'=>$through,'after_id'=>$options['after-id'],'deleted'=>0,'done'=>false];
 if($options['apply']){
  $deadline=microtime(true)+20;
  for($batch=0;$batch<1000 && microtime(true)<$deadline;$batch++){
   $result=changeLogDeleteCursorBatch($pdo,$cutoff,$state['after_id'],$through,500);
   $state['after_id']=$result['after_id'];$state['deleted']+=$result['deleted'];$state['done']=$result['done'];
   echo json_encode(['checkpoint'=>$state['after_id'],'through_id'=>$through]).PHP_EOL;
   if($state['done']){break;}usleep(20000);
  }
 }
 echo json_encode($state,JSON_PRETTY_PRINT).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'Initial cleanup failed ('.get_class($e).', code '.$e->getCode()."). Last checkpoint remains valid.\n");exit(1);}
