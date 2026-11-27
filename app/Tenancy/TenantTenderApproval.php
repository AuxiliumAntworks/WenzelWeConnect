<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Auth\SysadminAccess;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Internal, per-round decisions. No customer submission; reviewer notifications are planned here and sent after commit (27.11.2026). */
final class TenantTenderApproval
{
    public function __construct(private PDO $pdo,private string $root) {}
    public function decisionAllowed(int $actor,int $tenant,int $tender): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'tenders.approval','approval_',3);
        $s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);return true;}catch(DomainException){return false;}
    }
    public function people(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $s=$this->pdo->prepare("SELECT u.id,u.name,u.email AS subline FROM users u
            WHERE u.status='active' AND (".SysadminAccess::USER_SQL." OR EXISTS (
                SELECT 1 FROM user_tenant_memberships m
                WHERE m.user_id=u.id AND m.tenant_id=? AND m.status='active'
            )) ORDER BY u.name,u.id");
        $s->execute([$tenant]);
        return array_values(array_filter($s->fetchAll(PDO::FETCH_ASSOC),fn($u)=>$this->decisionAllowed((int)$u['id'],$tenant,$tender)));
    }
    public function current(int $actor,int $tenant,int $tender): ?array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT id,mode,status,created_at,completed_at,requested_by FROM tenant_tender_approvals WHERE tenant_id=? AND tender_id=? ORDER BY id DESC LIMIT 1');$s->execute([$tenant,$tender]);$round=$s->fetch(PDO::FETCH_ASSOC);if(!$round)return null;
        $s=$this->pdo->prepare('SELECT d.user_id,d.status,d.note,d.decided_at,u.name FROM tenant_tender_approval_decisions d LEFT JOIN users u ON u.id=d.user_id WHERE d.approval_id=? ORDER BY d.user_id');$s->execute([$round['id']]);$round['decisions']=$s->fetchAll(PDO::FETCH_ASSOC);
        $reopened=(new TenantTenderReopen($this->pdo,$this->root))->record($tenant,$tender,(int)$round['id']);
        if($reopened){$round['status']='withdrawn';$round['reopened']=$reopened;}
        $stopped=(new TenantTenderParticipation($this->pdo))->record($tenant,$tender,(int)$round['id']);
        if($stopped){$round['status']='stopped';$round['stopped']=$stopped;}
        return $round;
    }
    public function version(int $actor,int $tenant,int $tender): string
    {
        $row=(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $text=(new TenantTenderResultText($this->pdo,$this->root))->revision($actor,$tenant,$tender);
        if($text!==null)$row['result_text']=$text;
        return hash('sha256',json_encode([$row,$this->current($actor,$tenant,$tender)],JSON_THROW_ON_ERROR));
    }
    private function snapshot(int $actor,int $tenant,int $tender): array
    {
        $documents=new TenantTenderDocuments($this->pdo,$this->root);$row=$documents->authorize($actor,$tenant,$tender);
        // Visibility revisions invalidate forms, never immutable approval content.
        unset($row['status_code'],$row['updated_at'],$row['_trash_revision']);
        $manifest=[];
        foreach($documents->listing($actor,$tenant,$tender,false) as $document)if($document['document_group']==='final'&&empty($document['successor_id'])){
            if(count($manifest)>=100)throw new DomainException('Zu viele finale Dokumente.');
            $manifest[]=$documents->attachmentSnapshot($actor,$tenant,$tender,(int)$document['id'])+['name'=>$document['original_name'],'version'=>(int)$document['version_no']];
        }
        $resultText=(new TenantTenderResultText($this->pdo,$this->root))->current($actor,$tenant,$tender);
        if(!$manifest&&empty($resultText['body']))throw new DomainException('Finale Dokumente oder Ergebnistext fehlen.');
        if(!empty($resultText['body']))$row['result_text']=['id'=>$resultText['id'],'hash'=>$resultText['content_hash']];
        $s=$this->pdo->prepare('SELECT id,reference_text,description,assigned_user_id,status_code,accepted_message_id,accepted_by,accepted_at,updated_at FROM tender_price_requests WHERE tender_id=? ORDER BY id');$s->execute([$tender]);$requests=$s->fetchAll(PDO::FETCH_ASSOC);
        $s=$this->pdo->prepare('SELECT COALESCE(MAX(id),0) FROM tenant_tender_request_changes WHERE tenant_id=? AND tender_id=?');$s->execute([$tenant,$tender]);
        $revision=$s->fetchColumn();
        $snapshot=['hash'=>hash('sha256',json_encode([$row,$requests,$revision,$manifest],JSON_THROW_ON_ERROR)),'manifest'=>$manifest];
        // Pre-category approvals hashed the same projection without category_code.
        // Only an actually empty category can reproduce that old, immutable hash.
        if(($row['category_code']??null)===null){
            unset($row['category_code']);
            $snapshot['legacy_hash']=hash('sha256',json_encode([$row,$requests,$revision,$manifest],JSON_THROW_ON_ERROR));
        }
        return $snapshot;
    }
    private function matchesSnapshot(string $expected,array $snapshot): bool
    {
        return hash_equals($expected,$snapshot['hash'])||(isset($snapshot['legacy_hash'])&&hash_equals($expected,$snapshot['legacy_hash']));
    }
    public function request(int $actor,int $tenant,int $tender,string $expected,string $key,string $mode,array $people): int
    {
        if(!in_array($mode,['any','all'],true)||!preg_match('/^[a-f0-9]{32}$/D',$key)||!$people||count($people)>100)throw new InvalidArgumentException('Freigaberegel und Prüfer auswählen.');
        foreach($people as $person)if(filter_var($person,FILTER_VALIDATE_INT)===false||(int)$person<1)throw new InvalidArgumentException('Ungültiger Prüfer.');
        $people=array_values(array_unique(array_map('intval',$people)));sort($people);
        $payload=hash('sha256',json_encode([$tender,$expected,$mode,$people],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);$row=$workspace->find($actor,$tenant,$tender,true);
            (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
            foreach($people as $person)if(!$this->decisionAllowed($person,$tenant,$tender))throw new DomainException('Ein Prüfer hat keine aktuelle Freigabe- oder Dokumentleseberechtigung.');
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_tender_approvals WHERE tenant_id=? AND requested_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Formular bereits anders verwendet.');$this->pdo->commit();return (int)$prior['id'];}
            if(!hash_equals($this->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Freigabestand geändert. Bitte neu laden.');
            $latest=$this->current($actor,$tenant,$tender);if($latest&&!in_array($latest['status'],['rejected','withdrawn','stopped'],true))throw new DomainException('Eine laufende oder erteilte Freigabe ist bereits vorhanden.');
            $check=(new TenantTenderApprovalReadiness($this->pdo,$this->root))->inspect($actor,$tenant,$tender);if(!$check['ready'])throw new DomainException(implode(' ',$check['blockers']));
            $snapshot=$this->snapshot($actor,$tenant,$tender);
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_approvals(tenant_id,tender_id,requested_by,request_key,payload_hash,mode,status,previous_status,snapshot_hash,document_manifest) VALUES(?,?,?,?,?,?,'pending',?,?,?)");$s->execute([$tenant,$tender,$actor,$key,$payload,$mode,$row['status_code'],$snapshot['hash'],json_encode($snapshot['manifest'],JSON_THROW_ON_ERROR)]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_approvals WHERE tenant_id=? AND requested_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$id=(int)$s->fetchColumn();
            foreach($people as $person)$this->pdo->prepare('INSERT INTO tenant_tender_approval_decisions(approval_id,user_id) VALUES(?,?)')->execute([$id,$person]);
            $this->pdo->prepare("UPDATE tenders SET status_code='approval',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?")->execute([$actor,$tenant,$tender]);
            // Nutzerauftrag 27.11.2026: reviewer mail is planned atomically with the round.
            (new TenantTenderApprovalNotification($this->pdo,$this->root))->plan($actor,$tenant,$tender,$id,$mode);
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    /** Downloads only the latest approved, still locked and unchanged document stand. */
    public function approvedDownload(int $actor,int $tenant,int $tender,int $roundId): array
    {
        return $this->downloadPackage($actor,$tenant,$tender,$roundId,true);
    }

    /** Immutable result package, with or without an actual review decision. */
    public function packageDownload(int $actor,int $tenant,int $tender,int $roundId,?array $selectedIds=null): array
    {
        return $this->downloadPackage($actor,$tenant,$tender,$roundId,false,$selectedIds);
    }

    private function downloadPackage(int $actor,int $tenant,int $tender,int $roundId,bool $reviewed,?array $selectedIds=null): array
    {
        if($roundId<1)throw new InvalidArgumentException('Ungültige Freigaberunde.');
        $ownsTransaction=!$this->pdo->inTransaction();
        if($ownsTransaction){$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();}
        try{
            $documents=new TenantTenderDocuments($this->pdo,$this->root);$parent=$documents->authorize($actor,$tenant,$tender);
            $s=$this->pdo->prepare('SELECT id,status,snapshot_hash,document_manifest FROM tenant_tender_approvals WHERE tenant_id=? AND tender_id=? ORDER BY id DESC LIMIT 1');$s->execute([$tenant,$tender]);$round=$s->fetch(PDO::FETCH_ASSOC);
            if(!$round||(int)$round['id']!==$roundId||!in_array($round['status'],$reviewed?['approved']:['approved','prepared'],true)||(new TenantTenderReopen($this->pdo,$this->root))->record($tenant,$tender,$roundId)||(new TenantTenderParticipation($this->pdo))->record($tenant,$tender,$roundId)||!in_array($parent['status_code'],['approval','submitted','won','lost'],true))throw new DomainException('Dieser Dokumentstand ist nicht als aktuelles Ergebnispaket verfügbar.');
            $snapshot=$this->snapshot($actor,$tenant,$tender);
            if(!$this->matchesSnapshot($round['snapshot_hash'],$snapshot)||$round['document_manifest']!==json_encode($snapshot['manifest'],JSON_THROW_ON_ERROR))throw new PermissionConflict('Der freigegebene Stand wurde verändert. Kein Paketdownload möglich.');
            $resultText=(new TenantTenderResultText($this->pdo,$this->root))->current($actor,$tenant,$tender);
            $file=$selectedIds===[]||(!$snapshot['manifest']&&$selectedIds===null)?['bytes'=>'']:$documents->groupDownload($actor,$tenant,$tender,'final',true,$selectedIds);
            if($selectedIds===null&&!empty($resultText['body']))$file['bytes']=\App\Services\TenderResultTextContent::package($file['bytes'],$resultText['resolved_body']);
            $file['name']='ausschreibung-'.$tender.($round['status']==='approved'?'-freigabe-':'-ergebnis-').$roundId.'.zip';
            if($ownsTransaction)$this->pdo->commit();return $file;
        }catch(\Throwable $error){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    /** Only a resolved approval step may expose submission actions. */
    public function submissionRound(int $actor,int $tenant,int $tender): ?int
    {
        $row=(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $round=$this->current($actor,$tenant,$tender);
        if(!$round||!in_array($round['status'],['approved','prepared'],true)||$row['status_code']!=='approval')return null;
        $check=(new TenantTenderDocuments($this->pdo,$this->root))->contentCheck($actor,$tenant,$tender);
        return $check['blockers']?null:(int)$round['id'];
    }

    /** Submission never silently confirms that review is unnecessary. */
    public function prepareSubmission(int $actor,int $tenant,int $tender,int $roundId,string $expected,string $key): int
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Submission check requires transaction.');
        (new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);
        if(!hash_equals($this->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Dokumentstand geändert. Bitte neu laden.');
        if($roundId<1||$this->submissionRound($actor,$tenant,$tender)!==$roundId)throw new DomainException('Zuerst Freigabe klären oder ausdrücklich bestätigen, dass keine Freigabe nötig ist.');
        return $roundId;
    }

    /** Explicit, audited user decision. No reviewer decision is fabricated. */
    public function confirmNoApproval(int $actor,int $tenant,int $tender,string $expected,string $key): int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new InvalidArgumentException('Ungültige Bestätigung.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);$row=$workspace->find($actor,$tenant,$tender,true);
            (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
            $payload=hash('sha256',json_encode([$tender,$expected,'none'],JSON_THROW_ON_ERROR));
            $s=$this->pdo->prepare('SELECT id,payload_hash,mode FROM tenant_tender_approvals WHERE tenant_id=? AND requested_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if($prior['mode']!=='none'||!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Bestätigung bereits anders verwendet.');$this->pdo->commit();return (int)$prior['id'];}
            if(!hash_equals($this->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Dokumentstand geändert. Bitte neu laden.');
            $round=$this->current($actor,$tenant,$tender);
            if($round&&!in_array($round['status'],['withdrawn','rejected','stopped'],true))throw new DomainException('Eine begonnene Freigabe muss zuerst geklärt oder zur Bearbeitung geöffnet werden.');
            $check=(new TenantTenderApprovalReadiness($this->pdo,$this->root))->inspect($actor,$tenant,$tender);
            if(!$check['ready'])throw new DomainException(implode(' ',$check['blockers']));
            $policy=(new \App\Services\ApprovalRequirementService($this->pdo))->required($actor,'tenders',$tenant);
            $snapshot=$this->snapshot($actor,$tenant,$tender);
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_approvals(tenant_id,tender_id,requested_by,request_key,payload_hash,mode,status,previous_status,snapshot_hash,document_manifest,completed_at) VALUES(?,?,?,?,?,'none','prepared',?,?,?,NOW(6))");
            $s->execute([$tenant,$tender,$actor,$key,$payload,$row['status_code'],$snapshot['hash'],json_encode($snapshot['manifest'],JSON_THROW_ON_ERROR)]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_approvals WHERE tenant_id=? AND requested_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$roundId=(int)$s->fetchColumn();
            $audit=['round_id'=>$roundId,'approval_required'=>$policy,'confirmation'=>'no_approval_required'];
            $this->pdo->prepare("INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,'no_review',?,?)")->execute([$tenant,$tender,$actor,$key,json_encode($row,JSON_THROW_ON_ERROR),json_encode($audit,JSON_THROW_ON_ERROR)]);
            $this->pdo->prepare("UPDATE tenders SET status_code='approval',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?")->execute([$actor,$tenant,$tender]);
            $this->pdo->commit();return $roundId;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    public function decide(int $actor,int $tenant,int $tender,int $roundId,string $expected,string $key,string $decision,string $note): string
    {
        $note=trim($note);
        if(!in_array($decision,['approved','rejected'],true)||!preg_match('/^[a-f0-9]{32}$/D',$key)||!mb_check_encoding($note,'UTF-8')||mb_strlen($note)>1000||($decision==='rejected'&&$note===''))throw new InvalidArgumentException('Entscheidung und Begründung prüfen (maximal 1.000 Zeichen).');
        $payload=hash('sha256',json_encode([$roundId,$expected,$decision,$note],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$parent=$workspace->find($actor,$tenant,$tender,true);
            if(!$this->decisionAllowed($actor,$tenant,$tender))throw new DomainException('Keine aktuelle Freigabeberechtigung.');
            $s=$this->pdo->prepare('SELECT * FROM tenant_tender_approvals WHERE id=? AND tenant_id=? AND tender_id=? FOR UPDATE');$s->execute([$roundId,$tenant,$tender]);$round=$s->fetch(PDO::FETCH_ASSOC);if(!$round||!in_array($round['mode'],['any','all'],true))throw new DomainException('Freigabe nicht verfügbar.');
            $s=$this->pdo->prepare('SELECT * FROM tenant_tender_approval_decisions WHERE approval_id=? AND user_id=?');$s->execute([$roundId,$actor]);$own=$s->fetch(PDO::FETCH_ASSOC);if(!$own)throw new DomainException('Benutzer wurde nicht als Prüfer ausgewählt.');
            if($own['request_key']===$key){if(!hash_equals($own['payload_hash'],$payload))throw new PermissionConflict('Entscheidungsformular bereits anders verwendet.');$this->pdo->commit();return $round['status'];}
            $current=$this->current($actor,$tenant,$tender);
            if(!$current||(int)$current['id']!==$roundId||$current['status']!=='pending'||$round['status']!=='pending'||$own['status']!=='pending'||$parent['status_code']!=='approval')throw new DomainException('Diese Entscheidung ist nicht mehr offen.');
            if(!hash_equals($this->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Freigabestand geändert. Bitte neu laden.');
            if($decision==='approved')(new TenantTenderDocuments($this->pdo,$this->root))->requireDistinctContents($actor,$tenant,$tender);
            if(!$this->matchesSnapshot($round['snapshot_hash'],$this->snapshot($actor,$tenant,$tender)))throw new PermissionConflict('Der geprüfte Inhalt wurde verändert. Keine Freigabe möglich.');
            $this->pdo->prepare('UPDATE tenant_tender_approval_decisions SET status=?,note=?,request_key=?,payload_hash=?,decided_at=NOW(6) WHERE approval_id=? AND user_id=?')->execute([$decision,$note,$key,$payload,$roundId,$actor]);
            $s=$this->pdo->prepare("SELECT COUNT(*) FROM tenant_tender_approval_decisions WHERE approval_id=? AND status='pending'");$s->execute([$roundId]);$pending=(int)$s->fetchColumn();
            $final=($round['mode']==='all'&&$decision==='rejected')||($round['mode']==='any'&&$decision==='approved')||$pending===0;
            $outcome=$final?$decision:'pending';
            if($final){
                $this->pdo->prepare('UPDATE tenant_tender_approvals SET status=?,completed_at=NOW(6) WHERE id=?')->execute([$decision,$roundId]);
                $this->pdo->prepare("UPDATE tenant_tender_approval_decisions SET status='not_required' WHERE approval_id=? AND status='pending'")->execute([$roundId]);
                // Approval stays locked until a separately reviewed submission workflow.
                if($decision==='rejected')$this->pdo->prepare('UPDATE tenders SET status_code=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?')->execute([$round['previous_status'],$actor,$tenant,$tender]);
            }
            $this->pdo->commit();return $outcome;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
