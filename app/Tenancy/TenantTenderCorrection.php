<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Append-only withdrawal of an incorrect submission or outcome record. */
final class TenantTenderCorrection
{
    public function __construct(private PDO $pdo,private string $root) {}

    public function allowed(int $actor,int $tenant,int $tender,string $kind): bool
    {
        if(!in_array($kind,['submission','result'],true))return false;
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'tenders.'.$kind.'.correction','correction_',3);
        $s=$this->pdo->prepare('SELECT '.$scope['where']);$s->execute($scope['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);return true;}
        catch(DomainException){return false;}
    }

    public function history(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT s.id,s.approval_id,s.submitted_by,s.channel,s.destination,s.external_reference,s.note,s.submitted_at,s.recorded_at,s.package_sha256,creator.name AS submitted_by_name,w.withdrawn_by,w.reason AS withdrawal_reason,w.withdrawn_at,withdrawer.name AS withdrawn_by_name FROM tenant_tender_submissions s LEFT JOIN users creator ON creator.id=s.submitted_by LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id AND w.tenant_id=s.tenant_id AND w.tender_id=s.tender_id LEFT JOIN users withdrawer ON withdrawer.id=w.withdrawn_by WHERE s.tenant_id=? AND s.tender_id=? ORDER BY s.id DESC');
        $s->execute([$tenant,$tender]);$submissions=$s->fetchAll(PDO::FETCH_ASSOC);
        $s=$this->pdo->prepare('SELECT r.id,r.submission_id,r.recorded_by,r.outcome,r.external_reference,r.reason,r.note,r.decided_at,r.recorded_at,creator.name AS recorded_by_name,w.withdrawn_by,w.reason AS withdrawal_reason,w.withdrawn_at,withdrawer.name AS withdrawn_by_name FROM tenant_tender_results r LEFT JOIN users creator ON creator.id=r.recorded_by LEFT JOIN tenant_tender_result_withdrawals w ON w.result_id=r.id AND w.tenant_id=r.tenant_id AND w.tender_id=r.tender_id LEFT JOIN users withdrawer ON withdrawer.id=w.withdrawn_by WHERE r.tenant_id=? AND r.tender_id=? ORDER BY r.id DESC');
        $s->execute([$tenant,$tender]);return ['submissions'=>$submissions,'results'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function withdrawResult(int $actor,int $tenant,int $tender,int $resultId,string $expected,string $key,string $reason): int
    {
        $reason=$this->validate($resultId,$key,$reason);$payload=hash('sha256',json_encode([$tender,$resultId,$expected,$reason],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender,'result'))throw new DomainException('Kein Recht, das Ausschreibungsergebnis zurückzunehmen.');
            $workspace=new TenantTenderWorkspace($this->pdo);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_tender_result_withdrawals WHERE tenant_id=? AND withdrawn_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Korrekturformular bereits anders verwendet.');$this->pdo->commit();return (int)$prior['id'];}
            if(!in_array($parent['status_code'],['won','lost'],true)||!hash_equals((new TenantTenderApproval($this->pdo,$this->root))->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Ergebnisstand geändert. Bitte neu laden.');
            $s=$this->pdo->prepare('SELECT r.id,r.submission_id,r.outcome,s.approval_id FROM tenant_tender_results r JOIN tenant_tender_submissions s ON s.id=r.submission_id AND s.tenant_id=r.tenant_id AND s.tender_id=r.tender_id LEFT JOIN tenant_tender_result_withdrawals w ON w.result_id=r.id WHERE r.id=? AND r.tenant_id=? AND r.tender_id=? AND w.id IS NULL FOR UPDATE');$s->execute([$resultId,$tenant,$tender]);$result=$s->fetch(PDO::FETCH_ASSOC);
            if(!$result||(string)$result['outcome']!==(string)$parent['status_code'])throw new DomainException('Aktuelles Ausschreibungsergebnis nicht verfügbar.');
            (new TenantTenderApproval($this->pdo,$this->root))->approvedDownload($actor,$tenant,$tender,(int)$result['approval_id']);
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_result_withdrawals(tenant_id,tender_id,result_id,withdrawn_by,request_key,payload_hash,reason) VALUES(?,?,?,?,?,?,?)');$s->execute([$tenant,$tender,$resultId,$actor,$key,$payload,$reason]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_result_withdrawals WHERE tenant_id=? AND withdrawn_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$id=(int)$s->fetchColumn();
            $s=$this->pdo->prepare("UPDATE tenders SET status_code='submitted',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=? AND status_code=?");$s->execute([$actor,$tenant,$tender,$result['outcome']]);
            if($s->rowCount()!==1)throw new PermissionConflict('Ergebnisstand wurde inzwischen geändert.');
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    public function withdrawSubmission(int $actor,int $tenant,int $tender,int $submissionId,string $expected,string $key,string $reason): int
    {
        $reason=$this->validate($submissionId,$key,$reason);$payload=hash('sha256',json_encode([$tender,$submissionId,$expected,$reason],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender,'submission'))throw new DomainException('Kein Recht, die dokumentierte Abgabe zurückzunehmen.');
            $workspace=new TenantTenderWorkspace($this->pdo);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_tender_submission_withdrawals WHERE tenant_id=? AND withdrawn_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Korrekturformular bereits anders verwendet.');$this->pdo->commit();return (int)$prior['id'];}
            if($parent['status_code']!=='submitted'||!hash_equals((new TenantTenderApproval($this->pdo,$this->root))->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Abgabestand geändert. Bitte neu laden.');
            $s=$this->pdo->prepare('SELECT s.id,s.approval_id FROM tenant_tender_submissions s LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id WHERE s.id=? AND s.tenant_id=? AND s.tender_id=? AND w.id IS NULL FOR UPDATE');$s->execute([$submissionId,$tenant,$tender]);$submission=$s->fetch(PDO::FETCH_ASSOC);
            if(!$submission)throw new DomainException('Aktuelle dokumentierte Abgabe nicht verfügbar.');
            $s=$this->pdo->prepare('SELECT COUNT(*) FROM tenant_tender_results r LEFT JOIN tenant_tender_result_withdrawals w ON w.result_id=r.id WHERE r.tenant_id=? AND r.tender_id=? AND r.submission_id=? AND w.id IS NULL');$s->execute([$tenant,$tender,$submissionId]);
            if((int)$s->fetchColumn()>0)throw new DomainException('Vor der Abgabe muss zuerst das dokumentierte Ergebnis zurückgenommen werden.');
            (new TenantTenderApproval($this->pdo,$this->root))->approvedDownload($actor,$tenant,$tender,(int)$submission['approval_id']);
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_submission_withdrawals(tenant_id,tender_id,submission_id,withdrawn_by,request_key,payload_hash,reason) VALUES(?,?,?,?,?,?,?)');$s->execute([$tenant,$tender,$submissionId,$actor,$key,$payload,$reason]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_submission_withdrawals WHERE tenant_id=? AND withdrawn_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$id=(int)$s->fetchColumn();
            $s=$this->pdo->prepare("UPDATE tenders SET status_code='approval',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=? AND status_code='submitted'");$s->execute([$actor,$tenant,$tender]);
            if($s->rowCount()!==1)throw new PermissionConflict('Abgabestand wurde inzwischen geändert.');
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    private function validate(int $recordId,string $key,string $reason): string
    {
        $reason=trim($reason);
        if($recordId<1||!preg_match('/^[a-f0-9]{32}$/D',$key)||$reason===''||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Korrekturbegründung ist erforderlich (maximal 1.000 Zeichen).');
        return $reason;
    }
}
