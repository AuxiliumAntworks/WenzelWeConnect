<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use Throwable;

final class OfferLifecycleActionService
{
    public function hide(): void
    {
        require_login(); Auth::requirePermission('offers.view'); require_offers_ready(); csrf_check();
        $pdo = Database::pdo();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $reason = trim((string)($_POST['hidden_reason'] ?? ''));
        $return = trim((string)($_POST['return_to'] ?? 'list'));
        try {
            wenzel_offer_move_to_trash($pdo, $offerId, (int)(current_user_id() ?: 0), $reason);
            if ($return === 'show') { redirect('/admin/offers/trash?hidden=1'); }
            redirect('/admin/offers?hidden=1');
        } catch (Throwable $e) {
            page_start('Angebot ausblenden fehlgeschlagen', 'Das Angebot konnte nicht in den Papierkorb verschoben werden.');
            echo '<div class="uk-alert-danger" uk-alert><h3>Ausblenden fehlgeschlagen</h3><p>'.e($e->getMessage()).'</p></div>';
            echo '<p><a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)$offerId.'">Zurück zum Angebot</a> <a class="uk-button uk-button-default" href="/admin/offers">Zur Übersicht</a></p>';
            page_end(); exit;
        }
    }

    public function restore(): void
    {
        require_login(); Auth::requirePermission('offers.view'); require_offers_ready(); csrf_check();
        $pdo = Database::pdo();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        try {
            wenzel_offer_restore_from_trash($pdo, $offerId, (int)(current_user_id() ?: 0));
            redirect('/admin/offers/show?id='.(int)$offerId.'&restored=1');
        } catch (Throwable $e) {
            page_start('Wiederherstellen fehlgeschlagen', 'Das Angebot konnte nicht aus dem Papierkorb wiederhergestellt werden.');
            echo '<div class="uk-alert-danger" uk-alert><h3>Wiederherstellen fehlgeschlagen</h3><p>'.e($e->getMessage()).'</p></div>';
            echo '<p><a class="uk-button uk-button-default" href="/admin/offers/trash">Zum Papierkorb</a></p>';
            page_end(); exit;
        }
    }

    public function clone(string $path): void
    {
        require_login(); Auth::requirePermission('offers.edit'); require_offers_ready(); $pdo=Database::pdo(); wenzel_offer_approval_schema_ensure($pdo);
        $sourceId=(int)($_GET['source_id'] ?? $_POST['source_id'] ?? 0);
        if ($sourceId <= 0) { http_response_code(400); exit('source_id fehlt'); }
        try {
            $newId = wenzel_offer_clone_as_version($pdo, $sourceId, $path === '/admin/offers/duplicate' ? 'duplicate' : 'version');
            redirect('/admin/offers/edit?id='.$newId.'&saved=1');
        } catch (Throwable $e) {
            page_start('Angebot konnte nicht kopiert werden', 'Version/Duplikat fehlgeschlagen.');
            echo '<div class="uk-alert-danger" uk-alert>'.e($e->getMessage()).'</div><p><a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)$sourceId.'">Zurück</a></p>';
            page_end(); exit;
        }
    }

