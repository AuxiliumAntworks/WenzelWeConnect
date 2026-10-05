<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\TenderResultTextContent;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Append-only result versions, protected by the existing document/workflow authority. */
final class TenantTenderResultText
{
    public function __construct(private PDO $pdo,private string $root) {}
    public function ready(): bool
    {
        return DatabaseSchema::tableExists($this->pdo,'tenant_tender_result_texts');
    }
    public function current(int $actor,int $tenant,int $tender): ?array
    {
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        if(!$this->ready())return null;
        $s=$this->pdo->prepare('SELECT id,body,resolved_body,content_hash,actor_id,created_at FROM tenant_tender_result_texts WHERE tenant_id=? AND tender_id=? ORDER BY id DESC LIMIT 1');
        $s->execute([$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC)?:null;
        if($row&&!hash_equals($row['content_hash'],TenderResultTextContent::hash($row['body'],$row['resolved_body'])))throw new PermissionConflict('Gespeicherter Ergebnistext ist verändert oder unvollständig.');
        return $row;
    }
    /** Revision only: existing tender forms do not acquire document-reading requirements. */
    public function revision(int $actor,int $tenant,int $tender): ?array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        if(!$this->ready())return null;
        $s=$this->pdo->prepare("SELECT id,content_hash AS hash,CASE WHEN body='' THEN 0 ELSE 1 END AS present FROM tenant_tender_result_texts WHERE tenant_id=? AND tender_id=? ORDER BY id DESC LIMIT 1");
        $s->execute([$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);
        return $row&&!empty($row['present'])?['id'=>$row['id'],'hash'=>$row['hash']]:null;
    }
    public function version(int $actor,int $tenant,int $tender): string
    {
        $row=(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        return hash('sha256',json_encode([$row,$this->current($actor,$tenant,$tender)],JSON_THROW_ON_ERROR));
    }
    public function save(int $actor,int $tenant,int $tender,string $expected,string $key,string $raw): int
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Ungültiger Ergebnistextbezug.');
        $body=TenderResultTextContent::normalize($raw);
        $payload=hash('sha256',json_encode([$tender,$expected,$body],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $documents=new TenantTenderDocuments($this->pdo,$this->root);$parent=$documents->authorize($actor,$tenant,$tender,true);
            (new TenantTenderRequests($this->pdo))->requireOriginalDocuments($actor,$tenant,$tender);
            if(!$this->ready())throw new DomainException('Ergebnistext ist noch nicht eingerichtet. Migration 377 fehlt.');
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_tender_result_texts WHERE tenant_id=? AND actor_id=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload))throw new PermissionConflict('Dieses Formular wurde bereits anders verwendet.');$this->pdo->commit();return (int)$prior['id'];}
            if(!hash_equals($this->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Der Ergebnistext oder die Ausschreibung wurde inzwischen geändert. Bitte den aktuellen Stand prüfen.');
            $customer=(new TenantTenderWorkspace($this->pdo))->customer($actor,$tenant,(int)$parent['customer_id']);
            $resolved=TenderResultTextContent::resolve($body,$parent,$customer);
            if($body!==''&&TenderResultTextContent::normalize($resolved)==='')throw new InvalidArgumentException('Der Ergebnistext ist nach dem Einsetzen der Variablen leer.');
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_result_texts(tenant_id,tender_id,actor_id,request_key,payload_hash,body,resolved_body,content_hash) VALUES(?,?,?,?,?,?,?,?)');
            $s->execute([$tenant,$tender,$actor,$key,$payload,$body,$resolved,TenderResultTextContent::hash($body,$resolved)]);$id=(int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO tender_activity_log(tender_id,actor_user_id,event_type,message,metadata_json,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$tender,$actor,'result_text.saved',$body===''?'Ergebnistext geleert':'Ergebnistext gespeichert',json_encode(['tenant'=>$tenant,'result_text_id'=>$id],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
