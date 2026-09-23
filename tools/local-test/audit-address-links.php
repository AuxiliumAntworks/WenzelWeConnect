<?php
declare(strict_types=1);
// Read-only local inventory. No application bootstrap, tokens or row contents.
$uid=posix_geteuid();$web='/private/tmp/weconnect-web-'.$uid;$runtime='/private/tmp/weconnect-mariadb-'.$uid;
foreach([$web=>'weconnect-local-web-synthetic-only-v1',$runtime=>'weconnect-local-synthetic-only-v1'] as $path=>$marker){
 if(is_link($path)||!is_dir($path)||fileowner($path)!==$uid||trim((string)file_get_contents($path.'/instance-marker'))!==$marker)throw new RuntimeException('Isolated runtime required');
}
$ready=json_decode(file_get_contents($web.'/ready.json'),true,512,JSON_THROW_ON_ERROR);$database=$ready['database']??'';
if(($ready['synthetic_only']??false)!==true||!preg_match('/^weconnect_web_[a-f0-9]{12}$/D',$database))throw new RuntimeException('Synthetic database required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
if(realpath($server['d'])!==realpath($runtime.'/data')||(int)$server['n']!==1||$server['e']!=='OFF')throw new RuntimeException('Wrong instance');
$pdo->exec('USE `'.$database.'`');$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
try{
 $columns=$pdo->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (COLUMN_NAME LIKE '%customer_address_id' OR (TABLE_NAME='customer_request_access_tokens' AND COLUMN_NAME IN ('pickup_address_id','delivery_address_id'))) ORDER BY TABLE_NAME,COLUMN_NAME")->fetchAll();
 $keys=$pdo->query("SELECT TABLE_NAME,COLUMN_NAME,CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='customer_addresses' AND REFERENCED_COLUMN_NAME='id'")->fetchAll();
 $bound=[];foreach($keys as $key)$bound[$key['TABLE_NAME'].'.'.$key['COLUMN_NAME']]=$key['CONSTRAINT_NAME'];
 $quote=static fn(string $name):string=>'`'.str_replace('`','``',$name).'`';$report=[];
 foreach($columns as $column){
  $table=$column['TABLE_NAME'];$field=$column['COLUMN_NAME'];$reference=$bound[$table.'.'.$field]??null;
  if($table==='customer_request_access_tokens')$reference=$bound[$table.'.'.str_replace('_address_id','_address_reference_id',$field)]??$reference;
  $counts=$pdo->query('SELECT COUNT(*) total,COALESCE(SUM(r.'.$quote($field).'=0),0) zero_values,COALESCE(SUM(r.'.$quote($field).' IS NOT NULL AND r.'.$quote($field).'<>0 AND a.id IS NULL),0) orphan_values FROM '.$quote($table).' r LEFT JOIN customer_addresses a ON a.id=r.'.$quote($field))->fetch();
  $report[]=['table'=>$table,'column'=>$field,'constraint'=>$reference]+array_map('intval',$counts);
 }
 $pdo->commit();echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