    public function updateStatus(): void
    {
        require_login(); Auth::requirePermission('offers.edit'); require_offers_ready(); $pdo=Database::pdo(); wenzel_offer_approval_schema_ensure($pdo); csrf_check();
        wenzel_offer_rejection_schema_ensure($pdo);
        $offerId=(int)($_POST['offer_id'] ?? 0);
        $newStatus=wenzel_offer_status_key((string)($_POST['status'] ?? ''));
        $options=wenzel_offer_status_options($pdo);
        if ($offerId <= 0 || !isset($options[$newStatus])) { redirect('/admin/offers/show?id='.$offerId.'&status_error=1'); }
        $st=$pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1'); $st->execute([':id'=>$offerId]); $offer=$st->fetch();
        if (!$offer) { redirect('/admin/offers?status_error=missing'); }
        $oldStatus=wenzel_offer_status_key((string)($offer['status'] ?? 'draft'));
        $rejectionReasonId=0; $rejectionReasonLabel=''; $rejectionNote='';
        if ($newStatus === 'rejected') {
            $rejectionReasonId=(int)($_POST['rejection_reason_id'] ?? 0);
            $rejectionNote=trim((string)($_POST['rejection_note'] ?? ''));
            $reasonStmt=$pdo->prepare('SELECT id,label FROM offer_rejection_reasons WHERE id=:id AND is_active=1 LIMIT 1');
            $reasonStmt->execute([':id'=>$rejectionReasonId]);
            $reasonRow=$reasonStmt->fetch();
            if (!$reasonRow) { redirect('/admin/offers/show?id='.$offerId.'&status_error=rejection_reason#offer-rejection-modal'); }
            $rejectionReasonLabel=trim((string)$reasonRow['label']);
            if (mb_strlen($rejectionNote, 'UTF-8') > 4000) { $rejectionNote=mb_substr($rejectionNote,0,4000,'UTF-8'); }
        }
        $unlockingForEdit = wenzel_offer_status_is_edit_locked($oldStatus) && !wenzel_offer_status_is_edit_locked($newStatus);
        $sets = ['status=:status','updated_by=:uid','updated_at=NOW()'];
        $params = [':status'=>$newStatus,':uid'=>current_user_id(),':id'=>$offerId];
        if ($newStatus === 'rejected') {
            $sets[]='rejection_reason_id=:rejection_reason_id';
            $sets[]='rejection_reason_label=:rejection_reason_label';
            $sets[]='rejection_note=:rejection_note';
            $sets[]='rejected_at=NOW()';
            $sets[]='rejected_by=:rejected_by';
            $params[':rejection_reason_id']=$rejectionReasonId;
            $params[':rejection_reason_label']=$rejectionReasonLabel;
            $params[':rejection_note']=$rejectionNote !== '' ? $rejectionNote : null;
            $params[':rejected_by']=current_user_id();
        } elseif ($oldStatus === 'rejected') {
            $sets[]='rejection_reason_id=NULL'; $sets[]='rejection_reason_label=NULL'; $sets[]='rejection_note=NULL'; $sets[]='rejected_at=NULL'; $sets[]='rejected_by=NULL';
        }
        // Wird ein gesperrter/freigegebener Stand wieder zur Bearbeitung geöffnet,
        // ist eine frühere Freigabe nicht mehr für den geänderten Inhalt gültig.
        if ($unlockingForEdit) {
            foreach (['approval_status'=>"'not_requested'",'approval_mode'=>"'all'",'approval_responsible_contact_id'=>'NULL','approval_requested_by'=>'NULL','approval_requested_at'=>'NULL','approval_decided_by'=>'NULL','approval_decided_at'=>'NULL','approval_note'=>'NULL'] as $column=>$valueSql) {
                if (db_column_exists('offers', $column)) { $sets[] = '`'.$column.'`='.$valueSql; }
            }
        }
        $pdo->prepare('UPDATE offers SET '.implode(', ', $sets).' WHERE id=:id')->execute($params);
        if ($unlockingForEdit && db_table_exists($pdo, 'offer_approvals')) {
            $pdo->prepare('DELETE FROM offer_approvals WHERE offer_id=:offer_id')->execute([':offer_id'=>$offerId]);
        }
        $archiveError='';
        if ($newStatus === 'sent' && $oldStatus !== 'sent') {
            try { wenzel_offer_archive_pdf_snapshot($pdo, $offerId, 'sent'); }
            catch (Throwable $e) { $archiveError=$e->getMessage(); error_log('Manual sent status PDF archive failed: '.$archiveError); }
        }
        Audit::log('offer.status.changed', current_user_id(), 'offer', (string)$offerId, ['from'=>$oldStatus,'to'=>$newStatus,'edit_locked'=>wenzel_offer_status_is_edit_locked($newStatus),'approval_reset'=>$unlockingForEdit,'rejection_reason_id'=>$rejectionReasonId ?: null,'rejection_reason'=>$rejectionReasonLabel ?: null,'rejection_note'=>$rejectionNote ?: null,'pdf_archive_error'=>$archiveError]);
        redirect('/admin/offers/show?id='.$offerId.'&status_saved=1'.($archiveError!==''?'&pdf_archive_error=1':($newStatus==='sent'&&$oldStatus!=='sent'?'&pdf_archived=1':'')));
    }

    public function createComment(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        require_offers_ready();
        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { redirect('/admin/offers'); }
        csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $commentText = wenzel_offer_comment_plain_text((string)($_POST['comment_text'] ?? ''));
        $commentText = preg_replace('/[\t ]+\R/u', "\n", $commentText) ?? $commentText;
        $commentText = preg_replace('/\R{3,}/u', "\n\n", $commentText) ?? $commentText;
        if ($offerId < 1) { http_response_code(400); exit('Angebot fehlt.'); }
        if ($commentText === '') { redirect('/admin/offers/show?id='.$offerId.'&offer_comment_error=empty#offer-comments'); }
        try {
            $leadId = wenzel_offer_comment_create_lead($pdo, $offerId, $commentText, (int)(current_user_id() ?: 0));
            redirect('/admin/offers/show?id='.$offerId.'&offer_comment_saved=1&lead_id='.(int)$leadId.'#offer-comments');
        } catch (Throwable $e) {
            error_log('Offer comment lead create failed: '.$e->getMessage());
            redirect('/admin/offers/show?id='.$offerId.'&offer_comment_error=failed#offer-comments');
        }
    }

    public function createNote(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        require_offers_ready();
        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { redirect('/admin/offers'); }
        csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $noteText = wenzel_offer_comment_plain_text((string)($_POST['comment_text'] ?? ''));
        $noteText = preg_replace('/[\t ]+\R/u', "\n", $noteText) ?? $noteText;
        $noteText = preg_replace('/\R{3,}/u', "\n\n", $noteText) ?? $noteText;
        if ($offerId < 1) { http_response_code(400); exit('Angebot fehlt.'); }
        if ($noteText === '') { redirect('/admin/offers/show?id='.$offerId.'&offer_note_error=empty#offer-comments'); }
        try {
            $noteId = wenzel_offer_note_create($pdo, $offerId, $noteText, (int)(current_user_id() ?: 0));
            redirect('/admin/offers/show?id='.$offerId.'&offer_note_saved=1&note_id='.(int)$noteId.'#offer-comments');
        } catch (Throwable $e) {
            error_log('Offer note create failed: '.$e->getMessage());
            redirect('/admin/offers/show?id='.$offerId.'&offer_note_error=failed#offer-comments');
        }
    }
}
