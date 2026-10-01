<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$packageRoot=dirname(__DIR__);$root=$packageRoot;
foreach($argv as $argument)if(str_starts_with($argument,'--root='))$root=realpath(substr($argument,7))?:throw new RuntimeException('Installationsziel fehlt.');
require $root.'/app/bootstrap.php';
App\Core\Env::load($root.'/.env');
if(!class_exists(App\Services\ApprovalRequirementService::class,false))require $packageRoot.'/app/Services/ApprovalRequirementService.php';
try{
 $pdo=App\Core\Database::pdo();
 $policy=new App\Services\ApprovalRequirementService($pdo);
 $result=['mode'=>'preview','policy_ready'=>$policy->available(),'existing_decisions_changed'=>false,'mail_sent'=>false];
 if(in_array('--apply',$argv,true)){
  if((int)$pdo->query("SELECT GET_LOCK('weconnect_guided_tender_workflow',10)")->fetchColumn()!==1)throw new RuntimeException('Installationssperre fehlt.');
  try{
   $private=dirname($root).'/private';
   if(!is_dir($private)||is_link($private))throw new RuntimeException('Privates Sicherungsverzeichnis fehlt.');
   $evidence=$private.'/guided-tender-workflow-'.date('Ymd-His').'-'.bin2hex(random_bytes(4));
   if(!mkdir($evidence,0700))throw new RuntimeException('Sicherungspfad fehlt.');
   $write=static function(string $name,mixed $data)use($evidence):void{
    $bytes=json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
    if(file_put_contents($evidence.'/'.$name,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($evidence.'/'.$name,0600))throw new RuntimeException('Sicherung unvollständig.');
   };
   foreach(['users','roles','tenant_roles','tenant_tender_approvals'] as $table){
    $write($table.'-schema.json',$pdo->query('SHOW CREATE TABLE '.$table)->fetch(PDO::FETCH_ASSOC));
    if($table==='roles'||$table==='tenant_roles'){
     $columns=App\Core\DatabaseSchema::hasColumn($pdo,$table,'offer_approval_required')?',offer_approval_required,tender_approval_required':'';
     $write($table.'-policy.json',$pdo->query('SELECT id,code'.$columns.' FROM '.$table)->fetchAll(PDO::FETCH_ASSOC));
    }
   }
   foreach(['369_workflow_approval_requirements.sql','370_tender_optional_approval.sql'] as $name){
    $sql=file_get_contents($packageRoot.'/_database/migrations/'.$name);$write($name.'.json',['sha256'=>hash('sha256',$sql),'sql'=>$sql]);
    foreach(App\Database\MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);
   }
   if(!$policy->available())throw new RuntimeException('Freigaberegeln sind nicht vollständig eingerichtet.');
   $result=['mode'=>'apply','policy_ready'=>true,'existing_decisions_changed'=>false,'mail_sent'=>false,'evidence_directory'=>$evidence];$write('result.json',$result);
  }finally{$pdo->query("SELECT RELEASE_LOCK('weconnect_guided_tender_workflow')");}
 }
 echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
