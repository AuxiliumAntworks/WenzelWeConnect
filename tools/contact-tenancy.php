<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$options=array_slice($argv,1);
if($options===['--help']){echo "Preview: php tools/contact-tenancy.php\nSchema 395 only: php tools/contact-tenancy.php --schema\nAdopt existing Wenzel settings: php tools/contact-tenancy.php --prepare --actor=ID\nActivate atomically after deployment verification: php tools/contact-tenancy.php --activate --actor=ID\n";exit;}
$schema=$options===['--schema'];$prepare=count($options)===2&&in_array($options[0],['--prepare','--activate'],true)&&preg_match('/^--actor=([1-9][0-9]*)$/D',$options[1],$match);
if($options!==[]&&!$schema&&!$prepare){fwrite(STDERR,"Invalid arguments; use --help.\n");exit(2);}
$root=dirname(__DIR__);spl_autoload_register(static function(string $class)use($root):void{if(str_starts_with($class,'App\\')){ $file=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file; }});
try{
 App\Core\Env::load($root.'/.env');$pdo=App\Core\Database::pdo();
 $runner=new App\Database\MigrationRunner($pdo,$root.'/_database/migrations');
 $files=['395_tenant_internal_contact_settings.sql'];
 if($schema)$result=$runner->migrateSelected($files);
 elseif($prepare)$result=(new App\Tenancy\TenantContactInstaller($pdo))->prepare((int)$match[1],$options[0]==='--activate');
 else{
  $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
  $result=['schema'=>$runner->migrateSelected($files,true)];
  if(App\Core\DatabaseSchema::tableExists($pdo,'tenant_contact_settings'))$result['data']=(new App\Tenancy\TenantContactInstaller($pdo))->inspect();
  $pdo->rollBack();
 }
 echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'Kontaktumstellung abgebrochen: '.$e->getMessage()."\n");exit(1);}
