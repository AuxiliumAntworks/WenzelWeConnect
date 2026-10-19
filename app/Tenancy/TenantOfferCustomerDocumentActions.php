<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Services\CustomerDocumentInsertId;

use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** Atomic document actions and reviewer notification plans. No transport or schema maintenance. */
final class TenantOfferCustomerDocumentActions
{
    public function __construct(private readonly PDO $pdo) {}

    /** A private form version, never a public URL or an authorization token. */
    public function state(int $actor, int $tenant, int $offer, int $document, string $action): array
    {
        $this->validate($actor,$tenant,$offer,$document,$action);
        $this->begin(false);
        try {
            $state=$this->stateInSnapshot($actor,$tenant,$offer,$document,$action);
            $this->pdo->commit();
            return $state;
        } catch (Throwable $error) { $this->rollback(); throw $error; }
    }

    /** Caller owns the snapshot shared with the displayed document and its candidate users. */
    public function stateInSnapshot(int $actor,int $tenant,int $offer,int $document,string $action): array
    {
        $this->validate($actor,$tenant,$offer,$document,$action);
        if (!$this->pdo->inTransaction()) throw new LogicException('Dokumentstand benötigt eine bestehende Lesemomentaufnahme.');
        $this->authorize($actor,$tenant,$offer,$document,$action);
        $captured=$this->capture($tenant,$offer,$document,false);
        if (in_array($action,['request_review','approve','reject'],true) && !array_key_exists('approval_mode',$captured['document'])) {
            throw new DomainException('Interne Dokumentfreigabe ist noch nicht eingerichtet.');
        }
        return ['expected'=>$this->version($captured),'status'=>$captured['document']['status'],
            'public_enabled'=>(bool)$captured['document']['public_enabled']];
    }

    /** Caller must verify login, CSRF, workspace and TenantOfferCustomerDocumentForm first. */
    public function apply(int $actor, int $tenant, int $offer, int $document, string $action,
        string $expected, string $request, ?string $ip=null, ?string $userAgent=null, string $comment=''): array
    {
        if (!in_array($action,['approve','reject','release','revoke','release_and_send'],true)) throw new InvalidArgumentException('Dokumentaktion benötigt ihren eigenen Dienst.');
        return $this->execute($actor,$tenant,$offer,$document,$action,$expected,$request,$ip,$userAgent,$comment);
    }

