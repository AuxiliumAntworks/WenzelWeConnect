<?php
declare(strict_types=1);
// SQLite exercises the real projection SQL. Authorization boundaries are explicit test doubles;
// production permission/revocation coverage belongs to tenant_tender_detail_mariadb_test.php.
namespace App\Tenancy {
    final class TenantTenderWorkspace {
        public function __construct(private \PDO $pdo) {}
        public function find(int $actor,int $tenant,int $id): array {
            if($actor!==1)throw new \DomainException('Denied');
            $s=$this->pdo->prepare('SELECT * FROM tenders WHERE id=? AND tenant_id=?');$s->execute([$id,$tenant]);return $s->fetch(\PDO::FETCH_ASSOC)?:throw new \DomainException('Denied');
        }
        public function statuses(bool $editable=true):array{return ['draft'=>'Entwurf','submitted'=>'Abgegeben','lost'=>'Verloren'];}
    }
    final class TenantScopeReadFilter {
        public static function forUser(int $actor,int $tenant,string $scope,string $prefix=''):array{return ['where'=>'CAST(:'.$prefix.'actor AS INTEGER)=1','params'=>[':'.$prefix.'actor'=>$actor]];}
    }
}
namespace {
    require dirname(__DIR__).'/app/Core/DatabaseSchema.php';
    require dirname(__DIR__).'/app/Tenancy/TenantTenderActivity.php';
    function check(bool $ok,string $message):void{if(!$ok)throw new \RuntimeException($message);}
    $pdo=class_exists('Pdo\\Sqlite')?new Pdo\Sqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]):new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    if(method_exists($pdo,'createFunction'))$pdo->createFunction('JSON_UNQUOTE',static fn($v)=>$v,1);
    else $pdo->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>$v,1);
    $pdo->exec('CREATE TABLE tenders(id INTEGER PRIMARY KEY,tenant_id INTEGER); INSERT INTO tenders VALUES(1,1),(2,2); CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT); INSERT INTO users VALUES(1,\'Testperson\')');
    $projection=new App\Tenancy\TenantTenderActivity($pdo);
    check($projection->listing(1,1,1)===[],'Optional missing history tables fail');
    $schemas=[
        'tender_activity_log'=>'id INTEGER,tender_id INTEGER,actor_user_id INTEGER,event_type TEXT,message TEXT,metadata_json TEXT,created_at TEXT',
        'tenant_tender_write_audit'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,actor_id INTEGER,request_key TEXT,operation TEXT,old_data TEXT,new_data TEXT,occurred_at TEXT',
        'tender_documents'=>'id INTEGER,tender_id INTEGER,document_group TEXT,version_no INTEGER',
        'tenant_tender_document_writes'=>'document_id INTEGER,tenant_id INTEGER,tender_id INTEGER,actor_id INTEGER,occurred_at TEXT',
        'tenant_tender_document_removals'=>'document_id INTEGER,tenant_id INTEGER,tender_id INTEGER,actor_id INTEGER,occurred_at TEXT',
        'tenant_tender_request_writes'=>'request_id INTEGER,tenant_id INTEGER,tender_id INTEGER,actor_id INTEGER,occurred_at TEXT',
        'tenant_tender_request_changes'=>'id INTEGER,request_id INTEGER,tenant_id INTEGER,tender_id INTEGER,actor_id INTEGER,operation TEXT,after_values TEXT,occurred_at TEXT',
        'tenant_tender_approvals'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,requested_by INTEGER,mode TEXT,created_at TEXT',
        'tenant_tender_approval_decisions'=>'approval_id INTEGER,user_id INTEGER,status TEXT,note TEXT,decided_at TEXT',
        'tenant_tender_submissions'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,submitted_by INTEGER,channel TEXT,submitted_at TEXT,recorded_at TEXT',
        'tenant_tender_submission_withdrawals'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,withdrawn_by INTEGER,submission_id INTEGER,reason TEXT,withdrawn_at TEXT',
        'tenant_tender_results'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,recorded_by INTEGER,outcome TEXT,request_key TEXT,recorded_at TEXT',
        'tenant_tender_result_withdrawals'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,withdrawn_by INTEGER,result_id INTEGER,reason TEXT,withdrawn_at TEXT',
        'tenant_tender_archives'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,created_by INTEGER,created_at TEXT',
        'tenant_tender_deliveries'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,actor_id INTEGER,status TEXT,created_at TEXT,completed_at TEXT,reconciled_by INTEGER,reconciled_at TEXT,reconciliation TEXT,reconciliation_reason TEXT',
        'tenant_tender_public_links'=>'id INTEGER,tenant_id INTEGER,tender_id INTEGER,created_by INTEGER,created_at TEXT,revoked_by INTEGER,revoked_at TEXT,revoke_reason TEXT',
    ];
    foreach($schemas as $table=>$schema)$pdo->exec('CREATE TABLE '.$table.'('.$schema.')');
    $insert=static function(string $table,array $row)use($pdo):void{$s=$pdo->prepare('INSERT INTO '.$table.'('.implode(',',array_keys($row)).') VALUES('.implode(',',array_fill(0,count($row),'?')).')');$s->execute(array_values($row));};
    $base=['tenant_id'=>1,'tender_id'=>1,'actor_id'=>1,'occurred_at'=>'2026-10-01 10:00:00.000001'];
    foreach(['create','edit','no_review','reopen','new_round','not_offer','resume','reminder','status'] as $i=>$operation)$insert('tenant_tender_write_audit',$base+['id'=>$i+1,'operation'=>$operation,'request_key'=>'key-'.$operation,'old_data'=>'{"status_code":"submitted","password":"SECRET"}','new_data'=>'{"status_code":"lost","reason":"Nachtrag <prüfen>","token":"SECRET"}']);
    $insert('tender_activity_log',['id'=>1,'tender_id'=>1,'actor_user_id'=>1,'event_type'=>'documents.uploaded','message'=>'2 Dokument(e) hochgeladen','metadata_json'=>'{"tenant":1,"document_ids":[1,2],"payload":"SECRET"}','created_at'=>'2026-10-01 10:00:00']);
    foreach([1,2,3,4] as $id){$insert('tender_documents',['id'=>$id,'tender_id'=>1,'document_group'=>$id===3?'final':'original','version_no'=>$id===4?2:1]);$insert('tenant_tender_document_writes',$base+['document_id'=>$id]);}
    $insert('tenant_tender_document_removals',$base+['document_id'=>4]);
    $insert('tenant_tender_request_writes',$base+['request_id'=>1]);
    foreach(['edit','cancel','activate','withdraw','reply','accept_result'] as $i=>$operation)$insert('tenant_tender_request_changes',$base+['id'=>$i+1,'request_id'=>1,'operation'=>$operation,'after_values'=>'{"reason":"Frist geändert","message_text":"SECRET"}']);
    foreach([1=>'all',2=>'none'] as $id=>$mode)$insert('tenant_tender_approvals',['id'=>$id,'tenant_id'=>1,'tender_id'=>1,'requested_by'=>1,'mode'=>$mode,'created_at'=>'2026-10-01 11:00:00.123456']);
    foreach(['approved','rejected','pending','not_required'] as $i=>$status)$insert('tenant_tender_approval_decisions',['approval_id'=>1,'user_id'=>1,'status'=>$status,'note'=>'SECRET','decided_at'=>$i<2?'2026-10-01 11:30:00.123456':null]);
    $insert('tenant_tender_submissions',['id'=>1,'tenant_id'=>1,'tender_id'=>1,'submitted_by'=>1,'channel'=>'portal','submitted_at'=>'2026-10-01 12:00:00','recorded_at'=>'2026-10-01 12:30:00.000001']);
    $insert('tenant_tender_submission_withdrawals',['id'=>1,'tenant_id'=>1,'tender_id'=>1,'withdrawn_by'=>1,'submission_id'=>1,'reason'=>'Falscher Stand','withdrawn_at'=>'2026-10-01 13:00:00.000001']);
    foreach([1=>'key-status',2=>'separate-result'] as $id=>$key)$insert('tenant_tender_results',['id'=>$id,'tenant_id'=>1,'tender_id'=>1,'recorded_by'=>1,'outcome'=>'lost','request_key'=>$key,'recorded_at'=>'2026-10-01 14:00:00']);
    $insert('tenant_tender_result_withdrawals',['id'=>1,'tenant_id'=>1,'tender_id'=>1,'withdrawn_by'=>1,'result_id'=>2,'reason'=>'Korrektur','withdrawn_at'=>'2026-10-01 14:30:00']);
    $insert('tenant_tender_archives',['id'=>1,'tenant_id'=>1,'tender_id'=>1,'created_by'=>1,'created_at'=>'2026-10-01 15:00:00']);
    $insert('tenant_tender_deliveries',['id'=>1,'tenant_id'=>1,'tender_id'=>1,'actor_id'=>1,'status'=>'sent','created_at'=>'2026-10-01 15:30:00','completed_at'=>'2026-10-01 15:30:01']);
    $insert('tenant_tender_deliveries',['id'=>2,'tenant_id'=>1,'tender_id'=>1,'actor_id'=>1,'status'=>'failed','created_at'=>'2026-10-01 15:31:00','completed_at'=>'2026-10-01 15:32:00','reconciled_at'=>'2026-10-01 15:32:00','reconciled_by'=>1,'reconciliation'=>'confirmed_failed','reconciliation_reason'=>'Nicht versendet']);
    $insert('tenant_tender_public_links',['id'=>1,'tenant_id'=>1,'tender_id'=>1,'created_by'=>1,'created_at'=>'2026-10-01 16:00:00','revoked_by'=>1,'revoked_at'=>'2026-10-01 17:00:00','revoke_reason'=>'Zurückgenommen']);
    // Foreign history and inconsistent tenant/parent references must never be projected.
    $insert('tenant_tender_write_audit',array_replace($base,['id'=>99,'tenant_id'=>2,'operation'=>'create','new_data'=>'{"reason":"FOREIGN"}']));
    $insert('tender_activity_log',['id'=>2,'tender_id'=>2,'event_type'=>'foreign','message'=>'FOREIGN','created_at'=>'2026-10-02 00:00:00']);
    $events=$projection->listing(1,1,1);$types=array_count_values(array_column($events,'event_type'));
    foreach(['tender.create','tender.edit','tender.reopen','tender.no_review','tender.new_round','tender.reminder','status','price_request.created','price_request.edit','price_request.cancel','price_request.activate','price_request.withdraw','price_request.reply','price_request.accept_result','document.removed','approval.requested','approval.approved','approval.rejected','submission.recorded','submission.withdrawn','result.recorded','result.withdrawn','archive.created','delivery.sent','delivery.reconciled','customer_link.created','customer_link.revoked'] as $type)check(($types[$type]??0)===($type==='status'?3:1),'Missing/duplicate event '.$type);
    check(($types['document.uploaded']??0)===2&&($types['documents.uploaded']??0)===1,'Batch/individual upload dedup failed');
    check(count($events)>30,'History still truncated at 30');
    check(!str_contains(json_encode($events),'SECRET')&&!str_contains(json_encode($events),'FOREIGN'),'Payload/foreign history leak');
    check($events[0]['event_type']==='customer_link.revoked','Chronological ordering incorrect');
    check($events===$projection->listing(1,1,1),'Read/replay changes history or same-time ordering');
    $serialized=json_encode($events,JSON_UNESCAPED_UNICODE);
    check(str_contains($serialized,'Falscher Stand')&&str_contains($serialized,'Freigabe zurückgenommen'),'Withdrawal reasons/actions missing');
    check(str_contains($serialized,'Abgegeben am 01.10.2026 12:00'),'Actual and recorded submission times confused');
    foreach([[2,1,1],[1,2,1],[1,1,2]] as $args){try{$projection->listing(...$args);throw new RuntimeException('Unauthorized read allowed');}catch(DomainException){}}
    function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
    $activity=$events;ob_start();require dirname(__DIR__).'/app/Views/tenders/detail-activity.php';$html=ob_get_clean();
    check(str_contains($html,'&lt;prüfen&gt;')&&!str_contains($html,'<prüfen>'),'History output is not escaped');
    echo 'Activity projection: all process stages, withdrawals, exact deduplication, stable full chronology, tenant joins, safe fields and escaped rendering passed (SQLite; authorization boundary doubled).'.PHP_EOL;
}
