<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Closure;
use Throwable;
use App\Core\Audit;

/** Decisions commit before archive creation and notifications begin. */
final class OfferApprovalActionService
{
    private Closure $archive;
    private Closure $requestMail;
    private Closure $grantedMail;
    public function __construct(?Closure $archive = null, ?Closure $requestMail = null, ?Closure $grantedMail = null, array $server = [])
    {
        $this->archive = $archive ?? OfferPdfArchiveService::snapshot(...);
        $this->requestMail = $requestMail ?? static fn(PDO $pdo, int $id, int $contactId, string $note, array $user): array => OfferApprovalNotificationService::request($pdo, $id, $contactId, $note, $user, null, $server);
        $this->grantedMail = $grantedMail ?? static fn(PDO $pdo, int $id, string $note, array $user): array => OfferApprovalNotificationService::granted($pdo, $id, $note, $user, null, $server);
    }
    public function execute(PDO $pdo, int $offerId, string $action, array $input, array $user, bool $isSuperadmin): array
    {
        if (\App\Tenancy\OfferReadMode::enabled()) {
            throw new \DomainException('Der bisherige Freigabedienst ist im Mandantenbetrieb nicht freigegeben.');
        }
        if ($offerId < 1) { throw new \InvalidArgumentException('offer_id fehlt'); }
        $userId = (int)($user['id'] ?? 0) ?: null;
        OfferApprovalSchemaService::ensure($pdo);
        $note=\App\Services\OfferApprovalService::notePlain((string)($input['approval_note'] ?? ''));
        try {
            if($action==='request'){
                $approverIds=array_values(array_unique(array_filter(array_map('intval',(array)($input['approver_contact_ids'] ?? [])))));
                if(!$approverIds){return ['outcome'=>'approvers'];}
                $approvalMode=(string)($input['approval_mode'] ?? 'all');
                if(!in_array($approvalMode,['all','any'],true)){$approvalMode='all';}
                $contactPlaceholders=[];$contactParams=[];
                foreach($approverIds as $index=>$approverId){$key=':approver_'.$index;$contactPlaceholders[]=$key;$contactParams[$key]=$approverId;}
                $contactStmt=$pdo->prepare('SELECT id FROM wenzel_contacts WHERE is_active=1 AND id IN ('.implode(',',$contactPlaceholders).')');
                $contactStmt->execute($contactParams);
                $validApproverIds=array_values(array_unique(array_map('intval',$contactStmt->fetchAll(\PDO::FETCH_COLUMN) ?: [])));
                sort($approverIds);sort($validApproverIds);
                if($validApproverIds!==$approverIds){return ['outcome'=>'approvers'];}
                
                $pdo->beginTransaction();
                $lock=$pdo->prepare('SELECT id FROM offers WHERE id=:id FOR UPDATE');$lock->execute([':id'=>$offerId]);
                if(!$lock->fetchColumn()){throw new \RuntimeException('Angebot wurde nicht gefunden.');}
                $pdo->prepare('DELETE FROM offer_approvals WHERE offer_id=:offer_id')->execute([':offer_id'=>$offerId]);
                $insert=$pdo->prepare('INSERT INTO offer_approvals (offer_id,approver_contact_id,status,created_at,updated_at) VALUES (:offer_id,:approver_id,"pending",NOW(),NOW())');
                foreach($approverIds as $approverId){$insert->execute([':offer_id'=>$offerId,':approver_id'=>$approverId]);}
                $stmt=$pdo->prepare('UPDATE offers SET status=IF(status IN ("accepted","rejected","expired","cancelled","archived"),status,"approval_pending"),approval_status="requested",approval_mode=:approval_mode,approval_responsible_contact_id=:legacy_approver,approval_requested_by=:requested_by,approval_requested_at=NOW(),approval_decided_by=NULL,approval_decided_at=NULL,approval_note=:note,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
                $stmt->execute([':approval_mode'=>$approvalMode,':legacy_approver'=>$approverIds[0],':requested_by'=>$userId,':note'=>$note,':updated_by'=>$userId,':id'=>$offerId]);
                $pdo->commit();
                $mailErrors=[];
                foreach($approverIds as $approverId){
                    $mail=($this->requestMail)($pdo, $offerId, $approverId, $note, $user);
                    $logNote=$mail['ok']?$note:trim($note."\n\nMailversand Fehler: ".(string)($mail['error'] ?? ''));
                    \App\Services\OfferApprovalLogService::record($pdo,$offerId,'requested',$approverId,$logNote, actorId: $userId);
                    if(!$mail['ok']){$mailErrors[]=(string)($mail['error'] ?? 'Unbekannter Mailfehler');}
                }
                Audit::log('offer.approval.requested',$userId,'offer',(string)$offerId,['approver_contact_ids'=>$approverIds,'approval_mode'=>$approvalMode,'mail_sent'=>!$mailErrors,'mail_errors'=>$mailErrors]);
                return ['outcome'=>'requested','mail_ok'=>!$mailErrors];
            }
            if(!in_array($action,['approve','reject'],true)){throw new \RuntimeException('Unbekannte Freigabeaktion.');}
            
            $contactIds=\App\Services\OfferApprovalDataService::userContactIds($pdo,$user);
            $superadminOverride=$action==='approve' && $isSuperadmin;
            if(!$contactIds && !$superadminOverride){return ['outcome'=>'not_assigned'];}
            $pdo->beginTransaction();
            $offerStmt=$pdo->prepare('SELECT id,approval_status,approval_mode,status FROM offers WHERE id=:id FOR UPDATE');
            $offerStmt->execute([':id'=>$offerId]);$lockedOffer=$offerStmt->fetch();
            if(!$lockedOffer){throw new \RuntimeException('Angebot wurde nicht gefunden.');}
            if((string)$lockedOffer['approval_status']!=='requested'){$pdo->rollBack();return ['outcome'=>'already_decided'];}
            $approvalRow=null;
            if(!$superadminOverride){
                $decisionPlaceholders=[];$decisionParams=[':offer_id'=>$offerId];
                foreach($contactIds as $index=>$contactId){$key=':decision_contact_'.$index;$decisionPlaceholders[]=$key;$decisionParams[$key]=$contactId;}
                $decisionStmt=$pdo->prepare('SELECT * FROM offer_approvals WHERE offer_id=:offer_id AND status="pending" AND approver_contact_id IN ('.implode(',',$decisionPlaceholders).') ORDER BY id LIMIT 1 FOR UPDATE');
                $decisionStmt->execute($decisionParams);$approvalRow=$decisionStmt->fetch();
                if(!$approvalRow){$pdo->rollBack();return ['outcome'=>'not_assigned'];}
                $rowStatus=$action==='approve'?'approved':'rejected';
                $pdo->prepare('UPDATE offer_approvals SET status=:status,decided_by_user_id=:user_id,comment=:comment,decided_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([
                    ':status'=>$rowStatus,':user_id'=>$userId,':comment'=>$note,':id'=>(int)$approvalRow['id'],
                ]);
            }
            $mode=in_array((string)($lockedOffer['approval_mode'] ?? ''),['all','any'],true)?(string)$lockedOffer['approval_mode']:'all';
            $pendingStmt=$pdo->prepare('SELECT COUNT(*) FROM offer_approvals WHERE offer_id=:offer_id AND status="pending"');
            $pendingStmt->execute([':offer_id'=>$offerId]);$pendingCount=(int)$pendingStmt->fetchColumn();
            $finalStatus=null;
            if($superadminOverride){$finalStatus='approved';}
            elseif($mode==='any' && $action==='approve'){$finalStatus='approved';}
            elseif($mode==='all' && $action==='reject'){$finalStatus='rejected';}
            elseif($pendingCount===0){$finalStatus=$action==='approve'?'approved':'rejected';}
            if($finalStatus!==null){
                $offerStatusSql=$finalStatus==='approved'?'"approved"':'IF(status="approval_pending","review",status)';
                $pdo->prepare('UPDATE offers SET status='.$offerStatusSql.',approval_status=:approval_status,approval_decided_by=:decided_by,approval_decided_at=NOW(),approval_note=:note,updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute([
                    ':approval_status'=>$finalStatus,':decided_by'=>$userId,':note'=>$note,':updated_by'=>$userId,':id'=>$offerId,
                ]);
                $pdo->prepare('UPDATE offer_approvals SET status="not_required",updated_at=NOW() WHERE offer_id=:offer_id AND status="pending"')->execute([':offer_id'=>$offerId]);
            }else{
                $pdo->prepare('UPDATE offers SET approval_note=:note,updated_by=:updated_by,updated_at=NOW() WHERE id=:id')->execute([':note'=>$note,':updated_by'=>$userId,':id'=>$offerId]);
            }
            $pdo->commit();
            $decisionContactId=$approvalRow ? (int)$approvalRow['approver_contact_id'] : null;
            if($finalStatus===null){
                $partialAction=$action==='approve'?'approved_partial':'rejected_partial';
                \App\Services\OfferApprovalLogService::record($pdo,$offerId,$partialAction,$decisionContactId,$note, actorId: $userId);
                Audit::log('offer.approval.'.$partialAction,$userId,'offer',(string)$offerId,['approver_contact_id'=>$decisionContactId,'approval_mode'=>$mode,'pending_count'=>$pendingCount]);
                return ['outcome'=>'partial'];
            }
            if($finalStatus==='rejected'){
                \App\Services\OfferApprovalLogService::record($pdo,$offerId,'rejected',$decisionContactId,$note, actorId: $userId);
                Audit::log('offer.approval.rejected',$userId,'offer',(string)$offerId,['approver_contact_id'=>$decisionContactId,'approval_mode'=>$mode]);
                return ['outcome'=>'rejected'];
            }
            $archiveError='';try{($this->archive)($pdo, $offerId, 'approved', $userId);}catch(\Throwable $e){$archiveError=$e->getMessage();error_log('Offer approval PDF archive failed: '.$archiveError);}
            $mail=($this->grantedMail)($pdo, $offerId, $note, $user);
            $logNote=$mail['ok']?$note:trim($note."\n\nBenachrichtigung Fehler: ".(string)($mail['error'] ?? ''));
            \App\Services\OfferApprovalLogService::record($pdo,$offerId,'approved',$decisionContactId,$logNote, actorId: $userId);
            Audit::log('offer.approval.approved',$userId,'offer',(string)$offerId,['approver_contact_id'=>$decisionContactId,'approval_mode'=>$mode,'superadmin_override'=>$superadminOverride,'notification_sent'=>$mail['ok'],'notification_to'=>$mail['to'] ?? '','notification_cc'=>$mail['cc'] ?? '','notification_recipients'=>$mail['recipients'] ?? [],'notification_error'=>$mail['error'] ?? '']);
            return ['outcome'=>'approved','mail_ok'=>$mail['ok'],'archive_error'=>$archiveError];

        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }
}
