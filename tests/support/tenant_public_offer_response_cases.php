<?php
// Included only by the marker-guarded disposable native MariaDB fixture.
use App\Services\OfferPortalActionService as ResponseActions;

$_ENV['APP_ENV']='local';
$pdo->exec('ALTER TABLE offers ADD customer_contact_id INT NULL, ADD customer_response_status VARCHAR(30), ADD customer_response_reason TEXT, ADD customer_response_at DATETIME, ADD updated_at DATETIME, ADD accepted_at DATETIME, ADD rejected_at DATETIME');
$pdo->exec('ALTER TABLE customers ADD email TEXT, ADD phone TEXT, ADD main_customer_number TEXT');
$pdo->exec('CREATE TABLE customer_contacts(id INT PRIMARY KEY,salutation TEXT,title TEXT,first_name TEXT,last_name TEXT,position TEXT,department TEXT,email TEXT,phone TEXT,mobile TEXT)');
$pdo->exec('CREATE TABLE offer_customer_actions(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED,action_type VARCHAR(30),reason TEXT,customer_name TEXT,customer_email TEXT,ip_address TEXT,user_agent TEXT,created_at DATETIME,FOREIGN KEY(offer_id) REFERENCES offers(id)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE response_effects(id INT AUTO_INCREMENT PRIMARY KEY,stage VARCHAR(20),offer_id INT,tenant_id INT,action_type VARCHAR(30)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),ip_address VARCHAR(100),user_agent TEXT,message TEXT,new_data TEXT,created_at DATETIME)');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec("INSERT INTO offers(id,tenant_id,customer_id,offer_number,title,status,public_access_token,public_access_enabled) VALUES(2,2,2,'OTHER','Other tenant','sent',REPEAT('b',48),1)");
$pdo->prepare('INSERT INTO tenant_offer_public_links(token_hash,tenant_id,offer_id,is_enabled) VALUES(?,2,2,1)')->execute([hash('sha256',str_repeat('b',48))]);
$foreignBefore=$pdo->query('SELECT * FROM offers WHERE id=2')->fetch();
$http=['HTTP_HOST'=>'weconnect.wenzel-logistics.com','REMOTE_ADDR'=>'192.0.2.9','HTTP_USER_AGENT'=>str_repeat('x',510)];
$other=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$effects=[];
$adapter=static function(string $stage)use(&$effects,$pdo,$other):Closure{
    return static function(array $offer,string $action,string $reason,string $name,string $email)use(&$effects,$pdo,$other,$stage):void{
        repairAssert(!$pdo->inTransaction(),'Adapter ran before commit');
        repairAssert((int)$offer['id']===1&&(int)$offer['tenant_id']===1,'Adapter received foreign context');
        repairAssert($other->query('SELECT customer_response_status FROM offers WHERE id=1')->fetchColumn()===$action,'Decision not visible on second connection');
        $effects[]=[$stage,$action,$reason,$name,$email];
    };
};
$archive=$adapter('archive');$notify=$adapter('notify');
$apply=static fn(array $input):array=>ResponseActions::applyPublic($pdo,$token,$input,$http,$archive,$notify);
$reset=static function(string $status='sent',?string $response=null)use($pdo,&$effects):void{
    $pdo->prepare('UPDATE offers SET status=?,customer_response_status=?,customer_response_reason=NULL,customer_response_at=NULL,updated_at=NULL,accepted_at=NULL,rejected_at=NULL WHERE id=1')->execute([$status,$response]);
    $pdo->exec('DELETE FROM offer_customer_actions; DELETE FROM response_effects; DELETE FROM audit_logs');$effects=[];
};
$snapshot=static function()use($pdo,&$effects):array{
    $offer=$pdo->query('SELECT status,customer_response_status,customer_response_reason,customer_response_at,updated_at,accepted_at,rejected_at FROM offers WHERE id=1')->fetch();
    foreach(['customer_response_at','updated_at','accepted_at','rejected_at'] as $column)$offer[$column]=$offer[$column]!==null;
    return [$offer,$pdo->query('SELECT offer_id,action_type,reason,customer_name,customer_email,ip_address,user_agent FROM offer_customer_actions ORDER BY id')->fetchAll(),$effects];
};

