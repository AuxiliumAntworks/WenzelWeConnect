<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=dirname(__DIR__);
require $root.'/app/bootstrap.php';
App\Core\Env::load($root.'/.env');
try{
    if(array_diff(array_slice($argv,1),['--json','--apply','--confirm=EMPTY_MAILBOX_GRANTS']))throw new InvalidArgumentException('Unbekannte Option.');
    $service=new App\Tenancy\TenantM365SenderSchema(App\Core\Database::pdo(),$root);
    $result=$service->inspect()+['mode'=>'preview'];
    if(in_array('--apply',$argv,true)){
        if(!in_array('--confirm=EMPTY_MAILBOX_GRANTS',$argv,true))throw new RuntimeException('Zum Anlegen der leeren Tabelle --confirm=EMPTY_MAILBOX_GRANTS ergänzen.');
        $private=dirname($root).'/private';
        if(!is_dir($private)||is_link($private))throw new RuntimeException('Privates Nachweisverzeichnis neben dem Projekt fehlt.');
        $directory=$private.'/mailbox-grants-'.date('Ymd-His').'-'.bin2hex(random_bytes(4));
        if(!mkdir($directory,0700))throw new RuntimeException('Nachweisverzeichnis konnte nicht angelegt werden.');
        $write=static function(string $name,array $data)use($directory):void{
            $text=json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
            if(file_put_contents($directory.'/'.$name,$text,LOCK_EX)!==strlen($text)||!chmod($directory.'/'.$name,0600))throw new RuntimeException('Nachweis unvollständig.');
        };
        $write('before.json',$result);
        $write('schema.json',['sql'=>file_get_contents($root.'/_database/migrations/383_tenant_m365_sender_grants.sql'),'sha256'=>$result['schema_sha256']]);
        $result=$service->install($result['schema_sha256'])+['mode'=>'apply','evidence_directory'=>$directory];
        $write('after.json',$result);
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'Postfachschema: '.$e->getMessage().PHP_EOL);exit(1);}
