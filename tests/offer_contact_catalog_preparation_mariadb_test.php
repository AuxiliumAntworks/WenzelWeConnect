<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void {
    if(str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
require __DIR__.'/support/OfferContactCatalogDeploymentReference.php';
function verifyCatalog(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid;
verifyCatalog(preg_match('~^/private/tmp/weconnect-mariadb-'.$uid.'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Invalid synthetic runtime');
verifyCatalog(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdoClass=in_array('--audited',$argv,true)?App\Core\AuditedPDO::class:PDO::class;
$connect=static fn()=>new $pdoClass('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo=$connect();$other=$connect();
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
verifyCatalog(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_catalog_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');$other->exec('USE `'.$db.'`');
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/007_offer_document_blocks.sql')) as $sql) {
        if(preg_match('/CREATE TABLE IF NOT EXISTS (offer_block_categories|offer_blocks) \(/',$sql))$pdo->exec($sql);
    }
    $pdo->exec(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/013_offer_block_editor.sql'))[0]);
    $pdo->exec('ALTER TABLE offer_blocks ADD group_code VARCHAR(80), ADD default_display_number VARCHAR(40), ADD default_data_json JSON, ADD sector_code VARCHAR(40)');
    $pdo->exec('CREATE TABLE offers(id INT PRIMARY KEY,title TEXT) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE offer_block_instances(id INT PRIMARY KEY,offer_id INT,content TEXT) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO offers VALUES(1,'Historie'); INSERT INTO offer_block_instances VALUES(1,1,'Unverändert')");
    $service=new App\Services\OfferContactCatalogPreparation($pdo);
    $state=static function()use($pdo):array{
        $out=[];foreach(['offer_block_categories','offer_block_groups','offer_blocks','offers','offer_block_instances']as$t)$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();return $out;
    };
    $denied=static function(callable $fn):void{try{$fn();}catch(Throwable){return;}throw new RuntimeException('Expected failure');};
    $denied(fn()=>$service->inspect()); // No categories, no receipt DDL.
    verifyCatalog(!App\Core\DatabaseSchema::tableExists($pdo,'offer_contact_catalog_preparations'),'Preview created schema');
    $compare=static function(array $a,array $b):bool {
        foreach([&$a,&$b]as&$rows)foreach($rows as&$table)foreach($table as&$row)unset($row['id'],$row['created_at'],$row['updated_at']);
        return $a===$b;
    };
    $cases=0;
    foreach(['contact','terms','other']as$category)foreach([false,true]as$existing){
        $pdo->exec('DELETE FROM offer_blocks; DELETE FROM offer_block_groups; DELETE FROM offer_block_categories');
        if(App\Core\DatabaseSchema::tableExists($pdo,'offer_contact_catalog_preparations'))$pdo->exec('DELETE FROM offer_contact_catalog_preparations');
        $pdo->prepare('INSERT INTO offer_block_categories(id,code,name,created_at,updated_at) VALUES(1,?,?,NOW(),NOW())')->execute([$category,$category]);
        if($existing){
            App\Services\OfferContactCatalogDeploymentReference::ensureContactGroup($pdo);
            App\Services\OfferContactCatalogDeploymentReference::ensureBookingPlaceholder($pdo);
            $pdo->exec("UPDATE offer_blocks SET name='Individuell',created_at='2000-01-01',sector_code='rail',is_active=0; UPDATE offer_block_groups SET sort_order=999,created_at='2000-01-01'");
        }
        $before=$state();$preview=$service->inspect();verifyCatalog(!$preview['completed']&&$before===$state(),'Preview wrote catalog');
        $pdo->beginTransaction();
        App\Services\OfferContactCatalogDeploymentReference::ensureContactGroup($pdo);
        App\Services\OfferContactCatalogDeploymentReference::ensureBookingPlaceholder($pdo);
        $reference=$state();$pdo->rollBack();
        verifyCatalog($service->apply($preview['expected'])['applied'],'First run did not apply');$after=$state();
        verifyCatalog($compare($reference,$after),'Deployed defaults differ: '.$category.'/'.(int)$existing);
        verifyCatalog($before['offers']===$after['offers']&&$before['offer_block_instances']===$after['offer_block_instances'],'Historical offer/instance changed');
        if($existing){
            verifyCatalog(array_column($before['offer_blocks'],'id')===array_column($after['offer_blocks'],'id'),'Existing IDs changed');
            verifyCatalog($after['offer_blocks'][0]['created_at']==='2000-01-01 00:00:00','Historic contact creation changed');
        }
        $receipt=$pdo->query('SELECT * FROM offer_contact_catalog_preparations')->fetch();
        $savedBefore=json_decode($receipt['before_values'],true)['blocks'];usort($savedBefore,fn($a,$b)=>$a['id']<=>$b['id']);
        verifyCatalog($savedBefore===$before['offer_blocks'],'Incomplete before evidence');
        // Snapshot ordering is by code rather than insertion ID.
        $saved=json_decode($receipt['after_values'],true)['blocks'];usort($saved,fn($a,$b)=>$a['id']<=>$b['id']);
        verifyCatalog($saved===$after['offer_blocks']&&$receipt['executed_by']!=='','Incomplete after evidence');
        $pdo->exec("UPDATE offer_blocks SET name='Spätere Pflege',is_active=0");$custom=$state();
        $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
        App\Services\OfferContactCatalogService::ensureContactGroup($pdo);
        App\Services\OfferContactCatalogService::ensureBookingPlaceholder($pdo);
        $pdo->commit();verifyCatalog($custom===$state(),'Legacy initialization overwrote catalog after deployment');
        verifyCatalog(!$service->apply($preview['expected'])['applied']&&$custom===$state()&&$service->inspect()['completed'],'Replay overwrote later customizations');$cases++;
    }
    $pdo->exec('DELETE FROM offer_contact_catalog_preparations');
    $preview=$service->inspect();$other->exec("UPDATE offer_blocks SET name='Parallel' WHERE code='wenzel.contact_group'");$before=$state();
    $denied(fn()=>$service->apply($preview['expected']));verifyCatalog($before===$state(),'Stale preview overwrote parallel edit');
    $preview=$service->inspect();
    $pdo->exec("CREATE TRIGGER fail_booking BEFORE UPDATE ON offer_blocks FOR EACH ROW BEGIN IF NEW.code='wenzel.booking_contact_placeholder' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'; END IF; END");
    $denied(fn()=>$service->apply($preview['expected']));verifyCatalog($before===$state()&&(int)$pdo->query('SELECT COUNT(*) FROM offer_contact_catalog_preparations')->fetchColumn()===0,'Partial catalog committed after second step failure');
    $pdo->exec('DROP TRIGGER fail_booking');
    $pdo->exec("CREATE TRIGGER fail_receipt BEFORE INSERT ON offer_contact_catalog_preparations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic receipt failure'");
    $denied(fn()=>$service->apply($preview['expected']));verifyCatalog($before===$state(),'Receipt failure committed catalog');$pdo->exec('DROP TRIGGER fail_receipt');
    $lockName='offer-contact-'.substr(hash('sha256',$db),0,40);$s=$other->prepare('SELECT GET_LOCK(?,0)');$s->execute([$lockName]);
    $denied(fn()=>$service->apply($preview['expected']));verifyCatalog($before===$state(),'Concurrent operator changed data');$s=$other->prepare('SELECT RELEASE_LOCK(?)');$s->execute([$lockName]);
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=1');$other->beginTransaction();$other->query("SELECT * FROM offer_blocks WHERE code='wenzel.contact_group' FOR UPDATE")->fetchAll();
    try{$denied(fn()=>$service->apply($preview['expected']));verifyCatalog($before===$state(),'Lock timeout changed catalog');}finally{$other->rollBack();}
    $pdo->beginTransaction();$denied(fn()=>$service->apply($preview['expected']));verifyCatalog($pdo->inTransaction(),'Caller transaction ended');$pdo->rollBack();
    verifyCatalog($service->apply($preview['expected'])['applied'],'Retry failed after rollback/timeout');
    // Execute the actual operator entry point in a disposable root with ONLY a
    // synthetic socket configuration. Never read the repository's .env/bootstrap.
    $cliRoot=sys_get_temp_dir().'/weconnect-catalog-cli-'.bin2hex(random_bytes(6));mkdir($cliRoot,0700);mkdir($cliRoot.'/tools',0700);
    symlink(dirname(__DIR__).'/app',$cliRoot.'/app');
    copy(dirname(__DIR__).'/tools/prepare-offer-contact-catalog.php',$cliRoot.'/tools/prepare-offer-contact-catalog.php');
    file_put_contents($cliRoot.'/.env',"DB_HOST=localhost;unix_socket=$runtime/mysql.sock\nDB_DATABASE=$db\nDB_USERNAME=".posix_getpwuid($uid)['name']."\nDB_PASSWORD=\n");
    $cli=static function(array $args)use($cliRoot):array{
        $process=proc_open([PHP_BINARY,$cliRoot.'/tools/prepare-offer-contact-catalog.php',...$args],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        return [proc_close($process),$out,$err];
    };
    try{
        verifyCatalog($cli(['--help'])[0]===0&&$cli(['--apply'])[0]===2,'CLI argument guard');
        $pdo->exec('DELETE FROM offer_contact_catalog_preparations');$before=$state();
        [$exit,$out]=$cli([]);$preview=json_decode($out,true,512,JSON_THROW_ON_ERROR);
        verifyCatalog($exit===0&&$preview['mode']==='read_only_preview'&&$before===$state(),'CLI preview wrote data');
        verifyCatalog($cli(['--apply','--expected='.str_repeat('0',64)])[0]===1&&$before===$state(),'CLI stale preview accepted');
        [$exit,$out]=$cli(['--apply','--expected='.$preview['expected']]);
        verifyCatalog($exit===0&&json_decode($out,true)['applied'],'CLI preparation failed');
        $pdo->exec("UPDATE offer_blocks SET name='Nach CLI-Lauf geändert'");$before=$state();
        [$exit,$out]=$cli(['--apply','--expected='.$preview['expected']]);
        verifyCatalog($exit===0&&!json_decode($out,true)['applied']&&$before===$state(),'CLI replay changed catalog');
    }finally{unlink($cliRoot.'/.env');unlink($cliRoot.'/app');unlink($cliRoot.'/tools/prepare-offer-contact-catalog.php');rmdir($cliRoot.'/tools');rmdir($cliRoot);}
    $pdo->exec('ALTER TABLE offer_blocks RENAME COLUMN default_data_json TO unavailable_defaults');
    $denied(fn()=>$service->inspect());$denied(fn()=>$service->apply($preview['expected']));
    $pdo->exec('ALTER TABLE offer_blocks RENAME COLUMN unavailable_defaults TO default_data_json');
    $pdo->exec('ALTER TABLE offer_contact_catalog_preparations ENGINE=MyISAM');$denied(fn()=>$service->apply($preview['expected']));
    echo "PASS: $cases native server default comparisons; read-only preview, stable IDs/history, once-only replay, concurrent drift/operator/row lock, atomic catalog/receipt rollback and retry; real operator CLI help/options/preview/stale/apply/replay.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();if($other->inTransaction())$other->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