// Compare the same sequences through the actual existing path and the new scoped backend.
$sequences=[
    [['customer_action'=>'delete']],
    [['customer_action'=>'rejected','reason'=>'  ']],
    [['customer_action'=>'change_requested','reason'=>'  ']],
    [['customer_action'=>'change_requested','reason'=>' Größe ändern – Süd ','customer_name'=>' Müller & Söhne ','customer_email'=>' client@example.invalid '],['customer_action'=>'rejected','reason'=>'Zu spät'],['customer_action'=>'change_requested','reason'=>'Neuer Termin'],['customer_action'=>'accepted'],['customer_action'=>'invalid']],
    [['customer_action'=>'accepted','reason'=>' freiwillige Notiz '],['customer_action'=>'rejected','reason'=>'Wiederholung']],
];
foreach($sequences as $sequence){
    $reset();$expected=[];$_ENV['TENANT_OFFER_READS']='0';
    foreach($sequence as $input){
        $before=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
        $args=[$before,$input['customer_action'],trim((string)($input['reason']??'')),trim((string)($input['customer_name']??'')),trim((string)($input['customer_email']??''))];
        $result=ResponseActions::apply($pdo,$token,$input,$http,null,static fn()=>$archive(...$args),static fn()=>$notify(...$args));
        $expected[]=[$result,$snapshot()];
    }
    $_ENV['TENANT_OFFER_READS']='1';$reset();
    foreach($sequence as $index=>$input)repairAssert([$apply($input),$snapshot()]===$expected[$index],'Legacy/public response parity failed at '.$index);
}
foreach([['accepted',null],['sent','accepted']] as [$status,$response]){
    $reset($status,$response);$before=$snapshot();
    repairAssert($apply(['customer_action'=>'invalid'])===['done'=>'accepted']&&$snapshot()===$before,'Existing accepted state lost terminal behavior');
}
$reset();
repairAssert($apply(['customer_action'=>'rejected','reason'=>'Nein'])===['done'=>'rejected'],'Rejection failed');
repairAssert($apply(['customer_action'=>'rejected','reason'=>'Nochmals nein'])===['done'=>'rejected']&&count($effects)===2,'Repeated rejection was incorrectly suppressed');
repairAssert(strlen($pdo->query('SELECT user_agent FROM offer_customer_actions LIMIT 1')->fetchColumn())===500,'Existing agent truncation changed');

// A login (including Sysadmin) or submitted IDs cannot widen a public bearer grant.
$_SESSION=['user_id'=>1,'is_sysadmin'=>true,'tenant_id'=>2];$reset();
repairAssert($apply(['customer_action'=>'accepted','tenant_id'=>2,'offer_id'=>2,'id'=>2])===['done'=>'accepted'],'Bound offer denied because of ambient IDs');
repairAssert($pdo->query('SELECT * FROM offers WHERE id=2')->fetch()===$foreignBefore,'Foreign offer changed');
$reset();$before=$snapshot();
foreach(['',strtoupper($token),$token.'x',str_repeat('b',48)] as $bad)repairAssert(ResponseActions::applyPublic($pdo,$bad,['customer_action'=>'accepted'],$http,$archive,$notify)===['error'=>'token'],'Invalid/foreign token accepted');
foreach(['','weconnect.global-mind.at','evil.test'] as $host)repairAssert(ResponseActions::applyPublic($pdo,$token,['customer_action'=>'accepted'],array_replace($http,['HTTP_HOST'=>$host]),$archive,$notify)===['error'=>'token'],'Foreign/missing host accepted');
foreach([
    ['tenant_offer_public_links','is_enabled=0','is_enabled=1','tenant_id=1'],
    ['offers','public_access_enabled=0','public_access_enabled=1','id=1'],
    ['offers','hidden_at=NOW()','hidden_at=NULL','id=1'],
    ['offers',"public_access_token=REPEAT('c',48)",'public_access_token='.$pdo->quote($token),'id=1'],
    ['app_tenants','access_enabled=0','access_enabled=1','id=1'],
    ['tenant_workspace_releases','is_ready=0','is_ready=1','tenant_id=1'],
] as [$table,$deny,$restore,$where]){
    $pdo->exec("UPDATE $table SET $deny WHERE $where");repairAssert($apply(['customer_action'=>'accepted'])===['error'=>'token'],'Revocation ignored: '.$deny);$pdo->exec("UPDATE $table SET $restore WHERE $where");
}
foreach(['TENANT_OFFER_READS','TENANT_PUBLIC_OFFER_LINKS'] as $flag){$_ENV[$flag]='0';repairAssert($apply(['customer_action'=>'accepted'])===['error'=>'token'],'Disabled pilot accepted write');$_ENV[$flag]='1';}
$_ENV['APP_ENV']='production';repairAssert($apply(['customer_action'=>'accepted'])===['error'=>'token'],'Production pilot accepted write');$_ENV['APP_ENV']='local';
repairAssert($snapshot()===$before,'Denied request changed response history or called adapters');

// Atomicity: a failed status write cannot leave an action log or call either adapter.
$pdo->exec("CREATE TRIGGER fail_response BEFORE UPDATE ON offers FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic response write failure'");
repairAssert($apply(['customer_action'=>'accepted'])===['error'=>'save']&&$snapshot()===$before,'Failed status write left partial effects');
$pdo->exec('DROP TRIGGER fail_response');
$pdo->beginTransaction();
try{$apply(['customer_action'=>'accepted']);throw new RuntimeException('Borrowed caller transaction');}catch(PDOException){repairAssert($pdo->inTransaction(),'Caller transaction was rolled back');}finally{$pdo->rollBack();}
repairAssert($snapshot()===$before,'Nested attempt changed data');
$notified=false;
repairAssert(ResponseActions::applyPublic($pdo,$token,['customer_action'=>'accepted'],$http,static fn()=>throw new RuntimeException('archive '.$token),static function()use(&$notified){$notified=true;throw new RuntimeException('notification unavailable');})===['done'=>'accepted'],'Post-commit failure undid acceptance');
repairAssert($notified&&$pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='accepted','Archive failure prevented notification or acceptance');
$audit=$pdo->query('SELECT new_data FROM audit_logs')->fetchColumn();
repairAssert(is_string($audit)&&!str_contains($audit,$token)&&(int)json_decode($audit,true)['tenant_id']===1,'Failure audit missing tenant or leaking bearer');

