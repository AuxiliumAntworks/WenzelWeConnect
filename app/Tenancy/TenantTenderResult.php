<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Records the externally communicated outcome of an already documented tender submission. */
final class TenantTenderResult
{
    public function __construct(private PDO $pdo,private string $root) {}

    public function allowed(int $actor,int $tenant,int $tender): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'tenders.result','result_',3);
        $s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);return true;}
        catch(DomainException){return false;}
    }

    public function current(int $actor,int $tenant,int $tender): ?array
    {
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT r.id,r.submission_id,r.outcome,r.external_reference,r.reason,r.note,r.decided_at,r.recorded_at,u.name AS recorded_by_name FROM tenant_tender_results r JOIN tenant_tender_submissions s ON s.id=r.submission_id AND s.tenant_id=r.tenant_id AND s.tender_id=r.tender_id LEFT JOIN users u ON u.id=r.recorded_by LEFT JOIN tenant_tender_result_withdrawals w ON w.result_id=r.id WHERE r.tenant_id=? AND r.tender_id=? AND w.id IS NULL AND '.TenantTenderParticipation::activeRoundSql('s').' ORDER BY r.id DESC LIMIT 1');
        $s->execute([$tenant,$tender]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public function record(int $actor,int $tenant,int $tender,int $submissionId,string $expected,string $key,string $outcome,string $reference,string $reason,string $note,string $decidedAt): int
    {
        $reference=trim($reference);$reason=trim($reason);$note=trim($note);
        if($submissionId<1||!preg_match('/^[a-f0-9]{32}$/D',$key)||!in_array($outcome,['won','lost'],true))throw new InvalidArgumentException('Ungültiger Ergebnisbezug.');
        foreach([[$reference,500],[$reason,1000],[$note,2000]] as [$value,$limit])if(!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$limit||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value))throw new InvalidArgumentException('Ungültige Ergebnisangabe.');
        if($reference===''||($outcome==='lost'&&$reason===''))throw new InvalidArgumentException('Externer Nachweis ist erforderlich; bei verlorenem Ergebnis auch eine Begründung.');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$decidedAt,new \DateTimeZone('Europe/Vienna'));
        $minimum=new \DateTimeImmutable('2000-01-01 00:00',new \DateTimeZone('Europe/Vienna'));$maximum=new \DateTimeImmutable('+5 minutes',new \DateTimeZone('Europe/Vienna'));
        if(!$date||$date->format('Y-m-d\TH:i')!==$decidedAt||$date<$minimum||$date>$maximum)throw new InvalidArgumentException('Ergebniszeitpunkt prüfen.');
        $storedAt=$date->format('Y-m-d H:i:s');$payload=hash('sha256',json_encode([$tender,$submissionId,$expected,$outcome,$reference,$reason,$note,$storedAt],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, das Ausschreibungsergebnis zu dokumentieren.');
            $workspace=new TenantTenderWorkspace($this->pdo);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_tender_results WHERE tenant_id=? AND recorded_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Ergebnisformular bereits anders verwendet.');$this->pdo->commit();return (int)$prior['id'];}
            if($parent['status_code']!=='submitted'||!hash_equals((new TenantTenderApproval($this->pdo,$this->root))->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Abgabestand geändert. Bitte neu laden.');
            $s=$this->pdo->prepare('SELECT id,approval_id FROM tenant_tender_submissions WHERE id=? AND tenant_id=? AND tender_id=? FOR UPDATE');$s->execute([$submissionId,$tenant,$tender]);$submission=$s->fetch(PDO::FETCH_ASSOC);
            if(!$submission)throw new DomainException('Dokumentierte Abgabe nicht verfügbar.');
            // Revalidate the approved business snapshot, manifest and every file. The ZIP
            // container itself is regenerated and may carry different archive metadata;
            // package_sha256 remains the immutable hash of the archive used at submission.
            (new TenantTenderApproval($this->pdo,$this->root))->packageDownload($actor,$tenant,$tender,(int)$submission['approval_id']);
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_results(tenant_id,tender_id,submission_id,recorded_by,request_key,payload_hash,outcome,external_reference,reason,note,decided_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
            $s->execute([$tenant,$tender,$submissionId,$actor,$key,$payload,$outcome,$reference,$reason?:null,$note?:null,$storedAt]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_results WHERE tenant_id=? AND recorded_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$id=(int)$s->fetchColumn();
            $s=$this->pdo->prepare('UPDATE tenders SET status_code=?,updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=? AND status_code=\'submitted\'');$s->execute([$outcome,$actor,$tenant,$tender]);
            if($s->rowCount()!==1)throw new PermissionConflict('Abgabestand wurde inzwischen geändert.');
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
