<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use App\Services\WeMailTenderSource;

/** A saved MIME snapshot participates in the existing original/final-document lifecycle. */
final class TenantTenderResultMail
{
    public function __construct(private PDO $pdo,private string $root) {}
    public function choices(int $actor,int $tenant,string $query,int $page=1,string $group='final',int $customer=0,int $tender=0): array
    {
        self::group($group);
        $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);
        $result=$workspace->page($actor,$tenant,$query,$page,$customer,$tender);$documents=new TenantTenderDocuments($this->pdo,$this->root);
        foreach($result['rows'] as &$row){
            try{$record=$documents->authorizeMailAppend($actor,$tenant,(int)$row['id']);$row['expected']=TenantTenderWorkspace::version($record);}
            catch(\DomainException $e){$row['blocked']=$e->getMessage();}
        }unset($row);return $result;
    }
    public function save(int $actor,int $tenant,int $tender,string $expected,string $request,array $source,string $changeKey,string $group='final'): int
    {
        self::group($group);
        $documents=new TenantTenderDocuments($this->pdo,$this->root);
        $documents->authorizeMailAppend($actor,$tenant,$tender);
        $mail=WeMailTenderSource::export($this->pdo,$actor,$source,$changeKey);
        return $this->persist($actor,$tenant,$tender,$expected,$request,$source,$mail,$group);
    }
    /** Also used by synthetic integration tests; only trusted server-side MIME snapshots enter here. */
    public function persist(int $actor,int $tenant,int $tender,string $expected,string $request,array $source,array $mail,string $group='final'): int
    {
        self::group($group);
        if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new \InvalidArgumentException('Ungültiger Zuordnungsbezug.');
        WeMailTenderSource::validateMime($mail['bytes']);
        $documents=new TenantTenderDocuments($this->pdo,$this->root);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $row=$documents->authorizeMailAppend($actor,$tenant,$tender);
            $mailbox=WeMailTenderSource::mailbox($this->pdo,$actor,$source,true);
            if((int)$mailbox['id']!==(int)$mail['mailbox']['id']||strcasecmp((string)$mailbox['mailbox_address'],(string)$mail['mailbox']['mailbox_address'])!==0)throw new PermissionConflict('Das Quellpostfach wurde inzwischen geändert.');
            $sourceKey=hash('sha256',json_encode([mb_strtolower((string)$mailbox['mailbox_address']),trim((string)($mail['message']['internetMessageId']??''))?:$source['message_id']],JSON_THROW_ON_ERROR));
            $hash=hash('sha256',$mail['bytes']);
            $s=$this->pdo->prepare("SELECT metadata_json FROM tender_activity_log WHERE tender_id=? AND event_type IN ('result_mail.assigned','original_mail.assigned') ORDER BY id DESC");$s->execute([$tender]);
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $json){
                $prior=json_decode($json,true,512,JSON_THROW_ON_ERROR);
                $priorGroup=$prior['group']??'final';
                if(($prior['request']??'')===$request&&$priorGroup!==$group)throw new PermissionConflict('Dieses Formular wurde für eine andere Dokumentgruppe verwendet.');
                if($priorGroup!==$group)continue;
                if(($prior['source']??'')!==$sourceKey&&($prior['request']??'')!==$request)continue;
                if(($prior['source']??'')!==$sourceKey||($prior['sha256']??'')!==$hash)throw new PermissionConflict('Diese Mail wurde bereits mit anderem Inhalt zugeordnet.');
                $check=$this->pdo->prepare('SELECT id FROM tender_documents WHERE id=? AND tender_id=? AND NOT EXISTS(SELECT 1 FROM tenant_tender_document_removals r WHERE r.document_id=tender_documents.id)');$check->execute([$prior['document_id'],$tender]);
                if($check->fetchColumn()){$documents->attachmentSnapshot($actor,$tenant,$tender,(int)$prior['document_id']);$this->pdo->commit();return (int)$prior['document_id'];}
                if(($prior['request']??'')===$request)throw new PermissionConflict('Diese Zuordnung wurde bereits entfernt. Bitte neu auswählen.');
            }
            if(!hash_equals(TenantTenderWorkspace::version($row),$expected))throw new PermissionConflict('Die Ausschreibung wurde inzwischen geändert. Bitte erneut auswählen.');
            $supplemental=TenantTenderWorkspace::workflowLocked((string)$row['status_code']);
            $name=($supplemental?'Ergänzung - ':'').(!empty($mail['message']['isDraft'])?'Mailentwurf - ':'Mail - ').mb_substr(trim((string)($mail['message']['subject']??''))?:'ohne Betreff',0,150).'.eml';
            $id=$documents->storeResultMailUpload($actor,$tenant,$tender,$expected,$request,$name,$mail['bytes'],$group);
            if($supplemental)$this->pdo->prepare('UPDATE tender_documents SET note=? WHERE id=? AND tender_id=?')->execute(['Ergänzend zugeordnet; nicht Bestandteil des Freigabe- oder Versandpakets.',$id,$tender]);
            $metadata=json_encode(['supplemental'=>$supplemental,'tenant'=>$tenant,'group'=>$group,'request'=>$request,'source'=>$sourceKey,'sha256'=>$hash,'document_id'=>$id,'sent_at'=>$mail['message']['sentDateTime']??'','is_draft'=>!empty($mail['message']['isDraft'])],JSON_THROW_ON_ERROR);
            $this->pdo->prepare('INSERT INTO tender_activity_log(tender_id,actor_user_id,event_type,message,metadata_json,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$tender,$actor,$group==='original'?'original_mail.assigned':'result_mail.assigned','Mail als '.($group==='original'?'Originaldokument':'Ergebnisdokument').' zugeordnet',$metadata]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();$documents->cleanupUnreferencedUploads();throw $e;}
    }
    public static function group(string $group): string
    {
        if(!in_array($group,['original','final'],true))throw new \InvalidArgumentException('Ungültige Mail-Dokumentgruppe.');
        return $group;
    }

}
