<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Records a submission performed outside WeConnect. It never sends externally. */
final class TenantTenderSubmission
{
    public function __construct(private PDO $pdo,private string $root) {}
    public function allowed(int $actor,int $tenant,int $tender): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'tenders.submission','submission_',3);
        $s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);return true;}
        catch(DomainException){return false;}
    }
    public function current(int $actor,int $tenant,int $tender): ?array
    {
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT s.id,s.approval_id,s.channel,s.destination,s.external_reference,s.note,s.submitted_at,s.recorded_at,u.name AS submitted_by_name FROM tenant_tender_submissions s LEFT JOIN users u ON u.id=s.submitted_by LEFT JOIN tenant_tender_submission_withdrawals w ON w.submission_id=s.id WHERE s.tenant_id=? AND s.tender_id=? AND w.id IS NULL ORDER BY s.id DESC LIMIT 1');
        $s->execute([$tenant,$tender]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public function record(int $actor,int $tenant,int $tender,int $round,string $expected,string $key,string $channel,string $destination,string $reference,string $note,string $submittedAt): int
    {
        $destination=trim($destination);$reference=trim($reference);$note=trim($note);
        if($round<1||!preg_match('/^[a-f0-9]{32}$/D',$key)||!in_array($channel,['portal','email','other'],true))throw new InvalidArgumentException('Ungültiger Abgabebezug.');
        foreach([[$destination,500],[$reference,500],[$note,2000]] as [$value,$limit])if(!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$limit||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$value))throw new InvalidArgumentException('Ungültige Abgabeangabe.');
        if($destination===''||$reference==='')throw new InvalidArgumentException('Ziel und externer Nachweis sind erforderlich.');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$submittedAt,new \DateTimeZone('Europe/Vienna'));
        $minimum=new \DateTimeImmutable('2000-01-01 00:00',new \DateTimeZone('Europe/Vienna'));$maximum=new \DateTimeImmutable('+5 minutes',new \DateTimeZone('Europe/Vienna'));
        if(!$date||$date->format('Y-m-d\TH:i')!==$submittedAt||$date<$minimum||$date>$maximum)throw new InvalidArgumentException('Abgabezeitpunkt prüfen.');
        $storedAt=$date->format('Y-m-d H:i:s');$payload=hash('sha256',json_encode([$tender,$round,$expected,$channel,$destination,$reference,$note,$storedAt],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, die Abgabe zu dokumentieren.');
            $workspace=new TenantTenderWorkspace($this->pdo);$parent=$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_tender_submissions WHERE tenant_id=? AND submitted_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Abgabeformular bereits anders verwendet.');$this->pdo->commit();return (int)$prior['id'];}
            if($parent['status_code']!=='approval'||!hash_equals((new TenantTenderApproval($this->pdo,$this->root))->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Freigabestand geändert. Bitte neu laden.');
            $package=(new TenantTenderApproval($this->pdo,$this->root))->approvedDownload($actor,$tenant,$tender,$round);
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_submissions(tenant_id,tender_id,approval_id,submitted_by,request_key,payload_hash,channel,destination,external_reference,note,submitted_at,package_sha256) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
            $s->execute([$tenant,$tender,$round,$actor,$key,$payload,$channel,$destination,$reference,$note?:null,$storedAt,hash('sha256',$package['bytes'])]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_submissions WHERE tenant_id=? AND submitted_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$id=(int)$s->fetchColumn();
            $this->pdo->prepare("UPDATE tenders SET status_code='submitted',updated_by=?,updated_at=NOW() WHERE tenant_id=? AND id=? AND status_code='approval'")->execute([$actor,$tenant,$tender]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
