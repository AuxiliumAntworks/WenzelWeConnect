<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Reopens an internally approved stand without overwriting its decisions or evidence. */
final class TenantTenderReopen
{
    public function __construct(private PDO $pdo,private string $root) {}

    public function allowed(int $actor,int $tenant,int $tender): bool
    {
        try{
            (new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);
            (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
            return true;
        }catch(DomainException){return false;}
    }

    /** Internal projection; callers must first authorize the parent tender. */
    public function record(int $tenant,int $tender,int $round): ?array
    {
        $s=$this->pdo->prepare("SELECT a.actor_id,a.occurred_at,a.new_data,u.name AS actor_name FROM tenant_tender_write_audit a LEFT JOIN users u ON u.id=a.actor_id WHERE a.tenant_id=? AND a.tender_id=? AND a.operation='reopen' AND JSON_UNQUOTE(JSON_EXTRACT(a.new_data,'$.round_id'))=? ORDER BY a.id DESC LIMIT 1");
        $s->execute([$tenant,$tender,$round]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)return null;
        $data=json_decode($row['new_data'],true,512,JSON_THROW_ON_ERROR);
        return ['actor_id'=>(int)$row['actor_id'],'actor_name'=>$row['actor_name'],'occurred_at'=>$row['occurred_at'],'reason'=>$data['reason'],'status_code'=>$data['status_code']];
    }

    public function reopen(int $actor,int $tenant,int $tender,int $round,string $expected,string $key,string $reason): void
    {
        $reason=trim($reason);
        if($round<0||!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||$reason===''||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Begründung ist erforderlich (maximal 1.000 Zeichen).');
        $request=['round_id'=>$round,'expected'=>$expected,'reason'=>$reason];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, die Ausschreibung zur Bearbeitung zu öffnen.');
            $workspace=new TenantTenderWorkspace($this->pdo);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT tender_id,operation,new_data FROM tenant_tender_write_audit WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){
                $saved=json_decode($prior['new_data'],true,512,JSON_THROW_ON_ERROR);
                if((int)$prior['tender_id']!==$tender||$prior['operation']!=='reopen'||array_intersect_key($saved,$request)!==$request)throw new PermissionConflict('Formular bereits anders verwendet.');
                $this->pdo->commit();return;
            }
            $approval=new TenantTenderApproval($this->pdo,$this->root);
            if($parent['status_code']!=='approval'||!hash_equals($approval->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Freigabestand geändert. Bitte zuerst Ergebnis und Abgabe zurücknehmen und neu laden.');
            $current=$approval->current($actor,$tenant,$tender);
            if($round===0?$current!==null:(!$current||(int)$current['id']!==$round||!in_array($current['status'],['pending','approved','prepared'],true)))throw new DomainException('Keine aktuelle Freigabe oder ungeklärter Altstatus.');
            if((new TenantTenderSubmission($this->pdo,$this->root))->current($actor,$tenant,$tender)||(new TenantTenderResult($this->pdo,$this->root))->current($actor,$tenant,$tender))throw new DomainException('Zuerst das Ergebnis und die dokumentierte Abgabe zurücknehmen.');
            $s=$this->pdo->prepare("SELECT id FROM tenant_tender_deliveries WHERE tenant_id=? AND tender_id=? AND status IN ('sending','uncertain') LIMIT 1 FOR UPDATE");$s->execute([$tenant,$tender]);
            if($s->fetchColumn())throw new PermissionConflict('Ein E-Mail-Versand ist noch ungeklärt. Zuerst den Versand klären.');
            $s=$this->pdo->prepare('SELECT previous_status FROM tenant_tender_approvals WHERE id=? AND tenant_id=? AND tender_id=? FOR UPDATE');$s->execute([$round,$tenant,$tender]);$status=$round===0?'draft':(string)$s->fetchColumn();
            if($status===''||TenantTenderWorkspace::workflowLocked($status))throw new DomainException('Der frühere Bearbeitungsstatus ist nicht verfügbar.');
            // A reopened approval must never remain usable through an existing customer link.
            $s=$this->pdo->prepare('UPDATE tenant_tender_public_links SET revoked_at=NOW(6),revoked_by=?,revoke_reason=? WHERE tenant_id=? AND tender_id=? AND revoked_at IS NULL');$s->execute([$actor,mb_substr('Zur Bearbeitung geöffnet: '.$reason,0,1000),$tenant,$tender]);
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,'reopen',?,?)");
            $s->execute([$tenant,$tender,$actor,$key,json_encode($parent,JSON_THROW_ON_ERROR),json_encode($request+['status_code'=>$status],JSON_THROW_ON_ERROR)]);
            $s=$this->pdo->prepare("UPDATE tenders SET status_code=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=? AND status_code='approval'");$s->execute([$status,$actor,$tenant,$tender]);
            if($s->rowCount()!==1)throw new PermissionConflict('Freigabestand wurde inzwischen geändert.');
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
