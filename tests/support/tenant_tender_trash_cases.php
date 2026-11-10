<?php
use App\Tenancy\{TenantTenderTrash,TenantTenderWorkspace,TenantTenderInbox,TenantCustomerTenders,TenantTenderDocuments,TenantTenderNotes,PermissionConflict};

$pdo->exec('ALTER TABLE tender_activity_log MODIFY id INT NOT NULL AUTO_INCREMENT');
$pdo->exec("INSERT INTO users(id,name,status) VALUES(2,'Sysadmin','active'),(3,'Superadmin','active')");
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
$pdo->exec('INSERT INTO user_roles VALUES(2,1),(3,2)');
// Nutzerauftrag 09.11.2026: Zusatzrolle „Ausschreibungen löschen“ (tenders.delete); hier zunächst niemandem zugewiesen.
$pdo->exec('CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100))');
$pdo->exec('CREATE TABLE role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED,PRIMARY KEY(role_id,permission_id))');
$pdo->exec("INSERT INTO permissions VALUES(1,'tenders.delete'),(2,'offers.delete')");
$pdo->exec("INSERT INTO roles VALUES(3,'tender_delete','Ausschreibungen löschen'),(4,'sales_internal','Innendienst')");
$pdo->exec('INSERT INTO role_permissions VALUES(3,1),(4,2)');
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'tenders.documents',1),($g,'tenders.documents',1)");
$workspace = new TenantTenderWorkspace($pdo);
$beforeMigration = $workspace->find(2,$w,1);
foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/378_tender_trash.sql')) as $sql) {$pdo->exec($sql); $pdo->exec($sql);}
repairAssert($beforeMigration === $workspace->find(2,$w,1),'Migration invalidates an existing untouched form');
$service = new TenantTenderTrash($pdo);
$version = fn(int $tenant,int $id):string => TenantTenderWorkspace::version($workspace->find(2,$tenant,$id,false,true));
$change = fn(int $actor,int $tenant,int $id,bool $restore=false,?string $expected=null) => $service->change($actor,$tenant,$id,$restore,$expected??$version($tenant,$id),bin2hex(random_bytes(16)));
$expected=$version($w,1);
trashReject(fn()=>$change(1,$w,1), 'Normal user deleted tender');
$pdo->exec('INSERT INTO user_roles VALUES(1,4)');
trashReject(fn()=>$change(1,$w,1), 'Unrelated offers.delete granted tender trash');
$pdo->exec('INSERT INTO user_roles VALUES(1,3)');
trashReject(fn()=>$change(1,$w,1), 'Delete role without tenant write level deleted tender');
trashReject(fn()=>$service->page(1,$w,[]), 'Delete role without tenant write level viewed trash');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
trashReject(fn()=>$change(3,$w,1), 'Superadmin deleted tender');
trashReject(fn()=>$service->page(1,$w,[]), 'Normal user viewed trash');
trashReject(fn()=>$service->page(3,$w,[]), 'Superadmin viewed trash');
trashReject(fn()=>$change(2,$g,1,false,$expected), 'Wrong tenant deleted tender');
$pdo->exec("UPDATE users SET status='blocked' WHERE id=2");
trashReject(fn()=>$change(2,$w,1,false,$expected), 'Blocked sysadmin deleted tender');
$pdo->exec("UPDATE users SET status='active' WHERE id=2");
$pdo->exec('DELETE FROM user_roles WHERE user_id=2');
trashReject(fn()=>$change(2,$w,1,false,$expected), 'Revoked sysadmin deleted tender');
$pdo->exec('INSERT INTO user_roles VALUES(2,1)');
$pdo->exec("UPDATE tenders SET title='Changed in parallel' WHERE id=1");
trashReject(fn()=>$change(2,$w,1,false,$expected), 'Stale form deleted changed tender');
$pdo->exec("UPDATE tenders SET title='Visible tender' WHERE id=1");

