<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Explicit manual status transitions; immutable submission evidence stays intact. */
final class TenantTenderStatus
{
    public function __construct(private PDO $pdo) {}

    public function options(array $row): array
    {
        $all=(new TenantTenderWorkspace($this->pdo))->statuses(false);
        $current=(string)$row['status_code'];
        if(!TenantTenderWorkspace::workflowLocked($current)){
            return (new TenantTenderWorkspace($this->pdo))->statuses()+[$current=>$all[$current]??$current];
        }
        $options=[$current=>$all[$current]??$current];
        if(in_array($current,['not_offered','done'],true))$options['draft']=$all['draft']??'Entwurf';
        if($current!=='not_offered')$options['not_offered']=$all['not_offered']??'Nicht angeboten';
        if($current==='submitted'){
            $options['won']=$all['won']??'Gewonnen';
            if($this->lostEnabled())$options['lost']=$all['lost']??'Verloren';
        }
        return $options;
    }

    /** Status-only counterpart of the capture form; leave all other tender fields intact. */
    public function changeManual(int $actor,int $tenant,int $tender,string $target,string $expected,string $key,string $reason=''): void
    {
        if($target==='not_offered'){$this->change($actor,$tenant,$tender,$target,$expected,$key,$reason);return;}
        if(!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new InvalidArgumentException('Ungültiger Statusbezug.');
        $payload=['expected'=>$expected,'status_code'=>$target];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT tender_id,operation,new_data FROM tenant_tender_write_audit WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if((int)$prior['tender_id']!==$tender||$prior['operation']!=='status'||json_decode($prior['new_data'],true,512,JSON_THROW_ON_ERROR)!==$payload)throw new PermissionConflict('Statusformular bereits anders verwendet.');$this->pdo->commit();return;}
            if(!hash_equals((new TenantTenderParticipation($this->pdo))->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Ausschreibung wurde inzwischen geändert. Bitte neu laden.');
            if(TenantTenderWorkspace::workflowLocked((string)$parent['status_code']))throw new DomainException('Dieser Stand benötigt den Freigabe-, Abgabe- oder Ergebnisablauf und ist hier nicht bearbeitbar.');
            if($target===$parent['status_code']){$this->pdo->commit();return;}
            if(!isset($workspace->statuses()[$target]))throw new InvalidArgumentException('Dieser Status muss über den zugehörigen Fachablauf gesetzt werden oder ist inaktiv.');
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,'status',?,?)");$s->execute([$tenant,$tender,$actor,$key,json_encode($parent,JSON_THROW_ON_ERROR),json_encode($payload,JSON_THROW_ON_ERROR)]);
            $this->pdo->prepare('UPDATE tenders SET status_code=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?')->execute([$target,$actor,$tenant,$tender]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    public function history(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $s=$this->pdo->prepare("SELECT a.old_data,a.new_data,a.occurred_at AS created_at,u.name AS user_name FROM tenant_tender_write_audit a LEFT JOIN users u ON u.id=a.actor_id WHERE a.tenant_id=? AND a.tender_id=? AND a.operation='status' ORDER BY a.id DESC LIMIT 30");$s->execute([$tenant,$tender]);
        $labels=(new TenantTenderWorkspace($this->pdo))->statuses(false);
        return array_map(static function(array $row)use($labels):array{
            $before=json_decode($row['old_data'],true,512,JSON_THROW_ON_ERROR);$after=json_decode($row['new_data'],true,512,JSON_THROW_ON_ERROR);
            return ['event_type'=>'status','created_at'=>$row['created_at'],'user_name'=>$row['user_name'],'message'=>'Status geändert: '.($labels[$before['status_code']]??$before['status_code']).' → '.($labels[$after['status_code']]??$after['status_code']).(($after['status_code']==='lost'&&($after['reason']??'')!=='')?' · Grund: '.$after['reason']:'')];
        },$s->fetchAll(PDO::FETCH_ASSOC));
    }

    public function change(int $actor,int $tenant,int $tender,string $target,string $expected,string $key,string $reason=''): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$expected))throw new InvalidArgumentException('Ungültiger Statusbezug.');
        $participation=new TenantTenderParticipation($this->pdo);
        if($target==='not_offered'&&$this->keepCurrent($actor,$tenant,$tender,$target,$expected))return;
        if($target==='not_offered'){$participation->change($actor,$tenant,$tender,'not_offer',$expected,$key,$reason);return;}
        if($target==='draft'){$participation->change($actor,$tenant,$tender,'resume',$expected,$key,$reason);return;}
        if($target==='lost'){
            if(!mb_check_encoding($reason,'UTF-8'))throw new InvalidArgumentException('Ungültiger Verlustgrund.');
            $reason=preg_replace('/^\s+|\s+$/u','',$reason);
            if(mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Der Verlustgrund darf höchstens 1000 Zeichen und keine Steuerzeichen enthalten.');
        }
        $payload=['expected'=>$expected,'status_code'=>$target];
        if($target==='lost'&&$reason!=='')$payload['reason']=$reason;
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT tender_id,operation,new_data FROM tenant_tender_write_audit WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if((int)$prior['tender_id']!==$tender||$prior['operation']!=='status'||json_decode($prior['new_data'],true,512,JSON_THROW_ON_ERROR)!==$payload)throw new PermissionConflict('Statusformular bereits anders verwendet.');$this->pdo->commit();return;}
            if(!hash_equals($participation->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Ausschreibung wurde inzwischen geändert. Bitte neu laden.');
            if($target===$parent['status_code']){$this->pdo->commit();return;}
            if($parent['status_code']!=='submitted'||!in_array($target,['won','lost'],true)||($target==='lost'&&!$this->lostEnabled()))throw new DomainException('Dieser Statuswechsel ist hier nicht möglich.');
            if($target==='lost'&&$reason==='')throw new InvalidArgumentException('Bitte einen Grund für den Status „Verloren“ angeben.');
            // Where a structured receipt exists, record the manual outcome for the
            // existing correction/archive workflow. Legacy submitted rows keep their
            // original evidence; no submission or external confirmation is invented.
            $s=$this->pdo->prepare('SELECT s.id FROM tenant_tender_submissions s LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id WHERE s.tenant_id=? AND s.tender_id=? AND w.id IS NULL AND '.TenantTenderParticipation::activeRoundSql('s').' ORDER BY s.id DESC LIMIT 1 FOR UPDATE');$s->execute([$tenant,$tender]);$submission=(int)$s->fetchColumn();
            if($submission){
                $s=$this->pdo->prepare('SELECT r.id FROM tenant_tender_results r LEFT JOIN tenant_tender_result_withdrawals w ON w.result_id=r.id WHERE r.tenant_id=? AND r.tender_id=? AND r.submission_id=? AND w.id IS NULL FOR UPDATE');$s->execute([$tenant,$tender,$submission]);
                if($s->fetchColumn())throw new PermissionConflict('Für diese Abgabe ist bereits ein Ergebnis dokumentiert. Bitte neu laden.');
                $s=$this->pdo->prepare("INSERT INTO tenant_tender_results(tenant_id,tender_id,submission_id,recorded_by,request_key,payload_hash,outcome,external_reference,reason,note,decided_at) VALUES(?,?,?,?,?,?,?,'',?,?,NOW())");
                $s->execute([$tenant,$tender,$submission,$actor,$key,hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR)),$target,$target==='lost'?$reason:null,'Manuell über das Statusfeld als '.($target==='won'?'gewonnen':'verloren').' erfasst. Kein externer Nachweis angegeben; Zeitpunkt entspricht der Statuserfassung.']);
            }
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,'status',?,?)");$s->execute([$tenant,$tender,$actor,$key,json_encode($parent,JSON_THROW_ON_ERROR),json_encode($payload,JSON_THROW_ON_ERROR)]);
            $this->pdo->prepare("UPDATE tenders SET status_code=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=?")->execute([$target,$actor,$tenant,$tender]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
    /** Respect an explicitly disabled result status; missing defaults remain available. */
    private function lostEnabled(): bool
    {
        $active=$this->pdo->query("SELECT is_active FROM tender_statuses WHERE code='lost'")->fetchColumn();
        return $active===false||(int)$active===1;
    }

    private function keepCurrent(int $actor,int $tenant,int $tender,string $target,string $expected): bool
    {
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);$row=$workspace->find($actor,$tenant,$tender,true);
            $same=$row['status_code']===$target&&hash_equals((new TenantTenderParticipation($this->pdo))->version($actor,$tenant,$tender),$expected);
            $this->pdo->commit();return $same;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

}
