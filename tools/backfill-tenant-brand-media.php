<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}});
$options=getopt('',['actor:','apply']);$actor=filter_var($options['actor']??null,FILTER_VALIDATE_INT);
if(!$actor){fwrite(STDERR,"Verwendung: php tools/backfill-tenant-brand-media.php --actor=SYSADMIN_ID [--apply]\n");exit(2);}
App\Core\Env::load(dirname(__DIR__).'/.env');
try{
    $result=(new App\Tenancy\TenantBrandMediaBackfill(App\Core\Database::pdo()))->run($actor,isset($options['apply']));
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