$tables=['tenders','tender_documents','tender_price_requests','tender_price_request_messages','tender_price_request_documents','tender_price_request_message_attachments','tender_notes','tender_note_images','tender_general_reminders','tenant_tender_request_writes','tenant_tender_document_versions','tenant_tender_document_removals'];
$snapshot=[];foreach($tables as $table)$snapshot[$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();
repairAssert(count((new TenantCustomerTenders($pdo))->page(2,$w,1)['rows'])===1,'Missing initial customer tender');
repairAssert((new TenantTenderInbox($pdo))->page(1,$w)['count']===1,'Missing initial inbox');
$change(2,$w,1);
repairAssert($workspace->page(2,$w)['count']===0,'Workspace still lists trashed tender');
repairAssert((new TenantCustomerTenders($pdo))->page(2,$w,1)['count']===0,'Customer still lists trashed tender');
repairAssert((new TenantTenderInbox($pdo))->page(1,$w)['count']===0,'Inbox still lists trashed tender');
foreach([1,2] as $actor){
    trashReject(fn()=>$workspace->find($actor,$w,1),'Direct access to trashed tender');
    trashReject(fn()=>(new TenantTenderDocuments($pdo,dirname(__DIR__,2)))->authorize($actor,$w,1,true),'Trashed document write allowed');
    trashReject(fn()=>(new TenantTenderDocuments($pdo,dirname(__DIR__,2)))->download($actor,$w,1,1),'Trashed document download allowed');
    trashReject(fn()=>(new TenantTenderNotes($pdo,''))->note($actor,$w,1),'Trashed note still accessible');
}
$page=$service->page(2,$w,[]);
repairAssert(count($page['rows'])===1 && (int)$page['rows'][0]['id']===1,'Sysadmin cannot find trashed item');
repairAssert($service->page(2,$g,[])['rows']===[],'Foreign tender leaked into trash');
repairAssert($service->page(2,$w,['q'=>'absent'])['rows']===[],'Trash search ignored');
trashReject(fn()=>$change(2,$w,1,false,$expected),'Repeated deletion accepted');
trashReject(fn()=>$change(1,$w,1,true),'Reader restored');
trashReject(fn()=>$change(3,$w,1,true),'Superadmin restored');
$change(2,$w,1,true);
repairAssert($service->page(2,$w,[])['rows']===[],'Restored tender still in trash');
repairAssert($workspace->page(2,$w)['count']===1,'Restored tender absent');
repairAssert($version($w,1)!==$expected,'Old form valid again after trash/restore cycle');
trashReject(fn()=>$change(2,$w,1,false,$expected),'Pre-trash form deleted restored tender');
foreach($tables as $table)repairAssert($snapshot[$table]===$pdo->query('SELECT * FROM '.$table)->fetchAll(),'Business data changed: '.$table);
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tender_activity_log WHERE event_type IN ('tender.trashed','tender.trash_restored') AND actor_user_id=2")->fetchColumn()===2,'Missing atomic sysadmin history');

// Zusatzrolle „Ausschreibungen löschen“ + Schreibrecht im Mandanten: löschen, Papierkorb ansehen, wiederherstellen.
$pdo->exec('INSERT INTO user_roles VALUES(1,3)');
$pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND role_id=1");
$change(1,$w,1);
repairAssert(count($service->page(1,$w,[])['rows'])===1,'Delete role cannot see trashed tender');
trashReject(fn()=>$service->page(1,$g,[]),'Delete role viewed trash of tenant without write level');
$pdo->exec("UPDATE users SET status='blocked' WHERE id=1");
trashReject(fn()=>$change(1,$w,1,true),'Blocked user with delete role restored');
$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$change(1,$w,1,true);
$meta=json_decode((string)$pdo->query("SELECT metadata_json FROM tender_activity_log WHERE actor_user_id=1 AND event_type='tender.trashed'")->fetchColumn(),true);
repairAssert(($meta['sysadmin']??null)===false,'Activity log claims sysadmin for delete role');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=3');
trashReject(fn()=>$change(1,$w,1),'Revoked delete role still deletes');
$pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$w AND role_id=1");
foreach($tables as $table)repairAssert($snapshot[$table]===$pdo->query('SELECT * FROM '.$table)->fetchAll(),'Business data changed by delete role: '.$table);

foreach(['tenant_tender_deliveries','tenant_tender_overview_deliveries'] as $table){
    $pdo->exec("CREATE TABLE $table(id INT PRIMARY KEY,tenant_id INT,tender_id INT,status VARCHAR(20))");
    foreach(['sending','uncertain'] as $state){
        $pdo->exec("INSERT INTO $table VALUES(1,$w,1,'$state')");
        trashReject(fn()=>$change(2,$w,1),'Unresolved transport was hidden');
        repairAssert(empty($pdo->query('SELECT deleted_at FROM tenant_tender_trash WHERE tender_id=1')->fetchColumn()),'Failed trash wrote state');
        $pdo->exec("DELETE FROM $table");
    }
}
// A failed audit must roll back the visibility state as well.
$pdo->exec("CREATE TRIGGER trash_audit_failure BEFORE INSERT ON tender_activity_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
try{$change(2,$w,1);throw new RuntimeException('Audit failure was ignored');}catch(PDOException $e){repairAssert(str_contains($e->getMessage(),'Synthetic audit failure'),'Unexpected DB failure');}
repairAssert($workspace->page(2,$w)['count']===1,'Audit failure left tender hidden');
$pdo->exec('DROP TRIGGER trash_audit_failure');

// Scope/tenant operating releases remain required even for a global sysadmin.
$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");
trashReject(fn()=>$change(2,$w,1,false,$version($g,2)),'Technical release bypassed');
$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
$change(2,$g,2);$change(2,$g,2,true);
repairAssert($workspace->find(2,$g,2)['title']==='FOREIGN TENDER','Sysadmin without membership cannot restore second tenant');

// Personal pins/search, the legacy routes and scheduled candidates must agree.
$pdo->exec('ALTER TABLE app_tenants ADD entry_domain VARCHAR(190)');
$pdo->exec("UPDATE app_tenants SET entry_domain='synthetic.example.invalid'");
$pdo->exec('ALTER TABLE tenders ADD owner_user_id INT');
$pdo->exec('ALTER TABLE wenzel_contacts ADD email VARCHAR(190)');
$pdo->exec("UPDATE wenzel_contacts SET email='synthetic@example.invalid'");
$pdo->exec('ALTER TABLE tender_price_request_message_attachments ADD id INT');
$pdo->exec('UPDATE tender_price_request_message_attachments SET id=20+request_id');
$entities=new App\Services\WorkspaceEntityService($pdo,['id'=>2],$w,['tenders.view'=>true]);
repairAssert(count($entities->rows('tender','',1))===1,'Missing initial search/pin entry');
$change(2,$w,1);
repairAssert($entities->rows('tender','',1)===[],'Trashed tender still appears in search/pins');
foreach([
    ['/system/tenders/approval',['id'=>'1'],[]],
    ['/system/tenders/request-message',[],['request_id'=>'1']],
    ['/tender/request',['token'=>'NEVER_TOKEN'],[]],
    ['/ausschreibung/dokument',['token'=>'NEVER_TOKEN','document_id'=>'1'],[]],
    ['/tender/info-document',['request_id'=>'1','document_id'=>'1'],[]],
    ['/tender/final-document',['document_id'=>'1'],[]],
    ['/system/tenders/message-attachment-download',['attachment_id'=>'22'],[]],
] as [$path,$get,$post]) trashReject(fn()=>App\Tenancy\TenantTenderLegacyTrashGuard::protect($pdo,$path,$get,$post),'Legacy route bypassed trash: '.$path);
$worker=new App\Tenancy\TenantTenderReminderWorker($pdo,static function(){throw new RuntimeException('Transport must not run');});
$now=new DateTimeImmutable('2027-01-04 12:00:00',new DateTimeZone('Europe/Vienna'));
repairAssert($worker->run('deadline',$now,true,$w)['due']===0,'Trashed tender scheduled reminders');
$method=new ReflectionMethod($worker,'candidates');
repairAssert($method->invoke($worker,'deadline',$w,1,$now)===[],'Previously selected job still prepares trashed tender');
$change(2,$w,1,true);
App\Tenancy\TenantTenderLegacyTrashGuard::protect($pdo,'/system/tenders/approval',['id'=>'1'],[]);
repairAssert(count($entities->rows('tender','',1))===1,'Restore did not restore search/pin entry');

// Public bearer links disappear without losing or revoking their persisted evidence.
$pdo->exec('CREATE TABLE tenant_tender_approvals(id INT PRIMARY KEY,tenant_id INT,tender_id INT,status VARCHAR(20),mode VARCHAR(20),created_at DATETIME)');
$pdo->exec("INSERT INTO tenant_tender_approvals VALUES(1,$w,1,'approved','any',NOW())");
$pdo->exec('CREATE TABLE tenant_tender_public_links(id INT PRIMARY KEY,tenant_id INT,tender_id INT,approval_id INT,token_hash CHAR(64),storage_path TEXT,file_name TEXT,size_bytes INT,package_sha256 CHAR(64),expires_at DATETIME,revoked_at DATETIME)');
$token=str_repeat('a',64);$hash=hash('sha256',$token);
$pdo->exec("INSERT INTO tenant_tender_public_links VALUES(1,$w,1,1,'$hash','synthetic.zip','evidence.zip',100,'".str_repeat('b',64)."','2099-01-01',NULL)");
$linkBefore=$pdo->query('SELECT * FROM tenant_tender_public_links')->fetchAll();
$approvalBefore=$pdo->query('SELECT * FROM tenant_tender_approvals')->fetchAll();
$change(2,$w,1);
$linkService=new App\Tenancy\TenantTenderPublicLink($pdo,dirname(__DIR__,2));
try{$linkService->publicAccess(1,$token,'download','synthetic.example.invalid');throw new RuntimeException('Trashed public package accessible');}
catch(DomainException $error){repairAssert(str_contains($error->getMessage(),'Datensatz'),'Public link got past trash lookup');}
$change(2,$w,1,true);
repairAssert($linkBefore===$pdo->query('SELECT * FROM tenant_tender_public_links')->fetchAll(),'Customer link evidence changed');
repairAssert($approvalBefore===$pdo->query('SELECT * FROM tenant_tender_approvals')->fetchAll(),'Approval evidence changed');

// Historical round numbers stay intact; an active successor remains usable.
$pdo->exec('ALTER TABLE tenders MODIFY id INT NOT NULL AUTO_INCREMENT, ADD created_by INT, ADD updated_by INT');
$pdo->exec('CREATE TABLE tenant_tender_write_audit(id INT PRIMARY KEY AUTO_INCREMENT,tenant_id INT,tender_id INT,actor_id INT,request_key CHAR(32),operation VARCHAR(30),old_data LONGTEXT,new_data LONGTEXT)');
$rounds=new App\Tenancy\TenantTenderCustomerRound($pdo);
$initialSeries=$rounds->series(2,$w,1);
repairAssert(!array_key_exists('trashed',$initialSeries['rows'][0]),'Untouched round hashes changed');
$next=$rounds->create(2,$w,1,$rounds->version(2,$w,1),bin2hex(random_bytes(16)),'Second round','2027-01-05T12:00','Synthetic new round');
$change(2,$w,1);
$series=$rounds->series(2,$w,$next);
repairAssert($series['root_id']===1 && $series['latest_id']===$next && $series['rows'][0]['trashed']===true,'Trashed root breaks active round');
$third=$rounds->create(2,$w,$next,$rounds->version(2,$w,$next),bin2hex(random_bytes(16)),'Third round','2027-01-06T12:00','Synthetic continuation');
repairAssert($rounds->series(2,$w,$third)['rows'][2]['number']===3,'Round numbering lost after trash');
$change(2,$w,$third);
trashReject(fn()=>$rounds->create(2,$w,$next,$rounds->version(2,$w,$next),bin2hex(random_bytes(16)),'Wrong fourth','2027-01-07T12:00','Must restore latest first'),'Trashed latest allowed duplicate successor');
$change(2,$w,1,true);$change(2,$w,$third,true);

// A still-running legacy request serializes with a trash operation.
$other=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$held=TenantTenderTrash::acquire($other,$next);
try{trashReject(fn()=>$change(2,$w,$next),'Concurrent legacy request was bypassed');}
finally{TenantTenderTrash::release($other,$held);}
$change(2,$w,$next);$change(2,$w,$next,true);
