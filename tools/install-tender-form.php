<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=dirname(__DIR__);
require $root.'/app/bootstrap.php';
App\Core\Env::load($root.'/.env');
try{
    $pdo=App\Core\Database::pdo();
    $ready=App\Tenancy\TenantTenderContacts::ready($pdo);
    $result=['mode'=>'preview','contacts_ready'=>$ready,'existing_tenders_changed'=>false,'mail_activated'=>false];
    if(in_array('--apply',$argv,true)){
        if((int)$pdo->query("SELECT GET_LOCK('weconnect_tender_form_368',10)")->fetchColumn()!==1)throw new RuntimeException('Installationssperre fehlt.');
        try{
            $private=dirname($root).'/private';
            if(!is_dir($private)||is_link($private))throw new RuntimeException('Privates Sicherungsverzeichnis fehlt.');
            $evidence=$private.'/tender-form-368-'.date('Ymd-His').'-'.bin2hex(random_bytes(4));
            if(!mkdir($evidence,0700))throw new RuntimeException('Sicherungspfad fehlt.');
            $write=static function(string $name,mixed $data)use($evidence):void{
                $bytes=json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);
                if(file_put_contents($evidence.'/'.$name,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($evidence.'/'.$name,0600))throw new RuntimeException('Sicherung unvollständig.');
            };
            if($ready){
                $write('contacts-before.json',$pdo->query('SELECT * FROM tenant_tender_customer_contacts ORDER BY tenant_id,tender_id,position,contact_id')->fetchAll(PDO::FETCH_ASSOC));
                $write('schema-before.json',$pdo->query('SHOW CREATE TABLE tenant_tender_customer_contacts')->fetch(PDO::FETCH_ASSOC));
            }
            $sql=file_get_contents($root.'/_database/migrations/368_tenant_tender_customer_contacts.sql');
            $write('migration.json',['sha256'=>hash('sha256',$sql),'sql'=>$sql]);
            foreach(App\Database\MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);
            if(!App\Tenancy\TenantTenderContacts::ready($pdo))throw new RuntimeException('Schema nicht bereit.');
            $result=['mode'=>'apply','contacts_ready'=>true,'existing_tenders_changed'=>false,'mail_activated'=>false,'evidence_directory'=>$evidence];
            $write('result.json',$result);
        }finally{$pdo->query("SELECT RELEASE_LOCK('weconnect_tender_form_368')");}
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
