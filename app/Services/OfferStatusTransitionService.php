<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Closure;
use Throwable;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class OfferStatusTransitionService
{
    private Closure $archive;
    public function __construct(?Closure $archive = null) { $this->archive = $archive ?? OfferPdfArchiveService::snapshot(...); }
    public function update(PDO $pdo, array $input, ?int $actorId): array
    {
        OfferApprovalSchemaService::ensure($pdo);
        \App\Services\OfferRejectionSchemaService::ensure($pdo);
        $offerId=(int)($input['offer_id'] ?? 0);
        $newStatus=\App\Services\OfferStatusService::key((string)($input['status'] ?? ''));
        $options=\App\Services\OfferStatusService::options($pdo);
        if ($offerId <= 0 || !isset($options[$newStatus])) { return ['error'=>'invalid']; }
        // Sperrwerte aus den Einstellungen vor der Schreibtransaktion lesen (einmal je Request).
        \App\Services\OfferStatusService::editLocks($pdo);
        $pdo->beginTransaction();
        try {
        $st=$pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1 FOR UPDATE'); $st->execute([':id'=>$offerId]); $offer=$st->fetch();
        if (!$offer) { $pdo->rollBack(); return ['error'=>'missing']; }
        $oldStatus=\App\Services\OfferStatusService::key((string)($offer['status'] ?? 'draft'));
        $rejectionReasonId=0; $rejectionReasonLabel=''; $rejectionNote='';
        if ($newStatus === 'rejected') {
            $rejectionReasonId=(int)($input['rejection_reason_id'] ?? 0);
            $rejectionNote=trim((string)($input['rejection_note'] ?? ''));
            $reasonRow=OfferRejectionService::activeReason($pdo, $rejectionReasonId);
            if (!$reasonRow) { $pdo->rollBack(); return ['error'=>'rejection_reason']; }
            $rejectionReasonLabel=trim((string)$reasonRow['label']);
            if (mb_strlen($rejectionNote, 'UTF-8') > 4000) { $rejectionNote=mb_substr($rejectionNote,0,4000,'UTF-8'); }
        }
        $unlockingForEdit = \App\Services\OfferStatusService::isEditLocked($oldStatus, $pdo) && !\App\Services\OfferStatusService::isEditLocked($newStatus, $pdo);
        $sets = ['status=:status','updated_by=:uid','updated_at=NOW()'];
        $params = [':status'=>$newStatus,':uid'=>$actorId,':id'=>$offerId];
        if ($newStatus === 'rejected') {
            $sets[]='rejection_reason_id=:rejection_reason_id';
            $sets[]='rejection_reason_label=:rejection_reason_label';
            $sets[]='rejection_note=:rejection_note';
            $sets[]='rejected_at=NOW()';
            $sets[]='rejected_by=:rejected_by';
            $params[':rejection_reason_id']=$rejectionReasonId;
            $params[':rejection_reason_label']=$rejectionReasonLabel;
            $params[':rejection_note']=$rejectionNote !== '' ? $rejectionNote : null;
            $params[':rejected_by']=$actorId;
        } elseif ($oldStatus === 'rejected') {
            $sets[]='rejection_reason_id=NULL'; $sets[]='rejection_reason_label=NULL'; $sets[]='rejection_note=NULL'; $sets[]='rejected_at=NULL'; $sets[]='rejected_by=NULL';
        }
        // Wird ein gesperrter/freigegebener Stand wieder zur Bearbeitung geöffnet,
        // ist eine frühere Freigabe nicht mehr für den geänderten Inhalt gültig.
        if ($unlockingForEdit) {
            foreach (['approval_status'=>"'not_requested'",'approval_mode'=>"'all'",'approval_responsible_contact_id'=>'NULL','approval_requested_by'=>'NULL','approval_requested_at'=>'NULL','approval_decided_by'=>'NULL','approval_decided_at'=>'NULL','approval_note'=>'NULL'] as $column=>$valueSql) {
                if (DatabaseSchema::hasColumn($pdo, 'offers', $column)) { $sets[] = '`'.$column.'`='.$valueSql; }
            }
        }
        $pdo->prepare('UPDATE offers SET '.implode(', ', $sets).' WHERE id=:id')->execute($params);
        if ($unlockingForEdit && DatabaseSchema::tableExists($pdo, 'offer_approvals')) {
            $pdo->prepare('DELETE FROM offer_approvals WHERE offer_id=:offer_id')->execute([':offer_id'=>$offerId]);
        }
        $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
        $archiveError='';
        if ($newStatus === 'sent' && $oldStatus !== 'sent') {
            try { ($this->archive)($pdo, $offerId, 'sent', $actorId); }
            catch (Throwable $e) { $archiveError=$e->getMessage(); error_log('Manual sent status PDF archive failed: '.$archiveError); }
        }
        Audit::log('offer.status.changed', $actorId, 'offer', (string)$offerId, ['from'=>$oldStatus,'to'=>$newStatus,'edit_locked'=>\App\Services\OfferStatusService::isEditLocked($newStatus, $pdo),'approval_reset'=>$unlockingForEdit,'rejection_reason_id'=>$rejectionReasonId ?: null,'rejection_reason'=>$rejectionReasonLabel ?: null,'rejection_note'=>$rejectionNote ?: null,'pdf_archive_error'=>$archiveError]);
        return ['error'=>'', 'archive_error'=>$archiveError, 'archived'=>$newStatus==='sent' && $oldStatus!=='sent', 'approval_reset'=>$unlockingForEdit];
    }
}
