<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Read-only review receipt. No addresses, content, transport calls or repair of historical plans. */
final class TenantCustomerDocumentReviewReceipt
{
    public const STATUSES=['pending','sending','sent','skipped','failed','uncertain'];
    public function __construct(private readonly PDO $pdo) {}

    public function read(int $actor,int $tenant,int $offer,int $document,?int $event=null): ?array
    {
        $this->validate($actor,$tenant,$offer,$document,$event);
        if ($this->pdo->inTransaction()) throw new LogicException('Versandnachweis benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$this->pdo->beginTransaction();
        try { $result=$this->inSnapshot($actor,$tenant,$offer,$document,$event);$this->pdo->commit();return $result; }
        catch (Throwable $error) { if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error; }
    }

    /** Used by the full document page so displayed review and delivery states cannot come from different moments. */
    public function inSnapshot(int $actor,int $tenant,int $offer,int $document,?int $event=null): ?array
    {
        $this->validate($actor,$tenant,$offer,$document,$event);
        if (!$this->pdo->inTransaction()) throw new LogicException('Versandnachweis benötigt eine bestehende Lesemomentaufnahme.');
        $documentRow=(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$document);
        if ((int)($documentRow['offer_id']??0)!==$offer) throw new DomainException('Falscher Angebotsbezug.');
        $documentStatus=$documentRow['status'];
        $q=$this->pdo->prepare('SELECT MAX(id) FROM customer_document_events WHERE document_id=? AND event_type="review_requested"');$q->execute([$document]);$latest=(int)$q->fetchColumn();
        if ($event===null && !$latest) return null;
        $event??=$latest;
        $q=$this->pdo->prepare('SELECT user_id,metadata_json FROM customer_document_events WHERE id=? AND document_id=? AND event_type="review_requested"');$q->execute([$event,$document]);$row=$q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Prüfanforderung nicht verfügbar.');
        $metadata=json_decode((string)$row['metadata_json'],true);
        // Existing legacy rounds have no tenant notification plan; never manufacture a new receipt.
        if (!isset($metadata['tenant_action'])) {
            if ($event===$latest) return null;
            throw new DomainException('Kein mandantenbezogener Prüfungsnachweis.');
        }
        $binding=$metadata['tenant_action'];$ids=$metadata['approver_user_ids']??[];
        if (!is_array($binding) || ($binding['tenant']??null)!==$tenant || !is_int($binding['offer']??null) || $binding['offer']<0
            || ($binding['action']??null)!=='request_review' || !is_array($ids) || !$ids) {
            throw new DomainException('Ungültiger Prüfungsnachweis.');
        }
        // A later edit/restore may change or remove the offer. Keep the original
        // notification evidence bound to its recorded review, not to today's offer.
        $reviewOffer=$binding['offer'];
        foreach ($ids as $id) if (!is_int($id) || $id<1) throw new DomainException('Ungültiger Prüfungsnachweis.');
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        $counts=array_fill_keys(self::STATUSES,0);$reasons=[];$rows=[];
        $schema=DatabaseSchema::cachedTableExists($this->pdo,'tenant_document_review_notifications');
        if ($schema) {
            $q=$this->pdo->prepare('SELECT recipient_user_id,actor_id,status,reason FROM tenant_document_review_notifications WHERE tenant_id=? AND COALESCE(offer_id,0)=? AND document_id=? AND review_event_id=? ORDER BY recipient_user_id');
            $q->execute([$tenant,$reviewOffer,$document,$event]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        }
        $valid=$schema && array_map('intval',array_column($rows,'recipient_user_id'))===$ids;
        foreach ($rows as $notification) {
            $status=(string)$notification['status'];
            if (!array_key_exists($status,$counts) || (int)$notification['actor_id']!==(int)$row['user_id']) { $valid=false;continue; }
            $counts[$status]++;
            $reason=(string)$notification['reason'];
            // Known categories only, never turn arbitrary database strings into UI messages.
            if ($status==='skipped') {
                $reason=match($reason){'invalid_email'=>'invalid_email','recipient_access_revoked'=>'access_revoked','review_no_longer_pending','review_replaced'=>'review_finished',default=>'other'};
                $reasons[$reason]=($reasons[$reason]??0)+1;
            }
        }
        $state=match(true){!$valid=>'unavailable',$counts['sending']+$counts['uncertain']>0=>'uncertain',
            $counts['failed']>0=>'failed',$counts['pending']>0=>'pending',$counts['skipped']>0=>'skipped',default=>'sent'};
        return ['event_id'=>$event,'current'=>$event===$latest && $reviewOffer===$offer,'document_status'=>(string)$documentStatus,
            'expected'=>count($ids),'planned'=>count($rows),'counts'=>$counts,'skipped_reasons'=>$reasons,'state'=>$state];
    }

    private function validate(int $actor,int $tenant,int $offer,int $document,?int $event): void
    {
        if (!TenantCustomerDocumentMode::enabled() || !TenantWorkspace::enabled() || (min($actor,$tenant,$document)<1 || $offer<0) || ($event!==null && $event<1)) {
            throw new DomainException('Dokumentnachweis nicht verfügbar.');
        }
    }
}