// Native competing requests: both wait on a real InnoDB lock before proceeding.
$startWorker=static function()use($runtime,$database,$token):array{
    $pipes=[];$process=proc_open([PHP_BINARY,__DIR__.'/tenant_public_offer_response_worker.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    repairAssert(is_resource($process),'Worker did not start');
    fwrite($pipes[0],json_encode(['runtime'=>$runtime,'database'=>$database,'token'=>$token]));fclose($pipes[0]);
    stream_set_timeout($pipes[1],5);$ready=json_decode((string)fgets($pipes[1]),true);
    repairAssert(is_int($ready['connection_id']??null),'Worker did not open guarded fixture');
    return [$process,$pipes,$ready['connection_id']];
};
$finishWorker=static function(array $worker):array{
    [$process,$pipes]=$worker;$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    repairAssert($code===0,'Worker failed: '.$errors);return json_decode($output,true,512,JSON_THROW_ON_ERROR);
};
$awaitLocks=static function(array $workers)use($pdo):void{
    $ids=implode(',',array_map(static fn(array $w):int=>$w[2],$workers));$until=microtime(true)+5;
    do{
        $n=(int)$pdo->query('SELECT COUNT(DISTINCT t.trx_mysql_thread_id) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id IN ('.$ids.')')->fetchColumn();
        // MariaDB may serialize the second query during statistics before it enters InnoDB.
        $active=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID IN (".$ids.") AND INFO LIKE '%FROM tenant_offer_public_links%' AND INFO LIKE '%FOR UPDATE%'")->fetchColumn();
        if($n>=1&&$active===count($workers))return;usleep(250000);
    }while(microtime(true)<$until);
    throw new RuntimeException('Competing requests were not observed waiting on the lock: waits='.$n.' active='.$active);
};
foreach(['accept','revoke'] as $race){
    $reset();$workers=[];$pdo->beginTransaction();$pdo->query('SELECT id FROM offers WHERE id=1 FOR UPDATE')->fetch();
    try{
        $workers[]=$startWorker();if($race==='accept')$workers[]=$startWorker();$awaitLocks($workers);
        if($race==='revoke')$pdo->exec('UPDATE offers SET public_access_enabled=0 WHERE id=1');
        $pdo->commit();
        foreach($workers as $worker)repairAssert($finishWorker($worker)===($race==='accept'?['done'=>'accepted']:['error'=>'token']),'Concurrent response wrong');
        repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_customer_actions')->fetchColumn()===($race==='accept'?1:0),'Concurrent history duplicated or revoked write occurred');
        repairAssert((int)$pdo->query('SELECT COUNT(*) FROM response_effects')->fetchColumn()===($race==='accept'?2:0),'Concurrent post-commit adapter calls duplicated');
    }finally{
        if($pdo->inTransaction())$pdo->rollBack();
        foreach($workers as [$process,$pipes]){if(is_resource($process)){proc_terminate($process);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($process);}}
        $pdo->exec('UPDATE offers SET public_access_enabled=1 WHERE id=1');
    }
}
repairAssert($pdo->query('SELECT * FROM offers WHERE id=2')->fetch()===$foreignBefore,'Race changed other tenant');
// The production AuditedPDO can advance its generic insert ID while auditing the action.
$reset();$capturedReceipt=[];
$audited=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$captureReceipt=static function(array $offer,string $action,string $reason,string $name,string $email,array $receipt)use(&$capturedReceipt):void{$capturedReceipt=$receipt;};
repairAssert(ResponseActions::applyPublic($audited,$token,['customer_action'=>'accepted'],$http,$captureReceipt,$captureReceipt)===['done'=>'accepted'],'Audited connection lost acceptance');
repairAssert(($capturedReceipt['action_id']??0)===(int)$pdo->query('SELECT MAX(id) FROM offer_customer_actions WHERE offer_id=1')->fetchColumn(),'Receipt used an audit insert ID');
repairAssert(($capturedReceipt['offer']??null)===$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(),'Receipt is not the committed offer row');
$audited=null;
$_SERVER['REQUEST_METHOD']='POST';
repairAssert(str_contains((new App\Http\Controller\TenantPublicOfferController())->index(),'Formularsitzung')&&http_response_code()===419,'Public response accepted without CSRF');
$_SERVER['REQUEST_METHOD']='GET';http_response_code(200);
echo "Public responses: legacy state/history parity, bearer boundaries, atomic rollback, post-commit adapter order/failures, competing acceptance and live revocation passed. HTTP POST requires CSRF; real archive/mail adapters are covered by the complete portal fixture.\n";
