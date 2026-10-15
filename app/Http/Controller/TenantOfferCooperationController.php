<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Http\OfferModuleAccess;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferCooperationDelete,TenantOfferCooperationList};
use DomainException;
use RuntimeException;
use Throwable;

/** Prepared existing cooperation overview and deletion, pending the shared route switch. */
final class TenantOfferCooperationController extends AbstractController
{
    public function index(): string
    {
        if (!OfferReadMode::enabled()) return (new OfferController())->cooperations();
        Auth::requireLogin();
        Auth::requirePermission('offers.view');
        OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                throw new DomainException('Kooperationsvereinbarungen sind im Ansichtswechsel gesperrt.');
            }
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $data = (new TenantOfferCooperationList($pdo))->data(
                (int)$context['actor'], (int)$context['tenant'], $_GET);
            return $this->render('offers/cooperations', $data + [
                'canDeleteCooperations'=>Auth::can('offers.edit'),
            ]);
        } catch (PermissionConflict $error) {
            http_response_code(409); return \e($error->getMessage());
        } catch (DomainException $error) {
            http_response_code(403); return \e($error->getMessage());
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 403) throw $error;
            http_response_code(403); return \e($error->getMessage());
        }
    }

    public function delete(): string
    {
        if (!OfferReadMode::enabled()) { (new OfferController())->cooperationDelete(); return ''; }
        Auth::requireLogin();
        Auth::requirePermission('offers.edit');
        OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        \csrf_check();
        $agreementId = filter_var($_POST['agreement_id'] ?? 0, FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1]]) ?: 0;
        $number = is_scalar($_POST['agreement_number'] ?? '') ? trim((string)($_POST['agreement_number'] ?? '')) : '';
        $returnTo = is_scalar($_POST['return_to'] ?? 'cooperations')
            ? (string)($_POST['return_to'] ?? 'cooperations') : 'cooperations';
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                throw new DomainException('Kooperationsvereinbarungen sind im Ansichtswechsel gesperrt.');
            }
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $agreement = (new TenantOfferCooperationDelete($pdo))->delete(
                (int)$context['actor'], (int)$context['tenant'], $agreementId, $number,
                $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null);
            $deletedNumber = (string)$agreement['agreement_number'];
            if ($returnTo === 'offer') {
                $target = '/system/offers/show?tenant='.(int)$context['tenant']
                    .'&id='.(int)$agreement['offer_id'].'&cooperation_deleted=1&cooperation_number='
                    .rawurlencode($deletedNumber);
            } else {
                $target = '/system/offers/cooperations?tenant='.(int)$context['tenant']
                    .'&deleted=1&cooperation_number='.rawurlencode($deletedNumber);
            }
        } catch (Throwable $error) {
            $reference = 'KV-DELETE-'.date('Ymd-His').'-'.substr(sha1($error->getMessage().microtime(true)),0,8);
            error_log($reference.' tenant cooperation delete failed: '.get_class($error));
            http_response_code($error instanceof PermissionConflict ? 409
                : ($error instanceof DomainException ? 403 : 500));
            $message = $error instanceof DomainException
                ? 'Kooperationsvereinbarung nicht verfügbar.' : $error->getMessage();
            return $this->render('offers/cooperation-delete-error', compact('message','reference'));
        }
        $this->redirect($target);
    }
}
