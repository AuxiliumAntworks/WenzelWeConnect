<?php
// Exercise the actual CLI installer through a synthetic-only injected connection.
$installBase='/private/tmp/weconnect-portal-installer-'.bin2hex(random_bytes(6));
$installRoot=$installBase.'/httpdocs';mkdir($installRoot.'/tools',0700,true);mkdir($installBase.'/private',0700);
symlink(dirname(__DIR__,2).'/app',$installRoot.'/app');symlink(dirname(__DIR__,2).'/_database',$installRoot.'/_database');
copy(dirname(__DIR__,2).'/tools/install-tenant-tender-portals.php',$installRoot.'/tools/install-tenant-tender-portals.php');
$prepend=$installBase.'/connection.php';
$connection='<?php require '.var_export(dirname(__DIR__,2).'/app/bootstrap.php',true).'; $pdo=new PDO('.var_export('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',true).','.var_export($user,true).',"",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); (new ReflectionProperty(App\\Core\\Database::class,"pdo"))->setValue(null,$pdo);';
file_put_contents($prepend,$connection);
try{
    $pdo->exec("UPDATE tender_portals SET tenant_id=NULL WHERE id=$onceId");
    $beforePortals=$pdo->query('SELECT * FROM tender_portals ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach([[],['--apply','--confirm=WENZEL_PORTALS'],['--apply','--confirm=WENZEL_PORTALS']] as $args){
        $pipes=[];$process=proc_open([PHP_BINARY,'-d','auto_prepend_file='.$prepend,$installRoot.'/tools/install-tenant-tender-portals.php',...$args],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        repairAssert($exit===0,'Portal installer failed: '.$errors);$result=json_decode($output,true,512,JSON_THROW_ON_ERROR);
        repairAssert($result['schema_ready']===true&&$result['mail_activated']===false,'Installer unexpectedly activated transport');
        if($args){
            $backup=json_decode(file_get_contents($result['evidence_directory'].'/portals-before.json'),true,512,JSON_THROW_ON_ERROR);
            repairAssert(count($backup)===count($beforePortals),'Portal backup incomplete');
            repairAssert((fileperms($result['evidence_directory'].'/portals-before.json')&0777)===0600,'Portal backup permissions too broad');
        }
    }
    $afterPortals=$pdo->query('SELECT * FROM tender_portals ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach($beforePortals as &$r)if($r['tenant_id']===null)$r['tenant_id']=$w;unset($r);
    repairAssert($afterPortals===$beforePortals,'Installer changed portal data beyond Wenzel assignment');
    copy(dirname(__DIR__,2).'/tools/install-tender-form.php',$installRoot.'/tools/install-tender-form.php');
    $contactBefore=$pdo->query('SELECT * FROM tenant_tender_customer_contacts ORDER BY tenant_id,tender_id,position,contact_id')->fetchAll(PDO::FETCH_ASSOC);
    $tenderBefore=$pdo->query('SELECT * FROM tenders ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    foreach([[],['--apply'],['--apply']] as $args){
        $pipes=[];$process=proc_open([PHP_BINARY,'-d','auto_prepend_file='.$prepend,$installRoot.'/tools/install-tender-form.php',...$args],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        repairAssert($exit===0,'Tender form installer failed: '.$errors);$result=json_decode($output,true,512,JSON_THROW_ON_ERROR);
        repairAssert($result['contacts_ready']===true&&$result['existing_tenders_changed']===false,'Contact installer not ready');
        if($args)repairAssert((fileperms($result['evidence_directory'].'/contacts-before.json')&0777)===0600,'Contact backup not private');
    }
    repairAssert($contactBefore===$pdo->query('SELECT * FROM tenant_tender_customer_contacts ORDER BY tenant_id,tender_id,position,contact_id')->fetchAll(PDO::FETCH_ASSOC),'Installer changed existing associations');
    repairAssert($tenderBefore===$pdo->query('SELECT * FROM tenders ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Installer changed existing tenders');
}finally{
    $removeFixture=static function(string $path)use(&$removeFixture):void{if(is_link($path)||is_file($path)){unlink($path);return;}foreach(scandir($path) as $entry)if($entry!=='.'&&$entry!=='..')$removeFixture($path.'/'.$entry);rmdir($path);};
    $removeFixture($installBase);
}
echo "Portal installer: preview, private backup, Wenzel assignment, preserved ciphertext and repeated apply passed.\n";
