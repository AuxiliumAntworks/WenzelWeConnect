<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Ends a participation cycle without rewriting its decisions, files or receipts. */
final class TenantTenderParticipation
{
    public function __construct(private PDO $pdo) {}

    public function version(int $actor,int $tenant,int $tender): string
    {
        $parent=(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT MAX(id) FROM tenant_tender_write_audit WHERE tenant_id=? AND tender_id=?');$s->execute([$tenant,$tender]);
        return hash('sha256',json_encode([$parent,(int)$s->fetchColumn()],JSON_THROW_ON_ERROR));
    }

    /** Internal SQL projection. Only fixed, developer-owned aliases are accepted. */
    public static function activeRoundSql(string $alias): string
    {
        if(!in_array($alias,['s','a'],true))throw new \LogicException('Invalid participation alias.');
        $round=$alias==='s'?'approval_id':'id';
        return "NOT EXISTS (SELECT 1 FROM tenant_tender_write_audit participation_end WHERE participation_end.tenant_id={$alias}.tenant_id AND participation_end.tender_id={$alias}.tender_id AND participation_end.operation='not_offer' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(participation_end.new_data,'$.round_id')) AS UNSIGNED)>={$alias}.{$round})";
    }

    /** Internal projection; caller must authorize the parent before using it. */
    public function record(int $tenant,int $tender,int $round): ?array
    {
        $s=$this->pdo->prepare("SELECT a.actor_id,a.occurred_at,a.new_data,u.name AS actor_name FROM tenant_tender_write_audit a LEFT JOIN users u ON u.id=a.actor_id WHERE a.tenant_id=? AND a.tender_id=? AND a.operation='not_offer' AND JSON_UNQUOTE(JSON_EXTRACT(a.new_data,'$.round_id'))=? ORDER BY a.id DESC LIMIT 1");
        $s->execute([$tenant,$tender,$round]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)return null;
        $data=json_decode($row['new_data'],true,512,JSON_THROW_ON_ERROR);
        return ['actor_id'=>(int)$row['actor_id'],'actor_name'=>$row['actor_name'],'occurred_at'=>$row['occurred_at'],'reason'=>$data['reason']];
    }

    public function change(int $actor,int $tenant,int $tender,string $operation,string $expected,string $key,string $reason): void
    {
        $reason=$operation==='not_offer'?self::notOfferedReason($reason):trim($reason);
        if(!in_array($operation,['not_offer','resume'],true)||!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason)||($operation==='resume'&&$reason===''))throw new InvalidArgumentException('Begründung prüfen (maximal 1.000 Zeichen; zur Wiederaufnahme erforderlich).');
        $request=['expected'=>$expected,'reason'=>$reason];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT tender_id,operation,new_data FROM tenant_tender_write_audit WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){$saved=json_decode($prior['new_data'],true,512,JSON_THROW_ON_ERROR);
                // Previously completed status forms used this fixed reason. Keep exact retries compatible.
                if($operation==='not_offer'&&$reason===''&&($saved['reason']??null)==='Status auf Nicht angeboten gesetzt.')$request['reason']=$saved['reason'];
                if((int)$prior['tender_id']!==$tender||$prior['operation']!==$operation||array_intersect_key($saved,$request)!==$request)throw new PermissionConflict('Formular bereits anders verwendet.');$this->pdo->commit();return;}
            if(!hash_equals($this->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Ausschreibung wurde inzwischen geändert. Bitte neu laden.');
            if($operation==='not_offer'){
                if($parent['status_code']==='not_offered')throw new DomainException('Die Teilnahme ist bereits beendet.');
                $this->stopInTransaction($actor,$tenant,$tender,$key,$parent,$request);
            }else{
                if(!in_array($parent['status_code'],['not_offered','done'],true))throw new DomainException('Nur eine beendete Teilnahme oder ein fertiger Stand ohne aktuelle Freigabe/Abgabe kann wieder aufgenommen werden.');
                $resetDone=$parent['status_code']==='done';
                if($resetDone){
                    if(preg_match('/^\s*$/u',$reason))throw new InvalidArgumentException('Bitte eine Begründung für das Zurücksetzen auf Entwurf angeben.');
                    (new TenantTenderDraftReset($this->pdo))->assertUnbound($tenant,$tender);
                }
                $s=$this->pdo->prepare("SELECT id FROM tenant_tender_deliveries WHERE tenant_id=? AND tender_id=? AND status IN ('sending','uncertain') LIMIT 1 FOR UPDATE");$s->execute([$tenant,$tender]);
                if($s->fetchColumn())throw new PermissionConflict('Vor der Wiederaufnahme den noch laufenden oder ungeklärten E-Mail-Versand in Schritt 7 klären.');
                $s=$this->pdo->prepare('SELECT id FROM tenant_tender_approvals WHERE tenant_id=? AND tender_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE');$s->execute([$tenant,$tender]);$priorRound=(int)$s->fetchColumn();
                if(!$resetDone&&!$this->record($tenant,$tender,$priorRound))$this->stopInTransaction($actor,$tenant,$tender,substr(hash('sha256',$key.':legacyclose'),0,32),$parent,['expected'=>$expected,'reason'=>'Bestehenden Status Nicht angeboten vor der Wiederaufnahme abgeschlossen.']);
                $this->audit($actor,$tenant,$tender,$key,'resume',$parent,$request+['status_code'=>'draft']);
                $this->pdo->prepare("UPDATE tenders SET status_code='draft',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?")->execute([$actor,$tenant,$tender]);
            }
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    /** Also used by the existing status dropdown, inside its authorized parent transaction. */
    public function stopInTransaction(int $actor,int $tenant,int $tender,string $key,array $parent,array $request): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Participation requires parent transaction.');
        $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);$workspace->find($actor,$tenant,$tender,true);
        $s=$this->pdo->prepare('SELECT id FROM tenant_tender_approvals WHERE tenant_id=? AND tender_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE');$s->execute([$tenant,$tender]);$round=(int)$s->fetchColumn();
        $reason=self::notOfferedReason($request['reason']);
        if($reason==='')throw new InvalidArgumentException('Bitte einen Grund für den Status „Nicht angeboten“ angeben.');
        $request['reason']=$reason;
        $s=$this->pdo->prepare("SELECT * FROM tender_price_requests WHERE tender_id=? AND (status_code IS NULL OR status_code NOT IN ('accepted','done','declined','not_usable','cancelled','withdrawn')) FOR UPDATE");$s->execute([$tender]);
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){
            $status=$row['status_code']==='draft'?'cancelled':'withdrawn';$operation=$status==='cancelled'?'cancel':'withdraw';
            $this->pdo->prepare('UPDATE tender_price_requests SET status_code=?,updated_at=NOW() WHERE id=? AND tender_id=?')->execute([$status,$row['id'],$tender]);
            $after=['status_code'=>$status,'reason'=>$reason];$changeKey=substr(hash('sha256',$key.':request:'.$row['id']),0,32);
            $change=$this->pdo->prepare('INSERT INTO tenant_tender_request_changes(tenant_id,tender_id,request_id,actor_id,request_key,payload_hash,operation,before_values,after_values) VALUES(?,?,?,?,?,?,?,?,?)');
            $change->execute([$tenant,$tender,$row['id'],$actor,$changeKey,hash('sha256',json_encode($after,JSON_THROW_ON_ERROR)),$operation,json_encode($row,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
        }
        $this->pdo->prepare('UPDATE tenant_tender_public_links SET revoked_at=NOW(6),revoked_by=?,revoke_reason=? WHERE tenant_id=? AND tender_id=? AND revoked_at IS NULL')->execute([$actor,mb_substr($reason,0,1000),$tenant,$tender]);
        $this->audit($actor,$tenant,$tender,$key,'not_offer',$parent,$request+['round_id'=>$round,'status_code'=>'not_offered']);
        $this->pdo->prepare("UPDATE tenders SET status_code='not_offered',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?")->execute([$actor,$tenant,$tender]);
    }

    /** Normalize optional input before replay matching; require it only for a new transition. */
    public static function notOfferedReason(string $reason): string
    {
        if(!mb_check_encoding($reason,'UTF-8'))throw new InvalidArgumentException('Ungültiger Grund für „Nicht angeboten“.');
        $reason=preg_replace('/^\s+|\s+$/u','',$reason);
        if(mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Der Grund für „Nicht angeboten“ darf höchstens 1000 Zeichen und keine Steuerzeichen enthalten.');
        return $reason;
    }

    private function audit(int $actor,int $tenant,int $tender,string $key,string $operation,array $before,array $after): void
    {
        $s=$this->pdo->prepare('INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,?,?,?)');
        $s->execute([$tenant,$tender,$actor,$key,$operation,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
    }

    public function evidence(int $actor,int $tenant,int $tender,string $root): array
    {
        (new TenantTenderDocuments($this->pdo,$root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT s.id,s.approval_id,s.channel,s.destination,s.external_reference,s.note,s.submitted_at,s.package_sha256,w.withdrawn_at FROM tenant_tender_submissions s LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id WHERE s.tenant_id=? AND s.tender_id=? AND NOT ('.self::activeRoundSql('s').') ORDER BY s.id DESC');$s->execute([$tenant,$tender]);$submissions=$s->fetchAll(PDO::FETCH_ASSOC);
        $s=$this->pdo->prepare('SELECT r.id,r.submission_id,r.outcome,r.external_reference,r.reason,r.note,r.decided_at,w.withdrawn_at FROM tenant_tender_results r JOIN tenant_tender_submissions s ON s.id=r.submission_id AND s.tenant_id=r.tenant_id AND s.tender_id=r.tender_id LEFT JOIN tenant_tender_result_withdrawals w ON w.result_id=r.id WHERE r.tenant_id=? AND r.tender_id=? AND NOT ('.self::activeRoundSql('s').') ORDER BY r.id DESC');$s->execute([$tenant,$tender]);
        return ['submissions'=>$submissions,'results'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function history(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $s=$this->pdo->prepare("SELECT a.operation,a.occurred_at,a.new_data,u.name AS actor_name FROM tenant_tender_write_audit a LEFT JOIN users u ON u.id=a.actor_id WHERE a.tenant_id=? AND a.tender_id=? AND a.operation IN ('not_offer','resume') ORDER BY a.id DESC");$s->execute([$tenant,$tender]);
        return array_map(static function(array $row):array{$data=json_decode($row['new_data'],true,512,JSON_THROW_ON_ERROR);unset($row['new_data']);return $row+['reason'=>$data['reason']];},$s->fetchAll(PDO::FETCH_ASSOC));
    }
}
