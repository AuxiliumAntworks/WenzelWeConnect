<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Views\OfferTrashRenderer;
use Throwable;

final class OfferLifecycleActionService
{
    public function hide(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady(); csrf_check();
        $pdo = Database::pdo();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $reason = trim((string)($_POST['hidden_reason'] ?? ''));
        $return = trim((string)($_POST['return_to'] ?? 'list'));
        try {
            OfferTrashService::hide($pdo, $offerId, (int)(current_user_id() ?: 0), $reason);
            if ($return === 'show') { redirect('/admin/offers/trash?hidden=1'); }
            redirect('/admin/offers?hidden=1');
        } catch (Throwable $e) {
            echo OfferTrashRenderer::actionError(false, $offerId, $e->getMessage());
            exit;
        }
    }

    public function restore(): void
    {
        require_login(); Auth::requirePermission('offers.view'); \App\Http\OfferModuleAccess::requireReady(); csrf_check();
        $pdo = Database::pdo();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        try {
            OfferTrashService::restore($pdo, $offerId, (int)(current_user_id() ?: 0));
            redirect('/admin/offers/show?id='.(int)$offerId.'&restored=1');
        } catch (Throwable $e) {
            echo OfferTrashRenderer::actionError(true, $offerId, $e->getMessage());
            exit;
        }
    }

    public function createComment(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { redirect('/admin/offers'); }
        csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $commentText = OfferCommentService::normalizeForStorage((string)($_POST['comment_text'] ?? ''));
        if ($offerId < 1) { http_response_code(400); exit('Angebot fehlt.'); }
        if ($commentText === '') { redirect('/admin/offers/show?id='.$offerId.'&offer_comment_error=empty#offer-comments'); }
        try {
            $leadId = OfferCommentService::createLead($pdo, $offerId, $commentText, (int)(current_user_id() ?: 0), \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/admin/offers/show?id='.$offerId));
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
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { redirect('/admin/offers'); }
        csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $noteText = OfferCommentService::normalizeForStorage((string)($_POST['comment_text'] ?? ''));
        if ($offerId < 1) { http_response_code(400); exit('Angebot fehlt.'); }
        if ($noteText === '') { redirect('/admin/offers/show?id='.$offerId.'&offer_note_error=empty#offer-comments'); }
        try {
            $noteId = OfferNoteService::create($pdo, $offerId, $noteText, (int)(current_user_id() ?: 0));
            redirect('/admin/offers/show?id='.$offerId.'&offer_note_saved=1&note_id='.(int)$noteId.'#offer-comments');
        } catch (Throwable $e) {
            error_log('Offer note create failed: '.$e->getMessage());
            redirect('/admin/offers/show?id='.$offerId.'&offer_note_error=failed#offer-comments');
        }
    }
}
