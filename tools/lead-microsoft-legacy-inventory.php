<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(in_array('--help',$argv,true)){
    echo "Nur lesend: php tools/lead-microsoft-legacy-inventory.php --kind=lead --after-id=0 --batch=100\nQuellen: lead, follow_up, inbox, cursor, subscription, mail\nBenötigt Migrationen 386, 388–390; Unicode-Ergänzung 392 beachten. Keine Kontozuordnung, Token-Erneuerung oder Microsoft-Abfrage.\nKandidaten sind keine bestätigten historischen Quellen.\n";exit;
}
$autoload=dirname(__DIR__).'/vendor/autoload.php';
if(is_file($autoload))require $autoload;
else spl_autoload_register(static function(string $class):void {
    if(str_starts_with($class,'App\\')){ $file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file; }
});
\App\Core\Env::load(dirname(__DIR__).'/.env');
$pdo=null;
try{
    $options=getopt('',['kind:','after-id:','batch:']);
    $after=filter_var($options['after-id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $batch=filter_var($options['batch']??100,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>200]]);
    if($after===false||$batch===false)throw new InvalidArgumentException('Ungültige Bestandsgrenze oder Stapelgröße (1–200).');
    $pdo=\App\Core\Database::pdo();$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    $result=(new \App\Services\LeadLegacyMicrosoftInventory($pdo))->page((string)($options['kind']??'lead'),$after,$batch);
    $pdo->commit();echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){if($pdo?->inTransaction())$pdo->rollBack();fwrite(STDERR,'Bestandsprüfung abgebrochen: '.$e->getMessage()."\n");exit(1);}