    /** Review and durable notification plan commit together; dispatchReview() delivers only after commit. */
    public function requestReview(int $actor,int $tenant,int $offer,int $document,string $expected,string $request,
        array $approverIds,string $mode,?string $ip=null,?string $userAgent=null): array
    {
        if (!in_array($mode,['all','any'],true)) throw new InvalidArgumentException('Die gewählte Freigaberegel ist ungültig.');
        $ids=[];
        foreach ($approverIds as $value) {
            if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D',(string)$value)
                || filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) {
                throw new InvalidArgumentException('Ungültiger interner Prüfer.');
            }
            $ids[(int)$value]=(int)$value;
        }
        if (!$ids) throw new InvalidArgumentException('Mindestens ein interner Prüfer ist erforderlich.');
        return $this->execute($actor,$tenant,$offer,$document,'request_review',$expected,$request,$ip,$userAgent,'',
            ['approver_user_ids'=>array_values($ids),'approval_mode'=>$mode]);
    }

    private function execute(int $actor,int $tenant,int $offer,int $document,string $action,string $expected,string $request,
        ?string $ip,?string $userAgent,string $comment,array $review=[]): array
    {
        $this->validate($actor,$tenant,$offer,$document,$action);
        if (!preg_match('/^[a-f0-9]{64}$/D',$expected) || !preg_match('/^[a-f0-9]{32}$/D',$request)) {
            throw new InvalidArgumentException('Ungültiger Dokumentauftrag.');
        }
        $comment=in_array($action,['approve','reject'],true)?trim($comment):'';
        $payload=[$action,$comment];
        if ($action==='request_review') {
            $canonicalIds=$review['approver_user_ids'];sort($canonicalIds,SORT_NUMERIC);
            $payload[]=[$canonicalIds,$review['approval_mode']];
        }
        $payloadHash=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
        $this->begin(true);
        try {
            // SERIALIZABLE retains the live authorization reads until commit, including absent grants.
            $this->authorize($actor,$tenant,$offer,$document,$action);
            $captured=$this->capture($tenant,$offer,$document,true);
            $row=$captured['document'];
            if ($action==='request_review') {
                if (!array_key_exists('approval_mode',$row)) throw new DomainException('Interne Dokumentfreigabe ist noch nicht eingerichtet.');
                // Same predicate as the picker; even Sysadmin actors may select only eligible people.
                $access=new TenantCustomerDocumentAccess($this->pdo);
                foreach ($review['approver_user_ids'] as $id) $access->recipient($id,$tenant,$document);
            }
            $query=$this->pdo->prepare('SELECT id,user_id,event_type,metadata_json FROM customer_document_events
                WHERE document_id=? AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(metadata_json),metadata_json,"{}"),"$.tenant_action.request"))=?');
            $query->execute([$document,$request]);
            $previous=$query->fetchAll(PDO::FETCH_ASSOC);
            if ($previous) {
                $event=$previous[0];$metadata=json_decode($event['metadata_json'],true,512,JSON_THROW_ON_ERROR)['tenant_action'];
                if (count($previous)!==1 || (int)$event['user_id']!==$actor || $event['event_type']!==$this->eventType($action)
                    || ($metadata['tenant']??null)!==$tenant || ($metadata['offer']??null)!==$offer
                    || ($metadata['action']??null)!==$action || ($metadata['expected']??null)!==$expected
                    || ($metadata['payload_hash']??null)!==$payloadHash) {
                    throw new PermissionConflict('Dieser Dokumentauftrag wurde bereits anders verwendet.');
                }
                // A retry never reopens a link that has since been revoked.
                $this->pdo->commit();
                return ['already_applied'=>true,'status'=>$row['status']]+($action==='release_and_send'?['delivery_expected'=>$metadata['delivery_expected']??'']:[])+($action==='request_review'?['review_event_id'=>(int)$event['id']]:[]);
            }
            if (!hash_equals($expected,$this->version($captured))) {
                throw new PermissionConflict('Das Dokument wurde zwischenzeitlich geändert. Bitte neu öffnen.');
            }
            $decisionMetadata=[];
            if ($action==='request_review') {
                if (!in_array($row['status'],['draft','rejected'],true)) {
                    throw new DomainException('Die interne Freigabe kann in diesem Dokumentstatus nicht gestartet werden.');
                }
                $this->pdo->prepare('DELETE FROM customer_document_approvals WHERE document_id=?')->execute([$document]);
                $insert=$this->pdo->prepare('INSERT INTO customer_document_approvals(document_id,approver_user_id,status,created_at,updated_at) VALUES(?,?,"pending",NOW(),NOW())');
                foreach ($review['approver_user_ids'] as $id) $insert->execute([$document,$id]);
                $update=$this->pdo->prepare('UPDATE customer_documents SET status="internal_review",approval_mode=?,public_enabled=0,updated_by=?,updated_at=NOW() WHERE id=? AND tenant_id=? AND COALESCE(offer_id,0)=?');
                $update->execute([$review['approval_mode'],$actor,$document,$tenant,$offer]);
                $status='internal_review';$decisionMetadata=$review;
            } elseif (in_array($action,['approve','reject'],true)) {
                [$status,$decisionMetadata]=$this->decide($actor,$row,$captured['approvals'],$action,$comment);
            } elseif (in_array($action,['release','release_and_send'],true)) {
                if ($row['status']!=='approved') throw new DomainException('Das Dokument muss zuvor intern freigegeben werden.');
                foreach ($captured['attachments'] as $attachment) {
                    if ($attachment['owned_id']===null || $attachment['document_type']!=='upload') {
                        throw new DomainException('Dokumentanlage überschreitet die Mandantengrenze.');
                    }
                }
                $token=trim((string)$row['public_token']) ?: bin2hex(random_bytes(32));
                $update=$this->pdo->prepare('UPDATE customer_documents SET status="released",public_token=?,public_enabled=1,
                    released_at=NOW(),released_by=?,updated_at=NOW() WHERE id=? AND tenant_id=? AND COALESCE(offer_id,0)=?');
                $update->execute([$token,$actor,$document,$tenant,$offer]);
                $status='released';
            } else {
                // The deployed revoke action has no extra source-status restriction.
                $update=$this->pdo->prepare('UPDATE customer_documents SET status="revoked",public_enabled=0,updated_at=NOW()
                    WHERE id=? AND tenant_id=? AND COALESCE(offer_id,0)=?');
                $update->execute([$document,$tenant,$offer]);
                $status='revoked';
            }
            $metadata=$decisionMetadata+['tenant_action'=>['request'=>$request,'expected'=>$expected,'tenant'=>$tenant,'offer'=>$offer,'action'=>$action,'payload_hash'=>$payloadHash]];
            $event=$this->pdo->prepare('INSERT INTO customer_document_events(document_id,event_type,user_id,comment,metadata_json,created_at) VALUES(?,?,?,?,?,NOW())');
            $event->execute([$document,$this->eventType($action),$actor,$comment!==''?$comment:null,json_encode($metadata,JSON_THROW_ON_ERROR)]);
            $eventId=CustomerDocumentInsertId::last($this->pdo,'customer_document_events');
            if ($action==='request_review') {
                (new TenantCustomerDocumentReviewNotification($this->pdo))->plan($actor,$tenant,$offer,$document,$eventId);
            }
            $audit=$this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,ip_address,user_agent,new_data,created_at)
                VALUES(?,? ,"customer_document",?,?,?,?,NOW())');
            $audit->execute([$actor,'customer_document.'.$action,(string)$document,$ip,$userAgent,
                json_encode(['tenant_id'=>$tenant,'offer_id'=>$offer,'document_event_id'=>$eventId,'request'=>$request,
                    'previous_status'=>$row['status'],'status'=>$status]+$decisionMetadata,JSON_THROW_ON_ERROR)]);
            $deliveryExpected=null;
            if ($action==='release_and_send') {
                $deliveryExpected=$this->version($this->capture($tenant,$offer,$document,false));
                $metadata['tenant_action']['delivery_expected']=$deliveryExpected;
                $this->pdo->prepare('UPDATE customer_document_events SET metadata_json=? WHERE id=?')->execute([json_encode($metadata,JSON_THROW_ON_ERROR),$eventId]);
            }
            $this->pdo->commit();
            return ['already_applied'=>false,'status'=>$status]+($deliveryExpected!==null?['delivery_expected'=>$deliveryExpected]:[])+($action==='request_review'?['review_event_id'=>$eventId]:[]);
        } catch (Throwable $error) { $this->rollback(); throw $error; }
    }

    private function validate(int $actor,int $tenant,int $offer,int $document,string $action): void
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if ((min($actor,$tenant,$document)<1 || $offer<0) || !isset(TenantOfferCustomerDocumentActionCatalog::FORM_ACTIONS[$action])) {
            throw new InvalidArgumentException('Ungültige Dokumentaktion.');
        }
    }

    private function begin(bool $write): void
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentaktion benötigt eine eigene Transaktion.');
        $this->pdo->exec($write?'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE':'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
    }

    private function authorize(int $actor,int $tenant,int $offer,int $document,string $action): void
    {
        $access=new TenantCustomerDocumentAccess($this->pdo);
        foreach (TenantOfferCustomerDocumentActionCatalog::forFormAction($action) as $right) {
            $row=$access->document($actor,$tenant,$document,$right);
            if ((int)($row['offer_id']??0)!==$offer) throw new DomainException('Falscher Angebotsbezug.');
        }
    }

    private function decide(int $actor,array $document,array $approvals,string $action,string $comment): array
    {
        if (!array_key_exists('approval_mode',$document)) throw new DomainException('Interne Dokumentfreigabe ist noch nicht eingerichtet.');
        if ($document['status']!=='internal_review') throw new DomainException('Dieser Freigabevorgang ist bereits abgeschlossen oder nicht mehr aktiv.');
        $id=(int)$document['id'];
        $sysadmin=\App\Auth\SysadminAccess::allows($this->pdo,$actor,true);
        $ownPending=false;
        foreach ($approvals as $approval) {
            if ((int)$approval['approver_user_id']===$actor && $approval['status']==='pending') $ownPending=true;
        }
        if (!$ownPending && !$sysadmin) throw new DomainException('Sie sind nicht als offener Prüfer für dieses Dokument eingetragen.');
        $decision=$action==='approve'?'approved':'rejected';
        $mode=$document['approval_mode']==='any'?'any':'all';
        // User-confirmed global override: record only the actor's own existing pending vote.
        if ($ownPending) {
            $update=$this->pdo->prepare('UPDATE customer_document_approvals SET status=?,comment=?,decided_at=NOW(),updated_at=NOW()
                WHERE document_id=? AND approver_user_id=? AND status="pending"');
            $update->execute([$decision,$comment?:null,$id,$actor]);
        }
        $query=$this->pdo->prepare('SELECT COUNT(*) FROM customer_document_approvals WHERE document_id=? AND status="pending"');
        $query->execute([$id]);
        $final=$sysadmin || ($action==='approve' && $mode==='any') || ($action==='reject' && $mode==='all') || (int)$query->fetchColumn()===0;
        $status=$final?$decision:'internal_review';
        if ($final) {
            $update=$this->pdo->prepare('UPDATE customer_documents SET status=?,public_enabled=0,updated_by=?,updated_at=NOW() WHERE id=? AND tenant_id=? AND COALESCE(offer_id,0)=?');
            $update->execute([$status,$actor,$id,(int)$document['tenant_id'],(int)$document['offer_id']]);
            $this->pdo->prepare('UPDATE customer_document_approvals SET status="not_required",decided_at=NOW(),updated_at=NOW() WHERE document_id=? AND status="pending"')->execute([$id]);
        }
        return [$status,['approval_mode'=>$mode,'final_status'=>$status,'decision_authority'=>$sysadmin?'global_sysadmin':'assigned_approver']];
    }

    private function capture(int $tenant,int $offer,int $document,bool $lock): array
    {
        return (new TenantCustomerDocumentState($this->pdo))->capture($tenant,$offer,$document,$lock);
    }
    private function version(array $captured): string { return TenantCustomerDocumentState::version($captured); }
    private function eventType(string $action): string { return match($action){'request_review'=>'review_requested','release','release_and_send'=>'released','revoke'=>'revoked','approve'=>'approved','reject'=>'rejected'}; }
    private function rollback(): void { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); }
}
