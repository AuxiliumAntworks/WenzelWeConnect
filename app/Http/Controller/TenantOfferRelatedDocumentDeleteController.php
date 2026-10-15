<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Http\OfferModuleAccess;
use App\Services\LeadResponsibleNotificationService;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferRelatedDocumentDelete};
use DomainException;
use Throwable;

final class TenantOfferRelatedDocumentDeleteController extends AbstractController
{
    public function delete(): void
    {
        if (!OfferReadMode::enabled()) {
            (new OfferController())->relatedDocumentDelete();
            return;
        }
        Auth::requireLogin();
        Auth::requirePermission('offers.edit');
        OfferModuleAccess::requireReady();
        \csrf_check();
        header('Cache-Control: private, no-store');
        $offerId = filter_var($_POST['offer_id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        $documentId = filter_var($_POST['document_id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        $source = is_string($_POST['document_source'] ?? null) ? trim($_POST['document_source']) : '';
        $tenant = 0;
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                throw new DomainException('Dokumentlöschung ist im Ansichtswechsel gesperrt.');
            }
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $tenant = (int)$context['tenant'];
            $result = (new TenantOfferRelatedDocumentDelete($pdo, dirname(__DIR__, 3)))->delete(
                (int)$context['actor'], $tenant, $offerId, $documentId, $source,
                $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null);
            if ($source === 'lead_document' && $result['lead_id'] > 0) {
                try {
                    LeadResponsibleNotificationService::notify($pdo, $result['lead_id'], (int)$context['actor'],
                        'Dokument gelöscht: '.$result['document_name']);
                } catch (Throwable $notificationError) {
                    error_log('Lead document deletion notification failed: '.$notificationError->getMessage());
                }
            }
            $target = '/system/offers/documents?tenant='.$tenant.'&id='.$offerId.'&related_document_deleted=1';
        } catch (Throwable $error) {
            $reference = 'OFFER-DOC-DELETE-'.date('Ymd-His').'-'.substr(sha1($error->getMessage().microtime(true)), 0, 8);
            error_log($reference.' tenant related document delete failed: '.get_class($error));
            $message = $error instanceof PermissionConflict
                ? 'Arbeitsmandant wurde zwischenzeitlich geändert.'
                : ($error instanceof DomainException ? 'Dokument nicht verfügbar.' : 'Dokument konnte nicht gelöscht werden.');
            $target = '/system/offers/documents?'.($tenant > 0 ? 'tenant='.$tenant.'&' : '').'id='.$offerId
                .'&related_document_error='.rawurlencode($message);
        }
        $this->redirect($target);
    }
}
