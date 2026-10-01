<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$root=dirname(__DIR__);
require $root.'/app/bootstrap.php';
App\Core\Env::load($root.'/.env');
try{
    $pdo=App\Core\Database::pdo();
    $wenzel=$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchAll(PDO::FETCH_COLUMN);
    if(count($wenzel)!==1)throw new RuntimeException('Wenzel ist nicht eindeutig vorhanden.');
    $before=$pdo->query('SELECT * FROM tender_portals ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $pending=count(array_filter($before,fn($r)=>!isset($r['tenant_id'])));
    $result=['mode'=>'preview','portals'=>count($before),'wenzel_tenant'=>(int)$wenzel[0],'unassigned'=>$pending,'schema_ready'=>App\Tenancy\TenantTenderPortalLink::ready($pdo),'mail_activated'=>false];
    if(in_array('--apply',$argv,true)){
        if(!in_array('--confirm=WENZEL_PORTALS',$argv,true))throw new RuntimeException('Für den Schreiblauf --confirm=WENZEL_PORTALS ergänzen.');
        $lock=$pdo->query("SELECT GET_LOCK('weconnect_tender_portals_v1',10)")->fetchColumn();
        if((int)$lock!==1)throw new RuntimeException('Installationssperre nicht verfügbar.');
        try{
            $parent=dirname($root).'/private';
            if(!is_dir($parent)||is_link($parent))throw new RuntimeException('Privates Sicherungsverzeichnis fehlt.');
            $evidence=$parent.'/tenant-tender-portals-'.date('Ymd-His').'-'.bin2hex(random_bytes(4));
            if(!mkdir($evidence,0700))throw new RuntimeException('Sicherungsverzeichnis konnte nicht angelegt werden.');
            $write=static function(string $name,mixed $value)use($evidence):void{
                $bytes=json_encode($value,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
                if(file_put_contents($evidence.'/'.$name,$bytes,LOCK_EX)!==strlen($bytes)||!chmod($evidence.'/'.$name,0600))throw new RuntimeException('Sicherung unvollständig.');
            };
            $before=$pdo->query('SELECT * FROM tender_portals ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $write('portals-before.json',$before);
            $write('schema-before.json',$pdo->query('SHOW CREATE TABLE tender_portals')->fetch(PDO::FETCH_ASSOC));
            $sql=file_get_contents($root.'/_database/migrations/367_tenant_tender_portals_reminders.sql');
            $write('migration.json',['sha256'=>hash('sha256',$sql),'sql'=>$sql]);
            foreach(App\Database\MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement);
            $after=$pdo->query('SELECT * FROM tender_portals ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $indexed=array_column($after,null,'id');
            foreach($before as $row){$expected=$row+['tenant_id'=>(int)$wenzel[0]];if($expected['tenant_id']===null)$expected['tenant_id']=(int)$wenzel[0];$actual=$indexed[$row['id']]??null;if(!$actual||$actual!=$expected)throw new RuntimeException('Datenerhalt nach Migration nicht bestätigt; Sicherung prüfen.');}
            $write('portals-after.json',$after);
            $result=['mode'=>'apply','portals'=>count($after),'wenzel_tenant'=>(int)$wenzel[0],'schema_ready'=>App\Tenancy\TenantTenderPortalLink::ready($pdo),'mail_activated'=>false,'evidence_directory'=>$evidence];
            $write('result.json',$result);
        }finally{$pdo->query("SELECT RELEASE_LOCK('weconnect_tender_portals_v1')");}
    }
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
