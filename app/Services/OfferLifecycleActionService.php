<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Auth\TrashPermission;
use App\Core\Audit;
use App\Core\Database;
use App\Views\OfferTrashRenderer;
use Throwable;

final class OfferLifecycleActionService
{
    public function hide(): void
    {
        require_login(); Auth::requirePermission('offers.view'); Auth::requirePermission(TrashPermission::OFFERS); \App\Http\OfferModuleAccess::requireReady(); csrf_check();
        $pdo = Database::pdo();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $reason = trim((string)($_POST['hidden_reason'] ?? ''));
        $return = trim((string)($_POST['return_to'] ?? 'list'));
        try {
            self::guarded($pdo, static fn(int $actor) => OfferTrashService::hide($pdo, $offerId, $actor, $reason));
        } catch (Throwable $e) {
            echo OfferTrashRenderer::actionError(false, $offerId, $e->getMessage());
            exit;
        }
        if ($return === 'show') { redirect('/system/offers/trash?hidden=1'); }
        redirect('/system/offers?hidden=1');
    }

    public function restore(): void
    {
        require_login(); Auth::requirePermission('offers.view'); Auth::requirePermission(TrashPermission::OFFERS); \App\Http\OfferModuleAccess::requireReady(); csrf_check();
        $pdo = Database::pdo();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        try {
            self::guarded($pdo, static fn(int $actor) => OfferTrashService::restore($pdo, $offerId, $actor));
        } catch (Throwable $e) {
            echo OfferTrashRenderer::actionError(true, $offerId, $e->getMessage());
            exit;
        }
        redirect('/system/offers/show?id='.(int)$offerId.'&restored=1');
    }

    /** Berechtigung „Angebote löschen“ und Kontoaktivität innerhalb der Schreibtransaktion erneut prüfen. */
    private static function guarded(\PDO $pdo, callable $change): void
    {
        $actor = (int)(current_user_id() ?: 0);
        // Schema-Vorbereitung vor der Transaktion, damit keine implizite Bestätigung entsteht.
        if (!OfferVisibilitySchemaService::ready($pdo)) { throw new \RuntimeException('Papierkorb-Spalten konnten nicht vorbereitet werden.'); }
        $pdo->beginTransaction();
        try {
            if (!TrashPermission::allows($pdo, $actor, TrashPermission::OFFERS, true)) {
                throw new \RuntimeException('Keine Berechtigung zum Löschen von Angeboten.');
            }
            $change($actor);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public function createComment(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { redirect('/system/offers'); }
        csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $commentText = OfferCommentService::normalizeForStorage((string)($_POST['comment_text'] ?? ''));
        if ($offerId < 1) { http_response_code(400); exit('Angebot fehlt.'); }
        if ($commentText === '') { redirect('/system/offers/show?id='.$offerId.'&offer_comment_error=empty#offer-comments'); }
        try {
            $leadId = OfferCommentService::createLead($pdo, $offerId, $commentText, (int)(current_user_id() ?: 0), \App\Services\ApplicationUrlService::absoluteAdmin($_SERVER, '/system/offers/show?id='.$offerId));
            redirect('/system/offers/show?id='.$offerId.'&offer_comment_saved=1&lead_id='.(int)$leadId.'#offer-comments');
        } catch (Throwable $e) {
            error_log('Offer comment lead create failed: '.$e->getMessage());
            redirect('/system/offers/show?id='.$offerId.'&offer_comment_error=failed#offer-comments');
        }
    }

    public function createNote(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { redirect('/system/offers'); }
        csrf_check();
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $noteText = OfferCommentService::normalizeForStorage((string)($_POST['comment_text'] ?? ''));
        if ($offerId < 1) { http_response_code(400); exit('Angebot fehlt.'); }
        if ($noteText === '') { redirect('/system/offers/show?id='.$offerId.'&offer_note_error=empty#offer-comments'); }
        try {
            $noteId = OfferNoteService::create($pdo, $offerId, $noteText, (int)(current_user_id() ?: 0));
            redirect('/system/offers/show?id='.$offerId.'&offer_note_saved=1&note_id='.(int)$noteId.'#offer-comments');
        } catch (Throwable $e) {
            error_log('Offer note create failed: '.$e->getMessage());
            redirect('/system/offers/show?id='.$offerId.'&offer_note_error=failed#offer-comments');
        }
    }
}
